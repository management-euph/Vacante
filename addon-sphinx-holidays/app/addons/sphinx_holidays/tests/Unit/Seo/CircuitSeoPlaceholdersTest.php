<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Seo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Helpers\CircuitProductFactory;
use Tygh\Addons\SphinxHolidays\Repository\CircuitRepository;
use Tygh\Addons\SphinxHolidays\Seo\CircuitSeoPlaceholders;
use Tygh\Addons\SphinxHolidays\Seo\SeoTemplateDefinitions;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * The placeholders of a Sphinx circuit's SEO templates (SEO Templates ›
 * Circuits): the stored circuit and its departures from today on, with the
 * words that read differently by language given as closures the engine
 * calls with the page's language.
 */
#[CoversClass(CircuitSeoPlaceholders::class)]
final class CircuitSeoPlaceholdersTest extends TestCase
{
    private const string TODAY = '2026-12-06';

    /** The page's words: the circuit page's own duration words, Romanian's three forms. */
    private const array WORDS = [
        'ro' => [
            'travel_core.circuit_days_one' => '[n] zi',
            'travel_core.circuit_days_few' => '[n] zile',
            'travel_core.circuit_days_many' => '[n] de zile',
            'travel_core.circuit_nights_one' => '[n] noapte',
            'travel_core.circuit_nights_few' => '[n] nopți',
            'travel_core.circuit_nights_many' => '[n] de nopți',
            'travel_core.seo_transport_flight' => 'cu avionul',
            'travel_core.seo_transport_bus' => 'cu autocarul',
            'travel_core.circuit_difficulty_2' => 'Ușor',
        ],
        'en' => [
            'travel_core.circuit_days_one' => '[n] day',
            'travel_core.circuit_days_few' => '[n] days',
            'travel_core.circuit_nights_few' => '[n] nights',
            'travel_core.seo_transport_flight' => 'by plane',
            'travel_core.circuit_difficulty_2' => 'Easy',
        ],
    ];

