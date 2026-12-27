<?php

declare(strict_types=1);

/**
 * Travel Core — changing a booking that is already in the cart
 * (see Services\BookingChange for the rules).
 *
 * "Change your selection" on the checkout card and on the edit page opens
 * travel_change.start: the session remembers the cart line, the guest goes
 * to the hotel's page with the same dates and guests, and the booking stays
 * in the cart. There the page says a booking is being changed, with a way
 * back (travel_change.keep), and marks the room that is booked now. The next
 * booking any provider puts in the cart takes the old one's place
 * (fn_travel_core_booking_added). Opening the cart or the checkout without
 * choosing ends the change (controllers/frontend/checkout.pre.php).
 *
 * The session is read and written through $_SESSION, the authoritative
 * store (Helpers\SessionAccessor): cart ids are numeric keys.
 *
 * @package TravelCore
 */

use Tygh\Addons\TravelCore\Helpers\SessionAccessor;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\CurrentChoice;
use Tygh\Addons\TravelCore\Services\BookingChange;
use Tygh\Addons\TravelCore\Services\GuestPrefillBuilder;

defined('BOOTSTRAP') or die('Access denied');

/**
 * The session cart's lines, keyed by cart id.
 *
 * @return array<array-key, mixed>
 */
function fn_travel_core_cart_lines(): array
{
    $cart = $_SESSION['cart'] ?? null;

    return is_array($cart) && is_array($cart['products'] ?? null) ? $cart['products'] : [];
}

/**
 * Open a change for a cart line and return the hotel page to go to (a
 * dispatch, as controllers redirect); '' when the cart has no such booking,
 * and then nothing is remembered.
 */
function fn_travel_core_booking_change_start(string $cart_id): string
{
    $line = TypeCoerce::toStringMap(fn_travel_core_cart_lines()[$cart_id] ?? null);
    $marker = BookingChange::mark($line, $cart_id, time());
    if ($marker === []) {
        return '';
    }
    $url = BookingChange::returnUrl($line);
    if ($url === '') {
        return '';
    }
    $session = new SessionAccessor();
    $open = $session->get(BookingChange::SESSION_KEY);
    $session->set(BookingChange::SESSION_KEY, BookingChange::opened($open, $marker, fn_travel_core_cart_lines()));

    return $url;
}

/** The link behind "Change your selection" for a cart line; '' when it holds no booking. */
function fn_travel_core_booking_change_url(string $cart_id): string
{
    $line = TypeCoerce::toStringMap(fn_travel_core_cart_lines()[$cart_id] ?? null);

    return BookingChange::mark($line, $cart_id, time()) === [] ? '' : BookingChange::startUrl($cart_id);
}

/** Forget every open change: the bookings in the cart stay as they are. */
function fn_travel_core_booking_change_end(): void
{
    (new SessionAccessor())->unset(BookingChange::SESSION_KEY);
}

/**
 * The cart line being changed now; [] when none is (no change open, too old,
 * or the booking left the cart meanwhile).
 *
 * @param int $product_id the page's product, to tell two open changes apart; 0 for the one opened last
 * @return array<string, mixed>
 */
function fn_travel_core_booking_change_line(int $product_id = 0): array
{
    return BookingChange::currentLine(
        (new SessionAccessor())->get(BookingChange::SESSION_KEY),
        fn_travel_core_cart_lines(),
        time(),
        $product_id,
    );
}

/**
 * For the booking forms: the guests of the booking being changed, by input
 * name (GuestPrefillBuilder), so nobody types them again; [] without one.
 *
 * @param list<array<string, mixed>> $rooms the form's rooms in its order, each with childrenAges (or children_ages)
 * @param string $check_in the new booking's check-in or departure day, Y-m-d
 * @param int $product_id the form's product (fn_travel_core_booking_change_line)
 * @return array<string, array{last_name: string, first_name: string, dob: string, title: string}>
 */
function fn_travel_core_booking_change_guests(array $rooms, string $check_in, int $product_id = 0): array
{
    $guests = TypeCoerce::toStringMap(fn_travel_core_booking_change_line($product_id)['extra'] ?? null)['guests_data'] ?? null;
    if (!is_array($guests)) {
        $guests = TypeCoerce::toString($guests);
    }

    if ($guests === '' || $guests === []) {
        return [];
    }

    return GuestPrefillBuilder::forRooms(
        GuestPrefillBuilder::build($guests),
        $rooms,
        $check_in,
        GuestPrefillBuilder::bookedAges($guests),
    );
}

/**
 * For the hotel page's results: the option that is booked now, marked in a
 * RoomResultsBuilder view (Results\CurrentChoice). The view comes back as it
 * was when no booking is being changed, or this search is for another hotel,
 * other dates or other guests.
 *
 * @param array<string, mixed> $view RoomResultsBuilder::build()
 * @param array<string, mixed> $search what was searched: product_id, check_in, check_out, adults, children_ages, rooms
 * @return array<string, mixed>
 */
function fn_travel_core_mark_current_choice(array $view, array $search): array
{
    $line = fn_travel_core_booking_change_line(TypeCoerce::toInt($search['product_id'] ?? 0));

    return $line === [] ? $view : CurrentChoice::mark($view, $line, $search);
}

/**
 * The end of every provider's add-to-cart, once the new line is in the cart
 * and the cart is saved: when the guest was changing a booking, the new one
 * takes its place (the old line leaves the cart) and the notice says so;
 * else the provider's own notice.
 *
 * @param string $cart_id the new line's cart id
 * @param string $message the provider's notice, "your booking was added to the cart"
 */
function fn_travel_core_booking_added(string $cart_id, string $message): void
{
    fn_set_notification(
        'N',
        TypeCoerce::toString(__('notice')),
        fn_travel_core_booking_change_finish($cart_id) ? TypeCoerce::toString(__('travel_core.booking_changed')) : $message,
    );
}

/**
 * Let the new line take the place of the one being changed. False when no
 * change was open, when it is not certain which booking the guest meant
 * (BookingChange::endedBy), and when the new line is not in the cart (the
 * store would not sell it): the guest then keeps the bookings they had.
 */
function fn_travel_core_booking_change_finish(string $cart_id): bool
{
    $lines = fn_travel_core_cart_lines();
    $marker = BookingChange::endedBy((new SessionAccessor())->get(BookingChange::SESSION_KEY), $lines, $cart_id, time());
    if ($marker === []) {
        return false;
    }
    $replaced = BookingChange::replacedLine($marker, $lines, $cart_id, time());
    fn_travel_core_booking_change_end();
    if ($replaced === '') {
        return true;
    }

    // By reference into the live session: never through Tygh::$app['session'],
    // a frozen Pimple service.
    $cart = &$_SESSION['cart'];
    $auth = &$_SESSION['auth'];
    if (!is_array($auth)) {
        $auth = [];
    }
    if (is_array($cart) && is_array($cart['products'] ?? null)) {
        // CS-Cart's own removal: the line also leaves the cart's delivery groups.
        fn_delete_cart_product($cart, $replaced);
        fn_calculate_cart_content($cart, $auth, 'S', true, 'F', true);
        fn_save_cart_content($cart, TypeCoerce::toInt($auth['user_id'] ?? 0));
    }

    return true;
}
