<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Services\PackageFeatureAssigner;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;

/**
 * Feature Mappings › Packages (docs/packages-features-seo-plan.md §3): one
 * row per package fact with the feature it is written to (or that it no
 * longer exists), its style and the style the fact needs when it cannot
 * hold it, the hotel detail it already holds (then it is never written),
 * and the suppliers whose routes give the fact; the lists of features, by
 * CS-Cart group (FeatureOptgroups); the transport and month values to link.
 *
 * @phpstan-import-type Feature from FeatureOptgroups
 * @phpstan-import-type Optgroup from FeatureOptgroups
 */
final class PackageFeaturesPageView
{
    /**
     * The page, from the saved mapping, the store's features and the
     * suppliers that sell packages.
     *
     * @return array{
     *     config: array{features: array<string, int>, values: array{transport: array<string, int>, month: array<int, int>}},
     *     optgroups: list<Optgroup>,
     *     rows: list<array{field: string, feature_id: int, missing: bool, style: string, needs: string, hotel_detail: string, suppliers: list<string>}>,
     *     transports: list<string>,
     *     transport_variants: array<int, string>,
     *     month_variants: array<int, string>
     * }
     */
    public static function load(string $lang): array
    {
        $config = PackageFeatureConfig::load();

        return (new self())->build(
            $config,
            FeatureCatalog::features($lang),
            FeatureCatalog::groups($lang),
            HotelFeatureSettings::features(),
            TravelProviderRegistry::packageFeatureProviders(),
            FeatureCatalog::variants($config['features']['transport'], $lang),
            FeatureCatalog::variants($config['features']['month'], $lang),
        );
    }

    /**
     * @param array{features: array<string, int>, values: array{transport: array<string, int>, month: array<int, int>}} $config PackageFeatureConfig::load()
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param array<int, string> $groups FeatureCatalog::groups()
     * @param array<string, int> $hotelFeatures HotelFeatureSettings::features(): hotel detail => feature
     * @param array<string, array{label: string, fields: list<string>}> $providers TravelProviderRegistry::packageFeatureProviders()
     * @param array<int, string> $transportVariants the values of the transport feature
     * @param array<int, string> $monthVariants the values of the month feature
     *
     * @return array{
     *     config: array{features: array<string, int>, values: array{transport: array<string, int>, month: array<int, int>}},
     *     optgroups: list<Optgroup>,
     *     rows: list<array{field: string, feature_id: int, missing: bool, style: string, needs: string, hotel_detail: string, suppliers: list<string>}>,
     *     transports: list<string>,
     *     transport_variants: array<int, string>,
     *     month_variants: array<int, string>
     * }
     */
    public function build(array $config, array $features, array $groups, array $hotelFeatures, array $providers, array $transportVariants, array $monthVariants): array
    {
        $hotelDetails = [];
        foreach ($hotelFeatures as $detail => $featureId) {
            if ($featureId > 0 && !isset($hotelDetails[$featureId])) {
                $hotelDetails[$featureId] = $detail;
            }
        }

        $rows = [];
        foreach (PackageFeatureConfig::FIELDS as $field) {
            $featureId = $config['features'][$field] ?? 0;
            $feature = $features[$featureId] ?? null;
            $suppliers = [];
            foreach ($providers as $provider) {
                if (in_array($field, $provider['fields'], true)) {
                    $suppliers[] = $provider['label'];
                }
            }
            $rows[] = [
                'field' => $field,
                'feature_id' => $featureId,
                'missing' => FeatureOptgroups::isMissing($featureId, $features),
                'style' => $feature['style'] ?? '',
                'needs' => $feature !== null ? PackageFeatureAssigner::styleNeeded($field, $feature['type']) : '',
                'hotel_detail' => $featureId > 0 ? ($hotelDetails[$featureId] ?? '') : '',
                'suppliers' => $suppliers,
            ];
        }

        return [
            'config' => $config,
            'optgroups' => FeatureOptgroups::build($features, $groups),
            'rows' => $rows,
            'transports' => PackageFeatureConfig::TRANSPORTS,
            'transport_variants' => $transportVariants,
            'month_variants' => $monthVariants,
        ];
    }
}
