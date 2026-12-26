<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The name the checkout offers for the contact: the booking's first tourist,
 * typed a page earlier. The page fills it in only where the contact name is
 * empty (js/addons/travel_core/checkout-page.js), as if the guest typed it:
 * which name fields a checkout shows, one or two, is the store's own layout.
 *
 * Pure: works on the cart's arrays.
 */
final class CheckoutContact
{
    /**
     * The booking's lead guest, an adult: the one marked as the holder, else
     * the first adult; empty strings when no adult has a name.
     *
     * @param array<string, mixed> $extra a cart line's
     * @return array{first: string, last: string}
     */
    public static function leadGuest(array $extra): array
    {
        $raw = $extra['guests_data'] ?? null;
        $guests = (new GuestDataNormalizer())->normalize(is_array($raw) ? (string) json_encode($raw) : TypeCoerce::toString($raw));
        $lead = ['first' => '', 'last' => ''];
        foreach ($guests as $guest) {
            $guest = TypeCoerce::toStringMap($guest);
            $name = [
                'first' => trim(TypeCoerce::toString($guest['first_name'] ?? '')),
                'last' => trim(TypeCoerce::toString($guest['last_name'] ?? '')),
            ];
            if ($name['first'] . $name['last'] === '' || strtolower(TypeCoerce::toString($guest['type'] ?? '')) === 'child') {
                continue;
            }
            if (!empty($guest['is_holder'])) {
                return $name;
            }
            if ($lead['first'] . $lead['last'] === '') {
                $lead = $name;
            }
        }

        return $lead;
    }

    /**
     * The lead guest of the first travel booking in the cart.
     *
     * @param array<array-key, mixed> $cartLines cart.products
     * @return array{first: string, last: string}
     */
    public static function ofCart(array $cartLines): array
    {
        foreach ($cartLines as $line) {
            $extra = TypeCoerce::toStringMap(TypeCoerce::toStringMap($line)['extra'] ?? null);
            if (empty($extra['travel_booking'])) {
                continue;
            }
            $lead = self::leadGuest($extra);
            if ($lead['first'] . $lead['last'] !== '') {
                return $lead;
            }
        }

        return ['first' => '', 'last' => ''];
    }
}
