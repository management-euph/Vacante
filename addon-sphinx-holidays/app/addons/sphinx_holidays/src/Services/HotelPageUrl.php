<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\SphinxHolidays\Providers\SphinxHotelProductProvider;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\ViewModels\BookingSidebarFactory;

/**
 * A Sphinx hotel's page with a stay on it, the one place its results show:
 * the page's booking engine reads the stay from the URL and searches again
 * (refresh=1 past the cache), the offers appearing under its bar. Where an
 * offer that is gone, a child's age corrected at booking and a request to
 * hear about alternatives lead back to. With no hotel product to show, the
 * home page.
 */
final class HotelPageUrl
{
    public const HOME = 'index.index';

    /**
     * The stay: check_in, check_out, adults, children (a count),
     * children_ages ("4,7"), rooms, rooms_data (the engine's JSON) and
     * refresh ("1": search past the cache).
     *
     * @param array<string, mixed> $stay
     */
    public static function forProduct(int $productId, array $stay): string
    {
        $url = BookingSidebarFactory::changeSelectionUrl($productId, [
            'check_in' => TypeCoerce::toString($stay['check_in'] ?? ''),
            'check_out' => TypeCoerce::toString($stay['check_out'] ?? ''),
            'adults' => TypeCoerce::toInt($stay['adults'] ?? 0),
            'children' => TypeCoerce::toInt($stay['children'] ?? 0),
            'children_ages' => TypeCoerce::toString($stay['children_ages'] ?? ''),
            'rooms' => TypeCoerce::toInt($stay['rooms'] ?? 1),
            'rooms_data' => self::roomsData($stay),
            'refresh' => TypeCoerce::toString($stay['refresh'] ?? ''),
        ]);

        return $url !== '' ? $url : self::HOME;
    }

    /**
     * The same for a Sphinx hotel id: its own product, looked up; the page's
     * when the hotel has none.
     *
     * @param array<string, mixed> $stay see forProduct()
     */
    public static function forHotel(string $hotelId, int $productId, array $stay): string
    {
        $own = (new SphinxHotelProductProvider())->productIdForHotelId($hotelId);

        return self::forProduct($own ?? max(0, $productId), $stay);
    }

    /**
     * The rooms as the engine reads them: the stay's own when they say who
     * stays in each room, else one room with the stay's guests; '' for
     * several rooms whose guests are not known (the totals stand alone).
     *
     * @param array<string, mixed> $stay
     */
    private static function roomsData(array $stay): string
    {
        $given = $stay['rooms_data'] ?? '';
        if (is_string($given) && $given !== '') {
            $decoded = json_decode($given, true);
            $rooms = is_array($decoded) ? BookingSidebarFactory::engineRoomsData(TypeCoerce::toRowList($decoded)) : '';
            if ($rooms !== '') {
                return $rooms;
            }
        }
        if (TypeCoerce::toInt($stay['rooms'] ?? 1) > 1) {
            return '';
        }
        $ages = TypeCoerce::toString($stay['children_ages'] ?? '');

        return BookingSidebarFactory::engineRoomsData([[
            'adults' => TypeCoerce::toInt($stay['adults'] ?? 0),
            'children' => TypeCoerce::toInt($stay['children'] ?? 0),
            'childrenAges' => $ages,
        ]]);
    }
}
