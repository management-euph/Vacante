<?php

declare(strict_types=1);

/**
 * Travel Core — the checkout page of a travel booking
 * (see ViewModels\CheckoutPageFactory, components/checkout_page.tpl).
 *
 * @package TravelCore
 */

use Tygh\Addons\TravelCore\ViewModels\CheckoutPageFactory;

defined('BOOTSTRAP') or die('Access denied');

/**
 * What components/checkout_page.tpl prints, once per answer: the hook that
 * includes it runs for every line of the order summary. [] the next times,
 * and for a cart without a travel booking.
 *
 * @return array<string, mixed>
 */
function fn_travel_core_checkout_page(): array
{
    static $printed = false;
    if ($printed) {
        return [];
    }
    $printed = true;

    return CheckoutPageFactory::build(fn_travel_core_cart_lines());
}
