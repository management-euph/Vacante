<?php

declare(strict_types=1);

/**
 * Travel Core — before the store's own checkout controller.
 *
 * The cart or the checkout page opens: a guest who was changing a booking
 * (functions/booking_change.php) came back without choosing another, so the
 * change ends and the next booking is added, not put in its place. So does
 * the page after an order: the booking is no longer in the cart to change.
 *
 * Pages only: what the checkout posts and reloads in the background is the
 * store's business.
 *
 * @package TravelCore
 */

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !defined('AJAX_REQUEST') && in_array($mode, ['cart', 'checkout', 'complete'], true)) {
    fn_travel_core_booking_change_end();
}
