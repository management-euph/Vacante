<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * The admin product page's read-only "Packages" tab
 * (design/backend/templates/addons/travel_core/hooks/products/tabs_extra.post.tpl;
 * docs/packages-features-seo-plan.md §5): how a hotel is sold with
 * transport, from its supplier's saved package routes, as the hotel's page
 * uses them ("Doar cazare / Cu autocarul / Cu avionul"). Nothing here is
 * editable: the next routes sync replaces it. A hotel no route reaches
 * still gets the tab: it says "Accommodation only" and which places were
 * looked at.
 *
 * A departure is a transport, a departure city and a date, as the hotel's
 * page offers it: two routes from one city on one date (two stays, or two
 * places they go to) are one departure. A route without a stay offers none.
 * Dates are Y-m-d, as on the Circuit tab; months are numbers the template
 * names (travel_core.fmc_month_N).
 */
final class PackageAdminView
{
    /** Sold with transport: a departure is ahead. */
    public const string SOLD = 'sold';

    /** Routes reach the hotel, but none has a departure ahead. */
    public const string ENDED = 'ended';

    /** No saved route reaches the hotel. */
    public const string NONE = 'none';

    /** The place types the tab names (travel_core.package_admin_place_<type>); any other shows none. */
    public const array PLACE_TYPES = ['city', 'region', 'country', 'continent', 'destination'];

