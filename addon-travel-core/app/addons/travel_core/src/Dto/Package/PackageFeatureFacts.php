<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Dto\Package;

/**
 * What a hotel's package routes say that becomes CS-Cart product features
 * (Feature Mappings › Packages; docs/packages-features-seo-plan.md §3), the
 * same for every supplier: made from the routes that reach the hotel (the
 * PackageRouteSet its Packages tab reads). Which feature each fact lands
 * in, and as which value, is the admin's mapping (PackageFeatureConfig).
 *
 * Only a departure ahead counts, as on the hotel's page: a route whose dates
 * have all passed, or that offers no stay, gives nothing. A hotel with no
 * departure ahead has no fact at all, and its package features are cleared.
 */
final readonly class PackageFeatureFacts
{
    /** Months counted from this one: a year, so a calendar month means one departure month. */
    private const int MONTHS_AHEAD = 12;

    /**
     * @param list<string> $transports the transports with a departure ahead (PackageRoute::BUS, ::FLIGHT), in the hotel page's order
     * @param list<string> $departureCities the cities a package leaves from, by name, each once, in alphabetical order
     * @param list<int> $nights the stays offered, each once, shortest first
     * @param list<int> $months the calendar months (1–12) with a departure, from this month to a year ahead
     * @param bool $available whether a departure is ahead: the hotel is sold with transport
     * @param list<string> $departureAirports the airports a flight leaves from, "OTP – București", each once
     * @param list<string> $arrivalAirports the airports a flight lands at, "KVA – Kavala", each once
     */
    public function __construct(
        public array $transports = [],
        public array $departureCities = [],
        public array $nights = [],
        public array $months = [],
        public bool $available = false,
        public array $departureAirports = [],
        public array $arrivalAirports = [],
    ) {
    }

    /**
     * The facts of the routes that reach a hotel, from $today on.
     *
     * @param string $today Y-m-d: earlier departures are gone
     */
    public static function fromRoutes(PackageRouteSet $set, string $today): self
    {
        $lastMonth = (new \DateTimeImmutable(substr($today, 0, 7) . '-01'))->modify('+' . (self::MONTHS_AHEAD - 1) . ' months')->format('Y-m');
        /** @var array<string, true> $transports */
        $transports = [];
        /** @var array<string, true> $cities */
        $cities = [];
        /** @var array<int, true> $nights */
        $nights = [];
        /** @var array<int, true> $months */
        $months = [];
        /** @var array<string, true> $from */
        $from = [];
        /** @var array<string, true> $to */
        $to = [];
        foreach ($set->routes as $route) {
            $dates = array_values(array_filter($route->dates, static fn (string $date): bool => $date >= $today));
            if (!in_array($route->transport, PackageRoute::TRANSPORTS, true) || $route->nights === [] || $dates === []) {
                continue;
            }
            $transports[$route->transport] = true;
            $city = $route->fromName !== '' ? $route->fromName : $route->fromCode;
            if ($city !== '') {
                $cities[$city] = true;
            }
            foreach ($route->nights as $length) {
                if ($length > 0) {
                    $nights[$length] = true;
                }
            }
            foreach ($dates as $date) {
                if (substr($date, 0, 7) <= $lastMonth) {
                    $months[(int) substr($date, 5, 2)] = true;
                }
            }
            if ($route->transport === PackageRoute::FLIGHT && $route->fromAirport !== '') {
                $from[self::airport($route->fromAirport, $route->fromName)] = true;
            }
            if ($route->transport === PackageRoute::FLIGHT && $route->toAirport !== '') {
                $to[self::airport($route->toAirport, $route->toName)] = true;
            }
        }

        return new self(
            transports: array_values(array_filter(PackageRoute::TRANSPORTS, static fn (string $transport): bool => isset($transports[$transport]))),
            departureCities: self::sortedNames($cities),
            nights: self::sortedNumbers($nights),
            months: self::sortedNumbers($months),
            available: $transports !== [],
            departureAirports: self::sortedNames($from),
            arrivalAirports: self::sortedNames($to),
        );
    }

    /** "OTP – București"; the code alone when the supplier names no place. */
    private static function airport(string $code, string $name): string
    {
        $code = strtoupper(trim($code));
        $name = trim($name);

        return $name !== '' ? $code . ' – ' . $name : $code;
    }

    /**
     * @param array<array-key, true> $names
     *
     * @return list<string>
     */
    private static function sortedNames(array $names): array
    {
        $list = array_map('strval', array_keys($names));
        sort($list, SORT_STRING | SORT_FLAG_CASE);

        return $list;
    }

    /**
     * @param array<int, true> $numbers
     *
     * @return list<int>
     */
    private static function sortedNumbers(array $numbers): array
    {
        $list = array_keys($numbers);
        sort($list);

        return $list;
    }
}
