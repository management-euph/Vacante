<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\NovotonHolidays\Providers\NovotonHotelProductProvider;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\ViewModels\BookingSidebarFactory;

/**
 * A hotel's page with a stay on it, the one place its results show: the
 * page's booking engine reads the stay from the URL and searches again, the
 * offers appearing under its bar. Where the results' "other dates" button
 * leads, and where a guest who asked to hear about alternatives goes back
 * to. With no hotel product to show, the home page.
 */
final class HotelPageUrl
{
    public const HOME = 'index.index';

    /**
     * The stay: check_in, check_out, adults, children (a count),
     * children_ages ("4,7"), rooms and rooms_data (the rooms as rows or as
     * their JSON).
     *
     * @param array<string, mixed> $stay
     */
    public static function forStay(int $productId, array $stay): string
    {
        if ($productId <= 0) {
            return self::HOME;
        }
        $rooms = $stay['rooms_data'] ?? [];
        if (is_string($rooms)) {
            $rooms = json_decode($rooms, true);
        }

        return BookingSidebarFactory::changeSelectionUrl($productId, [
            'check_in' => TypeCoerce::toString($stay['check_in'] ?? ''),
            'check_out' => TypeCoerce::toString($stay['check_out'] ?? ''),
            'adults' => TypeCoerce::toInt($stay['adults'] ?? 0),
            'children' => TypeCoerce::toInt($stay['children'] ?? 0),
            'children_ages' => TypeCoerce::toString($stay['children_ages'] ?? ''),
            'rooms' => TypeCoerce::toInt($stay['rooms'] ?? 1),
            'rooms_data' => BookingSidebarFactory::engineRoomsData(TypeCoerce::toRowList($rooms)),
        ]);
    }

    /**
     * The same for a Novoton hotel id: its product, looked up, never taken
     * from the request.
     *
     * @param array<string, mixed> $stay see forStay()
     */
    public static function forHotel(string $hotelId, array $stay): string
    {
        return self::forStay((new NovotonHotelProductProvider())->productIdForHotelId($hotelId) ?? 0, $stay);
    }
}
