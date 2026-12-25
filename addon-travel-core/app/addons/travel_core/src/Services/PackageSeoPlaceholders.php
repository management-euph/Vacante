<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * The package placeholders of a hotel's Packages templates (SEO Templates ›
 * Packages; docs/packages-features-seo-plan.md §4), the same for every
 * supplier: made from the routes that reach the hotel (the PackageRouteSet
 * its Packages tab and its package features read), from today on.
 *
 * Only a departure ahead counts, as for the package features
 * (PackageFeatureFacts): a hotel with none has no package placeholders, and
 * its Hotels templates write its page title, meta description and keywords.
 *
 * A value that reads differently by language (the transport, the cities, the
 * months, the season, the next date) is a closure the engine calls with the page's
 * language (fn_travel_core_seo_placeholders_in()).
 *
 * Its {{year}} is the departures' (the hotel's own is today's), so a
 * December page reads "Side 2027" for the summer ahead.
 */
final class PackageSeoPlaceholders
{
    /**
     * The Packages tab's own placeholders, each with its label: the group a
     * supplier lists before its hotels' (fn_<addon>_seo_placeholders('packages')).
     */
    public const array GROUP = [
        'package' => [
            'transport' => 'travel_core.seo_ph_package_transport',
            'departure_cities' => 'travel_core.seo_ph_package_cities',
            'nights' => 'travel_core.seo_ph_package_nights',
            'season' => 'travel_core.seo_ph_season',
            'months' => 'travel_core.seo_ph_months',
            'next_departure' => 'travel_core.seo_ph_next_departure',
            'year' => 'travel_core.seo_ph_package_year',
        ],
    ];

    /** Months counted from this one, as the package features count them: a year. */
    private const int MONTHS_AHEAD = 12;

    /** Each transport's words ("cu avionul", "by plane"), in the hotel page's order: the coach, then the plane. */
    private const array TRANSPORT_WORDS = [
        PackageRoute::BUS => 'travel_core.seo_transport_bus',
        PackageRoute::FLIGHT => 'travel_core.seo_transport_flight',
    ];

    /**
     * A hotel's package placeholders, from the routes that reach it; null
     * when no departure is ahead.
     *
     *  - transport: "cu autocarul" / "by coach", "cu avionul" / "by plane";
     *    both: "cu autocarul sau cu avionul" / "by coach or by plane"
     *  - departure_cities: the cities it leaves from, the one with the most
     *    departure dates first
     *  - nights: the stays offered, "7", or "3-7"
     *  - months: the months with a departure, a year ahead, in order
     *    ("iunie, iulie, august" / "June, July, August")
     *  - season: those months, each run of months in a row as a range:
     *    "iunie – septembrie", "decembrie, aprilie – octombrie"; one month
     *    alone, "iunie"
     *  - next_departure: the first date ("4 iunie 2027", "4 June 2027")
     *  - year: the year most of those departures fall in ("2027")
     *
     * @param string $today Y-m-d: earlier departures are gone
     * @param \Closure(string, array<string, string>, string): string $translate lang key, its params ([a] => …), language => the text
     *
     * @return array<string, mixed>|null
     */
    public static function fromRoutes(PackageRouteSet $set, string $today, \Closure $translate): ?array
    {
        $lastMonth = (new \DateTimeImmutable(substr($today, 0, 7) . '-01'))->modify('+' . (self::MONTHS_AHEAD - 1) . ' months')->format('Y-m');
        /** @var array<string, true> $transports */
        $transports = [];
        /** @var array<string, int> $cities city => its departure dates ahead */
        $cities = [];
        /** @var array<int, true> $nights */
        $nights = [];
        /** @var array<string, true> $months Y-m */
        $months = [];
        /** @var array<int, int> $years year => its departure dates in those months */
        $years = [];
        $next = '';
        foreach ($set->routes as $route) {
            $dates = array_values(array_filter($route->dates, static fn (string $date): bool => $date >= $today));
            if (!isset(self::TRANSPORT_WORDS[$route->transport]) || $route->nights === [] || $dates === []) {
                continue;
            }
            $transports[$route->transport] = true;
            $city = trim($route->fromName) !== '' ? trim($route->fromName) : trim($route->fromCode);
            if ($city !== '') {
                $cities[$city] = ($cities[$city] ?? 0) + count($dates);
            }
            foreach ($route->nights as $length) {
                if ($length > 0) {
                    $nights[$length] = true;
                }
            }
            foreach ($dates as $date) {
                $next = $next === '' || $date < $next ? $date : $next;
                if (substr($date, 0, 7) <= $lastMonth) {
                    $months[substr($date, 0, 7)] = true;
                    $year = (int) substr($date, 0, 4);
                    $years[$year] = ($years[$year] ?? 0) + 1;
                }
            }
        }
        if ($transports === []) {
            return null;
        }

        $words = array_values(array_intersect_key(self::TRANSPORT_WORDS, $transports));
        $monthList = array_map('strval', array_keys($months));
        sort($monthList);
        $lengths = array_keys($nights);
        $cityNames = self::byDates($cities);

        return [
            'transport' => static fn (string $lang): string => self::transport($words, $lang, $translate),
            'departure_cities' => static fn (string $lang): array => PlaceTexts::inLanguage($cityNames, $lang),
            'nights' => $lengths === [] ? '' : (min($lengths) === max($lengths) ? (string) min($lengths) : min($lengths) . '-' . max($lengths)),
            'season' => static fn (string $lang): string => self::season($monthList, $lang),
            'months' => static fn (string $lang): array => array_map(
                static fn (string $month): string => DateHelper::monthName((int) substr($month, 5, 2), $lang),
                $monthList,
            ),
            'next_departure' => static fn (string $lang): string => self::date($next, $lang),
            'year' => self::year($years, $next),
        ];
    }

