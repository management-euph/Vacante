<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Packages;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Providers\EurositePackageModesProvider;
use Tygh\Addons\Eurosite\Services\PackageHotelRoutes;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;

/**
 * The hotel product's Packages tab in the admin
 * (docs/packages-features-seo-plan.md §5) lists the package routes to a
 * Eurosite hotel's city, as its page uses them: each date offers the stays
 * the store chose, and a route whose dates have passed stays listed. The
 * same routes, read for every hotel product at once, give the hotels'
 * package features (§3).
 */
final class PackageHotelRoutesTest extends TestCase
{
    private const string TODAY = '2026-11-09';

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testTheRoutesToTheHotelsCity(): void
    {
        $set = PackageHotelRoutes::build('ANTALYA', '', [
            ['transport' => 'plane', 'dep_city_code' => 'robch1', 'dep_city_name' => 'Bucharest', 'city_name' => 'Antalya', 'dates_json' => '["2027-05-18","2026-11-01","2027-05-11"]'],
            ['transport' => 'bus', 'dep_city_code' => 'ROCLJNPC', 'dep_city_name' => '', 'city_name' => 'Antalya', 'dates_json' => '["2026-09-13"]'],
            // A transport the page has no mode for, no departure code: left out.
            ['transport' => 'search', 'dep_city_code' => 'ROTMS', 'dep_city_name' => 'Timisoara', 'city_name' => 'Antalya', 'dates_json' => '["2027-06-12"]'],
            ['transport' => 'plane', 'dep_city_code' => '', 'dep_city_name' => 'Nowhere', 'city_name' => 'Antalya', 'dates_json' => '["2027-06-12"]'],
        ], self::TODAY, [14, 7, 10, 7], '2026-11-02 04:00:00');

        self::assertEquals(
            [
                new PackageRoute('flight', 'Bucharest', 'ROBCH1', 'Antalya', 'ANTALYA', [7, 10, 14], ['2027-05-11', '2027-05-18']),
                new PackageRoute('bus', '', 'ROCLJNPC', 'Antalya', 'ANTALYA', [7, 10, 14], []),
            ],
            $set->routes,
            'its dates ahead, in order, each with the stays offered; a route whose dates have passed stays',
        );
        self::assertSame([['name' => 'Antalya', 'type' => 'city', 'routes' => 2]], $set->places, 'named as the routes name it when the cities sync has no name');
        self::assertSame('2026-11-02 04:00:00', $set->syncedAt);
    }

    public function testTheHotelsCityIsLookedUpAsItsPageDoes(): void
    {
        DbStub::$getField = static fn (string $query): string => str_contains($query, 'MAX(last_synced_at)') ? '2026-11-02 04:00:00' : '';
        $rowAsked = [];
        DbStub::$getRow = static function (string $query, mixed ...$params) use (&$rowAsked): array {
            $rowAsked = [$query, $params];

            return ['city_code' => 'ANTALYA', 'city_name' => 'Antalya'];
        };
        $routesAsked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$routesAsked): array {
            $routesAsked = [$query, $params];

            return [['transport' => 'bus', 'dep_city_code' => 'ROBCH1', 'dep_city_name' => 'Bucharest', 'city_name' => '', 'dates_json' => '["2027-06-12"]']];
        };

        $set = PackageHotelRoutes::find('ABC123', self::TODAY, [7]);

