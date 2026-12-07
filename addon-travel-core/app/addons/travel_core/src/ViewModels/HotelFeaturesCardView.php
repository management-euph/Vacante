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
 * stands against the tab's group, its style and how its values are made.
 *
 * @phpstan-import-type Feature from FeatureGroupChoice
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
     * features, and how many mapped values each detail has.
     *
     * @param array<array-key, array<string, mixed>> $typeStats the dashboard's per-type stats (each with 'total')
     *
     * @return array{
     *     group_id: int,
     *     group_name: string,
     *     groups: array<int, string>,
     *     optgroups: list<array{group_id: int, name: string, chosen: bool, features: array<int, Feature>}>,
     *     rows: list<array{type: string, setting: string, feature_id: int, placement: string, feature_group: string, style: string, values: int, note: string}>,
     *     outside: int
     * }
     */
    public static function load(string $lang, array $typeStats): array
    {
        $values = [];
        foreach ($typeStats as $type => $stat) {
            $values[(string) $type] = TypeCoerce::toInt($stat['total'] ?? 0);
        }

        return (new self())->build(
            HotelFeatureSettings::features(),
            HotelFeatureSettings::groupId(),
            FeatureCatalog::features($lang),
            FeatureCatalog::groups($lang),
            $values,
        );
    }

    /**
     * @param array<string, int> $chosen HotelFeatureSettings::features()
     * @param int $groupId HotelFeatureSettings::groupId()
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param array<int, string> $groups FeatureCatalog::groups()
     * @param array<string, int> $values feature type => how many mapped values it has
     *
     * @return array{
     *     group_id: int,
     *     group_name: string,
     *     groups: array<int, string>,
     *     optgroups: list<array{group_id: int, name: string, chosen: bool, features: array<int, Feature>}>,
     *     rows: list<array{type: string, setting: string, feature_id: int, placement: string, feature_group: string, style: string, values: int, note: string}>,
     *     outside: int
     * }
     */
    public function build(array $chosen, int $groupId, array $features, array $groups, array $values): array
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
                'feature_group' => $feature['group'] ?? '',
                'style' => $feature['style'] ?? '',
                'values' => max(0, $values[$type] ?? 0),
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
        ];
    }
}