    protected function setUp(): void
    {
        DbStub::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** @return \Closure(string, array<string, string>, string): string */
    private static function translate(): \Closure
    {
        return static fn (string $key, array $params, string $lang): string => strtr(self::WORDS[$lang][$key] ?? $key, $params);
    }

    /** @return array<string, mixed> a sphinx_circuits row as CircuitRepository::findForSeo() reads it */
    private static function row(): array
    {
        return [
            'circuit_id' => '196',
            'product_id' => '5012',
            'name' => 'Turcia Clasică',
            'summary' => 'Istanbul & Cappadocia',
            'description' => "Ziua 1\nZiua 2",
            'duration_days' => '8',
            'duration_nights' => '7',
            'transport_type' => ' Flight ',
            'destination_ids' => '[10, 11]',
            'destination_names' => 'Istanbul, Cappadocia, Istanbul, Pamukkale',
            'tags_json' => '[{"id":2,"name":"Senior Voyage"}]',
            'details_json' => (string) json_encode([
                'difficulty' => ['level' => 2],
                'group_size' => ['min' => 10, 'max' => 30],
                'accommodation' => ['category' => '4*'],
            ]),
            'itinerary_json' => (string) json_encode([
                ['accommodation' => ['category' => '3*']],
                ['accommodation' => ['category' => '4']],
            ]),
        ];
    }

    /** @return array{departure_code: string, departure_name: string, departure_date: string, price: float, currency: string, availability: string, seats: int|null} */
    private static function departure(string $code, string $city, string $date, float $price = 1000.0): array
    {
        return ['departure_code' => $code, 'departure_name' => $city, 'departure_date' => $date, 'price' => $price, 'currency' => 'EUR', 'availability' => '', 'seats' => null];
    }

    /**
     * A placeholder as one language reads it.
     *
     * @param array<string, mixed> $placeholders
     */
    private static function in(array $placeholders, string $key, string $lang): mixed
    {
        $value = $placeholders[$key] ?? null;

        return $value instanceof \Closure ? $value($lang) : $value;
    }

    public function testACircuitAndItsDeparturesBecomeItsPlaceholders(): void
    {
        $placeholders = CircuitSeoPlaceholders::build(self::row(), ['Turcia'], [
            self::departure('202405', 'București', '2026-11-20'),
            self::departure('202405', 'București', '2027-04-29'),
            self::departure('200586', 'Cluj-Napoca', '2027-04-29'),
            self::departure('202405', 'București', '2027-05-04'),
            self::departure('', '', '2027-06-10'),
            self::departure('300', 'Iași', '2027-12-15'),
            self::departure('301', 'Bad date', '05/2027'),
        ], ['price' => 1149.6, 'currency' => 'RON'], self::TODAY, self::translate());

        self::assertSame('Turcia Clasică', $placeholders['name']);
        self::assertSame('196', $placeholders['circuit_id']);
        self::assertSame(['8', '7'], [$placeholders['days'], $placeholders['nights']]);
        self::assertSame('8 zile, 7 nopți', self::in($placeholders, 'duration', 'ro'));
        self::assertSame('8 days, 7 nights', self::in($placeholders, 'duration', 'en'));
        self::assertSame('cu avionul', self::in($placeholders, 'transport', 'ro'));
        self::assertSame('by plane', self::in($placeholders, 'transport', 'en'));
        self::assertSame('ușor', self::in($placeholders, 'difficulty_label', 'ro'), 'the level as running text reads it');
        self::assertSame('easy', self::in($placeholders, 'difficulty_label', 'en'));
        self::assertSame('30', $placeholders['group_size'], 'the most travellers');
        self::assertSame('3-4', $placeholders['stars'], 'the route\'s and the trip\'s own hotels');
        self::assertSame(['Senior Voyage'], $placeholders['tags']);
        self::assertSame(['Istanbul', 'Cappadocia', 'Pamukkale'], self::in($placeholders, 'route', 'ro'), 'the places in order, each once');
        self::assertSame(['Turcia'], self::in($placeholders, 'countries', 'ro'));
        self::assertSame(['Turkey'], self::in($placeholders, 'countries', 'en'));
        self::assertSame(['București', 'Cluj-Napoca', 'Iași'], self::in($placeholders, 'departure_cities', 'ro'), 'in the order of their first date, a past one left out');
        self::assertSame(['Bucharest', 'Cluj-Napoca', 'Iași'], self::in($placeholders, 'departure_cities', 'en'));
        self::assertSame(
            CircuitProductFactory::fullDescription('Istanbul & Cappadocia', "Ziua 1\nZiua 2"),
            $placeholders['description'],
            'the product\'s Full description from Sphinx: what an empty template keeps',
        );

        // The departures: the first date from today, the months a year ahead
        // (December 2027 is a year away), the lowest price as the store sells it.
        self::assertSame('29 aprilie 2027', self::in($placeholders, 'next_departure', 'ro'));
        self::assertSame('29 April 2027', self::in($placeholders, 'next_departure', 'en'));
        self::assertSame(['aprilie', 'mai', 'iunie'], self::in($placeholders, 'months', 'ro'));
        self::assertSame(['April', 'May', 'June'], self::in($placeholders, 'months', 'en'));
        self::assertSame(['1150', 'RON'], [$placeholders['min_price'], $placeholders['currency']], 'rounded');
        self::assertSame('2026', $placeholders['year']);
    }

    /** A circuit Sphinx tells little about leaves its placeholders empty, never a dangling word. */
    public function testWhatSphinxDoesNotGiveIsEmpty(): void
    {
        $placeholders = CircuitSeoPlaceholders::build(
            ['circuit_id' => '7', 'name' => 'Croaziera', 'duration_days' => '1', 'transport_type' => 'Cruise'],
            [],
            [],
            null,
            self::TODAY,
            self::translate(),
        );

        self::assertSame('1 zi', self::in($placeholders, 'duration', 'ro'), 'no nights given');
        self::assertSame('1 day', self::in($placeholders, 'duration', 'en'));
        self::assertSame('', $placeholders['nights']);
        self::assertSame('', self::in($placeholders, 'transport', 'ro'), 'a transport the page has no words for');
        self::assertSame('', self::in($placeholders, 'difficulty_label', 'ro'));
        self::assertSame(['', ''], [$placeholders['group_size'], $placeholders['stars']]);
        self::assertSame('', self::in($placeholders, 'next_departure', 'ro'));
        self::assertSame([], self::in($placeholders, 'months', 'ro'));
        self::assertSame([], self::in($placeholders, 'departure_cities', 'ro'));
        self::assertSame(['', ''], [$placeholders['min_price'], $placeholders['currency']]);
        self::assertSame('', $placeholders['description']);
        self::assertSame(
            '',
            self::in(CircuitSeoPlaceholders::build(['transport_type' => 'bus'], [], [], ['price' => 0.0, 'currency' => 'EUR'], self::TODAY, self::translate()), 'min_price', 'ro'),
            'a price of nothing is no price',
        );
        self::assertSame(
            'cu autocarul',
            self::in(CircuitSeoPlaceholders::build(['transport_type' => 'Bus'], [], [], null, self::TODAY, self::translate()), 'transport', 'ro'),
        );
    }

    public function testTheDurationTakesRomaniansPluralForms(): void
    {
        $forms = [];
        foreach ([1, 0, 2, 19, 20, 99, 100, 101, 119, 120] as $count) {
            $forms[$count] = CircuitSeoPlaceholders::pluralForm($count);
        }

        self::assertSame([
            1 => 'one', 0 => 'few', 2 => 'few', 19 => 'few', 20 => 'many', 99 => 'many',
            100 => 'many', 101 => 'few', 119 => 'few', 120 => 'many',
        ], $forms);
        $placeholders = CircuitSeoPlaceholders::build(['duration_days' => '21', 'duration_nights' => '20'], [], [], null, self::TODAY, self::translate());
        self::assertSame('21 de zile, 20 de nopți', self::in($placeholders, 'duration', 'ro'));
    }

    /** Every placeholder the page lists for the circuits is one the builder fills, and nothing else. */
    public function testThePageListsWhatTheBuilderFills(): void
    {
        $listed = [];
        foreach (SeoTemplateDefinitions::placeholders('circuits') as $items) {
            foreach ($items as $key => $label) {
                $listed[] = is_int($key) ? $label : $key;
            }
        }
        $built = array_keys(CircuitSeoPlaceholders::build(self::row(), [], [], null, self::TODAY, self::translate()));

        sort($listed);
        sort($built);
        self::assertSame($built, $listed);
    }

    public function testAStoredCircuitIsReadWithItsDeparturesAndThePriceTheStoreSells(): void
    {
        $nextMonth = date('Y-m-d', (int) strtotime('first day of next month'));
        DbStub::$getRow = static fn (string $query, mixed ...$params): array => str_contains($query, 'FROM ?:sphinx_circuits WHERE circuit_id = ?i') && $params[0] === 196
            ? self::row()
            : [];
        DbStub::$getFields = static fn (string $query, mixed ...$params): array => $params[0] === [10, 11] ? ['Turcia'] : [];
        $asked = [];
        $placeholders = new CircuitSeoPlaceholders(
            new CircuitRepository(),
            static function (array $circuitIds) use (&$asked, $nextMonth): array {
                $asked[] = $circuitIds;

                return ['196' => [
                    self::departure('202405', 'București', $nextMonth, 0.0),
                    self::departure('202405', 'București', $nextMonth, 1198.0),
                    self::departure('200586', 'Cluj-Napoca', $nextMonth, 1090.5),
                ]];
            },
            static fn (float $price, string $currency): array => ['price' => $price * 5, 'currency' => 'RON (' . $currency . ')'],
            self::translate(),
        );

        $circuit = $placeholders->forCircuit(196);

        self::assertSame([['196']], $asked);
        self::assertSame('Turcia Clasică', $circuit['name']);
        self::assertSame(['Turcia'], self::in($circuit, 'countries', 'ro'));
        self::assertSame(['București', 'Cluj-Napoca'], self::in($circuit, 'departure_cities', 'ro'));
        self::assertSame(['5453', 'RON (EUR)'], [$circuit['min_price'], $circuit['currency']], 'the lowest price above nothing, as the store sells it');
        self::assertSame([], $placeholders->forCircuit(7), 'a circuit that is not stored');
    }

    public function testAPageOfLinkedCircuitsReadsItsDeparturesOnce(): void
    {
        $query = '';
        DbStub::$getArray = static function (string $sql, mixed ...$params) use (&$query): array {
            $query = $sql;

            return [
                ['circuit_id' => '196', 'product_id' => '5012', 'name' => 'Turcia Clasică'] + self::row(),
                ['circuit_id' => '7', 'product_id' => '5020', 'name' => 'Croaziera', 'destination_ids' => ''],
            ];
        };
        $asked = [];
        $placeholders = new CircuitSeoPlaceholders(
            new CircuitRepository(),
            static function (array $circuitIds) use (&$asked): array {
                $asked[] = $circuitIds;

                return [];
            },
            static fn (float $price, string $currency): array => ['price' => $price, 'currency' => $currency],
            self::translate(),
        );

        $batch = $placeholders->linkedBatch(200, 200);

        self::assertSame([['196', '7']], $asked, 'one read for the page');
        self::assertSame([5012, 5020], array_column($batch, 'product_id'));
        self::assertSame(['196', '7'], array_column($batch, 'circuit_id'));
        self::assertSame(['Turcia Clasică', 'Croaziera'], array_column($batch, 'name'));
        self::assertSame('Croaziera', $batch[1]['placeholders']['name']);
        self::assertStringContainsString("WHERE product_id > 0 AND sync_status = 'active'", $query);

        DbStub::$getArray = static fn (): array => [];
        self::assertSame([], $placeholders->linkedBatch(400, 200));
        self::assertCount(1, $asked, 'no departures read for an empty page');
    }
}
