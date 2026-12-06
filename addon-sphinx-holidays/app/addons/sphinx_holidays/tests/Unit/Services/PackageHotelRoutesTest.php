<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;
use Tygh\Addons\SphinxHolidays\Services\PackageHotelRoutes;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;

/**
 * The hotel product's Packages tab in the admin
 * (docs/packages-features-seo-plan.md §5) lists the saved routes that reach
 * a Sphinx hotel: the places looked at are the ones its page looks routes up
 * for (the hotel's destination, then each one above it), and a route whose
 * dates have passed stays listed. Antalya City's hotels are reached through
 * routes to the Antalya region.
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
            '2026-11-08',
            '2026-11-08 03:10:00',
        );

        self::assertEquals(
            [
                new PackageRoute('flight', 'Bucuresti', 'OTP', 'Antalya', 'AYT', [7], ['2027-05-01', '2027-05-08']),
                new PackageRoute('bus', 'Iasi', '', 'Antalya', '', [5], []),
            ],
            $set->routes,
            'its dates from today on, in order; a route whose dates have passed stays',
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
        $set = PackageHotelRoutes::build([77], [], [], '2026-11-08', '');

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
}
