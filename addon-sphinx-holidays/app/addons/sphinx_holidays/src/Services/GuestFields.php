<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\GuestFieldGaps;

/**
 * The guest fields a Sphinx booking form asks for, by the booking's type
 * (CheckoutBookingBinder::bookingTypeOf: hotel, package, circuit), and the
 * server's side of their "required" for a page that skipped the browser's.
 *
 * The add-on's two switches (Booking form: guest details) decide what
 * Sphinx itself does not need:
 *   - the title select: packages and circuits always ask it, their book
 *     calls want each traveller's sex (m/f, which the title says); a hotel
 *     asks it when guest_title is on;
 *   - the dates of birth: every child's is always asked (Sphinx checks it
 *     against the age it priced); an adult's when guest_birth_date is on,
 *     else the book body sends the doc's default, 30 at check-in.
 *
 * A field shown is required: the edit page asks the same as the booking's
 * own form did, whichever template renders it.
 */
final class GuestFields
{
    private const array TITLE_REQUIRED = ['package', 'circuit'];

    public static function showsTitle(string $bookingType): bool
    {
        return in_array($bookingType, self::TITLE_REQUIRED, true) || ConfigProvider::isGuestTitleShown();
    }

    public static function showsAdultDob(): bool
    {
        return ConfigProvider::isGuestBirthDateShown();
    }

    /**
     * Whether a submission lacks a field its form asked for. When it does,
     * the customer has been told which (an error notification) and goes back
     * to the form.
     *
     * @param array<string, mixed> $parsedGuests CartService::parseGuests()' result
     */
    public static function missing(array $parsedGuests, string $bookingType): bool
    {
        $gap = GuestFieldGaps::messageKey(
            TypeCoerce::toStringMap($parsedGuests['guests_data'] ?? []),
            self::showsTitle($bookingType),
            self::showsAdultDob(),
            true,
        );
        if ($gap === null) {
            return false;
        }
        fn_set_notification('E', __('error'), __($gap));

        return true;
    }
}
