<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\ViewModels\SphinxBookingSidebarBuilder;
use Tygh\Addons\TravelCore\ViewModels\HotelHeaderFactory;

/**
 * "Change your selection" on Sphinx's booking form opens the hotel's page
 * with the search the offer came from. One offer may book several rooms at
 * one price: the form then has one row with everybody in it, and the page's
 * bar wants each room's own guests.
 */
final class SphinxBookingSidebarWayBackTest extends TestCase
{
    /**
     * @param array<string, mixed> $booking
     *
     * @return array<string, mixed> what the link's address says
     */
    private static function wayBack(array $booking): array
    {
        $sidebar = SphinxBookingSidebarBuilder::build(
            $booking + [
                'product_id' => 345,
                'num_rooms' => 1,
                'check_in' => '2027-07-10',
                'check_out' => '2027-07-17',
                'nights' => 7,
            ],
            HotelHeaderFactory::bare('ADMIRAL', 0, 345),
            null,
            '1.000,00 €',
        );
        self::assertStringStartsWith('products.view?', $sidebar->changeUrl);
        parse_str(substr($sidebar->changeUrl, strlen('products.view?')), $query);

        return $query;
    }

    public function testOneRoomGoesBackWithItsGuests(): void
    {
        $room = ['adults' => 2, 'children' => 1, 'childrenAges' => [7], 'room_name' => 'Twin Room with Sea View'];
        $booking = ['rooms_data' => [$room], 'adults' => 2, 'children' => 1, 'children_ages' => '7'];
        $expected = [
            'product_id' => '345',
            'check_in' => '2027-07-10',
            'check_out' => '2027-07-17',
            'adults' => '2',
            'children' => '1',
            'children_ages' => '7',
            'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":1,"childrenAges":[7]}]',
        ];

        self::assertSame($expected, self::wayBack($booking));
        // The search's own rooms say no more here; the form's row is what
        // Sphinx verified.
        $searched = [['adults' => 2, 'children' => 1, 'childrenAges' => [6]]];
        self::assertSame($expected, self::wayBack($booking + ['search_rooms' => $searched]));
    }

    public function testSeveralRoomsGoBackAsTheyWereSearched(): void
    {
        $everybody = ['adults' => 4, 'children' => 2, 'childrenAges' => [7, 9], 'room_name' => 'Double Room'];
        $searched = [
            ['adults' => 2, 'children' => 0, 'childrenAges' => []],
            ['adults' => 2, 'children' => 2, 'childrenAges' => [7, 9]],
        ];

        $query = self::wayBack([
            'rooms_data' => [$everybody],
            'search_rooms' => $searched,
            'adults' => 4,
            'children' => 2,
            'children_ages' => '7,9',
        ]);

        self::assertSame('2', $query['rooms']);
        self::assertSame(json_encode($searched), $query['rooms_data']);
        self::assertSame(['4', '2', '7,9'], [$query['adults'], $query['children'], $query['children_ages']]);
    }
}
