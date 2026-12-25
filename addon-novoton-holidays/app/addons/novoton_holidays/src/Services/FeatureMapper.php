<?php

declare(strict_types=1);

/**
 * Feature Mapper Service (Novoton)
 *
 * Thin wrapper around travel_core's FeatureMapper for Novoton-specific
 * product feature assignment. All feature resolution goes through
 * the shared travel_feature_map + travel_api_alias canonical system.
 *
 * @package NovotonHolidays
 * @since 4.0.0
 */

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapper as CoreFeatureMapper;
use Tygh\Addons\TravelCore\Traits\CsCartFeatureAssignment;

class FeatureMapper
{
    use CsCartFeatureAssignment {
        syncCheckboxValues as private syncCheckboxes;
    }

    /** @var array<string, string> facility number => Novoton's name for it */
    private array $facilityNames = [];

    /**
     * Assign a single feature value to a product via travel_core.
     *
     * Resolves the provider code via travel_core's canonical mapping (a new
     * place is registered first), ensures a CS-Cart variant exists (3-pass
     * matching + auto-create), and assigns to the product.
     *
     * @param string $coreFeatureType travel_core feature type (e.g. 'stars', 'property_type', 'city')
     */
    public function assignFeatureViaCore(
        int $productId,
        string $coreFeatureType,
        string $providerCode,
        string $apiSource = 'novoton',
    ): bool {
        $mapping = CoreFeatureMapper::resolveOrRegister($apiSource, $coreFeatureType, $providerCode);

        return $mapping !== null && $this->assignMappedValue($productId, $mapping);
    }

    /**
     * Assign multiple feature values via travel_core (diff-based sync).
     *
     * Resolves all codes, groups by cscart_feature_id, then syncs each group.
     * Handles codes mapping to different CS-Cart features (e.g. pool → Hotel Amenities, wifi → Room Amenities).
     *
     * @param string $coreFeatureType travel_core feature type (e.g. 'board', 'hotel_facility')
     * @param string[] $providerCodes Normalized provider codes
     * @return int Number of successfully assigned features
     */
    public function assignMultipleViaCore(
        int $productId,
        string $coreFeatureType,
        array $providerCodes,
        string $apiSource = 'novoton',
    ): int {
        $providerCodes = array_unique(array_filter(array_map('trim', $providerCodes)));
        if (empty($providerCodes)) {
            return 0;
        }

        $wantedByFeature = [];
        foreach ($providerCodes as $code) {
            $mapping = CoreFeatureMapper::resolveWithVariant($apiSource, $coreFeatureType, $code);
            if ($mapping === null || $mapping === []) {
                CoreFeatureMapper::handleUnmapped($apiSource, $coreFeatureType, $code);
                continue;
            }

            $featureId = TypeCoerce::toInt($mapping['cscart_feature_id'] ?? 0);
            $variantId = TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0);

            if ($variantId > 0 && $this->holdsWords($featureId)) {
                $wantedByFeature[$featureId][] = $variantId;
            }
        }

        if (empty($wantedByFeature)) {
            return 0;
        }

        $totalAssigned = 0;
        foreach ($wantedByFeature as $featureId => $variantIds) {
            $totalAssigned += $this->syncCheckboxes($productId, $featureId, array_unique($variantIds));
        }