    /**
     * @param string $provider the hotel's supplier (HotelSeoData::$providerName)
     * @param string $hotelId the supplier's hotel id
     *
     * @return array{
     *     provider: string,
     *     hotel_id: string,
     *     status: string,
     *     departures_total: int,
     *     modes: list<string>,
     *     departure_cities: list<array{transport: string, cities: string}>,
     *     nights: string,
     *     season_first: string,
     *     season_last: string,
     *     next: array{date: string, transport: string, city: string}|null,
     *     places: list<array{name: string, type: string, routes: int}>,
     *     routes: list<array{transport: string, from: string, from_code: string, to: string, to_code: string, nights: string, departures: int, first: string, last: string}>,
     *     routes_total: int,
     *     months: list<array{year: int, month: int}>,
     *     month_rows: list<array{transport: string, city: string, code: string, counts: list<int>, total: int}>,
     *     month_totals: list<int>,
     *     synced_at: string
     * }
     */
    public function build(string $provider, string $hotelId, PackageRouteSet $set): array
    {
        $routes = [];
        /** @var array<string, array{transport: string, city: string, code: string, dates: array<string, true>}> $cities */
        $cities = [];
        /** @var array<int, true> $nights */
        $nights = [];
        foreach (self::sorted($set->routes) as $route) {
            $dates = self::ahead($route);
            $routes[] = [
                'transport' => $route->transport,
                'from' => self::name($route->fromName, $route->fromCode),
                'from_code' => $route->fromName !== '' ? $route->fromCode : '',
                'to' => self::name($route->toName, $route->toCode),
                'to_code' => $route->toName !== '' ? $route->toCode : '',
                'nights' => implode(', ', $route->nights),
                'departures' => count($dates),
                'first' => $dates[0] ?? '',
                'last' => $dates === [] ? '' : $dates[count($dates) - 1],
            ];
            if ($dates === []) {
                continue;
            }
            $cityName = self::name($route->fromName, $route->fromCode);
            $cityCode = $route->fromName !== '' ? $route->fromCode : '';
            $key = $route->transport . "\n" . $cityName . "\n" . $cityCode;
            $cities[$key] ??= ['transport' => $route->transport, 'city' => $cityName, 'code' => $cityCode, 'dates' => []];
            foreach ($dates as $date) {
                $cities[$key]['dates'][$date] = true;
            }
            foreach ($route->nights as $length) {
                $nights[$length] = true;
            }
        }
        ksort($nights);

        // One row per transport and city: most departures first, as the hotel's page lists its cities.
        $rows = [];
        foreach ($cities as $group) {
            $cityDates = array_map('strval', array_keys($group['dates']));
            sort($cityDates);
            $rows[] = ['transport' => $group['transport'], 'city' => $group['city'], 'code' => $group['code'], 'dates' => $cityDates];
        }
        usort($rows, static fn (array $a, array $b): int => [self::rank($a['transport']), -count($a['dates']), $a['city'], $a['code']]
            <=> [self::rank($b['transport']), -count($b['dates']), $b['city'], $b['code']]);

        /** @var array<string, int> $monthIndex */
        $monthIndex = [];
        foreach ($rows as $dated) {
            foreach ($dated['dates'] as $day) {
                $monthIndex[substr($day, 0, 7)] = 0;
            }
        }
        ksort($monthIndex);
        $months = [];
        foreach (array_keys($monthIndex) as $i => $month) {
            $monthIndex[$month] = $i;
            $months[] = ['year' => (int) substr($month, 0, 4), 'month' => (int) substr($month, 5, 2)];
        }

        $monthRows = [];
        $monthTotals = array_fill(0, count($months), 0);
        $next = null;
        $last = '';
        /** @var array<string, list<string>> $citiesByTransport */
        $citiesByTransport = [];
        foreach ($rows as $row) {
            $counts = array_fill(0, count($months), 0);
            foreach ($row['dates'] as $departure) {
                $column = $monthIndex[substr($departure, 0, 7)];
                $counts[$column]++;
                $monthTotals[$column]++;
            }
            $monthRows[] = ['transport' => $row['transport'], 'city' => $row['city'], 'code' => $row['code'], 'counts' => array_values($counts), 'total' => count($row['dates'])];

            $first = $row['dates'][0];
            if ($next === null || $first < $next['date']) {
                $next = ['date' => $first, 'transport' => $row['transport'], 'city' => $row['city']];
            }
            $last = max($last, $row['dates'][count($row['dates']) - 1]);
            if (!in_array($row['city'], $citiesByTransport[$row['transport']] ?? [], true)) {
                $citiesByTransport[$row['transport']][] = $row['city'];
            }
        }

        $modes = [];
        $departureCities = [];
        foreach (PackageRoute::TRANSPORTS as $transport) {
            if (isset($citiesByTransport[$transport])) {
                $modes[] = $transport;
                $departureCities[] = ['transport' => $transport, 'cities' => implode(', ', $citiesByTransport[$transport])];
            }
        }

        $departuresTotal = array_sum($monthTotals);
        $places = [];
        foreach ($set->places as $place) {
            $places[] = [
                'name' => $place['name'],
                'type' => in_array($place['type'], self::PLACE_TYPES, true) ? $place['type'] : '',
                'routes' => $place['routes'],
            ];
        }

        return [
            'provider' => $provider,
            'hotel_id' => $hotelId,
            'status' => $departuresTotal > 0 ? self::SOLD : ($routes !== [] ? self::ENDED : self::NONE),
            'departures_total' => $departuresTotal,
            'modes' => $modes,
            'departure_cities' => $departureCities,
            'nights' => implode(', ', array_keys($nights)),
            'season_first' => $next['date'] ?? '',
            'season_last' => $last,
            'next' => $next,
            'places' => $places,
            'routes' => $routes,
            'routes_total' => count($routes),
            'months' => $months,
            'month_rows' => $monthRows,
            'month_totals' => array_values($monthTotals),
            'synced_at' => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $set->syncedAt) === 1 ? substr($set->syncedAt, 0, 16) : '',
        ];
    }

    /**
     * The routes of a transport the hotel's page shows, in its order (the
     * coach, then the plane), each one's most departures first.
     *
     * @param list<PackageRoute> $routes
     *
     * @return list<PackageRoute>
     */
    private static function sorted(array $routes): array
    {
        $routes = array_values(array_filter($routes, static fn (PackageRoute $route): bool => in_array($route->transport, PackageRoute::TRANSPORTS, true)));
        usort($routes, static fn (PackageRoute $a, PackageRoute $b): int => [self::rank($a->transport), -count(self::ahead($a)), self::name($a->fromName, $a->fromCode), self::name($a->toName, $a->toCode), $a->nights]
            <=> [self::rank($b->transport), -count(self::ahead($b)), self::name($b->fromName, $b->fromCode), self::name($b->toName, $b->toCode), $b->nights]);

        return $routes;
    }

    /**
     * A route's departure dates ahead: none without a stay, which the hotel's page cannot offer.
     *
     * @return list<string>
     */
    private static function ahead(PackageRoute $route): array
    {
        return $route->nights === [] ? [] : $route->dates;
    }

    /** A place's name, or its code when the supplier gave no name. */
    private static function name(string $name, string $code): string
    {
        return $name !== '' ? $name : $code;
    }

    /** A transport's place in the hotel page's order. */
    private static function rank(string $transport): int
    {
        $rank = array_search($transport, PackageRoute::TRANSPORTS, true);

        return is_int($rank) ? $rank : count(PackageRoute::TRANSPORTS);
    }
}
