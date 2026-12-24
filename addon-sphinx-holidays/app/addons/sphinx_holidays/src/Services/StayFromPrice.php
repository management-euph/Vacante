<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * A hotel's price for one exact stay, known without a live search: what a
 * live search found lately (LiveHotelPrices), else the offer Sphinx saved.
 * Shown as "from" while the live search runs, and on the nearby dates.
 *
 * For one room only: Sphinx takes several rooms as "any of these", so the
 * price would be one room's. The supplier's price, in the offer's currency,
 * no commission.
 *
 * @phpstan-import-type LivePrice from LiveHotelPrices
 */
class StayFromPrice
{
    public function __construct(
        private readonly SavedHotelOffers $saved,
        private readonly LiveHotelPrices $live = new LiveHotelPrices(),
    ) {
    }

    /**
     * The prices of a hotel's stays, in the dates' order, at most $most of
     * them; a date without a price is left out.
     *
     * @param list<string> $checkIns
     * @param array<array-key, mixed> $rooms the search's rooms (adults, children_ages)
     * @return array<string, LivePrice> check-in date => price
     *
     * @throws \RuntimeException when Sphinx refuses or does not answer
     */
    public function forStays(string $hotelId, array $checkIns, int $nights, array $rooms, int $most): array
    {
        $id = TypeCoerce::toInt($hotelId);
        if ($id <= 0 || $nights < 1 || $checkIns === [] || count($rooms) !== 1) {
            return [];
        }
        $live = LiveHotelPrices::isForTwo($rooms) ? $this->live->forHotel($hotelId, $nights) : [];
        $room = TypeCoerce::toStringMap(reset($rooms));

        $prices = [];
        foreach ($checkIns as $checkIn) {
            $offer = $live[$checkIn] ?? $this->saved->forStay(['hotel_ids' => [$id]], $checkIn, $nights, $room)['offers'][$id] ?? null;
            // 0: a live search found no room.
            if ($offer !== null && $offer['price'] > 0) {
                $prices[$checkIn] = ['price' => $offer['price'], 'currency' => $offer['currency']];
                if (count($prices) >= $most) {
                    break;
                }
            }
        }

        return $prices;
    }
}
