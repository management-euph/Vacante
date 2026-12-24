<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;
use Tygh\Addons\TravelCore\ViewModels\PackageFeaturesPageView;

/**
 * Feature Mappings › Packages: a row per package fact with the feature it is
 * written to, what is wrong with it, and the suppliers whose routes give the
 * fact; the values to link, "Needs attention" and what "Apply to all hotels
 * with packages" writes.
 */
final class PackageFeaturesPageViewTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function page(): array
    {
        return PackageFeaturesPageView::build(
            FeatureChecks::store(
                hotels: ['stars' => 9],
                packages: [
                    'features' => ['transport' => 21, 'departure_city' => 9, 'nights' => 99, 'available' => 50, 'departure_airport' => 22],
                    'values' => ['transport' => ['bus' => 501]],
                ],
            ),
            [
                'sphinx' => ['label' => 'Sphinx', 'fields' => PackageFeatureConfig::FIELDS],
                'eurosite' => ['label' => 'Eurosite', 'fields' => ['transport', 'departure_city', 'nights', 'month', 'available']],
            ],
        );
    }

    public function testARowPerPackageFact(): void
    {
        $page = self::page();

        self::assertSame(PackageFeatureConfig::FIELDS, array_column($page['rows'], 'field'), 'every fact, in the page\'s order');
        self::assertSame(['bus', 'flight'], $page['transports']);
        self::assertSame(501, $page['values']['transport']['bus']);
        self::assertSame([501 => 'Autocar', 502 => 'Avion'], $page['transport_variants']);
        self::assertSame([], $page['month_variants']);
        self::assertSame(['Hotel', 'Package', 'Circuit', ''], array_column($page['optgroups'], 'name'), 'every feature, by CS-Cart group');
        self::assertSame(['transport', 'departure_city', 'month', 'departure_airport', 'arrival_airport'], array_keys(array_filter(array_column($page['rows'], 'several', 'field'))));
    }

    public function testWhatIsWrongWithEachFeature(): void
    {
        $page = self::page();
        $rows = array_column($page['rows'], 'choice', 'field');

        self::assertSame([21, 'M', '', false, ''], [$rows['transport']['feature_id'], $rows['transport']['style'], $rows['transport']['also'], $rows['transport']['misfit'], $rows['transport']['unlinked']]);
        self::assertSame([true, 'checkbox', 'C'], [$rows['available']['misfit'], $rows['available']['need'], $rows['available']['styles']], 'a list cannot say yes or no');
        self::assertSame('travel_core.fgu_also_one', $rows['departure_city']['also'], 'it holds the hotel\'s stars: never written');
        self::assertSame([true, '', false], [$rows['nights']['gone'], $rows['nights']['style'], $rows['nights']['misfit']], 'deleted in CS-Cart');
        self::assertSame([false, 0], [$rows['month']['gone'], $rows['month']['feature_id']], 'none chosen');

        self::assertSame(2, $page['apply']['count'], 'the transport and the departure airport');
        self::assertCount(4, $page['attention'], 'the two unset ones in one line, then the city, the nights and the checkbox');
    }

    public function testTheSuppliersThatGiveEachFact(): void
    {
        $rows = array_column(self::page()['rows'], 'suppliers', 'field');

        self::assertSame(['Sphinx', 'Eurosite'], $rows['nights']);
        self::assertSame(['Sphinx'], $rows['departure_airport'], 'Eurosite names no airport');
        self::assertSame(['Sphinx'], $rows['arrival_airport']);
    }
}
