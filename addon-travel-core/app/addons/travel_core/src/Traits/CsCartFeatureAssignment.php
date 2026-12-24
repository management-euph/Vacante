<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Traits;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;
use Tygh\Addons\TravelCore\Services\PlaceNames;

/**
 * Shared CS-Cart product feature assignment methods.
 *
 * Provides the low-level DB operations for assigning feature values to products:
 * - Select Box (S-type): overwrite with skip-if-same optimization
 * - Multiple Checkbox (M-type): merge with existence check
 * - Variant creation with per-language descriptions
 * - Active language caching
 * - A feature's type, and whether it can hold words
 *
 * Used by both Novoton FeatureMapper and Sphinx SphinxFeatureAssigner
 * to eliminate code duplication (DUP-1 through DUP-4).
 */
trait CsCartFeatureAssignment
{
    /** @var string[]|null Cached active language codes */
    private ?array $activeLanguages = null;

    /** @var array<int, string> feature_id => its CS-Cart type */
    private array $featureTypes = [];

    /**
     * Get all active language codes from CS-Cart.
     *
     * @return string[]
     */
    private function getActiveLanguages(): array
    {
        if ($this->activeLanguages === null) {
            $langCodes = TypeCoerce::toStringList(db_get_fields("SELECT lang_code FROM ?:languages WHERE status = 'A'"));
            $this->activeLanguages = $langCodes === [] ? ['en'] : $langCodes;
        }

        return $this->activeLanguages;
    }

    /** The feature's CS-Cart type (S, M, O, T, C…); '' when it does not exist. */
    private function featureType(int $featureId): string
    {
        return $this->featureTypes[$featureId] ??= TypeCoerce::toString(db_get_field('SELECT feature_type FROM ?:product_features WHERE feature_id = ?i', $featureId));
    }

    /**
     * Whether a hotel detail can be written to the feature. Its values are
     * words ("4 Stars", a city, a meal plan), so it takes a list, a brand or
     * checkboxes: the rule Feature Mappings flags a row by. False for 0, no
     * feature chosen.
     */
    private function holdsWords(int $featureId): bool
    {
        return $featureId > 0 && in_array($this->featureType($featureId), FeatureValueWriter::STYLES['list'], true);
    }

    /**
     * Assign a Select Box feature value (overwrite: DELETE + INSERT per language).
     * Includes skip-if-same optimization to avoid unnecessary DB writes.
     */
    private function assignSelectBoxValue(int $productId, int $featureId, int $variantId): bool
    {
        // Skip if already correct
        $existing = TypeCoerce::toInt(db_get_field(
            "SELECT variant_id FROM ?:product_features_values WHERE feature_id = ?i AND product_id = ?i AND lang_code = 'en'",
            $featureId,
            $productId,
        ));

        if ($existing === $variantId) {
            return true;
        }

        // Overwrite: delete all then insert for each language
        db_query(
            'DELETE FROM ?:product_features_values WHERE feature_id = ?i AND product_id = ?i',
            $featureId,
            $productId,
        );

        foreach ($this->getActiveLanguages() as $langCode) {
            db_query(
                'INSERT INTO ?:product_features_values ?e ON DUPLICATE KEY UPDATE variant_id = ?i, value_int = ?i',
                [
                    'feature_id' => $featureId,
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'value' => '',
                    'value_int' => $variantId,
                    'lang_code' => $langCode,
                ],
                $variantId,
                $variantId,
            );
        }

        return true;
    }

    /**
     * Write the resolved value of a detail a hotel has one of (its stars, its
     * type, its city), in the feature the value is in; the earlier one goes,
     * from checkboxes too. False when it has no CS-Cart value, or when its
     * feature cannot hold words.
     *
     * @param array<string, mixed> $mapping FeatureMapper::resolveWithVariant()'s or resolveOrRegister()'s
     */
    private function assignMappedValue(int $productId, array $mapping): bool
    {
        $featureId = TypeCoerce::toInt($mapping['cscart_feature_id'] ?? 0);
        $variantId = TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0);
        if ($featureId <= 0 || $variantId <= 0) {
            return false;
        }

