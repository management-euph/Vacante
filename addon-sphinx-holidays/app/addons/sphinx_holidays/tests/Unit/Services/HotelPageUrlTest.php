<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Services\HotelPageUrl;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * Where an offer that is gone, a child's age corrected at booking and a
 * request to hear about alternatives lead back to: the hotel's page with the
 * stay on it, its booking engine searching again; the home page when there
 * is no hotel product to show.
 */
final class HotelPageUrlTest extends TestCase
{
    private const STAY = [
        'check_in' => '2027-07-10', 'check_out' => '2027-07-17',
        'adults' => 2, 'children' => 2, 'children_ages' => '4,7', 'rooms' => 1, 'refresh' => '1',
    ];

    protected function setUp(): void
    {
        DbStub::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** @return array<string, string> */
    private static function query(string $url): array
    {
        self::assertStringStartsWith('products.view?', $url);
        parse_str(substr($url, strlen('products.view?')), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    public function testOneRoomComesBackWithItsGuests(): void
    {
        self::assertSame([
            'product_id' => '112', 'check_in' => '2027-07-10', 'check_out' => '2027-07-17',
            'adults' => '2', 'children' => '2', 'children_ages' => '4,7', 'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":2,"childrenAges":[4,7]}]', 'refresh' => '1',
        ], self::query(HotelPageUrl::forProduct(112, self::STAY)));
    }

    public function testSeveralRoomsComeBackAsSearched(): void
    {
        $rooms = '[{"adults":2,"children":0,"childrenAges":[]},{"adults":1,"children":2,"childrenAges":[4,7]}]';
        $query = self::query(HotelPageUrl::forProduct(112, ['adults' => 3, 'rooms' => 2, 'rooms_data' => $rooms] + self::STAY));

        self::assertSame([$rooms, '2', '3'], [$query['rooms_data'], $query['rooms'], $query['adults']]);
    }

    public function testSeveralRoomsWithoutTheirGuestsKeepTheTotals(): void
    {
        $query = self::query(HotelPageUrl::forProduct(112, ['adults' => 4, 'rooms' => 2, 'rooms_data' => 'not json'] + self::STAY));

        self::assertArrayNotHasKey('rooms_data', $query, 'the engine shares the totals out');
        self::assertSame(['4', '2'], [$query['adults'], $query['rooms']]);
    }

    public function testNoSearchAgainWithoutRefresh(): void
    {
        self::assertArrayNotHasKey('refresh', self::query(HotelPageUrl::forProduct(112, ['refresh' => ''] + self::STAY)));
    }

    public function testNoProductIsTheHomePage(): void
    {
        self::assertSame(HotelPageUrl::HOME, HotelPageUrl::forProduct(0, self::STAY));
        self::assertSame(HotelPageUrl::HOME, HotelPageUrl::forProduct(-5, self::STAY));
    }

    public function testAHotelLeadsToItsOwnProduct(): void
    {
        $asked = [];
        DbStub::$getField = static function (string $sql, mixed ...$args) use (&$asked) {
            $asked[] = $args;

            return $args[0] === '59833' ? '340' : null;
        };

        self::assertSame('340', self::query(HotelPageUrl::forHotel('59833', 112, self::STAY))['product_id'], 'the hotel\'s own product');
        self::assertSame('112', self::query(HotelPageUrl::forHotel('11111', 112, self::STAY))['product_id'], 'no product of its own: the page\'s');
        self::assertSame(HotelPageUrl::HOME, HotelPageUrl::forHotel('11111', 0, self::STAY));
        self::assertSame([['59833'], ['11111'], ['11111']], $asked);
    }
}
