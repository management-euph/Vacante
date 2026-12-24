<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Support;

use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;

/**
 * A store for the Feature Mappings tests: hotel features #4–#13 in the group
 * Hotel, #21–#25 in Package, #40–#45 in Circuit, #50 in no group, and what
 * the three tabs map to them.
 */
final class FeatureChecks
{
    /** feature => [name, CS-Cart type, group] */
    private const array FEATURES = [
        4 => ['Room facilities', 'M', 1],
        6 => ['Facilities', 'M', 1],
        9 => ['Property rating', 'M', 1],
        10 => ['City', 'M', 1],
        13 => ['Meals', 'M', 1],
        21 => ['Transport', 'M', 2],
        22 => ['Departure city', 'M', 2],
        23 => ['Nights', 'O', 2],
        24 => ['Departure month', 'M', 2],
        25 => ['Package available', 'C', 2],
        40 => ['Included', 'M', 3],
        41 => ['Transport', 'S', 3],
        42 => ['Tour date', 'D', 3],
        44 => ['Group size', 'O', 3],
        45 => ['Hotel stars', 'N', 3],
        50 => ['Spa', 'M', 0],
    ];

    /** The values of the features whose values are linked. */
    private const array VARIANTS = [
        21 => [501 => 'Autocar', 502 => 'Avion'],
        24 => [605 => 'Mai', 606 => 'Iunie'],
        41 => [701 => 'Avion', 702 => 'Autocar'],
    ];

    /**
     * @param array<string, int> $hotels detail => feature
     * @param array{features?: array<string, int>, values?: array<string, array<array-key, int>>} $circuits
     * @param array{features?: array<string, int>, values?: array<string, array<array-key, int>>} $packages
     * @param list<array{feature_type: string, feature_id: int, values: int, name: string}> $hotelValues the single values with a feature of their own
     */
    public static function store(array $hotels = [], array $circuits = [], array $packages = [], array $hotelValues = []): FeatureMappingChecks
    {
        $features = [];
        foreach (self::FEATURES as $featureId => [$name, $type, $groupId]) {
            $features[$featureId] = ['name' => $name, 'type' => $type, 'style' => $type, 'group_id' => $groupId];
        }
        $hotels += array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), 0);
        $circuitMapping = CircuitFeatureConfig::normalize($circuits);
        $packageMapping = PackageFeatureConfig::normalize($packages);

        return new FeatureMappingChecks(
            $features,
            [1 => 'Hotel', 2 => 'Package', 3 => 'Circuit'],
            new FeatureUses([
                FeatureUses::HOTELS => $hotels,
                FeatureUses::CIRCUITS => $circuitMapping['features'],
                FeatureUses::PACKAGES => $packageMapping['features'],
            ], $hotelValues),
            array_merge(array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), 0), $hotels),
            $circuitMapping,
            $packageMapping,
            self::VARIANTS,
        );
    }
}