        self::assertStringContainsString("WHERE h.product_code = ?s AND h.sync_status = 'active' AND h.product_id > 0", $rowAsked[0]);
        self::assertSame(['ABC123'], $rowAsked[1]);
        self::assertStringContainsString('FROM ?:eurosite_package_routes WHERE city_code = ?s', $routesAsked[0]);
        self::assertSame(['ANTALYA'], $routesAsked[1]);
        self::assertSame([['name' => 'Antalya', 'type' => 'city', 'routes' => 1]], $set->places);
        self::assertSame(['2027-06-12'], $set->routes[0]->dates);
    }

    public function testAHotelNotSoldHasNoPlace(): void
    {
        DbStub::$getField = static fn (): string => '';
        DbStub::$getRow = static fn (): array => [];
        DbStub::$getArray = static fn (): array => self::fail('no route is read');

        $set = PackageHotelRoutes::find('ABC123', self::TODAY, [7]);

        self::assertSame([[], [], ''], [$set->places, $set->routes, $set->syncedAt]);
    }

    /** Travel Core gives the hotel product its Packages tab when the package provider lists its routes. */
    public function testTheProviderListsItsRoutes(): void
    {
        self::assertInstanceOf(PackageRoutesProviderInterface::class, new EurositePackageModesProvider());
    }

    /**
     * Every hotel product at once: one hotel a product, the hotels of one
     * city sharing one set of routes (a numeric city code too), the routes
     * read once.
     */
    public function testEveryHotelProductWithTheRoutesToItsCity(): void
    {
        DbStub::$getField = static fn (string $query): string => str_contains($query, 'MAX(last_synced_at)') ? '2026-11-02 04:00:00' : '';
        $arrays = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$arrays): array {
            $arrays[] = [$query, $params];

            return str_contains($query, 'FROM ?:eurosite_hotels')
                ? [
                    ['product_id' => 701, 'city_code' => 'ANTALYA', 'sync_status' => 'active', 'city_name' => 'Antalya'],
                    ['product_id' => 701, 'city_code' => 'KEMER', 'sync_status' => 'active', 'city_name' => 'Kemer'],    // a second hotel of 701
                    ['product_id' => 702, 'city_code' => 'antalya', 'sync_status' => 'active', 'city_name' => 'Antalya'],
                    ['product_id' => 703, 'city_code' => '1234', 'sync_status' => 'active', 'city_name' => ''],
                    ['product_id' => 704, 'city_code' => 'ANTALYA', 'sync_status' => 'inactive', 'city_name' => 'Antalya'],
                    ['product_id' => 705, 'city_code' => '', 'sync_status' => 'active', 'city_name' => ''],
                ]
                : [
                    ['transport' => 'plane', 'dep_city_code' => 'ROBCH1', 'dep_city_name' => 'Bucharest', 'city_code' => 'ANTALYA', 'city_name' => 'Antalya', 'dates_json' => '["2027-05-11"]'],
                    ['transport' => 'bus', 'dep_city_code' => 'ROCLJ', 'dep_city_name' => 'Cluj', 'city_code' => '1234', 'city_name' => 'Thassos', 'dates_json' => '["2027-06-12"]'],
                ];
        };

        $groups = iterator_to_array(PackageHotelRoutes::forProducts(self::TODAY, [7, 10]), false);

        self::assertSame([[701, 702], [703], [704, 705]], array_column($groups, 'product_ids'), 'one group a city; a hotel not synced or with no city apart');
        self::assertSame(['flight'], array_map(static fn (PackageRoute $r): string => $r->transport, $groups[0]['routes']->routes));
        self::assertSame([7, 10], $groups[0]['routes']->routes[0]->nights);
        self::assertSame('ANTALYA', $groups[0]['routes']->routes[0]->toCode);
        self::assertSame(['bus'], array_map(static fn (PackageRoute $r): string => $r->transport, $groups[1]['routes']->routes), 'a numeric city code keeps its routes');
        self::assertSame('Thassos', $groups[1]['routes']->routes[0]->toName, 'named as its routes name it');
        self::assertSame([[], [], '2026-11-02 04:00:00'], [$groups[2]['routes']->places, $groups[2]['routes']->routes, $groups[2]['routes']->syncedAt]);

        self::assertCount(2, $arrays, 'the hotels, then the routes, once');
        self::assertStringContainsString('ORDER BY h.product_id, h.product_code', $arrays[0][0]);
        self::assertSame([''], $arrays[0][1], 'every hotel product');
        self::assertStringContainsString('FROM ?:eurosite_package_routes WHERE city_code IN (?a)', $arrays[1][0]);
        self::assertSame([['ANTALYA', '1234']], $arrays[1][1]);
    }

    public function testOnlyTheProductsAsked(): void
    {
        $arrays = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$arrays): array {
            $arrays[] = [$query, $params];

            return [];
        };

        self::assertSame([], iterator_to_array(PackageHotelRoutes::forProducts(self::TODAY, [7], [701, 702]), false));
        self::assertSame([' AND h.product_id IN (701, 702)'], $arrays[0][1]);
        self::assertSame([], iterator_to_array(PackageHotelRoutes::forProducts(self::TODAY, [7], []), false));
        self::assertCount(1, $arrays, 'no product asked, nothing read');
    }

    /** Eurosite names no airport: every other package fact. */
    public function testTheProviderGivesThePackageFactsButTheAirports(): void
    {
        $provider = new EurositePackageModesProvider();

        self::assertInstanceOf(PackageFeatureSourceInterface::class, $provider);
        self::assertSame(['transport', 'departure_city', 'nights', 'month', 'available'], $provider->packageFeatureFields());
        self::assertSame('eurosite', EurositePackageModesProvider::PROVIDER);
    }
}
