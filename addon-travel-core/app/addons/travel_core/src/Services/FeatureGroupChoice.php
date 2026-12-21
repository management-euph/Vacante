<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * How a Feature Mappings tab offers the CS-Cart features, and where a chosen
 * one stands against the tab's feature group.
 *
 * The list: the tab's group first, then every other group by name, then the
 * features in no group, one <optgroup> each. A CS-Cart feature sits in one
 * group only, so a feature another product type uses can still be picked.
 *
 * The page never moves a feature to another group: that changes the group it
 * shows under on the storefront and the categories it applies to, so it is
 * done in Products › Features. A feature outside the tab's group is marked
 * on its row, with a link there.
 *
 * @phpstan-type Feature array{name: string, type: string, style: string, group_id: int, group: string}
 */
final class FeatureGroupChoice
{
    /** No feature chosen. */
    public const string NONE = 'none';

    /** The chosen feature no longer exists in CS-Cart. */
    public const string MISSING = 'missing';

    /** The chosen feature sits outside the tab's group. */
    public const string OUTSIDE = 'outside';

    /** In the tab's group, or the tab has no group. */
    public const string OK = 'ok';

    /**
     * The tab's group, if the store still has it; 0 otherwise. A deleted
     * group would flag every feature as outside it.
     *
     * @param array<int, string> $groups FeatureCatalog::groups()
     */
    public static function groupOf(int $groupId, array $groups): int
    {
        return $groupId > 0 && isset($groups[$groupId]) ? $groupId : 0;
    }

    /**
     * One entry per group that has features; group_id 0 is the features in
     * no group, always last. 'sort' is the entry's place when no group is
     * chosen: the tab's script puts a group chosen on the page first and the
     * others back in that order (feature-group-bar.js), before Save.
     *
     * @param array<int, Feature> $features FeatureCatalog::features(), by name
     * @param array<int, string> $groups FeatureCatalog::groups(), by name
     * @param int $groupId the tab's group (0: none chosen)
     *
     * @return list<array{group_id: int, name: string, chosen: bool, sort: int, features: array<int, Feature>}>
     */
    public static function optgroups(array $features, array $groups, int $groupId): array
    {
        $byGroup = [];
        foreach ($features as $featureId => $feature) {
            $byGroup[$feature['group_id']][$featureId] = $feature;
        }

        // The groups by name, then any a feature names that the group list
        // lacks; the features in no group last. Only groups with features.
        $natural = array_values(array_unique(array_merge(array_keys($groups), array_keys($byGroup))));
        $natural = array_merge(array_values(array_diff($natural, [0])), [0]);
        $natural = array_values(array_filter($natural, static fn (int $id): bool => isset($byGroup[$id])));
        $sort = array_flip($natural);

        // The tab's group first.
        $order = $natural;
        if ($groupId > 0 && isset($byGroup[$groupId])) {
            $order = array_merge([$groupId], array_values(array_diff($natural, [$groupId])));
        }

        $optgroups = [];
        foreach ($order as $id) {
            $optgroups[] = [
                'group_id' => $id,
                'name' => $groups[$id] ?? '',
                'chosen' => $id > 0 && $id === $groupId,
                'sort' => $sort[$id] ?? 0,
                'features' => $byGroup[$id] ?? [],
            ];
        }

        return $optgroups;
    }

    /**
     * Where a tab's chosen features stand against its group, for the check
     * beside the choice (components/feature_group_bar.tpl): how many are
     * chosen, how many sit outside the group, and the group they all sit in
     * when every one is outside it and they share one ("Use Hotel"). A
     * feature that no longer exists counts in neither: it has its own flag.
     *
     * @param array<array-key, int> $chosen the tab's chosen feature ids, 0 for none
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param int $groupId the tab's group (0: none chosen, nothing is outside)
     *
     * @return array{total: int, outside: int, home_id: int, home_name: string}
     */
    public static function summary(array $chosen, array $features, int $groupId): array
    {
        $total = 0;
        $outside = 0;
        $homes = [];
        foreach ($chosen as $featureId) {
            $feature = $features[$featureId] ?? null;
            if ($featureId <= 0 || $feature === null) {
                continue;
            }
            $total++;
            if ($groupId > 0 && $feature['group_id'] !== $groupId) {
                $outside++;
                $homes[$feature['group_id']] = $feature['group'];
            }
        }

        $homeId = $outside > 0 && $outside === $total && count($homes) === 1 ? (int) array_key_first($homes) : 0;

        return [
            'total' => $total,
            'outside' => $outside,
            'home_id' => $homeId,
            'home_name' => $homeId > 0 ? ($homes[$homeId] ?? '') : '',
        ];
    }

    /**
     * Where a chosen feature stands: NONE, MISSING, OUTSIDE or OK.
     *
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param int $groupId the tab's group (0: none chosen, nothing is outside)
     */
    public static function placement(int $featureId, array $features, int $groupId): string
    {
        if ($featureId <= 0) {
            return self::NONE;
        }
        if (!isset($features[$featureId])) {
            return self::MISSING;
        }

        return $groupId > 0 && $features[$featureId]['group_id'] !== $groupId ? self::OUTSIDE : self::OK;
    }
}
