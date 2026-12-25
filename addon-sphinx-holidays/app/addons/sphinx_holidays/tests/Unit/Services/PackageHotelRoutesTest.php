<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;
use Tygh\Addons\SphinxHolidays\Services\PackageHotelRoutes;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;

/**
 * The hotel product's Packages tab in the admin
 * (docs/packages-features-seo-plan.md §5) lists the saved routes that reach
 * a Sphinx hotel: the places looked at are the ones its page looks routes up
 * for (the hotel's destination, then each one above it), the routes the ones
 * its page takes (PackageDepartures::reaching()), and a route whose dates
 * have passed stays listed. Antalya City's hotels are reached through routes
 * to the Antalya region. The same routes, read for every hotel product at
 * once, give the hotels' package features (§3).
 */
final class PackageHotelRoutesTest extends TestCase
{
    protected function setUp(): void
    {
        DbStub::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** @return array<string, mixed> */
    private static function route(string $transport, string $from, ?string $iata, int $to, string $toName, array $dates, int $nights): array
    {
        return [
            'transport_type' => $transport, 'departure_name' => $from, 'departure_iata' => $iata,
            'arrival_id' => $to, 'arrival_name' => $toName, 'arrival_iata' => $transport === 'flight' ? 'AYT' : null,
            'available_dates' => json_encode($dates), 'duration' => $nights,
        ];
    }

    public function testTheRoutesThatReachTheHotel(): void
    {
        $set = PackageHotelRoutes::build(
            [168566, 3713, 233],
            [
                ['destination_id' => 233, 'name' => 'Turkey', 'type' => 'country'],
                ['destination_id' => 168566, 'name' => 'Antalya City', 'type' => 'city'],
                ['destination_id' => 3713, 'name' => 'Antalya', 'type' => 'region'],
            ],
            [
                self::route('flight', 'Bucuresti', 'OTP', 3713, 'Antalya', ['2027-05-08', '2026-11-01', '2027-05-01', '2027-05-01'], 7),
                self::route('bus', 'Iasi', null, 3713, 'Antalya', ['2026-10-01'], 5),
                self::route('train', 'Arad', null, 3713, 'Antalya', ['2027-05-01'], 7),     // not a package transport
                self::route('flight', 'Sibiu', 'SBZ', 233, 'Turkey', ['2027-05-01'], 0),     // no length
            ],
            [],
            '2026-11-08',
            '2026-11-08 03:10:00',
        );

        self::assertEquals(
            [
                new PackageRoute('flight', 'Bucuresti', 'OTP', 'Antalya', 'AYT', [7], ['2027-05-01', '2027-05-08'], 'OTP', 'AYT'),
                new PackageRoute('bus', 'Iasi', '', 'Antalya', '', [5], []),
            ],
            $set->routes,
            'its dates from today on, in order; a route whose dates have passed stays; a flight names its airports',
        );
        self::assertSame(
            [
                ['name' => 'Antalya City', 'type' => 'city', 'routes' => 0],
                ['name' => 'Antalya', 'type' => 'region', 'routes' => 2],
                ['name' => 'Turkey', 'type' => 'country', 'routes' => 0],
            ],
            $set->places,
            'the hotel\'s destination first, then each one above it',
        );
        self::assertSame('2026-11-08 03:10:00', $set->syncedAt);
    }

    public function testAPlaceWithoutANameShowsItsId(): void
    {
        $set = PackageHotelRoutes::build([77], [], [], [], '2026-11-08', '');

        self::assertSame([['name' => '#77', 'type' => '', 'routes' => 0]], $set->places);
        self::assertSame([], $set->routes);
    }

    public function testTheHotelsPlacesAreLookedUpAsItsPageDoes(): void
    {
        $asked = [];
        DbStub::$getField = static function (string $query, mixed ...$params) use (&$asked): int|string {
            $asked[] = [$query, $params];

            return match (true) {
                str_contains($query, 'MAX(last_synced_at)') => '2026-11-08 03:10:00',
                str_contains($query, 'FROM ?:sphinx_hotels') => 168566,          // Antalya City
                $params === [168566] => 3713,                                    // Antalya (region)
                $params === [3713] => 233,                                       // Turkey
                default => 0,
            };
        };
        $arrays = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$arrays): array {
            $arrays[] = [$query, $params];

            return str_contains($query, 'FROM ?:sphinx_package_routes')
                ? [self::route('flight', 'Bucuresti', 'OTP', 3713, 'Antalya', ['2027-05-01'], 7)]
                : [['destination_id' => 3713, 'name' => 'Antalya', 'type' => 'region']];
        };

        $set = PackageHotelRoutes::find('3612', '2026-11-08');

        self::assertStringContainsString("WHERE hotel_id = ?s AND sync_status = 'active'", $asked[1][0]);
        self::assertSame(['3612'], $asked[1][1]);
        self::assertStringContainsString('FROM ?:sphinx_destinations WHERE destination_id IN (?n)', $arrays[0][0]);
        self::assertStringContainsString('FROM ?:sphinx_package_routes WHERE arrival_id IN (?n)', $arrays[1][0]);
        self::assertSame([[168566, 3713, 233]], $arrays[1][1], 'the city, its region, its country');
        self::assertStringContainsString('WHERE d.parent_id IN (?n)', $arrays[2][0]);
        self::assertSame([[3713, 233]], $arrays[2][1], 'the sums of the places above the city');
        self::assertSame(['#168566', 'Antalya', '#233'], array_column($set->places, 'name'));
        self::assertCount(1, $set->routes);
        self::assertSame('2026-11-08 03:10:00', $set->syncedAt);
    }