        return match ($this->featureType($featureId)) {
            // One value: a list or a brand. A number list holds no words.
            'S', 'E' => $this->assignSelectBoxValue($productId, $featureId, $variantId),
            'M' => $this->syncCheckboxValues($productId, $featureId, [$variantId]) > 0,
            default => false,
        };
    }

    /**
     * Write a hotel's City and Region by the names its supplier sends. A
     * place is one value however each supplier writes it (PlaceNames), made
     * the first time one sends it. A detail without a name keeps the value
     * the product has.
     *
     * @param string $apiSource the supplier (novoton, sphinx, eurosite)
     * @param array<string, mixed> $names 'city' and 'region' => the supplier's name
     *
     * @return int how many of them the product has now
     */
    private function assignPlaceNames(int $productId, string $apiSource, array $names): int
    {
        $assigned = 0;
        foreach (PlaceNames::FEATURE_TYPES as $detail) {
            $name = trim(TypeCoerce::toString($names[$detail] ?? ''));
            $mapping = $name !== '' ? FeatureMapper::resolveOrRegister($apiSource, $detail, $name) : null;
            if ($mapping !== null && $this->assignMappedValue($productId, $mapping)) {
                $assigned++;
            }
        }

        return $assigned;
    }

    /**
     * Assign a Multiple Checkbox feature value (merge: INSERT if not present).
     * Includes existence check to avoid duplicate inserts.
     */
    private function assignCheckboxValue(int $productId, int $featureId, int $variantId): bool
    {
        $exists = db_get_field(
            "SELECT 1 FROM ?:product_features_values
             WHERE feature_id = ?i AND product_id = ?i AND variant_id = ?i AND lang_code = 'en'",
            $featureId,
            $productId,
            $variantId,
        );

        if ($exists) {
            return true;
        }

        foreach ($this->getActiveLanguages() as $langCode) {
            db_query(
                'INSERT INTO ?:product_features_values ?e ON DUPLICATE KEY UPDATE variant_id = ?i',
                [
                    'feature_id' => $featureId,
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'value' => '',
                    'value_int' => $variantId,
                    'lang_code' => $langCode,
                ],
                $variantId,
            );
        }

        return true;
    }

    /**
     * Diff-based sync for M-type (multiple checkbox) features.
     *
     * Compares wanted variant_ids against current DB state:
     * adds new variants, removes stale ones.
     *
     * @param int[] $wantedVariantIds The full set of variant_ids that should be assigned
     * @return int Count of variants now assigned (added + kept)
     */
    private function syncCheckboxValues(int $productId, int $featureId, array $wantedVariantIds): int
    {
        $wantedVariantIds = array_unique(array_filter($wantedVariantIds));

        $currentVariants = TypeCoerce::toIntList(db_get_fields(
            "SELECT variant_id FROM ?:product_features_values
             WHERE feature_id = ?i AND product_id = ?i AND lang_code = 'en'",
            $featureId,
            $productId,
        ));

        $toAdd = array_diff($wantedVariantIds, $currentVariants);
        $toRemove = array_diff($currentVariants, $wantedVariantIds);

        foreach ($toRemove as $vid) {
            db_query(
                'DELETE FROM ?:product_features_values
                 WHERE feature_id = ?i AND product_id = ?i AND variant_id = ?i',
                $featureId,
                $productId,
                (int) $vid,
            );
        }

        foreach ($toAdd as $vid) {
            $this->assignCheckboxValue($productId, $featureId, (int) $vid);
        }

        return count($toAdd) + count(array_intersect($wantedVariantIds, $currentVariants));
    }

    /**
     * Create a CS-Cart product feature variant + descriptions for all active languages.
     *
     * @param int $featureId CS-Cart feature_id
     * @param string $nameEn English display name
     * @param string $nameRo Romanian display name (falls back to EN if empty)
     * @param int $position Sort position (default 0)
     * @return int New variant_id or 0 on failure
     */
    private function createVariant(int $featureId, string $nameEn, string $nameRo = '', int $position = 0): int
    {
        if ($nameRo === '') {
            $nameRo = $nameEn;
        }

        $variantId = TypeCoerce::toInt(db_query(
            'INSERT INTO ?:product_feature_variants ?e',
            ['feature_id' => $featureId, 'position' => $position],
        ));

        if ($variantId <= 0) {
            return 0;
        }

        foreach ($this->getActiveLanguages() as $langCode) {
            $variantName = ($langCode === 'ro') ? $nameRo : $nameEn;
            db_query(
                'INSERT INTO ?:product_feature_variant_descriptions (variant_id, lang_code, variant)
                 VALUES (?i, ?s, ?s) ON DUPLICATE KEY UPDATE variant = ?s',
                $variantId,
                $langCode,
                $variantName,
                $variantName,
            );
        }

        return $variantId;
    }
}