    /**
     * A supplier's Packages tab list: the package group, then its hotels'
     * groups without what the package group fills in their place (the
     * year: the departures', where the Hotels tab's is today's). A group
     * left with nothing is left out.
     *
     * @param array<string, array<int|string, string>> $hotelGroups group => bare keys, or key => label
     *
     * @return array<string, array<int|string, string>>
     */
    public static function groups(array $hotelGroups): array
    {
        $own = self::GROUP['package'];
        $groups = self::GROUP;
        foreach ($hotelGroups as $group => $items) {
            $left = array_filter(
                $items,
                static fn (string $label, int|string $key): bool => !isset($own[is_int($key) ? $label : $key]),
                ARRAY_FILTER_USE_BOTH,
            );
            if ($left !== []) {
                $groups[$group] = array_is_list($items) ? array_values($left) : $left;
            }
        }

        return $groups;
    }

    /**
     * One transport's words, or both joined: "cu autocarul sau cu avionul".
     *
     * @param list<string> $words lang keys, in the hotel page's order
     * @param \Closure(string, array<string, string>, string): string $translate
     */
    private static function transport(array $words, string $lang, \Closure $translate): string
    {
        $texts = array_map(static fn (string $key): string => $translate($key, [], $lang), $words);
        if (count($texts) < 2) {
            return $texts[0] ?? '';
        }

        return $translate('travel_core.seo_transport_or', ['[a]' => $texts[0], '[b]' => $texts[1]], $lang);
    }

    /**
     * The cities, the one with the most departure dates first; alphabetical
     * among equals.
     *
     * @param array<string, int> $cities city => its departure dates ahead
     *
     * @return list<string>
     */
    private static function byDates(array $cities): array
    {
        $names = array_map('strval', array_keys($cities));
        usort($names, static fn (string $a, string $b): int => [$cities[$b], mb_strtolower($a, 'UTF-8')] <=> [$cities[$a], mb_strtolower($b, 'UTF-8')]);

        return $names;
    }

    /**
     * The months with a departure, each run of months in a row as its first
     * and last ("iunie – septembrie"; December to February across the new
     * year too), the runs joined by commas: "decembrie, aprilie –
     * octombrie", where a Christmas flight and a summer season would read
     * "decembrie – octombrie" as if it flew all winter. '' for none.
     *
     * @param list<string> $months Y-m, in order
     */
    private static function season(array $months, string $lang): string
    {
        $runs = [];
        $first = '';
        $last = '';
        $previous = 0;
        foreach ($months as $month) {
            $index = (int) substr($month, 0, 4) * 12 + (int) substr($month, 5, 2);
            if ($first !== '' && $index === $previous + 1) {
                $last = $month;
            } else {
                if ($first !== '') {
                    $runs[] = self::run($first, $last, $lang);
                }
                $first = $month;
                $last = $month;
            }
            $previous = $index;
        }
        if ($first !== '') {
            $runs[] = self::run($first, $last, $lang);
        }

        return implode(', ', $runs);
    }

    /**
     * One run of months in a row: "iunie – septembrie"; one month alone, its name.
     *
     * @param string $first Y-m
     * @param string $last Y-m
     */
    private static function run(string $first, string $last, string $lang): string
    {
        $name = DateHelper::monthName((int) substr($first, 5, 2), $lang);

        return $first === $last ? $name : $name . ' – ' . DateHelper::monthName((int) substr($last, 5, 2), $lang);
    }

    /**
     * The year most departures in the months counted fall in, the later of
     * two with as many: "2027" in December 2026, when one flight leaves on
     * the 30th and the summer season comes after. The next departure's year
     * when all of them are more than a year ahead.
     *
     * @param array<int, int> $years year => its departure dates
     * @param string $next Y-m-d, the first departure
     */
    private static function year(array $years, string $next): string
    {
        $best = 0;
        $most = 0;
        foreach ($years as $year => $count) {
            if ($count > $most || ($count === $most && $year > $best)) {
                $best = $year;
                $most = $count;
            }
        }

        return $best > 0 ? (string) $best : substr($next, 0, 4);
    }

    /** A date as running text reads it: "4 iunie 2027", "4 June 2027"; '' for none. */
    private static function date(string $date, string $lang): string
    {
        $time = $date === '' ? false : strtotime($date);
        if ($time === false) {
            return '';
        }

        return str_starts_with(strtolower($lang), 'ro') ? DateHelper::formatRomanian($date, 'medium') : date('j F Y', $time);
    }
}
