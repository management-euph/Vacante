<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Helpers\SessionAccessor;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Server-side snapshot of what a search offer said, keyed by a digest —
 * the sphinx OfferSnapshotStore idea on session storage (eurosite has no
 * provider cache table, and the flow is per-visitor anyway).
 *
 * The booking form and the room card's terms are reached by URL, so
 * nothing in those requests can be believed: prices, variant ids and
 * occupancy all come from a snapshot the server itself wrote at search
 * time. Only the fields below are kept, so a shape change upstream cannot
 * smuggle anything through.
 *
 * A search remembers what its hotel page's cards sell (DesignARates::shown),
 * all of it and no more: Eurosite answers with the whole destination's
 * offers (462 in Mamaia for one room, 2724 for two), and when the first 200
 * of those were remembered, the hotels after them showed no offers at all.
 * It replaces what its hotel had. The hotels searched before it keep theirs
 * while there is room (bounded memory), so that a second hotel opened in
 * another tab does not take away the first one's.
 */
final class OfferContextStore
{
    private const SESSION_KEY = 'eurosite_offers';

    /** How many offers are kept in all; the last search's are, even when they alone are more. */
    private const MAX_OFFERS = 200;

    /**
     * @param list<HotelOffer> $offers what the hotel's page sells, at their selling price (SellingPrice)
     * @param array{adults: int, children_ages: list<int>, rooms_occupancy?: list<array{adults: int, children_ages: list<int>}>} $occupancy
     * @param array<string, int> $cartProductIds hotel code => the product_id of the product page the
     *                                           guest searched from (BookingCartProduct: the cart line goes on it)
     */
    public static function remember(array $offers, array $occupancy, array $cartProductIds = []): void
    {
        $snapshots = [];
        $hotels = [];
        foreach ($offers as $offer) {
            // Stop sale: shown for information, never bookable, so it is not
            // kept — booking_form and add_to_cart only ever act on a snapshot.
            if (!$offer->isBookable()) {
                continue;
            }
            $hotels[$offer->productCode] = true;
            $snapshots[self::keyFor($offer)] = [
                'product_code' => $offer->productCode,
                'cart_product_id' => max(0, $cartProductIds[strtoupper($offer->productCode)] ?? 0),
                'product_name' => HotelName::clean($offer->productName),
                'country_code' => $offer->countryCode,
                'city_code' => $offer->cityCode,
                'city_name' => $offer->cityName,
                'check_in' => $offer->checkIn,
                'check_out' => $offer->checkOut,
                'variant_id' => $offer->variantId,
                'series_id' => $offer->seriesId,
                // What the guest pays, and what Eurosite charges us for it.
                'price' => $offer->price,
                'supplier_price' => $offer->supplierPrice,
                'old_price' => $offer->oldPrice(),
                'offer_description' => $offer->offerDescription,
                'category' => $offer->category,
                'currency' => $offer->currency,
                'offer_type' => $offer->offerType,
                'availability' => $offer->availability,
                'availability_code' => $offer->availabilityCode,
                'rooms' => $offer->rooms,
                'meals' => $offer->meals,
                'adults' => $occupancy['adults'],
                'children_ages' => $occupancy['children_ages'],
                // The guests of each room, in the order they were requested
                // (RoomOccupancy); offer rooms[i] answers rooms_occupancy[i].
                'rooms_occupancy' => $occupancy['rooms_occupancy'] ?? [[
                    'adults' => $occupancy['adults'],
                    'children_ages' => $occupancy['children_ages'],
                ]],
            ];
        }

        // Newest first, so that the hotels searched longest ago go first.
        $earlier = array_filter(
            SessionAccessor::getArray(self::SESSION_KEY),
            static fn (mixed $snapshot): bool => is_array($snapshot)
                && !isset($hotels[TypeCoerce::toString($snapshot['product_code'] ?? '')]),
        );
        SessionAccessor::setArray(
            self::SESSION_KEY,
            $snapshots + array_slice($earlier, 0, max(0, self::MAX_OFFERS - count($snapshots)), true),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $key): ?array
    {
        $snapshot = SessionAccessor::getArray(self::SESSION_KEY)[$key] ?? null;
        if (!is_array($snapshot) || $snapshot === []) {
            return null;
        }

        /** @var array<string, mixed> $snapshot */
        return $snapshot;
    }

    public static function keyFor(HotelOffer $offer): string
    {
        return md5(implode('|', [
            $offer->productCode,
            $offer->variantId,
            $offer->seriesId,
            $offer->checkIn,
            $offer->checkOut,
            (string) $offer->price,
        ]));
    }
}
