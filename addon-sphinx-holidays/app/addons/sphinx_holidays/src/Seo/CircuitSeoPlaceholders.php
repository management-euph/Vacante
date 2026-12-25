<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Seo;

use Tygh\Addons\SphinxHolidays\Helpers\CircuitProductFactory;
use Tygh\Addons\SphinxHolidays\Providers\SphinxCircuitProductProvider;
use Tygh\Addons\SphinxHolidays\Repository\CircuitRepository;
use Tygh\Addons\SphinxHolidays\Services\CircuitFeatures;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\CircuitDepartureRepository;
use Tygh\Addons\TravelCore\Services\DateHelper;
use Tygh\Addons\TravelCore\Services\PlaceTexts;

/**
 * The placeholders of a Sphinx circuit's SEO templates (SEO Templates ›
 * Circuits): what the circuits sync keeps of the circuit (its name,
 * duration, transport, route, countries, details and tags, read as
 * CircuitFeatures::facts() reads them for its features) and its departures
 * from today on (?:travel_circuit_departures: the cities it leaves from, the
 * next date, the months, the lowest price).
 *
 * A value that reads differently by language (the duration, the transport,
 * the difficulty, the places, the next date, the months) is a closure the
 * engine calls with the page's language (fn_travel_core_seo_placeholders_in()).
 *
 * @phpstan-type Departure array{departure_code: string, departure_name: string, departure_date: string, price: float, currency: string, availability: string, seats: int|null}
 */
final class CircuitSeoPlaceholders
{
    /** The template set of Sphinx's circuits in Travel Core's SEO engine. */
    public const string SET = 'sphinx_holidays:circuits';

    /** Months counted from this one, as the circuit features count them: a year. */
    private const int MONTHS_AHEAD = 12;

    private readonly CircuitRepository $circuits;

    /** @var \Closure(list<string>): array<string, list<Departure>> */
    private readonly \Closure $departures;

    /** @var \Closure(float, string): array{price: float, currency: string} */
    private readonly \Closure $storePrice;

    /** @var \Closure(string, array<string, string>, string): string */
    private readonly \Closure $translate;

    /**
     * Tests inject the departures, the price and the words; the defaults
     * read ?:travel_circuit_departures from today on, sell the price as the
     * circuit's page does (SphinxCircuitProductProvider::storePrice()) and
     * ask CS-Cart for the words, in the language asked.
     *
     * @param (\Closure(list<string>): array<string, list<Departure>>)|null $departures circuit ids => their departures from today on, by date
     * @param (\Closure(float, string): array{price: float, currency: string})|null $storePrice Sphinx's price and currency => the store's
     * @param (\Closure(string, array<string, string>, string): string)|null $translate lang key, its params ([n] => 8), language => the text
     */
    public function __construct(?CircuitRepository $circuits = null, ?\Closure $departures = null, ?\Closure $storePrice = null, ?\Closure $translate = null)
    {
        $this->circuits = $circuits ?? new CircuitRepository();
        $this->departures = $departures ?? static fn (array $circuitIds): array => (new CircuitDepartureRepository())
            ->forCircuits(SphinxCircuitProductProvider::PROVIDER, TypeCoerce::toStringList($circuitIds), date('Y-m-d'));
        $this->storePrice = $storePrice ?? static fn (float $price, string $currency): array => [
            'price' => SphinxCircuitProductProvider::storePrice($price, $currency),
            'currency' => SphinxCircuitProductProvider::primaryCurrency(),
        ];
        $this->translate = $translate ?? static fn (string $key, array $params, string $lang): string => TypeCoerce::toString(__($key, $params, $lang));
    }

    /**
     * The languages whose Full description the circuits' templates write
     * (SEO Templates › Circuits: ticked and not empty). There the circuits
     * sync keeps only the short description in step with Sphinx; "Apply
     * templates now" renders the full one again.
     *
     * @param list<string> $languages
     *
     * @return list<string>
     */
    public static function templatedFullDescription(array $languages): array
    {
        if (!function_exists('fn_travel_core_seo_field_template')) {
            return [];
        }

        return array_values(array_filter(
            $languages,
            static fn (string $lang): bool => fn_travel_core_seo_field_template(self::SET, 'full_description', $lang) !== '',
        ));
    }

    /**
     * One circuit's placeholders (its product is being made); [] when the
     * circuit is not stored.
     *
     * @return array<string, mixed>
     */
    public function forCircuit(int $circuitId): array
    {
        $row = $this->circuits->findForSeo($circuitId);
        if ($row === []) {
            return [];
        }
        $id = (string) $circuitId;

        return $this->placeholders($row, ($this->departures)([$id])[$id] ?? []);
    }

