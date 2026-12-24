<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Repository\LiveHotelPriceRepository;
use Tygh\Addons\SphinxHolidays\Services\LiveHotelPrices;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\SphinxHolidays\Services\StayFromPrice;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * The prices live searches bring anyway, kept for the calendar, "from" and
 * the nearby dates: which count, what a search without a hotel says about
 * it, and that they go before the offers Sphinx saves (often a dearer
 * room's: hotel 3615's was a King Suite of 3,810 EUR).
 */
#[CoversClass(LiveHotelPrices::class)]
#[CoversClass(LiveHotelPriceRepository::class)]
#[CoversClass(StayFromPrice::class)]
final class LiveHotelPricesTest extends TestCase
{
    private const int NOW = 1_798_000_000;
    private const array FOR_TWO = [['adults' => 2, 'children_ages' => []]];

    /** @var list<array{sql: string, params: list<mixed>}> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        DbStub::$query = function (string $sql, mixed ...$params): int {
            $this->queries[] = ['sql' => $sql, 'params' => array_values($params)];

            return 3;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    private static function prices(bool $immediateOnly = true): LiveHotelPrices
    {
        return new LiveHotelPrices(new LiveHotelPriceRepository(), static fn (): bool => $immediateOnly, static fn (): int => self::NOW);
    }

    /** @return array<string, mixed> an offer as hotels/results gives it */
    private static function offer(int $hotel, float $price, string $confirmation = 'immediate', string $currency = 'EUR', string $checkIn = '2027-07-05'): array
    {
        return ['offer_id' => 'o', 'hotel_id' => $hotel, 'check_in' => $checkIn, 'confirmation' => $confirmation, 'pricing' => ['selling_price' => $price, 'currency' => $currency]];
    }

    public function testEachHotelsCheapestOfferIsKept(): void
    {
        self::prices()->found([
            self::offer(3615, 3810.0),
            self::offer(3615, 1240.5),
            self::offer(3615, 990.0, 'on_request'),      // not sold by this store
            self::offer(3615, 1.0, 'immediate', 'RON'),   // another currency: not compared
            self::offer(3612, 700.0, 'immediate', 'eur'),
            self::offer(3612, 500.0, 'immediate', 'EUR', '2027-07-06'), // another date
            self::offer(3613, 0.0),
            self::offer(3614, 800.0, 'on_request'),
        ], '2027-07-05', 7, self::NOW - 30);

        self::assertCount(1, $this->queries);
        $at = date('Y-m-d H:i:s', self::NOW - 30);
        self::assertSame(['3615', '2027-07-05', 7, '1240.50', 'EUR', $at, '3612', '2027-07-05', 7, '700.00', 'EUR', $at], $this->queries[0]['params'], 'dated when the search started');
        self::assertStringContainsString('VALUES (?s, ?s, ?i, ?s, ?s, ?s), (?s, ?s, ?i, ?s, ?s, ?s) ON DUPLICATE KEY UPDATE', $this->queries[0]['sql']);
    }

    public function testAStoreThatSellsOnRequestKeepsThosePricesToo(): void
    {
        self::prices(false)->found([self::offer(3614, 800.0, 'on_request')], '2027-07-05', 7, self::NOW);

        self::assertSame('800.00', $this->queries[0]['params'][3]);
    }

    public function testNothingIsWrittenWithoutAPrice(): void
    {
        self::prices()->found([self::offer(3613, 0.0)], '2027-07-05', 7, self::NOW);
        self::prices()->ended(0, '2027-07-05', 7, self::NOW);

        self::assertSame([], $this->queries);
    }

    public function testAFinishedSearchSaysWhichHotelsHaveNoRoom(): void
    {
        self::prices()->ended(167551, '2027-07-05', 7, self::NOW);

        self::assertSame(['2027-07-05', 7, date('Y-m-d H:i:s', self::NOW), 167551], $this->queries[0]['params']);
        self::assertStringContainsString("h.sync_status = 'active' AND h.product_id > 0", $this->queries[0]['sql'], 'the hotels sold');
        self::assertStringContainsString("SELECT h.hotel_id, ?s, ?i, 0, '', ?s", $this->queries[0]['sql']);
    }

