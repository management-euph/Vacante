<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Builds the guest_prefill map the shared guest cards
 * (booking_guest_room_body.tpl) take: on the edit page the booking's own
 * guests, on a new booking those of the one being changed (forRooms()). Keys
 * match the input names exactly ("room{N}_{adult|child}_{i}" => last_name/first_name/dob/
 * title).
 *
 * One implementation for both providers' edit_booking controllers: the
 * stored guests_data arrives as a JSON string, a canonical keyed map or an
 * indexed row list — GuestDataNormalizer resolves the shape. A date of birth
 * comes out as the form's mask takes it, DD/MM/YYYY, however the provider
 * keeps it: a dob, a birthday (YYYY-MM-DD), or Eurosite's dob (YYYY-MM-DD).
 * The title is the stored code, or for a booking made before titles the one
 * its stored gender reads back as (Sphinx m/f, Eurosite B/F), so the select
 * comes back filled in.
 */
final class GuestPrefillBuilder
{
    /**
     * @param array<array-key, mixed>|string $guestsData Stored guests_data (JSON string or array)
     * @return array<string, array{last_name: string, first_name: string, dob: string, title: string}>
     */
    public static function build(array|string $guestsData): array
    {
        $prefill = [];
        foreach (self::guests($guestsData) as $key => $guest) {
            $dob = TypeCoerce::toString($guest['dob'] ?? '');
            if ($dob === '') {
                $birthday = TypeCoerce::toString($guest['birthday'] ?? '');
                if ($birthday !== '') {
                    $ts = strtotime($birthday);
                    if ($ts !== false && $ts !== 0) {
                        $dob = date('d/m/Y', $ts);
                    }
                }
            }

            // Left as YYYY-MM-DD, the form would refuse it on submit.
            $dob = (string) preg_replace('/^(\d{4})-(\d{2})-(\d{2})$/', '$3/$2/$1', $dob);

            $prefill[$key] = [
                'last_name' => TypeCoerce::toString($guest['last_name'] ?? ''),
                'first_name' => TypeCoerce::toString($guest['first_name'] ?? ''),
                'dob' => $dob,
                'title' => GuestTitle::ofGuest($guest, $key),
            ];
        }

        return $prefill;
    }

    /**
     * The ages the children were booked at, by input name: all there is to go
     * by where the form asks no date of birth (a switch of the add-on).
     *
     * @param array<array-key, mixed>|string $guestsData Stored guests_data (JSON string or array)
     * @return array<string, int>
     */
    public static function bookedAges(array|string $guestsData): array
    {
        $ages = [];
        foreach (self::guests($guestsData) as $key => $guest) {
            $age = $guest['declared_age'] ?? $guest['age'] ?? null;
            if (str_contains($key, '_child_') && is_numeric($age)) {
                $ages[$key] = (int) $age;
            }
        }

        return $ages;
    }

    /**
     * @param array<array-key, mixed>|string $guestsData
     * @return array<string, array<string, mixed>>
     */
    private static function guests(array|string $guestsData): array
    {
        // The normalizer's docblock says string-keyed, but it detects and
        // re-keys indexed row lists itself — route them through JSON so the
        // declared contract holds either way.
        $normalized = (new GuestDataNormalizer())->normalize(
            is_array($guestsData) ? (string) json_encode($guestsData) : $guestsData,
        );
        $guests = [];
        foreach ($normalized as $key => $guest) {
            if (is_array($guest)) {
                $guests[(string) $key] = TypeCoerce::toStringMap($guest);
            }
        }

        return $guests;
    }

    /**
     * The guests of a booking, for the form of another search. The adults
     * stay in their places. A child goes to the field of a child searched at
     * the age they have on the new check-in day, or a year off when none is:
     * a birthday between the two stays, which the form then says. A field no
     * child fits stays empty: a brother's date of birth there would be
     * booked, and priced, as this child's.
     *
     * @param array<string, array{last_name: string, first_name: string, dob: string, title: string}> $prefill build()
     * @param list<array<string, mixed>> $rooms the rooms searched, in the form's order, with childrenAges (or children_ages)
     * @param string $checkIn the new check-in day, Y-m-d
     * @param array<string, int> $bookedAges bookedAges(), for the children without a date of birth
     * @return array<string, array{last_name: string, first_name: string, dob: string, title: string}>
     */
    public static function forRooms(array $prefill, array $rooms, string $checkIn, array $bookedAges = []): array
    {
        $children = array_filter($prefill, static fn (string $key): bool => str_contains($key, '_child_'), ARRAY_FILTER_USE_KEY);
        $filled = array_diff_key($prefill, $children);
        $ages = [];
        foreach ($children as $key => $child) {
            $age = $child['dob'] === '' ? $bookedAges[$key] ?? null : self::ageOn($child['dob'], $checkIn);
            if ($age !== null) {
                $ages[$key] = $age;
            }
        }

        $fields = [];
        foreach ($rooms as $r => $room) {
            foreach (BookingChange::ages($room['childrenAges'] ?? $room['children_ages'] ?? null) as $c => $age) {
                $fields['room' . ($r + 1) . '_child_' . ($c + 1)] = (int) $age;
            }
        }

        foreach ([0, 1] as $yearsOff) {
            foreach (array_diff_key($fields, $filled) as $field => $searched) {
                $fits = array_keys(array_filter($ages, static fn (int $age): bool => abs($age - $searched) === $yearsOff));
                if ($fits !== []) {
                    // Of two that fit, the one who had this very place.
                    $child = in_array($field, $fits, true) ? $field : $fits[0];
                    $filled[$field] = $children[$child];
                    unset($ages[$child]);
                }
            }
        }

        return $filled;
    }

    /** Whole years on a day (Y-m-d) by a date of birth (DD/MM/YYYY); null when either is no date. */
    private static function ageOn(string $dob, string $day): ?int
    {
        $born = \DateTimeImmutable::createFromFormat('!d/m/Y', $dob);
        $on = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return $born !== false && $on !== false && $born <= $on ? $born->diff($on)->y : null;
    }
}
