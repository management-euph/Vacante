<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;

/**
 * A request for more rooms than the picker allows is refused before any API
 * call. (The hotel's location is its page's: the results are the room cards
 * under its search bar.)
 */
final class SearchLocationAndRoomLimitTest extends TestCase
{
    private static function search(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/controllers/frontend/eurosite_booking/search.php');
    }

    public function testTooManyRoomsAreRefusedBeforeTheApiIsAsked(): void
    {
        $search = self::search();

        self::assertStringContainsString("if (\$roomCount > ProviderRoomLimit::maxRooms('eurosite')) {", $search);
        self::assertLessThan(
            strpos($search, 'Container::getApi()->searchHotels('),
            strpos($search, "__('eurosite.too_many_rooms'"),
        );
    }
}
