<?php

declare(strict_types=1);

/**
 * Travel Core — the booking pages' sidebar as the page shows it
 * (components/booking_sidebar.tpl, components/booking_steps.tpl).
 *
 * Every provider's controller builds its own BookingSidebarViewModel from
 * its own data and hands it here for what is the store's to say, the same
 * for all of them:
 *   $view->assign('travel_booking_sidebar', fn_travel_core_booking_sidebar_view($sidebar));
 *
 * @package TravelCore
 */

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\HotelLocationLine;
use Tygh\Addons\TravelCore\ViewModels\BookingSidebarViewModel;
use Tygh\Addons\TravelCore\ViewModels\CartBookingCardFactory;

defined('BOOTSTRAP') or die('Access denied');

/**
 * A product's name as the hotel page shows it, as plain text; '' without
 * one. Templates call it too, with whatever id their row has.
 */
function fn_travel_core_product_display_name(mixed $product_id): string
{
    $productId = TypeCoerce::toInt($product_id);

    return $productId > 0 && function_exists('fn_get_product_name')
        ? CartBookingCardFactory::plainName(fn_get_product_name($productId))
        : '';
}

/**
 * The sidebar's template array:
 *  - name: the product's, as on the hotel page and in the cart; the
 *    supplier's own ("ADMIRAL") only when there is no product;
 *  - copy_text: what a click on the address copies, the name in front;
 *  - change_url: on the edit page of a booking in the cart ($cart_id), the
 *    way that lets the new choice replace it (functions/booking_change.php).
 *
 * @param string $cart_id the edited booking's cart line; '' on a new booking's form
 * @return array<string, mixed>
 */
function fn_travel_core_booking_sidebar_view(BookingSidebarViewModel $sidebar, string $cart_id = ''): array
{
    $view = $sidebar->toViewArray();
    $name = fn_travel_core_product_display_name(TypeCoerce::toInt($view['product_id'] ?? 0));
    if ($name !== '') {
        $view['name'] = $name;
    }
    $view['copy_text'] = HotelLocationLine::withName(
        TypeCoerce::toString($view['name'] ?? ''),
        TypeCoerce::toString($view['location_line'] ?? ''),
    );
    $change = $cart_id !== '' ? fn_travel_core_booking_change_url($cart_id) : '';
    if ($change !== '') {
        $view['change_url'] = $change;
    }

    return $view;
}