    public function testAHotelNotStoredHasNoPlace(): void
    {
        DbStub::$getField = static fn (string $query): int|string => str_contains($query, 'MAX(last_synced_at)') ? '2026-11-08 03:10:00' : 0;
        DbStub::$getArray = static fn (): array => self::fail('no route is read');

        $set = PackageHotelRoutes::find('999', '2026-11-08');

        self::assertSame([[], []], [$set->places, $set->routes]);
        self::assertSame('2026-11-08 03:10:00', $set->syncedAt, 'the tab still says when the routes were synced');
    }

    /** Travel Core gives the hotel product its Packages tab when the package provider lists its routes. */
    public function testTheProviderListsItsRoutes(): void
    {
        self::assertInstanceOf(PackageRoutesProviderInterface::class, new SphinxPackageModesProvider());
    }

    /**
     * Every hotel product at once: one hotel a product (the first, as its
     * page takes), the hotels of one destination sharing one set of routes,
     * and the tree read a level at a time.
     */
    public function testEveryHotelProductWithTheRoutesThatReachIt(): void
    {
        $arrays = [];
        DbStub::$getField = static fn (string $query): string => str_contains($query, 'MAX(last_synced_at)') ? '2026-11-08 03:10:00' : '';
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$arrays): array {
            $arrays[] = [$query, $params];

            return match (true) {
                str_contains($query, 'FROM ?:sphinx_hotels') => [
                    ['hotel_id' => '10', 'product_id' => 501, 'destination_id' => 168566, 'sync_status' => 'active'],
                    ['hotel_id' => '11', 'product_id' => 501, 'destination_id' => 999, 'sync_status' => 'active'],     // a second hotel of 501
                    ['hotel_id' => '12', 'product_id' => 502, 'destination_id' => 168566, 'sync_status' => 'active'],
                    ['hotel_id' => '13', 'product_id' => 503, 'destination_id' => 3713, 'sync_status' => 'active'],
                    ['hotel_id' => '14', 'product_id' => 504, 'destination_id' => 3713, 'sync_status' => 'inactive'],
                ],
                str_contains($query, 'INNER JOIN ?:sphinx_package_routes') => [],
                str_contains($query, 'SELECT destination_id, parent_id') => array_values(array_filter([
                    ['destination_id' => 168566, 'parent_id' => 3713],
                    ['destination_id' => 3713, 'parent_id' => 233],
                    ['destination_id' => 233, 'parent_id' => 0],
                ], static fn (array $row): bool => in_array($row['destination_id'], $params[0], true))),
                str_contains($query, 'FROM ?:sphinx_destinations') => [
                    ['destination_id' => 168566, 'name' => 'Antalya City', 'type' => 'city'],
                    ['destination_id' => 3713, 'name' => 'Antalya', 'type' => 'region'],
                    ['destination_id' => 233, 'name' => 'Turkey', 'type' => 'country'],
                ],
                default => [
                    self::route('flight', 'Bucuresti', 'OTP', 3713, 'Antalya', ['2027-05-01'], 7),
                    self::route('bus', 'Iasi', null, 168566, 'Antalya City', ['2027-06-01'], 5),
                ],
            };
        };