        return $totalAssigned;
    }

    /**
     * Assign facility codes across all facility sub-types (hotel_facility, room_facility, beach_access).
     *
     * Facility codes may belong to different sub-types, so this uses the
     * cross-type resolver to find the correct mapping for each code.
     *
     * @param string[] $providerCodes Normalized provider codes (e.g. 'pool', 'free_wifi')
     * @return int Number of successfully assigned features
     */
    public function assignFacilitiesViaCore(int $productId, array $providerCodes, string $apiSource = 'novoton'): int
    {
        $providerCodes = array_unique(array_filter(array_map('trim', $providerCodes)));
        if (empty($providerCodes)) {
            return 0;
        }

        $wantedByFeature = [];
        foreach ($providerCodes as $code) {
            $mapping = CoreFeatureMapper::resolveWithVariantFacility($apiSource, $code);
            if ($mapping === null || $mapping === []) {
                CoreFeatureMapper::handleUnmapped($apiSource, 'hotel_facility', $code, $this->facilityName($code));
                continue;
            }

            $featureId = TypeCoerce::toInt($mapping['cscart_feature_id'] ?? 0);
            $variantId = TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0);

            if ($variantId > 0 && $this->holdsWords($featureId)) {
                $wantedByFeature[$featureId][] = $variantId;
            }
        }

        if (empty($wantedByFeature)) {
            return 0;
        }

        $totalAssigned = 0;
        foreach ($wantedByFeature as $featureId => $variantIds) {
            $totalAssigned += $this->syncCheckboxes($productId, $featureId, array_unique($variantIds));
        }

        return $totalAssigned;
    }

    /**
     * What Novoton calls a facility, for the Unmapped values page: the number
     * alone tells the admin nothing.
     */
    private function facilityName(string $code): string
    {
        return $this->facilityNames[$code] ??= TypeCoerce::toString(db_get_field(
            "SELECT COALESCE(NULLIF(facility_name_en, ''), facility_name) FROM ?:novoton_facilities WHERE facility_id = ?i",
            (int) $code,
        ));
    }

    /**
     * The hotel's City and Region, by the names Novoton sends ("GOLDEN SANDS",
     * "VARNA").
     *
     * @param array<string, mixed> $hotel a ?:novoton_hotels row
     */
    public function assignPlaces(int $productId, array $hotel): void
    {
        $this->assignPlaceNames($productId, 'novoton', ['city' => $hotel['city'] ?? '', 'region' => $hotel['region'] ?? '']);
    }

    /**
     * The hotel's room types, from the room list hotelinfo gave it.
     *
     * @param array<array-key, mixed> $hotelData the stored hotel_data
     */
    public function assignRoomTypes(int $productId, array $hotelData, ProviderNormalizerInterface $normalizer): int
    {
        return $this->assignMultipleViaCore($productId, 'room_type', self::roomTypes($hotelData, $normalizer));
    }

    /**
     * Each room says its type (<Type>). "SGL STUDIO", "SGL JUNIOR SUITE" and
     * "SGL 1-BR SUITE" are typed SGL too, but they are another room sold to
     * one person, not a single room: left out.
     *
     * @param array<array-key, mixed> $hotelData
     *
     * @return list<string>
     */
    public static function roomTypes(array $hotelData, ProviderNormalizerInterface $normalizer): array
    {
        // One room arrives as the room itself, not a list.
        $only = TypeCoerce::toStringMap($hotelData['rooms'] ?? []);
        $types = [];
        foreach (isset($only['IdRoom']) ? [$only] : TypeCoerce::toRowList($hotelData['rooms'] ?? []) as $room) {
            $code = $normalizer->normalizeRoomTypeCode($room['Type'] ?? '');
            $another = $code === 'SGL'
                && preg_match('/\b(?:STUDIO|SUITE|APP|BR|FAM\w*|VILLA|MAISONETTE)\b/i', TypeCoerce::toString($room['IdRoom'] ?? '')) === 1;
            if ($code !== null && !$another) {
                $types[$code] = $code;
            }
        }

        return array_values($types);
    }

    /**
     * Get the CS-Cart feature name for a feature type.
     *
     * Uses travel_core's getFeatureId() to resolve the CS-Cart feature,
     * then fetches the description from product_features_descriptions.
     */
    public function getFeatureName(string $featureType, string $langCode = 'en'): ?string
    {
        // Map Novoton feature types to travel_core setting keys
        $coreTypeMap = [
            'property_rating' => 'stars',
            'meals' => 'board',
            'property_type' => 'property_type',
            'hotel_facility' => 'hotel_facility',
            'room_facility' => 'room_facility',
            'travel_group' => 'travel_group',
            'beach_access' => 'beach_access',
        ];

        $coreType = $coreTypeMap[$featureType] ?? $featureType;
        $featureId = CoreFeatureMapper::getFeatureId($coreType);

        if ($featureId <= 0) {
            return null;
        }

        $name = TypeCoerce::toString(db_get_field(
            'SELECT description FROM ?:product_features_descriptions WHERE feature_id = ?i AND lang_code = ?s',
            $featureId,
            $langCode,
        ));

        return $name !== '' ? $name : null;
    }
}
