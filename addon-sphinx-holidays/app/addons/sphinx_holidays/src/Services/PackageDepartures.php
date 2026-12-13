<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The package modes of one hotel's page (board 16.2): how the hotel can be
 * reached with transport ("Cu autocarul", "Cu avionul"), from which cities,
 * on which dates and for how many nights.
 *
 * Read from the saved routes (static/package-routes → ?:sphinx_package_routes,
 * cron-synced). Sphinx lists a route at every level of its tree: to a
 * resort, and again to its region and its country, whose routes are the sum
 * of their places' routes. A hotel takes, for each transport, the routes to
 * its own destination or, when it has none, to the nearest one above it,
 * unless that one's routes are the sum of other places' (reaching()). No
 * API call: the page knows its modes at once.
 *
 * Each route row is one transport, one departure city, one destination and
 * one length; its dates are the days it leaves. A city's dates are those of
 * all its routes to the hotel, each date with the lengths it has.
 */
final class PackageDepartures
{
    /** The transports a package can have (packages/search "transport"). */
    public const array TRANSPORTS = ['bus', 'flight'];

    /** How far up the destination tree a route may go to (a loop guard). */
    private const int MAX_DEPTH = 12;

    /**
     * The hotel's package modes: for each transport it has, the departure
     * cities (most dates first), each with its dates from $today on and the
     * nights of each date. [] when the hotel has none (only accommodation).
     *
     * @return list<array{transport: string, departures: list<array{id: int, name: string, dates: list<array{date: string, nights: list<int>}>}>}>
     */
    public static function forHotel(string $hotelId, string $today): array
    {
        $destinationId = TypeCoerce::toInt(db_get_field(
            "SELECT destination_id FROM ?:sphinx_hotels WHERE hotel_id = ?s AND sync_status = 'active'",
            $hotelId,
        ));
        $chain = self::chain($destinationId);
        if ($chain === []) {
            return [];
        }
        $routes = TypeCoerce::toRowList(db_get_array(
            'SELECT transport_type, departure_id, departure_name, arrival_id, available_dates, duration
             FROM ?:sphinx_package_routes WHERE arrival_id IN (?n)',
            $chain,
        ));
        if ($routes === []) {
            return [];
        }

        return self::group(self::reaching($chain, $routes, self::sums(array_slice($chain, 1))), $today);
    }

    /**
     * The dates of one transport from one city, each with its lengths; []
     * when the hotel has none.
     *
     * @param list<array{transport: string, departures: list<array{id: int, name: string, dates: list<array{date: string, nights: list<int>}>}>}> $modes forHotel()
     *
     * @return list<array{date: string, nights: list<int>}>
     */
    public static function dates(array $modes, string $transport, int $departureId): array
    {
        foreach ($modes as $mode) {
            if ($mode['transport'] !== $transport) {
                continue;
            }
            foreach ($mode['departures'] as $departure) {
                if ($departure['id'] === $departureId) {
                    return $departure['dates'];
                }
            }
        }

        return [];
    }

    /**
     * The modes without their dates, as the hotel's page config carries
     * them: per transport, its cities (the bar asks a city's dates when it
     * is chosen, PackageBar.jsx: a hotel reached from 28 cities on 131 days
     * would make the page's config heavy).
     *
     * @param list<array{transport: string, departures: list<array{id: int, name: string, dates: list<array{date: string, nights: list<int>}>}>}> $modes forHotel()
     *
     * @return list<array{transport: string, departures: list<array{id: int, name: string}>}>
     */
    public static function cities(array $modes): array
    {
        return array_map(static fn (array $mode): array => [
            'transport' => $mode['transport'],
            'departures' => array_map(static fn (array $departure): array => ['id' => $departure['id'], 'name' => $departure['name']], $mode['departures']),
        ], $modes);
    }

