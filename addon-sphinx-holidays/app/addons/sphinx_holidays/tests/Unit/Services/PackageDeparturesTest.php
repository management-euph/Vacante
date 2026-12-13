<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Services\PackageDepartures;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * A hotel's page knows its package modes from the saved routes (board
 * 16.2): a route goes to the hotel's destination or one above it, and its
 * dates and lengths are the bar's choices. Antalya City's hotels are
 * reached by plane only (Rixos Downtown: from Bucharest, 3, 5 or 7 nights).
 *
 * Sphinx lists a route at every level of its tree, an area's routes being
 * the sum of its places' (seen in December 2026's routes): Serenis in Side
 * flies to Side, not to every resort "to Antalya" or "to Turkey"; a hotel in
 * Potos, on Thassos, is not sold with the coach to Limenas that its region
 * lists, nor with the flights "to Greece" (to Crete, Rhodes, Corfu).
 */
final class PackageDeparturesTest extends TestCase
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
    private static function route(string $transport, int $from, string $name, array $dates, int $nights, int $to = 0): array
    {
        return ['transport_type' => $transport, 'departure_id' => $from, 'departure_name' => $name, 'arrival_id' => $to, 'available_dates' => json_encode($dates), 'duration' => $nights];
    }

    public function testRoutesBecomeCitiesDatesAndNights(): void
    {
        $modes = PackageDepartures::group([
            self::route('flight', 10, 'Bucuresti', ['2027-04-03', '2026-11-01', '2027-04-10'], 7),
            self::route('flight', 10, 'Bucuresti', ['2027-04-03'], 3),
            self::route('flight', 20, 'Cluj-Napoca', ['2027-05-01'], 7),
            self::route('bus', 30, 'Iasi', ['2026-11-09'], 5),
            self::route('train', 40, 'Arad', ['2027-01-01'], 7),       // not a package transport
            self::route('flight', 50, 'Sibiu', ['2026-10-01'], 7),      // nothing ahead
            self::route('flight', 60, 'Oradea', ['2027-13-45x'], 7),    // not a date
        ], '2026-11-08');

        self::assertSame(['bus', 'flight'], array_column($modes, 'transport'), 'the switch\'s order: by bus, then by plane');
        self::assertSame([['id' => 30, 'name' => 'Iasi', 'dates' => [['date' => '2026-11-09', 'nights' => [5]]]]], $modes[0]['departures']);
        self::assertSame(
            [
                ['id' => 10, 'name' => 'Bucuresti', 'dates' => [['date' => '2027-04-03', 'nights' => [3, 7]], ['date' => '2027-04-10', 'nights' => [7]]]],
                ['id' => 20, 'name' => 'Cluj-Napoca', 'dates' => [['date' => '2027-05-01', 'nights' => [7]]]],
            ],
            $modes[1]['departures'],
            'a date before today is left out; one city\'s routes merge, most dates first',
        );
    }

    /** The quote endpoint asks Sphinx only about a departure the hotel's routes have. */
    public function testOnlyASavedDepartureIsAskedAbout(): void
    {
        $modes = PackageDepartures::group([
            self::route('flight', 10, 'Bucuresti', ['2027-04-03'], 7),
            self::route('flight', 20, 'Cluj-Napoca', ['2027-05-01'], 5),
        ], '2026-11-08');

        self::assertTrue(PackageDepartures::offers($modes, 'flight', 10, '2027-04-03', 7));
        self::assertTrue(PackageDepartures::offers($modes, 'flight', 0, '2027-05-01', 5), 'any city');
        self::assertFalse(PackageDepartures::offers($modes, 'flight', 10, '2027-04-03', 5), 'not that length');
        self::assertFalse(PackageDepartures::offers($modes, 'flight', 20, '2027-04-03', 7), 'not from that city');
        self::assertFalse(PackageDepartures::offers($modes, 'bus', 10, '2027-04-03', 7), 'not by bus');
        self::assertFalse(PackageDepartures::offers($modes, 'flight', 10, '2027-04-04', 7), 'not that day');
    }

    /** The page carries the cities; a city's dates come when the bar shows it. */
    public function testACitysDatesAndThePagesCities(): void
    {
        $modes = PackageDepartures::group([
            self::route('flight', 10, 'Bucuresti', ['2027-04-03'], 7),
            self::route('bus', 30, 'Iasi', ['2026-11-09'], 5),
        ], '2026-11-08');

        self::assertSame([['date' => '2027-04-03', 'nights' => [7]]], PackageDepartures::dates($modes, 'flight', 10));
        self::assertSame([], PackageDepartures::dates($modes, 'flight', 30), 'not by plane from there');
        self::assertSame(
            [['transport' => 'bus', 'departures' => [['id' => 30, 'name' => 'Iasi']]], ['transport' => 'flight', 'departures' => [['id' => 10, 'name' => 'Bucuresti']]]],
            PackageDepartures::cities($modes),
        );
    }

    public function testOnlyAccommodationWhenNoRouteReachesTheHotel(): void
    {
        self::assertSame([], PackageDepartures::group([], '2026-11-08'));
        self::assertSame([], PackageDepartures::group([self::route('flight', 10, 'Bucuresti', ['2026-01-01'], 7)], '2026-11-08'));
    }

    public function testRoutesToTheHotelsDestinationOrOneAboveIt(): void
    {
        $asked = [];
        DbStub::$getField = static function (string $query, mixed ...$params) use (&$asked): int {
            $asked[] = [$query, $params];

            return match (true) {
                str_contains($query, 'FROM ?:sphinx_hotels') => 168566,          // Antalya City
                $params === [168566] => 3713,                                    // Antalya (region)
                $params === [3713] => 233,                                       // Turkey
                default => 0,
            };
        };
        $arrays = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$arrays): array {
            $arrays[] = [$query, $params];

            return str_contains($query, 'FROM ?:sphinx_package_routes WHERE')
                ? [self::route('flight', 10, 'Bucuresti', ['2027-04-03'], 7, 3713)]
                : [];
        };

        $modes = PackageDepartures::forHotel('3612', '2026-11-08');

        self::assertStringContainsString("WHERE hotel_id = ?s AND sync_status = 'active'", $asked[0][0]);
        self::assertSame(['3612'], $asked[0][1]);
        self::assertStringContainsString('FROM ?:sphinx_package_routes WHERE arrival_id IN (?n)', $arrays[0][0]);
        self::assertSame([[168566, 3713, 233]], $arrays[0][1], 'the city, its region, its country');
        self::assertStringContainsString('WHERE d.parent_id IN (?n)', $arrays[1][0]);
        self::assertSame([[3713, 233]], $arrays[1][1], 'whether the places above the city have their routes from places below them');
        self::assertSame('flight', $modes[0]['transport'], 'no place below the region has flights: they reach the city');
    }

    /** Potos, on Thassos: its region's coach goes to Limenas, a place below it. */
    public function testAHotelBelowAnAreasSumIsOnlyAccommodation(): void
    {
        DbStub::$getField = static fn (string $query, mixed ...$params): int => match (true) {
            str_contains($query, 'FROM ?:sphinx_hotels') => 87844,              // Potos
            $params === [87844] => 1368,                                        // East Macedonia and Thrace
            $params === [1368] => 96,                                           // Greece
            default => 0,
        };
        DbStub::$getArray = static fn (string $query): array => str_contains($query, 'FROM ?:sphinx_package_routes WHERE')
            ? [
                self::route('bus', 202405, 'Bucuresti', ['2027-06-09'], 7, 1368),
                self::route('flight', 202405, 'Bucuresti', ['2027-06-05'], 7, 96),
            ]
            : [['parent_id' => 1368, 'transport_type' => 'bus'], ['parent_id' => 96, 'transport_type' => 'bus'], ['parent_id' => 96, 'transport_type' => 'flight']];

        self::assertSame([], PackageDepartures::forHotel('66827', '2026-12-10'));
    }

    public function testNoRouteNoSumAsked(): void
    {
        $arrays = 0;
        DbStub::$getField = static fn (string $query, mixed ...$params): int => str_contains($query, 'FROM ?:sphinx_hotels') ? 167551 : 0;
        DbStub::$getArray = static function () use (&$arrays): array {
            $arrays++;

            return [];
        };

        self::assertSame([], PackageDepartures::forHotel('3499', '2026-12-10'));
        self::assertSame(1, $arrays, 'the routes only');
    }

    /**
     * Serenis, in Side: for each transport, the routes to the nearest place
     * that has some, the hotel's own first; above it, a place's routes are
     * the hotel's when no place below it has routes of that transport.
     */
    public function testEachTransportFromTheNearestPlaceWithRoutes(): void
    {
        $side = self::route('flight', 202405, 'Bucuresti', ['2027-06-05'], 7, 167551);
        $antalyaFlight = self::route('flight', 201779, 'Cluj-Napoca', ['2027-06-06'], 7, 3713);
        $turkeyFlight = self::route('flight', 201779, 'Cluj-Napoca', ['2027-06-06'], 7, 233);
        $antalyaBus = self::route('bus', 202405, 'Bucuresti', ['2027-06-01'], 7, 3713);

        $kept = PackageDepartures::reaching(
            [167551, 3713, 233],
            [$antalyaFlight, $antalyaBus, $turkeyFlight, $side],
            [3713 => ['flight' => true], 233 => ['flight' => true, 'bus' => true]],
        );

        self::assertSame([$antalyaBus, $side], $kept, 'Side\'s flights; the region\'s coach, no place below it having one; in their order');
    }

    /** Limenas, on Thassos, has the coach; the island, the region and the country only repeat it. */
    public function testTheHotelsOwnPlaceFirst(): void
    {
        $limenas = self::route('bus', 202405, 'Bucuresti', ['2027-06-09'], 7, 87252);
        $island = self::route('bus', 202405, 'Bucuresti', ['2027-06-09'], 7, 203472);
        $region = self::route('bus', 202405, 'Bucuresti', ['2027-06-09'], 7, 1368);
        $greece = self::route('flight', 202405, 'Bucuresti', ['2027-06-05'], 7, 96);

        self::assertSame([$limenas], PackageDepartures::reaching(
            [87252, 203472, 1368, 96],
            [$greece, $region, $island, $limenas],
            [203472 => ['bus' => true], 1368 => ['bus' => true], 96 => ['bus' => true, 'flight' => true]],
        ), 'the flights "to Greece" go to places below it, none of them Thassos');
    }

    /** A place whose routes are no sum is the supplier's word for all of it: Cyprus, a hotel placed on its region. */
    public function testAPlaceWhoseRoutesAreNoSumReachesAllOfIt(): void
    {
        $cyprus = self::route('flight', 202405, 'Bucuresti', ['2027-06-05'], 7, 62);
        self::assertSame([$cyprus], PackageDepartures::reaching([41214, 985, 62], [$cyprus], []), 'Ayia Napa, Ammochostos, Cyprus');

        $region = self::route('flight', 202405, 'Bucuresti', ['2027-06-05'], 7, 3713);
        self::assertSame([$region], PackageDepartures::reaching([3713, 233], [$region], [3713 => ['flight' => true]]), 'the hotel\'s own place, a sum or not');
    }

    public function testThePlacesWhoseRoutesAreSums(): void
    {
        $asked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$asked): array {
            $asked[] = [$query, $params];

            return [['parent_id' => '1368', 'transport_type' => 'bus'], ['parent_id' => '96', 'transport_type' => 'bus'], ['parent_id' => '96', 'transport_type' => 'flight']];
        };

        self::assertSame([1368 => ['bus' => true], 96 => ['bus' => true, 'flight' => true]], PackageDepartures::sums([1368, 96]));
        self::assertStringContainsString('SELECT DISTINCT d.parent_id, r.transport_type FROM ?:sphinx_destinations d', $asked[0][0]);
        self::assertStringContainsString('INNER JOIN ?:sphinx_package_routes r ON r.arrival_id = d.destination_id', $asked[0][0]);
        self::assertSame([[1368, 96]], $asked[0][1]);

        self::assertSame([], PackageDepartures::sums([]));
        self::assertCount(1, $asked, 'no place, nothing read');
    }

    public function testAHotelNotStoredHasNoModes(): void
    {
        DbStub::$getField = static fn (): int => 0;
        DbStub::$getArray = static fn (): array => self::fail('no route is read');

        self::assertSame([], PackageDepartures::forHotel('999', '2026-11-08'));
    }

    public function testADestinationLoopStops(): void
    {
        DbStub::$getField = static fn (string $query, mixed ...$params): int => $params === [1] ? 2 : 1;

        self::assertSame([1, 2], PackageDepartures::chain(1));
    }

    /**
     * The package features read the chains of every hotel's destination at
     * once: the same chains as chain(), from one query a level of the tree.
     */
    public function testManyChainsAtOnce(): void
    {
        $parents = [168566 => 3713, 3713 => 233, 233 => 0, 5 => 6, 6 => 5, 7 => 404];
        $asked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use ($parents, &$asked): array {
            $asked[] = $params[0];
            $rows = [];
            foreach ($params[0] as $id) {
                if (isset($parents[$id])) {
                    $rows[] = ['destination_id' => $id, 'parent_id' => $parents[$id]];
                }
            }

            return $rows;
        };
        DbStub::$getField = static fn (string $query, mixed ...$params): int => $parents[$params[0]] ?? 0;

        $chains = PackageDepartures::chains([168566, 3713, 5, 7, 0]);

        self::assertSame([168566 => [168566, 3713, 233], 3713 => [3713, 233], 5 => [5, 6], 7 => [7, 404], 0 => []], $chains, 'a loop stops; an unknown parent ends the chain');
        foreach ([168566, 3713, 5, 7] as $id) {
            self::assertSame(PackageDepartures::chain($id), $chains[$id], 'as chain() makes it');
        }
        self::assertSame([[168566, 3713, 5, 7], [233, 6, 404]], $asked, 'one query a level');
    }
}