    /**
     * A page of the circuits that have a product, each with its
     * placeholders: what "Apply templates now" writes. Their departures
     * are read once for the page.
     *
     * @return list<array{product_id: int, circuit_id: string, name: string, placeholders: array<string, mixed>}>
     */
    public function linkedBatch(int $offset, int $limit): array
    {
        $rows = $this->circuits->findLinkedForSeo($offset, $limit);
        if ($rows === []) {
            return [];
        }
        $departures = ($this->departures)(array_map(
            static fn (array $row): string => TypeCoerce::toString($row['circuit_id'] ?? ''),
            $rows,
        ));

        $batch = [];
        foreach ($rows as $row) {
            $id = TypeCoerce::toString($row['circuit_id'] ?? '');
            $batch[] = [
                'product_id' => TypeCoerce::toInt($row['product_id'] ?? 0),
                'circuit_id' => $id,
                'name' => TypeCoerce::toString($row['name'] ?? ''),
                'placeholders' => $this->placeholders($row, $departures[$id] ?? []),
            ];
        }

        return $batch;
    }

    /**
     * @param array<string, mixed> $row a sphinx_circuits row (CircuitRepository::findForSeo())
     * @param list<Departure> $departures its departures from today on
     *
     * @return array<string, mixed>
     */
    private function placeholders(array $row, array $departures): array
    {
        $destinationIds = TypeCoerce::toIntList(json_decode(TypeCoerce::toString($row['destination_ids'] ?? ''), true) ?: []);
        $lowest = null;
        foreach ($departures as $departure) {
            if ($departure['price'] > 0 && ($lowest === null || $departure['price'] < $lowest['price'])) {
                $lowest = $departure;
            }
        }

        return self::build(
            $row,
            $this->circuits->countryNames($destinationIds),
            $departures,
            $lowest === null ? null : ($this->storePrice)($lowest['price'], $lowest['currency']),
            date('Y-m-d'),
            $this->translate,
        );
    }

    /**
     * A circuit's placeholders.
     *
     *  - name, days, nights, circuit_id: as stored; description: the
     *    product's Full description from Sphinx (summary, then description),
     *    what an empty Full description template keeps
     *  - duration: "8 zile, 7 nopți" / "8 days, 7 nights" (the circuit page's
     *    words, travel_core.circuit_days_* and circuit_nights_*)
     *  - transport: "cu avionul" / "by plane", "cu autocarul" / "by coach";
     *    '' for another transport
     *  - difficulty_label: the page's word for the level, as running text
     *    ("ușor", "easy"); group_size: the most travellers; stars: the hotels'
     *    stars ("4", "3-4"); tags: Sphinx's tags (CircuitFeatures::facts())
     *  - route: the places, in order; countries; departure_cities: in the
     *    order of their first date
     *  - next_departure: the first date from today ("29 aprilie 2027",
     *    "29 April 2027"); months: the months with a departure, a year ahead,
     *    in order ("noiembrie, decembrie, ianuarie")
     *  - min_price, currency: the lowest departure price, total for 2 adults,
     *    as the store sells it, rounded; both '' without a price
     *  - year: this year
     *
     * @param array<string, mixed> $row a sphinx_circuits row (CircuitRepository::findForSeo())
     * @param list<string> $countries its destinations' countries (CircuitRepository::countryNames())
     * @param list<Departure> $departures its departures, by date
     * @param array{price: float, currency: string}|null $price its lowest departure price, as the store sells it
     * @param string $today Y-m-d
     * @param \Closure(string, array<string, string>, string): string $translate lang key, params, language => the text
     *
     * @return array<string, mixed>
     */
    public static function build(array $row, array $countries, array $departures, ?array $price, string $today, \Closure $translate): array
    {
        $thisMonth = substr($today, 0, 7);
        $lastMonth = (new \DateTimeImmutable($thisMonth . '-01'))->modify('+' . (self::MONTHS_AHEAD - 1) . ' months')->format('Y-m');
        $next = '';
        $months = [];
        $cities = [];
        foreach ($departures as $departure) {
            $date = $departure['departure_date'];
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $date < $today) {
                continue;
            }
            if ($next === '' || $date < $next) {
                $next = $date;
            }
            if (substr($date, 0, 7) <= $lastMonth) {
                $months[substr($date, 0, 7)] = true;
            }
            $code = $departure['departure_code'];
            $name = trim($departure['departure_name']);
            if ($code !== '' && $code !== '0' && $name !== '' && !array_key_exists($code, $cities)) {
                $cities[$code] = $name;
            }
        }
        $monthList = TypeCoerce::toStringList(array_keys($months));
        sort($monthList);
        $cityList = [];
        foreach ($cities as $cityCode => $cityName) {
            $cityList[] = ['id' => (string) $cityCode, 'name' => $cityName];
        }
        $facts = CircuitFeatures::facts($row, $countries, $thisMonth, ['cities' => $cityList, 'months' => $monthList]);

