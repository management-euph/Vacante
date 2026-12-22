<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * The CS-Cart features as each Feature Mappings list offers them: one
 * <optgroup> per CS-Cart feature group, by name, then the features in no
 * group. A feature sits in one group only, so its heading says where it is.
 *
 * Feature Mappings chooses no group and keeps none. A group decides where
 * its features show on the storefront and which categories they apply to;
 * that is set in Products › Features, where each row's Edit link goes.
 *
 * @phpstan-type Feature array{name: string, type: string, style: string, group_id: int, group: string}
 * @phpstan-type Optgroup array{group_id: int, name: string, features: array<int, Feature>}
 */
final class FeatureOptgroups
{
    /**
     * One entry per group that has features, in the groups' order (by name),
     * then any group a feature names that the list lacks; group_id 0 is the
     * features in no group, always last.
     *
     * @param array<int, Feature> $features FeatureCatalog::features(), by name
     * @param array<int, string> $groups FeatureCatalog::groups(), by name
     *
     * @return list<Optgroup>
     */
    public static function build(array $features, array $groups): array
    {
        $byGroup = [];
        foreach ($features as $featureId => $feature) {
            $byGroup[$feature['group_id']][$featureId] = $feature;
        }

        $groupIds = array_keys(array_diff_key($groups + $byGroup, [0 => true]));
        $optgroups = [];
        foreach ([...$groupIds, 0] as $groupId) {
            if (isset($byGroup[$groupId])) {
                $optgroups[] = [
                    'group_id' => $groupId,
                    'name' => $groups[$groupId] ?? '',
                    'features' => $byGroup[$groupId],
                ];
            }
        }

        return $optgroups;
    }

    /**
     * Whether the chosen feature no longer exists in CS-Cart; none chosen
     * (0) is not missing.
     *
     * @param array<int, mixed> $features FeatureCatalog::features()
     */
    public static function isMissing(int $featureId, array $features): bool
    {
        return $featureId > 0 && !isset($features[$featureId]);
    }
}
