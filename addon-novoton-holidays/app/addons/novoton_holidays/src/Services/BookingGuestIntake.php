<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\GuestDataService;
use Tygh\Addons\TravelCore\Services\GuestFieldGaps;

/**
 * The guests a Novoton booking takes, from the booking form (add_to_cart)
 * or the edit form (update_booking): sanitized, parsed at the stay's check-in,
 * checked for the fields the form asked for, and each one's age the age
 * Novoton gets.
 *
 * - The fields: the guest row's title select and dates of birth, each behind
 *   its own switch (ConfigProvider::isGuestTitleShown/isGuestBirthDateShown).
 *   The browser already requires what it shows; this is the same rule for a
 *   page that skipped it (one cached before a switch was turned on).
 * - The age: Novoton's <Guests> carries an <Age>, and both the price check
 *   (BookedRooms) and the reservation (BookingRoomAssembler) read the guest's
 *   'age'. With a date of birth it is the age on the check-in date, adults and
 *   children alike, as the booking form's re-price works it out
 *   (booking-form.js, calculateAgeAtDate). The shared parser's own 'age' is
 *   the age today, which a birthday before check-in leaves a year short.
 *   Without one: the age the form sent (an adult's 30, a child's searched age).
 *
 * The title is kept, not sent: Novoton's request has no field for it.
 */
final class BookingGuestIntake
{
    /**
     * The parsed guests, or null when the booking cannot go on: the customer
     * has been told why (at check-in a child 18 or older, or an adult under
     * 18; or a field the form asked for left out) and goes back to the form.
     *
     * @param array<string, mixed> $request the posted form
     * @param string $checkIn the stay's check-in (Y-m-d); '' for the posted one
     * @return array<string, mixed>|null parseAndValidateGuests()'s result, 'guests_data' aged at check-in
     */
    public static function parse(array $request, SecurityServiceInterface $security, string $checkIn = ''): ?array
    {
        $raw = TypeCoerce::toStringMap($request['guests'] ?? null);
        $guests = $raw !== [] ? $security->sanitizeGuestData($raw) : [];
        $checkIn = $checkIn !== '' ? $checkIn : TypeCoerce::toString($request['check_in'] ?? '');

        $parsed = GuestDataService::parseAndValidateGuests($guests, $checkIn, 'novoton');
        if ($parsed === false) {
            return null; // the parser told the customer
        }
        $guestsData = TypeCoerce::toStringMap($parsed['guests_data'] ?? []);

        $dob = ConfigProvider::isGuestBirthDateShown();
        $gap = GuestFieldGaps::messageKey($guestsData, ConfigProvider::isGuestTitleShown(), $dob, $dob);
        if ($gap !== null) {
            fn_set_notification('E', __('error'), __($gap));

            return null;
        }

        $parsed['guests_data'] = self::agedAtCheckIn($guestsData, $checkIn);

        return $parsed;
    }

    /**
     * Back to the booking form of the same offer, as the guests left it to
     * be filled in again (BookingFormLink).
     *
     * @param array<string, mixed> $request the posted form
     */
    public static function formLink(array $request, int $productId): string
    {
        return BookingFormLink::back(
            $request,
            $productId,
            TypeCoerce::toString($request['children_ages'] ?? ''),
            BookedRooms::fromRequest($request, []),
            TypeCoerce::toFloat($request['total_price'] ?? 0),
        );
    }

    /**
     * Each guest with a date of birth, aged on the check-in date; the others
     * as they are. A check-in that is not a date leaves every age as it is.
     *
     * @param array<string, mixed> $guestsData parsed guests
     * @return array<string, mixed>
     */
    public static function agedAtCheckIn(array $guestsData, string $checkIn): array
    {
        $stay = \DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
        if ($stay === false || $stay->format('Y-m-d') !== $checkIn) {
            return $guestsData;
        }

        foreach ($guestsData as $key => $guest) {
            $birthday = is_array($guest) ? TypeCoerce::toString($guest['birthday'] ?? '') : '';
            $born = \DateTimeImmutable::createFromFormat('!Y-m-d', $birthday);
            if (!is_array($guest) || $born === false || $born->format('Y-m-d') !== $birthday || $born > $stay) {
                continue;
            }
            $guest['age'] = $born->diff($stay)->y;
            $guestsData[$key] = $guest;
        }

        return $guestsData;
    }
}