        $groups = iterator_to_array(PackageHotelRoutes::forProducts('2026-11-08'), false);

        self::assertSame([[501, 502], [503], [504]], array_column($groups, 'product_ids'), 'one group a destination; an unsynced hotel apart');
        self::assertSame(['Antalya City', 'Antalya', 'Turkey'], array_column($groups[0]['routes']->places, 'name'));
        self::assertSame(['bus', 'flight'], array_map(static fn (PackageRoute $r): string => $r->transport, $groups[0]['routes']->routes), 'the routes to the city, then to the region above it');
        self::assertSame(['flight'], array_map(static fn (PackageRoute $r): string => $r->transport, $groups[1]['routes']->routes), 'the region\'s hotels do not get the city\'s routes');
        self::assertSame([[], []], [$groups[2]['routes']->places, $groups[2]['routes']->routes], 'its package features are cleared');
        self::assertSame('2026-11-08 03:10:00', $groups[2]['routes']->syncedAt);

        self::assertStringContainsString('ORDER BY product_id, hotel_id', $arrays[0][0]);
        self::assertSame([''], $arrays[0][1], 'every hotel product');
        $tree = array_values(array_filter($arrays, static fn (array $a): bool => str_contains($a[0], 'SELECT destination_id, parent_id')));
        self::assertSame([[[168566, 3713]], [[233]]], array_column($tree, 1), 'a query a level of the tree');
        $routes = array_values(array_filter($arrays, static fn (array $a): bool => str_contains($a[0], 'FROM ?:sphinx_package_routes')));
        self::assertCount(1, $routes, 'the routes read once');
        self::assertSame([[168566, 3713, 233]], $routes[0][1]);
        $sums = array_values(array_filter($arrays, static fn (array $a): bool => str_contains($a[0], 'INNER JOIN ?:sphinx_package_routes')));
        self::assertSame([[[168566, 3713, 233]]], array_column($sums, 1), 'the sums read once, for every place');
    }

    /**
     * Limenas and Potos, on Thassos: the coach goes to Limenas, and its
     * region, East Macedonia and Thrace, lists it again; the flights "to
     * Greece" go to Crete and the islands. Potos is reached by neither.
     */
    public function testAnAreasSumReachesOnlyItsPlaces(): void
    {
        $destinations = [
            ['destination_id' => 87252, 'name' => 'Limenas', 'type' => 'destination'],
            ['destination_id' => 87844, 'name' => 'Potos', 'type' => 'destination'],
            ['destination_id' => 203472, 'name' => 'Insula Thassos', 'type' => 'region'],
            ['destination_id' => 1368, 'name' => 'East Macedonia and Thrace', 'type' => 'region'],
            ['destination_id' => 96, 'name' => 'Greece', 'type' => 'country'],
        ];
        $routes = [
            self::route('bus', 'Bucuresti', null, 87252, 'Limenas', ['2027-06-09'], 7),
            self::route('bus', 'Bucuresti', null, 203472, 'Insula Thassos', ['2027-06-09'], 7),
            self::route('bus', 'Bucuresti', null, 1368, 'East Macedonia and Thrace', ['2027-06-09'], 7),
            self::route('flight', 'Bucuresti', 'OTP', 96, 'Greece', ['2027-06-05'], 7),
        ];
        $sums = [203472 => ['bus' => true], 1368 => ['bus' => true], 96 => ['bus' => true, 'flight' => true]];

        $limenas = PackageHotelRoutes::build([87252, 203472, 1368, 96], $destinations, $routes, $sums, '2026-12-10', '');
        self::assertEquals([new PackageRoute('bus', 'Bucuresti', '', 'Limenas', '', [7], ['2027-06-09'])], $limenas->routes);
        self::assertSame([1, 0, 0, 0], array_column($limenas->places, 'routes'), 'a place counts the routes kept');

        $potos = PackageHotelRoutes::build([87844, 1368, 96], $destinations, $routes, $sums, '2026-12-10', '');
        self::assertSame([], $potos->routes, 'only accommodation');
        self::assertSame(['Potos', 'East Macedonia and Thrace', 'Greece'], array_column($potos->places, 'name'));
        self::assertSame([0, 0, 0], array_column($potos->places, 'routes'));
    }

    /** The package features take the routes the hotels' pages take: Potos gets no coach to Limenas. */
    public function testEveryHotelProductTakesTheRoutesItsPageTakes(): void
    {
        $parents = [87252 => 203472, 87844 => 1368, 203472 => 1368, 1368 => 96, 96 => 0];
        DbStub::$getField = static fn (): string => '';
        DbStub::$getArray = static fn (string $query, mixed ...$params): array => match (true) {
            str_contains($query, 'FROM ?:sphinx_hotels') => [
                ['hotel_id' => '3618', 'product_id' => 601, 'destination_id' => 87252, 'sync_status' => 'active'],
                ['hotel_id' => '66827', 'product_id' => 602, 'destination_id' => 87844, 'sync_status' => 'active'],
            ],
            str_contains($query, 'INNER JOIN ?:sphinx_package_routes') => [
                ['parent_id' => 203472, 'transport_type' => 'bus'],
                ['parent_id' => 1368, 'transport_type' => 'bus'],
                ['parent_id' => 96, 'transport_type' => 'bus'],
                ['parent_id' => 96, 'transport_type' => 'flight'],
            ],
            str_contains($query, 'SELECT destination_id, parent_id') => array_map(
                static fn (int $id): array => ['destination_id' => $id, 'parent_id' => $parents[$id] ?? 0],
                $params[0],
            ),
            str_contains($query, 'FROM ?:sphinx_destinations') => [],
            default => [
                self::route('bus', 'Bucuresti', null, 87252, 'Limenas', ['2027-06-09'], 7),
                self::route('bus', 'Bucuresti', null, 203472, 'Insula Thassos', ['2027-06-09'], 7),
                self::route('bus', 'Bucuresti', null, 1368, 'East Macedonia and Thrace', ['2027-06-09'], 7),
                self::route('flight', 'Bucuresti', 'OTP', 96, 'Greece', ['2027-06-05'], 7),
            ],
        };

        $groups = iterator_to_array(PackageHotelRoutes::forProducts('2026-12-10'), false);

        self::assertSame([[601], [602]], array_column($groups, 'product_ids'));
        self::assertSame(['Limenas'], array_map(static fn (PackageRoute $r): string => $r->toName, $groups[0]['routes']->routes));
        self::assertSame([], $groups[1]['routes']->routes, 'Potos: only accommodation, its package features cleared');
    }

    public function testOnlyTheProductsAsked(): void
    {
        $arrays = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$arrays): array {
            $arrays[] = [$query, $params];

            return [];
        };

        self::assertSame([], iterator_to_array(PackageHotelRoutes::forProducts('2026-11-08', [501]), false), 'a product no hotel claims');
        self::assertSame([' AND product_id IN (501)'], $arrays[0][1]);
        self::assertSame([], iterator_to_array(PackageHotelRoutes::forProducts('2026-11-08', []), false));
        self::assertCount(1, $arrays, 'no product asked, nothing read');
    }

    /** Sphinx sends OMR, Oradea's airport, for flights from Baia Mare too. */
    public function testBaiaMareHasItsOwnAirport(): void
    {
        $set = PackageHotelRoutes::build([3713], [], [
            self::route('flight', 'Baia Mare', 'OMR', 3713, 'Antalya', ['2027-05-08'], 7),
            self::route('flight', 'Oradea', 'OMR', 3713, 'Antalya', ['2027-05-08'], 7),
        ], [], '2026-11-08', '');

        self::assertSame([['BAY', 'BAY'], ['OMR', 'OMR']], array_map(static fn (PackageRoute $route): array => [$route->fromCode, $route->fromAirport], $set->routes));
    }

    /** Sphinx gives every package fact, its flights' airports included. */
    public function testTheProviderGivesEveryPackageFact(): void
    {
        $provider = new SphinxPackageModesProvider();

        self::assertInstanceOf(PackageFeatureSourceInterface::class, $provider);
        self::assertSame(PackageFeatureConfig::FIELDS, $provider->packageFeatureFields());
        self::assertSame('sphinx', SphinxPackageModesProvider::PROVIDER);
    }
}
