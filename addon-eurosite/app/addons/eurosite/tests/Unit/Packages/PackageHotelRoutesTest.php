<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Packages;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Providers\EurositePackageModesProvider;
use Tygh\Addons\Eurosite\Services\PackageHotelRoutes;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;

/**
 * The hotel product's Packages tab in the admin
 * (docs/packages-features-seo-plan.md §5) lists the package routes to a
 * Eurosite hotel's city, as its page uses them: each date offers the stays
 * the store chose, and a route whose dates have passed stays listed.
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
}
