<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;

/**
 * The Feature Mappings checks in words (FeatureMappingChecks, FeatureUses),
 * in the admin's language: a detail by its name on its own tab, what else a
 * feature is written for, and what is wrong with a row.
 *
 * @phpstan-import-type FeatureUse from FeatureUses
 * @phpstan-import-type FeatureProblem from FeatureMappingChecks
 */
final class FeatureMappingText
{
    /** Each tab's detail labels: travel_core.<prefix>_field_<detail>. */
    private const array PREFIX = [
        FeatureUses::HOTELS => 'fmh',
        FeatureUses::CIRCUITS => 'fmc',
        FeatureUses::PACKAGES => 'fmp',
    ];

    /** A detail's name, as its tab shows it. */
    public static function detail(string $tab, string $field): string
    {
        return TypeCoerce::toString(__('travel_core.' . (self::PREFIX[$tab] ?? 'fmh') . '_field_' . $field));
    }

    /**
     * What a feature is written for: "Packages › Transport"; "Hotels › Hotel
     * facilities, Room facilities"; for single hotel values their detail
     * with the value's name, or how many they are. On its own tab ($here) a
     * detail needs no tab name, and comes first, as the page's script writes
     * it (feature-mapping-form.js).
     *
     * @param list<FeatureUse> $uses
     */
    public static function uses(array $uses, string $here = ''): string
    {
        $byTab = [$here => []];
        foreach ($uses as $use) {
            $name = self::detail($use['tab'], $use['field']);
            if ($use['value'] !== '') {
                $name .= ': ' . $use['value'];
            } elseif ($use['values'] > 0) {
                $name = TypeCoerce::toString(__('travel_core.fgu_values', ['[detail]' => $name, '[count]' => $use['values']]));
            }
            $byTab[$use['tab']][] = $name;
        }
        $parts = [];
        foreach (array_filter($byTab) as $tab => $names) {
            $parts[] = ($tab === $here ? '' : TypeCoerce::toString(__('travel_core.fmc_tab_' . $tab)) . ' › ') . implode(', ', $names);
        }

        return implode(', ', $parts);
    }

    /**
     * One problem of a row, as the line under its list says it; '' for a
     * row with no feature, which has its own.
     *
     * @param FeatureProblem $problem
     */
    public static function problem(array $problem, string $tab, string $field, int $featureId): string
    {
        return match ($problem['kind']) {
            FeatureMappingChecks::GONE => TypeCoerce::toString(__('travel_core.fm_feature_missing', ['[id]' => $featureId])),
            FeatureMappingChecks::SHARED => TypeCoerce::toString(__(
                count($problem['clashes']) === 1 ? 'travel_core.fgu_also_one' : 'travel_core.fgu_also_many',
                ['[use]' => self::uses($problem['clashes'], $tab)],
            )),
            FeatureMappingChecks::STYLE => TypeCoerce::toString(__('travel_core.fmp_needs_' . $problem['need'])),
            FeatureMappingChecks::NOT_LINKED => TypeCoerce::toString(__('travel_core.fgu_not_linked_' . $field)),
            default => '',
        };
    }
}
