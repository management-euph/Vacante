<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\BookingChange;
use Tygh\Addons\TravelCore\Services\CheckoutContact;
use Tygh\Addons\TravelCore\Services\DepositCartLine;

/**
 * What the checkout page itself says of a travel booking, around the store's
 * own form (components/checkout_page.tpl, js/addons/travel_core/checkout-page.js):
 *
 *  - the booking's three steps, the first two done, each a way back when it
 *    is clear to which booking;
 *  - the first tourist's name for the contact, and as typed there;
 *  - what the order summary's "1 Product(s)" line is really for: a stay, a
 *    package or a circuit of so many nights (and whether only a deposit).
 *
 * A cart of several lines keeps the store's own words: one step back or one
 * stay would name only one of them.
 *
 * Pure: works on the cart's arrays.
 */
final class CheckoutPageFactory
{
    /**
     * @param array<array-key, mixed> $cartLines cart.products, keyed by cart id
     * @return array{
     *     offer_url: string,
     *     details_url: string,
     *     contact: array{first: string, last: string},
     *     stay: array{kind: string, nights: int, deposit: bool}|null
     * }|array{} empty without a travel booking in the cart
     */
    public static function build(array $cartLines): array
    {
        $bookings = [];
        foreach ($cartLines as $cartId => $line) {
            $line = TypeCoerce::toStringMap($line);
            if (BookingChange::bookingOf($line) !== '') {
                $bookings[(string) $cartId] = $line;
            }
        }
        if ($bookings === []) {
            return [];
        }

        $page = [
            'offer_url' => '',
            'details_url' => '',
            'contact' => CheckoutContact::ofCart($cartLines),
            'stay' => null,
        ];
        if (count($bookings) > 1 || count($cartLines) > 1) {
            return $page;
        }
        $cartId = (string) array_key_first($bookings);
        $line = $bookings[$cartId];
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        $nights = TypeCoerce::toInt($extra['nights'] ?? 0);
        if (TypeCoerce::toInt($line['product_id'] ?? 0) > 0) {
            $page['offer_url'] = BookingChange::startUrl($cartId);
        }
        $page['details_url'] = CartBookingCardFactory::editUrl($extra, $cartId);
        if ($nights > 0) {
            $page['stay'] = [
                'kind' => BookingChange::kindOf($line),
                'nights' => $nights,
                'deposit' => DepositCartLine::plan($line) !== null,
            ];
        }

        return $page;
    }
}
