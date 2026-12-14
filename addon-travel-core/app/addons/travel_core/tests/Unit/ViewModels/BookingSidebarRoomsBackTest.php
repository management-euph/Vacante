<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\ViewModels\BookingSidebarFactory;

/**
 * The way back from a booking form to the hotel page's results ("Change
 * your selection", the steps bar's Offer step, "Back to the offer") carries
 * each room's own guests, in the shape the hotel page's booking engine reads
 * from its URL, so a search of several rooms comes back as it was searched.
 */
final class BookingSidebarRoomsBackTest extends TestCase
{
    public function testEveryRoomComesBackWithItsOwnGuests(): void
    {
        $rooms = BookingSidebarFactory::engineRoomsData([
            ['room_id' => 'DBL', 'adults' => 2, 'children' => 1, 'childrenAges' => [13]],
            ['room_id' => 'SGL', 'adults' => '1', 'children' => 0, 'childrenAges' => []],
        ]);

        self::assertSame('[{"adults":2,"children":1,"childrenAges":[13]},{"adults":1,"children":0,"childrenAges":[]}]', $rooms);

        $url = BookingSidebarFactory::changeSelectionUrl(11, [
            'check_in' => '2027-05-17',
            'check_out' => '2027-05-23',
            'adults' => 3,
            'children' => 1,
            'children_ages' => '13',
            'rooms' => 2,
            'rooms_data' => $rooms,
        ]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('products.view?product_id=11&', $url);
        self::assertSame($rooms, $query['rooms_data'] ?? null);
        self::assertSame('2', $query['rooms'] ?? null);
    }

    public function testAgesWrittenAsTextAreRead(): void
    {
        self::assertSame(
            '[{"adults":2,"children":2,"childrenAges":[4,7]}]',
            BookingSidebarFactory::engineRoomsData([['adults' => 2, 'children' => 2, 'children_ages' => '4, 7']]),
        );
    }

    public function testARoomThatDoesNotSayWhoStaysLeavesTheTotalsAlone(): void
    {
        // A child without an age, a room without adults, nothing at all
        self::assertSame('', BookingSidebarFactory::engineRoomsData([['adults' => 2, 'children' => 2, 'childrenAges' => [4]]]));
        self::assertSame('', BookingSidebarFactory::engineRoomsData([['adults' => 0, 'children' => 0]]));
        self::assertSame('', BookingSidebarFactory::engineRoomsData([['adults' => 2, 'children' => 1, 'childrenAges' => ['x']]]));
        self::assertSame('', BookingSidebarFactory::engineRoomsData([]));

        // And the link then has no rooms_data at all
        $url = BookingSidebarFactory::changeSelectionUrl(11, ['check_in' => '2027-05-17', 'rooms_data' => '']);
        self::assertStringNotContainsString('rooms_data', $url);
    }
}
