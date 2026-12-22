<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\ViewModels\PackageFeaturesPageView;

/**
 * Feature Mappings › Packages: a row per package fact with the feature it is
 * written to, the style the fact needs when the feature cannot hold it, the
 * hotel detail the feature already holds, and the suppliers whose routes
 * give the fact.
 */
final class PackageFeaturesPageViewTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function page(): array
    {
        $features = [
            10 => ['name' => 'Transport', 'type' => 'M', 'style' => 'M', 'group_id' => 3, 'group' => 'Packages'],
            20 => ['name' => 'Stele', 'type' => 'S', 'style' => 'S', 'group_id' => 1, 'group' => 'Hotels'],
            50 => ['name' => 'Cu transport', 'type' => 'S', 'style' => 'S', 'group_id' => 0, 'group' => ''],
            60 => ['name' => 'Aeroport plecare', 'type' => 'S', 'style' => 'S', 'group_id' => 3, 'group' => 'Packages'],
        ];
        $config = PackageFeatureConfig::normalize([
            'features' => ['transport' => 10, 'departure_city' => 20, 'nights' => 99, 'available' => 50, 'departure_airport' => 60],
            'values' => ['transport' => ['bus' => 501]],
        ]);

        return (new PackageFeaturesPageView())->build(
            $config,
            $features,
            [1 => 'Hotels', 3 => 'Packages'],
            ['stars' => 20, 'board' => 0],
            [
                'sphinx' => ['label' => 'Sphinx', 'fields' => PackageFeatureConfig::FIELDS],
                'eurosite' => ['label' => 'Eurosite', 'fields' => ['transport', 'departure_city', 'nights', 'month', 'available']],
            ],
            [501 => 'Autocar', 502 => 'Avion'],
            [],
        );
    }

    /** @return array<string, array<string, mixed>> field => its row */
    private static function rows(): array
    {
        $rows = [];
        foreach (self::page()['rows'] as $row) {
            $rows[$row['field']] = $row;
        }

        return $rows;
    }

    public function testARowPerPackageFact(): void
    {
        $page = self::page();

        self::assertSame(PackageFeatureConfig::FIELDS, array_column($page['rows'], 'field'), 'every fact, in the page\'s order');
        self::assertSame(['bus', 'flight'], $page['transports']);
        self::assertSame(501, $page['config']['values']['transport']['bus']);
        self::assertSame([501 => 'Autocar', 502 => 'Avion'], $page['transport_variants']);
        self::assertSame(['Hotels', 'Packages', ''], array_column($page['optgroups'], 'name'), 'every feature, by CS-Cart group');
    }

    public function testWhatEachFeatureHolds(): void
    {
        $rows = self::rows();

        self::assertSame(
            ['feature_id' => 10, 'missing' => false, 'style' => 'M', 'needs' => '', 'hotel_detail' => ''],
            array_intersect_key($rows['transport'], array_flip(['feature_id', 'missing', 'style', 'needs', 'hotel_detail'])),
        );
        self::assertSame([false, 'checkbox'], [$rows['available']['missing'], $rows['available']['needs']], 'a one-value list cannot say yes or no');
        self::assertSame('stars', $rows['departure_city']['hotel_detail'], 'it holds the hotel\'s stars: never written');
        self::assertSame([true, '', ''], [$rows['nights']['missing'], $rows['nights']['style'], $rows['nights']['needs']], 'deleted in CS-Cart');
        self::assertSame([false, 0], [$rows['month']['missing'], $rows['month']['feature_id']], 'none chosen');
    }

    public function testTheSuppliersThatGiveEachFact(): void
    {
        $rows = self::rows();

        self::assertSame(['Sphinx', 'Eurosite'], $rows['nights']['suppliers']);
        self::assertSame(['Sphinx'], $rows['departure_airport']['suppliers'], 'Eurosite names no airport');
        self::assertSame(['Sphinx'], $rows['arrival_airport']['suppliers']);
    }
}
