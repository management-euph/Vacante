<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\ViewModels\PackageAdminView;

/**
 * The hotel product's read-only "Packages" tab
 * (docs/packages-features-seo-plan.md §5) shows how the supplier's saved
 * package routes reach the hotel, as the hotel's page offers them: a
 * departure is a transport, a city and a date. A hotel in Potos is reached
 * through routes to Thassos, one level up.
 */
#[CoversClass(PackageAdminView::class)]
final class PackageAdminViewTest extends TestCase
{
    /** @var list<array{name: string, type: string, routes: int}> */
    private const array PLACES = [
        ['name' => 'Potos', 'type' => 'city', 'routes' => 0],
        ['name' => 'Thassos', 'type' => 'region', 'routes' => 4],
        ['name' => 'Greece', 'type' => 'country', 'routes' => 0],
    ];

    public function testTheTabShowsHowTheHotelIsSoldWithTransport(): void
    {
        $set = new PackageRouteSet(self::PLACES, [
            new PackageRoute(PackageRoute::FLIGHT, 'Cluj-Napoca', 'CLJ', 'Thassos', 'KVA', [7], ['2027-06-12', '2027-08-28']),
            new PackageRoute(PackageRoute::FLIGHT, 'Bucuresti', 'OTP', 'Thassos', 'KVA', [7], ['2027-06-05', '2027-07-03', '2027-09-18']),
            new PackageRoute(PackageRoute::BUS, 'Craiova', '', 'Thassos', '', [7], []),
            new PackageRoute(PackageRoute::BUS, 'Bucuresti', '', 'Thassos', '', [10], ['2027-06-12']),
        ], '2026-12-05 03:10:44');

        $view = (new PackageAdminView())->build('sphinx', '61768', $set);

        self::assertSame(['sphinx', '61768', PackageAdminView::SOLD, 6], [$view['provider'], $view['hotel_id'], $view['status'], $view['departures_total']]);
        self::assertSame(['bus', 'flight'], $view['modes'], 'the hotel page\'s order: by coach, then by plane');
        self::assertSame([['transport' => 'bus', 'cities' => 'Bucuresti'], ['transport' => 'flight', 'cities' => 'Bucuresti, Cluj-Napoca']], $view['departure_cities']);
        self::assertSame(['7, 10', '2027-06-05', '2027-09-18'], [$view['nights'], $view['season_first'], $view['season_last']]);
        self::assertSame(['date' => '2027-06-05', 'transport' => 'flight', 'city' => 'Bucuresti'], $view['next']);
        self::assertSame(self::PLACES, $view['places']);
        self::assertSame('2026-12-05 03:10', $view['synced_at']);

        self::assertSame(4, $view['routes_total']);
        self::assertSame(
            [
                ['transport' => 'bus', 'from' => 'Bucuresti', 'from_code' => '', 'to' => 'Thassos', 'to_code' => '', 'nights' => '10', 'departures' => 1, 'first' => '2027-06-12', 'last' => '2027-06-12'],
                ['transport' => 'bus', 'from' => 'Craiova', 'from_code' => '', 'to' => 'Thassos', 'to_code' => '', 'nights' => '7', 'departures' => 0, 'first' => '', 'last' => ''],
                ['transport' => 'flight', 'from' => 'Bucuresti', 'from_code' => 'OTP', 'to' => 'Thassos', 'to_code' => 'KVA', 'nights' => '7', 'departures' => 3, 'first' => '2027-06-05', 'last' => '2027-09-18'],
                ['transport' => 'flight', 'from' => 'Cluj-Napoca', 'from_code' => 'CLJ', 'to' => 'Thassos', 'to_code' => 'KVA', 'nights' => '7', 'departures' => 2, 'first' => '2027-06-12', 'last' => '2027-08-28'],
            ],
            $view['routes'],
            'every route, most departures first within its transport; one with none ahead stays listed',
        );

        self::assertSame([['year' => 2027, 'month' => 6], ['year' => 2027, 'month' => 7], ['year' => 2027, 'month' => 8], ['year' => 2027, 'month' => 9]], $view['months']);
        self::assertSame(
            [
                ['transport' => 'bus', 'city' => 'Bucuresti', 'code' => '', 'counts' => [1, 0, 0, 0], 'total' => 1],
                ['transport' => 'flight', 'city' => 'Bucuresti', 'code' => 'OTP', 'counts' => [1, 1, 0, 1], 'total' => 3],
                ['transport' => 'flight', 'city' => 'Cluj-Napoca', 'code' => 'CLJ', 'counts' => [1, 0, 1, 0], 'total' => 2],
            ],
            $view['month_rows'],
        );
        self::assertSame([3, 1, 1, 1], $view['month_totals']);
    }

