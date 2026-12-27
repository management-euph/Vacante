<?php

declare(strict_types=1);

/**
 * Travel Core — changing a booking that is already in the cart
 * (functions/booking_change.php, Services\BookingChange).
 *
 * - start: "Change your selection" on the checkout card and the edit page.
 *   The session remembers the booking (cart_id) and the guest goes to the
 *   hotel's page with the same dates and guests. The booking stays in the
 *   cart until they choose another.
 * - keep: "Back to payment" on that page. The booking stays as it is.
 *
 * Nothing but the session's own cart is read, and nothing in it changes.
 *
 * @package TravelCore
 */

use Tygh\Addons\TravelCore\Helpers\RequestCoerce;

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

if ($mode === 'start') {
    $page = fn_travel_core_booking_change_start(RequestCoerce::string($_REQUEST, 'cart_id'));

    // An old link (the booking left the cart since): the cart as it is now.
    return [CONTROLLER_STATUS_REDIRECT, $page !== '' ? $page : 'checkout.cart'];
}

if ($mode === 'keep') {
    fn_travel_core_booking_change_end();

    return [CONTROLLER_STATUS_REDIRECT, 'checkout.checkout'];
}

return [CONTROLLER_STATUS_NO_PAGE];
