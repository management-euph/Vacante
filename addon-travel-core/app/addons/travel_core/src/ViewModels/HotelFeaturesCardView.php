<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Services\FeatureGroupChoice;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;

/**
 * Feature Mappings › Hotels, "CS-Cart features for hotel details": one row
 * per hotel detail with the feature it is written to, where that feature
 * stands against the tab's group, its style, how many values it has and how
 * many are not linked to a CS-Cart variant yet, which providers send them,
 * and how its values are made; and the check beside the group
 * (FeatureGroupChoice::summary()).
 *
 * @phpstan-import-type Feature from FeatureGroupChoice
 * @phpstan-type Chip array{provider: string, label: string, state: string, count: int}
 * @phpstan-type Row array{type: string, setting: string, feature_id: int, placement: string, style: string, values: int, unlinked: int, providers: list<Chip>, note: string}
 */
final class HotelFeaturesCardView
{
    /** Values worked out from the hotel's facilities (TravelGroupResolver). */
    public const string NOTE_DERIVED = 'derived';

    /** Values written by name, a missing one created (the suppliers' location names). */
    public const string NOTE_BY_NAME = 'by_name';

    /** @var array<string, string> detail => how its values are made, when it is not by mapping */
    private const array NOTES = [
        'travel_group' => self::NOTE_DERIVED,
        'region' => self::NOTE_BY_NAME,
        'city' => self::NOTE_BY_NAME,
    ];

    /**
     * The card for the Hotels tab: the saved settings and group, the store's
     * features, and each detail's values from the dashboard's per-type stats
     * ('total', 'unmapped' and 'coverage', FeatureMappingsView::coverage()):
     * how many, how many are not linked yet, and the providers that send them.
     *
     * @param array<array-key, array<string, mixed>> $typeStats the dashboard's per-type stats
     *
     * @return array{
     *     group_id: int,
     *     group_name: string,
     *     groups: array<int, string>,
     *     optgroups: list<array{group_id: int, name: string, chosen: bool, sort: int, features: array<int, Feature>}>,
     *     rows: list<Row>,
     *     outside: int,
     *     summary: array{total: int, outside: int, home_id: int, home_name: string}
     * }
     */
    public static function load(string $lang, array $typeStats): array
    {
        $values = [];
        $unlinked = [];
        $coverage = [];
        foreach ($typeStats as $type => $stat) {
            $values[(string) $type] = TypeCoerce::toInt($stat['total'] ?? 0);
            $unlinked[(string) $type] = TypeCoerce::toInt($stat['unmapped'] ?? 0);
            $coverage[(string) $type] = self::chips($stat['coverage'] ?? []);
        }

        return (new self())->build(
            HotelFeatureSettings::features(),
            HotelFeatureSettings::groupId(),
            FeatureCatalog::features($lang),
            FeatureCatalog::groups($lang),
            $values,
            $unlinked,
            $coverage,
        );
    }

    /**
     * @param array<string, int> $chosen HotelFeatureSettings::features()
     * @param int $groupId HotelFeatureSettings::groupId()
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param array<int, string> $groups FeatureCatalog::groups()
     * @param array<string, int> $values feature type => how many mapped values it has
     * @param array<string, int> $unlinked feature type => how many have no CS-Cart variant yet
     * @param array<string, list<Chip>> $coverage feature type => the providers that send its values, or should
     *
     * @return array{
     *     group_id: int,
     *     group_name: string,
     *     groups: array<int, string>,
     *     optgroups: list<array{group_id: int, name: string, chosen: bool, sort: int, features: array<int, Feature>}>,
     *     rows: list<Row>,
     *     outside: int,
     *     summary: array{total: int, outside: int, home_id: int, home_name: string}
     * }
     */
    public function build(array $chosen, int $groupId, array $features, array $groups, array $values, array $unlinked = [], array $coverage = []): array
    {
        $groupId = FeatureGroupChoice::groupOf($groupId, $groups);

        $rows = [];
        $outside = 0;
        foreach (HotelFeatureSettings::FIELDS as $type => $setting) {
            $featureId = $chosen[$type] ?? 0;
            $placement = FeatureGroupChoice::placement($featureId, $features, $groupId);
            if ($placement === FeatureGroupChoice::OUTSIDE) {
                $outside++;
            }
            $feature = $features[$featureId] ?? null;
            $rows[] = [
                'type' => $type,
                'setting' => $setting,
                'feature_id' => $featureId,
                'placement' => $placement,
                'style' => $feature['style'] ?? '',
                'values' => max(0, $values[$type] ?? 0),
                'unlinked' => max(0, $unlinked[$type] ?? 0),
                'providers' => $coverage[$type] ?? [],
                'note' => self::NOTES[$type] ?? '',
            ];
        }

        return [
            'group_id' => $groupId,
            'group_name' => $groups[$groupId] ?? '',
            'groups' => $groups,
            'optgroups' => FeatureGroupChoice::optgroups($features, $groups, $groupId),
            'rows' => $rows,
            'outside' => $outside,
            'summary' => FeatureGroupChoice::summary(array_column($rows, 'feature_id'), $features, $groupId),
        ];
    }

    /**
     * The providers worth a chip: the ones that send this detail's values,
     * and the ones that should but send none (FeatureMappingsView::coverage()
     * 'ok' and 'missing'). A provider that does not map it is left out.
     *
     * @return list<Chip>
     */
    private static function chips(mixed $coverage): array
    {
        $chips = [];
        foreach (is_array($coverage) ? $coverage : [] as $chip) {
            $state = is_array($chip) ? TypeCoerce::toString($chip['state'] ?? '') : '';
            if ($state === 'ok' || $state === 'missing') {
                $chips[] = [
                    'provider' => TypeCoerce::toString($chip['provider'] ?? ''),
                    'label' => TypeCoerce::toString($chip['label'] ?? ''),
                    'state' => $state,
                    'count' => TypeCoerce::toInt($chip['count'] ?? 0),
                ];
            }
        }

        return $chips;
    }
}
