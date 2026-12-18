<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;

/**
 * The hotel product's Packages tab, "Features written"
 * (docs/packages-features-seo-plan.md §3): for each package fact, the
 * feature it is mapped to (Feature Mappings › Packages) and the values the
 * product holds now, as the package routes sync wrote them.
 */
final class PackageFeaturesWrittenView
{
    /**
     * @return list<array{field: string, feature_id: int, feature: string, missing: bool, values: list<string>, checked: bool}>
     */
    public static function load(int $productId, string $lang): array
    {
        $mapped = PackageFeatureConfig::load()['features'];
        $featureIds = array_values(array_unique(array_filter($mapped)));
        if ($featureIds === [] || $productId <= 0) {
            return (new self())->build($mapped, [], []);
        }

        return (new self())->build(
            $mapped,
            TypeCoerce::toRowList(db_get_array(
                'SELECT f.feature_id, f.feature_type, ' . FeatureCatalog::nameSql('d') . ' AS description FROM ?:product_features f
                 LEFT JOIN ?:product_features_descriptions d ON d.feature_id = f.feature_id AND d.lang_code = ?s
                 WHERE f.feature_id IN (?n)',
                $lang,
                $featureIds,
            )),
            TypeCoerce::toRowList(db_get_array(
                'SELECT v.feature_id, v.value, v.value_int, d.variant FROM ?:product_features_values v
                 LEFT JOIN ?:product_feature_variants pv ON pv.variant_id = v.variant_id
                 LEFT JOIN ?:product_feature_variant_descriptions d ON d.variant_id = v.variant_id AND d.lang_code = ?s
                 WHERE v.product_id = ?i AND v.feature_id IN (?n) AND v.lang_code = ?s
                 ORDER BY v.feature_id, pv.position, d.variant',
                $lang,
                $productId,
                $featureIds,
                $lang,
            )),
        );
    }

    /**
     * @param array<string, int> $mapped fact => feature (PackageFeatureConfig's features)
     * @param list<array<string, mixed>> $features the mapped features (feature_id, feature_type, description: its name, FeatureCatalog::nameSql())
     * @param list<array<string, mixed>> $values the product's values of them, in the features' order (feature_id, value, value_int, variant)
     *
     * @return list<array{field: string, feature_id: int, feature: string, missing: bool, values: list<string>, checked: bool}>
     */
    public function build(array $mapped, array $features, array $values): array
    {
        $types = [];
        $names = [];
        foreach ($features as $feature) {
            $featureId = TypeCoerce::toInt($feature['feature_id'] ?? 0);
            $types[$featureId] = TypeCoerce::toString($feature['feature_type'] ?? '');
            $names[$featureId] = TypeCoerce::toString($feature['description'] ?? '');
        }

        $held = [];
        $checked = [];
        foreach ($values as $value) {
            $featureId = TypeCoerce::toInt($value['feature_id'] ?? 0);
            if (($types[$featureId] ?? '') === 'C') {
                $checked[$featureId] = TypeCoerce::toString($value['value'] ?? '') === 'Y';
                continue;
            }
            $text = self::text($types[$featureId] ?? '', $value);
            if ($text !== '' && !in_array($text, $held[$featureId] ?? [], true)) {
                $held[$featureId][] = $text;
            }
        }

        $rows = [];
        foreach (PackageFeatureConfig::FIELDS as $field) {
            $featureId = max(0, $mapped[$field] ?? 0);
            $rows[] = [
                'field' => $field,
                'feature_id' => $featureId,
                'feature' => $names[$featureId] ?? '',
                'missing' => $featureId > 0 && !isset($types[$featureId]),
                'values' => $held[$featureId] ?? [],
                'checked' => $checked[$featureId] ?? false,
            ];
        }

        return $rows;
    }

    /**
     * A value as the product page shows it: the value's name for a list, the
     * number for a Number feature, the text for a Text one.
     *
     * @param array<string, mixed> $value
     */
    private static function text(string $type, array $value): string
    {
        $variant = TypeCoerce::toString($value['variant'] ?? '');
        if ($variant !== '') {
            return $variant;
        }
        if ($type === 'O') {
            $number = TypeCoerce::toFloat($value['value_int'] ?? 0);

            return floor($number) === $number ? (string) (int) $number : (string) $number;
        }

        return trim(TypeCoerce::toString($value['value'] ?? ''));
    }
}