    /** Two stays from one city on one date, or two places they go to, are one departure on the hotel's page. */
    public function testOneCityOnOneDateIsOneDeparture(): void
    {
        $view = (new PackageAdminView())->build('sphinx', '61768', new PackageRouteSet(self::PLACES, [
            new PackageRoute(PackageRoute::FLIGHT, 'Bucuresti', 'OTP', 'Thassos', 'KVA', [7], ['2027-06-05', '2027-06-12']),
            new PackageRoute(PackageRoute::FLIGHT, 'Bucuresti', 'OTP', 'Thassos', 'KVA', [10], ['2027-06-05']),
            new PackageRoute(PackageRoute::FLIGHT, 'Bucuresti', 'OTP', 'Greece', '', [7], ['2027-06-12', '2027-06-19']),
        ]));

        self::assertSame(3, $view['departures_total']);
        self::assertSame([['transport' => 'flight', 'city' => 'Bucuresti', 'code' => 'OTP', 'counts' => [3], 'total' => 3]], $view['month_rows']);
        self::assertSame(3, $view['routes_total'], 'the routes stay as the supplier keeps them');
        self::assertSame('7, 10', $view['nights']);
    }

    /** Routes reach the hotel, but none offers a departure ahead: a past season, or no stay to offer. */
    public function testRoutesWithNothingAheadLeaveAccommodationOnly(): void
    {
        $view = (new PackageAdminView())->build('eurosite', 'ABC123', new PackageRouteSet(
            [['name' => 'Thassos', 'type' => 'city', 'routes' => 2]],
            [
                new PackageRoute(PackageRoute::BUS, '', 'ROBCH1', 'Thassos', 'THS', [], ['2027-06-12']),
                new PackageRoute(PackageRoute::FLIGHT, 'Bucuresti', 'ROBUC', '', 'THS', [7], []),
            ],
            '2026-12-01 02:00:00',
        ));

        self::assertSame([PackageAdminView::ENDED, 0, [], [], ''], [$view['status'], $view['departures_total'], $view['modes'], $view['month_rows'], $view['nights']]);
        self::assertNull($view['next']);
        self::assertSame(
            [
                ['transport' => 'bus', 'from' => 'ROBCH1', 'from_code' => '', 'to' => 'Thassos', 'to_code' => 'THS', 'nights' => '', 'departures' => 0, 'first' => '', 'last' => ''],
                ['transport' => 'flight', 'from' => 'Bucuresti', 'from_code' => 'ROBUC', 'to' => 'THS', 'to_code' => '', 'nights' => '7', 'departures' => 0, 'first' => '', 'last' => ''],
            ],
            $view['routes'],
            'a place without a name shows its code; a route without a stay offers no departure',
        );
    }

    public function testAHotelNoRouteReachesIsAccommodationOnly(): void
    {
        $view = (new PackageAdminView())->build('sphinx', '70412', new PackageRouteSet(
            [['name' => 'Poiana Brasov', 'type' => 'resort', 'routes' => 0], ['name' => 'Romania', 'type' => 'country', 'routes' => 0]],
            [new PackageRoute('train', 'Arad', '', 'Romania', '', [7], ['2027-06-12'])],
            'never',
        ));

        self::assertSame([PackageAdminView::NONE, 0, 0, ''], [$view['status'], $view['departures_total'], $view['routes_total'], $view['synced_at']], 'a transport the hotel\'s page does not offer is left out');
        self::assertSame(
            [['name' => 'Poiana Brasov', 'type' => '', 'routes' => 0], ['name' => 'Romania', 'type' => 'country', 'routes' => 0]],
            $view['places'],
            'a place type the tab cannot name shows none',
        );
        self::assertSame([[], [], []], [$view['months'], $view['month_totals'], $view['departure_cities']]);
    }
}