    /**
     * Whether $modes have this departure: the transport, the city (0: any
     * of them), the date and its length.
     *
     * @param list<array{transport: string, departures: list<array{id: int, name: string, dates: list<array{date: string, nights: list<int>}>}>}> $modes forHotel()
     */
    public static function offers(array $modes, string $transport, int $departureId, string $date, int $nights): bool
    {
        foreach ($modes as $mode) {
            if ($mode['transport'] !== $transport) {
                continue;
            }
            foreach ($mode['departures'] as $departure) {
                if ($departureId > 0 && $departure['id'] !== $departureId) {
                    continue;
                }
                foreach ($departure['dates'] as $day) {
                    if ($day['date'] === $date && in_array($nights, $day['nights'], true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * The routes that reach a hotel, of the routes to its destination and
     * the ones above it: for each transport, the routes to the nearest place
     * that has routes of it, the hotel's own first. The routes of a place
     * above the hotel's own are the hotel's only when they are not the sum
     * of the routes to the places below it (seen live: the coach to the
     * Olympus Riviera sells the hotels Sphinx places there, not those of
     * the region around it; the flights "to Greece" go to Crete, Rhodes,
     * Corfu and Zakynthos). A place whose routes are no sum is the
     * supplier's word for all of it (Cyprus, Lapland).
     *
     * @param list<int> $chain the hotel's destination, then each one above it (chain())
     * @param list<array<string, mixed>> $routes rows of ?:sphinx_package_routes going to one of $chain
     * @param array<int, array<string, true>> $sums place => the transports its routes are a sum of (sums())
     *
     * @return list<array<string, mixed>> the routes kept, in their order
     */
    public static function reaching(array $chain, array $routes, array $sums): array
    {
        /** @var array<int, array<string, true>> $has */
        $has = [];
        foreach ($routes as $route) {
            $has[TypeCoerce::toInt($route['arrival_id'] ?? 0)][TypeCoerce::toString($route['transport_type'] ?? '')] = true;
        }
        /** @var array<string, int> $to transport => the place its routes reach the hotel from (0: none) */
        $to = [];
        foreach ($chain as $level => $placeId) {
            foreach (array_keys($has[$placeId] ?? []) as $transport) {
                $to[$transport] ??= $level > 0 && isset($sums[$placeId][$transport]) ? 0 : $placeId;
            }
        }

        return array_values(array_filter(
            $routes,
            static fn (array $route): bool => ($to[TypeCoerce::toString($route['transport_type'] ?? '')] ?? 0) === TypeCoerce::toInt($route['arrival_id'] ?? 0),
        ));
    }

    /**
     * The places whose routes are the sum of the routes to the places below
     * them, for each transport: a place right below has routes of it
     * (Sphinx lists a route at every level, so one level down is enough).
     *
     * @param list<int> $placeIds
     *
     * @return array<int, array<string, true>> place => transport => true
     */
    public static function sums(array $placeIds): array
    {
        if ($placeIds === []) {
            return [];
        }
        $sums = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT DISTINCT d.parent_id, r.transport_type FROM ?:sphinx_destinations d
             INNER JOIN ?:sphinx_package_routes r ON r.arrival_id = d.destination_id
             WHERE d.parent_id IN (?n)',
            $placeIds,
        )) as $row) {
            $sums[TypeCoerce::toInt($row['parent_id'] ?? 0)][TypeCoerce::toString($row['transport_type'] ?? '')] = true;
        }

        return $sums;
    }

    /**
     * A destination and the ones above it, nearest first.
     *
     * @return list<int>
     */
    public static function chain(int $destinationId): array
    {
        $chain = [];
        while ($destinationId > 0 && !in_array($destinationId, $chain, true) && count($chain) < self::MAX_DEPTH) {
            $chain[] = $destinationId;
            $destinationId = TypeCoerce::toInt(db_get_field(
                'SELECT parent_id FROM ?:sphinx_destinations WHERE destination_id = ?i',
                $destinationId,
            ));
        }

        return $chain;
    }

    /**
     * chain() for many destinations at once (the package features of every
     * hotel product): one query a level of the tree, not one a destination
     * and level.
     *
     * @param list<int> $destinationIds
     *
     * @return array<int, list<int>> destination => its chain, as chain() makes it
     */
    public static function chains(array $destinationIds): array
    {
        /** @var array<int, int> $parents destination => its parent (0 at the top or when unknown) */
        $parents = [];
        $wanted = array_values(array_unique(array_filter($destinationIds, static fn (int $id): bool => $id > 0)));
        for ($level = 0; $wanted !== [] && $level < self::MAX_DEPTH; $level++) {
            $found = [];
            foreach (TypeCoerce::toRowList(db_get_array(
                'SELECT destination_id, parent_id FROM ?:sphinx_destinations WHERE destination_id IN (?n)',
                $wanted,
            )) as $row) {
                $found[TypeCoerce::toInt($row['destination_id'] ?? 0)] = TypeCoerce::toInt($row['parent_id'] ?? 0);
            }
            foreach ($wanted as $id) {
                $parents[$id] = $found[$id] ?? 0;
            }
            $next = [];
            foreach ($wanted as $id) {
                if ($parents[$id] > 0 && !isset($parents[$parents[$id]])) {
                    $next[$parents[$id]] = true;
                }
            }
            $wanted = array_keys($next);
        }

        $chains = [];
        foreach ($destinationIds as $destinationId) {
            $chain = [];
            $id = $destinationId;
            while ($id > 0 && !in_array($id, $chain, true) && count($chain) < self::MAX_DEPTH) {
                $chain[] = $id;
                $id = $parents[$id] ?? 0;
            }
            $chains[$destinationId] = $chain;
        }

        return $chains;
    }

    /**
     * The routes, by transport and departure city: each city's dates from
     * $today on, sorted, each with its lengths; a city without a date ahead
     * is left out, and a transport without a city.
     *
     * @param list<array<string, mixed>> $routes rows of ?:sphinx_package_routes
     *
     * @return list<array{transport: string, departures: list<array{id: int, name: string, dates: list<array{date: string, nights: list<int>}>}>}>
     */
    public static function group(array $routes, string $today): array
    {
        /** @var array<string, array<int, array{name: string, dates: array<string, array<int, true>>}>> $byTransport */
        $byTransport = [];
        foreach ($routes as $route) {
            $transport = TypeCoerce::toString($route['transport_type'] ?? '');
            $departureId = TypeCoerce::toInt($route['departure_id'] ?? 0);
            $nights = TypeCoerce::toInt($route['duration'] ?? 0);
            if (!in_array($transport, self::TRANSPORTS, true) || $departureId <= 0 || $nights <= 0) {
                continue;
            }
            $decoded = json_decode(TypeCoerce::toString($route['available_dates'] ?? '[]'), true);
            foreach (TypeCoerce::toStringList(is_array($decoded) ? $decoded : []) as $date) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $date < $today) {
                    continue;
                }
                $byTransport[$transport][$departureId] ??= ['name' => TypeCoerce::toString($route['departure_name'] ?? ''), 'dates' => []];
                $byTransport[$transport][$departureId]['dates'][$date][$nights] = true;
            }
        }

        $modes = [];
        foreach (self::TRANSPORTS as $transport) {
            if (!isset($byTransport[$transport])) {
                continue;
            }
            $departures = [];
            foreach ($byTransport[$transport] as $departureId => $city) {
                ksort($city['dates']);
                $dates = [];
                foreach ($city['dates'] as $date => $lengths) {
                    $nights = array_keys($lengths);
                    sort($nights);
                    $dates[] = ['date' => (string) $date, 'nights' => $nights];
                }
                $departures[] = ['id' => $departureId, 'name' => $city['name'], 'dates' => $dates];
            }
            usort($departures, static fn (array $a, array $b): int => [count($b['dates']), $a['name']] <=> [count($a['dates']), $b['name']]);
            $modes[] = ['transport' => $transport, 'departures' => $departures];
        }

        return $modes;
    }
}