        $days = TypeCoerce::toInt($row['duration_days'] ?? 0);
        $nights = TypeCoerce::toInt($row['duration_nights'] ?? 0);
        $stars = $facts->stars;
        $amount = '';
        $currency = '';
        if ($price !== null && $price['price'] > 0) {
            $amount = (string) round($price['price']);
            $currency = $price['currency'];
        }
        $transportKey = match ($facts->transport) {
            'flight', 'plane' => 'travel_core.seo_transport_flight',
            'bus', 'coach' => 'travel_core.seo_transport_bus',
            default => '',
        };
        $difficulty = $facts->difficulty;
        $route = SphinxCircuitProductProvider::route(TypeCoerce::toString($row['destination_names'] ?? ''));

        return [
            'name' => TypeCoerce::toString($row['name'] ?? ''),
            'duration' => static fn (string $lang): string => self::duration($days, $nights, $lang, $translate),
            'days' => $days > 0 ? (string) $days : '',
            'nights' => $nights > 0 ? (string) $nights : '',
            'transport' => static fn (string $lang): string => $transportKey === '' ? '' : $translate($transportKey, [], $lang),
            'difficulty_label' => static fn (string $lang): string => $difficulty > 0
                ? mb_strtolower($translate('travel_core.circuit_difficulty_' . $difficulty, [], $lang), 'UTF-8')
                : '',
            'group_size' => $facts->groupSize > 0 ? (string) $facts->groupSize : '',
            'stars' => $stars === [] ? '' : (min($stars) === max($stars) ? (string) min($stars) : min($stars) . '-' . max($stars)),
            'tags' => $facts->tags,
            'circuit_id' => TypeCoerce::toString($row['circuit_id'] ?? ''),
            'description' => CircuitProductFactory::fullDescription(
                TypeCoerce::toString($row['summary'] ?? ''),
                TypeCoerce::toString($row['description'] ?? ''),
            ),
            'route' => static fn (string $lang): array => PlaceTexts::inLanguage($route, $lang),
            'countries' => static fn (string $lang): array => PlaceTexts::inLanguage($facts->countries, $lang),
            'departure_cities' => static fn (string $lang): array => PlaceTexts::inLanguage($facts->departureCities, $lang),
            'next_departure' => static fn (string $lang): string => self::date($next, $lang),
            'months' => static fn (string $lang): array => array_map(
                static fn (string $month): string => DateHelper::monthName((int) substr($month, 5, 2), $lang),
                $monthList,
            ),
            'min_price' => $amount,
            'currency' => $currency,
            'year' => substr($today, 0, 4),
        ];
    }

    /**
     * "8 zile, 7 nopți" / "8 days, 7 nights", in the circuit page's own words;
     * a part Sphinx does not give is left out.
     *
     * @param \Closure(string, array<string, string>, string): string $translate
     */
    private static function duration(int $days, int $nights, string $lang, \Closure $translate): string
    {
        $parts = [];
        foreach (['days' => $days, 'nights' => $nights] as $unit => $count) {
            if ($count > 0) {
                $parts[] = $translate('travel_core.circuit_' . $unit . '_' . self::pluralForm($count), ['[n]' => (string) $count], $lang);
            }
        }

        return implode(', ', $parts);
    }

    /**
     * Which of the circuit page's one/few/many words a count takes:
     * Romanian's rule ("1 zi", "2 zile", "20 de zile", "101 zile"), which the
     * English words follow too (their few and many are both "[n] days").
     */
    public static function pluralForm(int $count): string
    {
        if ($count === 1) {
            return 'one';
        }
        $rest = $count % 100;

        return $count === 0 || ($rest >= 1 && $rest <= 19) ? 'few' : 'many';
    }

    /** A date as running text reads it: "29 aprilie 2027", "29 April 2027"; '' for none. */
    private static function date(string $date, string $lang): string
    {
        $time = $date === '' ? false : strtotime($date);
        if ($time === false) {
            return '';
        }

        return str_starts_with(strtolower($lang), 'ro') ? DateHelper::formatRomanian($date, 'medium') : date('j F Y', $time);
    }
}
