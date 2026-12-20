<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\HotelPageUrl;

/**
 * Where the results' "other dates" button leads and where a guest who asked
 * to hear about alternatives goes back to: the hotel's page with the stay,
 * which its booking engine reads from the URL and searches again. Each
 * room's own guests come along (rooms_data), as the engine sends them; with
 * no hotel product to show, the home page.
 */
final class HotelPageUrlTest extends TestCase
{
    /** @return array<string, string> */
    private static function query(string $url): array
    {
        self::assertStringStartsWith('products.view?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    public function testTheHotelPageSearchesTheStayAgainRoomByRoom(): void
    {
        $query = self::query(HotelPageUrl::forStay(112, [
            'check_in' => '2027-07-12',
            'check_out' => '2027-07-19',
            'adults' => 4,
            'children' => 1,
            'children_ages' => '7',
            'rooms' => 2,
            'rooms_data' => [
                ['adults' => 2, 'children' => 1, 'childrenAges' => [7]],
                ['adults' => 2, 'children' => 0, 'childrenAges' => []],
            ],
        ]));

        self::assertSame([
            'product_id' => '112',
            'check_in' => '2027-07-12',
            'check_out' => '2027-07-19',
            'adults' => '4',
            'children' => '1',
            'children_ages' => '7',
            'rooms' => '2',
            'rooms_data' => '[{"adults":2,"children":1,"childrenAges":[7]},{"adults":2,"children":0,"childrenAges":[]}]',
        ], $query);
    }

    public function testTheRoomsPostedAsJsonComeAlongToo(): void
    {
        // The alternatives form posts the rooms as the engine's JSON.
        $query = self::query(HotelPageUrl::forStay(112, [
            'check_in' => '2027-07-12',
            'check_out' => '2027-07-19',
            'adults' => 2,
            'rooms' => 1,
            'rooms_data' => '[{"adults":2,"children":1,"childrenAges":[13]}]',
        ]));

        self::assertSame('[{"adults":2,"children":1,"childrenAges":[13]}]', $query['rooms_data'] ?? null);
    }

    public function testRoomsThatDoNotSayWhoStaysLeaveTheTotalsAlone(): void
    {
        $query = self::query(HotelPageUrl::forStay(112, [
            'check_in' => '2027-07-12',
            'adults' => 3,
            'children' => 1,
            'rooms_data' => 'not json',
        ]));

        self::assertArrayNotHasKey('rooms_data', $query);
        self::assertSame(['3', '1'], [$query['adults'] ?? null, $query['children'] ?? null]);
    }

    public function testNoHotelProductMeansTheHomePage(): void
    {
        self::assertSame('index.index', HotelPageUrl::forStay(0, ['check_in' => '2027-07-12']));
        self::assertSame(HotelPageUrl::HOME, HotelPageUrl::forStay(-3, []));
    }
}
