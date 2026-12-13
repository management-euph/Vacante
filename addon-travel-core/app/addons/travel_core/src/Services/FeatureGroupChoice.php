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
 * done in Products › Features. A feature outside the tab's group is flagged
 * with a link there.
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
     * no group, always last.
     *
     * @param array<int, Feature> $features FeatureCatalog::features(), by name
     * @param array<int, string> $groups FeatureCatalog::groups(), by name
     * @param int $groupId the tab's group (0: none chosen)
     *
     * @return list<array{group_id: int, name: string, chosen: bool, features: array<int, Feature>}>
     */
    public static function optgroups(array $features, array $groups, int $groupId): array
    {
        $byGroup = [];
        foreach ($features as $featureId => $feature) {
            $byGroup[$feature['group_id']][$featureId] = $feature;
        }

        // The tab's group, the others by name, then any a feature names that
        // the group list lacks; the features in no group last.
        $order = array_keys($groups);
        if (isset($byGroup[$groupId]) && $groupId > 0) {
            $order = array_merge([$groupId], array_values(array_diff($order, [$groupId])));
        }
        $order = array_values(array_unique(array_merge($order, array_keys($byGroup))));
        $order = array_merge(array_values(array_diff($order, [0])), [0]);

        $optgroups = [];
        foreach ($order as $id) {
            if (!isset($byGroup[$id])) {
                continue;
            }
            $optgroups[] = [
                'group_id' => $id,
                'name' => $groups[$id] ?? '',
                'chosen' => $id > 0 && $id === $groupId,
                'features' => $byGroup[$id],
            ];
        }

        return $optgroups;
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
