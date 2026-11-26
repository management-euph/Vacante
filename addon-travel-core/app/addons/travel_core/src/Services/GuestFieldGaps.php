<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The guest details a booking form asked for and a submission still lacks:
 * the server's side of the "required" the shared guest row puts on the title
 * select and the date of birth (components/booking_guest_room_body.tpl), for
 * a page that skipped the browser's check. Each provider asks it with the
 * fields its own form showed (its two settings, and what its supplier needs).
 *
 * Pure: it reads parsed guests (GuestDataService::parseAndValidateGuests'
 * guests_data) and answers with the first guest key that falls short.
 */
final class GuestFieldGaps
{
    /**
     * The first guest whose title is missing, or not one of its type's codes
     * (Services\GuestTitle): the key ("room1_child_2"), null when all have one.
     *
     * A form that shows the title select makes it required in the browser;
     * this is the server's side of that rule, for a page that skipped it.
     *
     * @param array<array-key, mixed> $guestsData parsed guests (parseAndValidateGuests' guests_data)
     */
    public static function firstMissingTitle(array $guestsData): ?string
    {
        foreach ($guestsData as $key => $guest) {
            $guest = is_array($guest) ? $guest : [];
            if (GuestTitle::normalize($guest['title'] ?? '', GuestTitle::typeOf($key, $guest)) === '') {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * What the customer is told when a submission lacks a field its form
     * asked for: the language key of the first gap, the title before the
     * date of birth (the row's own order), null when nothing is missing.
     * Each provider passes the fields its own form showed.
     *
     * @param array<array-key, mixed> $guestsData parsed guests (parseAndValidateGuests' guests_data)
     */
    public static function messageKey(array $guestsData, bool $title, bool $adultDob, bool $childDob): ?string
    {
        if ($title && self::firstMissingTitle($guestsData) !== null) {
            return 'travel_core.guest_title_missing';
        }
        if (self::firstMissingDob($guestsData, $adultDob, $childDob) !== null) {
            return 'travel_core.guest_birth_date_missing';
        }

        return null;
    }

    /**
     * The first adult (when $adults) or child (when $children) without a date
     * of birth: the key, null when every one asked has it. The date is the
     * shared parser's 'birthday', or 'dob' for a provider that parses its own
     * (Eurosite's BookingGuests keeps the date there, as Y-m-d).
     *
     * @param array<array-key, mixed> $guestsData parsed guests (parseAndValidateGuests' guests_data)
     */
    public static function firstMissingDob(array $guestsData, bool $adults, bool $children): ?string
    {
        foreach ($guestsData as $key => $guest) {
            $guest = is_array($guest) ? $guest : [];
            $asked = GuestTitle::typeOf($key, $guest) === 'child' ? $children : $adults;
            $date = trim(TypeCoerce::toString($guest['birthday'] ?? '')) ?: trim(TypeCoerce::toString($guest['dob'] ?? ''));
            if ($asked && $date === '') {
                return (string) $key;
            }
        }

        return null;
    }
}
