<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;
use Tygh\Addons\TravelCore\Services\FeatureUses;

/**
 * Feature Mappings › Circuits: one row per circuit fact with the feature it
 * is written to and what is wrong with it (FeatureTabView); the lists of
 * features, by CS-Cart group (FeatureOptgroups); the transport and month
 * values to choose from; "Needs attention"; and what "Apply to all circuits" writes
 * and skips.
 *
 * @phpstan-import-type Optgroup from FeatureOptgroups
 * @phpstan-import-type FeatureChoice from FeatureTabView
 * @phpstan-import-type ApplyCheck from FeatureTabView
 */
final class CircuitFeaturesPageView
{
    /** The facts with several values: a list of checkboxes keeps them all, one with a single value only the first. */
    private const array SEVERAL = ['countries', 'month', 'departure_city', 'tags', 'included', 'not_included'];

    /**
     * @return array{
     *     optgroups: list<Optgroup>,
     *     rows: list<array{field: string, choice: FeatureChoice, several: bool}>,
     *     values: array{transport: array<string, int>, month: array<int, int>},
     *     transports: list<string>,
     *     transport_variants: array<int, string>,
     *     month_variants: array<int, string>,
     *     attention: list<string>,
     *     apply: ApplyCheck
     * }
     */
    public static function build(FeatureMappingChecks $checks): array
    {
        $tab = new FeatureTabView($checks, FeatureUses::CIRCUITS);
        $rows = [];
        foreach (CircuitFeatureConfig::FIELDS as $field) {
            $rows[] = [
                'field' => $field,
                'choice' => $tab->choice($field),
                'several' => in_array($field, self::SEVERAL, true),
            ];
        }

        return [
            'optgroups' => FeatureOptgroups::build($checks->features, $checks->groups),
            'rows' => $rows,
            'values' => $checks->circuits['values'],
            'transports' => CircuitFeatureConfig::TRANSPORTS,
            'transport_variants' => $checks->variants[$checks->circuits['features']['transport']] ?? [],
            'month_variants' => $checks->variants[$checks->circuits['features']['month']] ?? [],
            'attention' => $tab->attention(),
            'apply' => $tab->apply(),
        ];
    }
}
