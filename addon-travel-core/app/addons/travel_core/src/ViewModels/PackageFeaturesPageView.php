<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;

/**
 * Feature Mappings › Packages (docs/packages-features-seo-plan.md §3): one
 * row per package fact with the feature it is written to and what is wrong
 * with it (FeatureTabView), and the suppliers whose routes give the fact;
 * the lists of features, by CS-Cart group (FeatureOptgroups); the transport
 * and month values to choose from; "Needs attention"; and what "Apply to all hotels
 * with packages" writes and skips.
 *
 * @phpstan-import-type Optgroup from FeatureOptgroups
 * @phpstan-import-type FeatureChoice from FeatureTabView
 * @phpstan-import-type ApplyCheck from FeatureTabView
 */
final class PackageFeaturesPageView
{
    /** The facts with several values: a list of checkboxes keeps them all, one with a single value only the first. */
    private const array SEVERAL = ['transport', 'departure_city', 'month', 'departure_airport', 'arrival_airport'];

    /**
     * @param array<string, array{label: string, fields: list<string>}> $providers TravelProviderRegistry::packageFeatureProviders()
     *
     * @return array{
     *     optgroups: list<Optgroup>,
     *     rows: list<array{field: string, choice: FeatureChoice, several: bool, suppliers: list<string>}>,
     *     values: array{transport: array<string, int>, month: array<int, int>},
     *     transports: list<string>,
     *     transport_variants: array<int, string>,
     *     month_variants: array<int, string>,
     *     attention: list<string>,
     *     apply: ApplyCheck
     * }
     */
    public static function build(FeatureMappingChecks $checks, array $providers): array
    {
        $tab = new FeatureTabView($checks, FeatureUses::PACKAGES);
        $rows = [];
        foreach (PackageFeatureConfig::FIELDS as $field) {
            $suppliers = [];
            foreach ($providers as $provider) {
                if (in_array($field, $provider['fields'], true)) {
                    $suppliers[] = $provider['label'];
                }
            }
            $rows[] = [
                'field' => $field,
                'choice' => $tab->choice($field),
                'several' => in_array($field, self::SEVERAL, true),
                'suppliers' => $suppliers,
            ];
        }

        return [
            'optgroups' => FeatureOptgroups::build($checks->features, $checks->groups),
            'rows' => $rows,
            'values' => $checks->packages['values'],
            'transports' => PackageFeatureConfig::TRANSPORTS,
            'transport_variants' => $checks->variants[$checks->packages['features']['transport']] ?? [],
            'month_variants' => $checks->variants[$checks->packages['features']['month']] ?? [],
            'attention' => $tab->attention(),
            'apply' => $tab->apply(),
        ];
    }
}