    public function testAMissingTableNeverBreaksTheSearch(): void
    {
        $logged = [];
        DbStub::$logEvent = static function (string $type, string $action, array $data) use (&$logged): void {
            $logged[] = $data['message'] ?? '';
        };
        DbStub::$query = static fn (): never => throw new \RuntimeException("Table 'sphinx_live_prices' doesn't exist");
        DbStub::$getArray = DbStub::$query;

        self::prices()->found([self::offer(1, 5.0)], '2027-07-05', 7, self::NOW);
        self::prices()->ended(5, '2027-07-05', 7, self::NOW);
        self::assertSame([], self::prices()->forHotel('1', 7));
        self::assertCount(3, $logged);
        self::assertSame("Sphinx live prices: Table 'sphinx_live_prices' doesn't exist", $logged[0]);
    }

    public function testPricesAreShownForTwoDaysAsTheSavedOnes(): void
    {
        $asked = [];
        DbStub::$getArray = static function (string $sql, mixed ...$params) use (&$asked): array {
            $asked = $params;

            return [['check_in' => '2027-07-05', 'price' => '1240.50', 'currency' => 'EUR'], ['check_in' => '2027-07-06', 'price' => '0.00', 'currency' => '']];
        };

        self::assertSame(
            ['2027-07-05' => ['price' => 1240.5, 'currency' => 'EUR'], '2027-07-06' => ['price' => 0.0, 'currency' => '']],
            self::prices()->forHotel('3615', 7),
        );
        $oldest = date('Y-m-d H:i:s', self::NOW - SavedHotelOffers::MAX_AGE_HOURS * 3600);
        self::assertSame(['3615', 7, $oldest, date('Y-m-d', self::NOW)], $asked);

        self::assertSame(3, self::prices()->forgetOld());
        self::assertSame([$oldest], $this->queries[0]['params']);
    }

    public function testOnlySearchesForTwoInOneRoomCount(): void
    {
        self::assertTrue(LiveHotelPrices::isForTwo(self::FOR_TWO));
        self::assertTrue(LiveHotelPrices::isForTwo([['adults' => '2']]));
        foreach ([[], [['adults' => 1]], [['adults' => 2, 'children_ages' => [7]]], [['adults' => 2], ['adults' => 2]]] as $rooms) {
            self::assertFalse(LiveHotelPrices::isForTwo($rooms));
        }
    }

    /**
     * @param array<string, array{price: float, currency: string}> $live
     * @param list<string> $asked filled with the dates asked of the saved offers
     */
    private function from(array $live, array &$asked): StayFromPrice
    {
        DbStub::$getArray = static function () use ($live): array {
            return array_map(static fn (string $date, array $price): array => ['check_in' => $date] + $price, array_keys($live), $live);
        };
        $saved = $this->createStub(SavedHotelOffers::class);
        $saved->method('forStay')->willReturnCallback(static function (array $where, string $checkIn) use (&$asked): array {
            $asked[] = $checkIn;

            return ['outdated' => 0, 'offers' => $checkIn === '2027-07-08' ? [] : [3615 => ['price' => 3810.0, 'currency' => 'EUR', 'updated_at' => '']]];
        });

        return new StayFromPrice($saved, self::prices());
    }

    public function testALiveSearchsPriceGoesBeforeTheSavedOffer(): void
    {
        $asked = [];
        $from = $this->from(['2027-07-05' => ['price' => 1240.5, 'currency' => 'EUR'], '2027-07-06' => ['price' => 0.0, 'currency' => '']], $asked);
        $dates = ['2027-07-05', '2027-07-06', '2027-07-07', '2027-07-08', '2027-07-09'];

        self::assertSame([
            '2027-07-05' => ['price' => 1240.5, 'currency' => 'EUR'],
            '2027-07-07' => ['price' => 3810.0, 'currency' => 'EUR'],
        ], $from->forStays('3615', $dates, 7, self::FOR_TWO, 2), 'the 6th has no room, whatever was saved');
        self::assertSame(['2027-07-07'], $asked, 'two found: no more asked');
    }

    public function testOtherGuestsHaveTheSavedOfferOnly(): void
    {
        $asked = [];
        $from = $this->from(['2027-07-05' => ['price' => 1240.5, 'currency' => 'EUR']], $asked);

        self::assertSame(3810.0, $from->forStays('3615', ['2027-07-05'], 7, [['adults' => 2, 'children_ages' => [7]]], 1)['2027-07-05']['price']);
        self::assertSame([], $from->forStays('3615', ['2027-07-05'], 7, [...self::FOR_TWO, ...self::FOR_TWO], 1), 'two rooms: the price would be one room\'s');
        self::assertSame([], $from->forStays('', ['2027-07-05'], 7, self::FOR_TWO, 1));
        self::assertSame(['2027-07-05'], $asked);
    }
}
