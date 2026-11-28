<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\TravelConstants;

/**
 * The youngest an adult may be: 18 on the check-in date, for every provider
 * (Novoton, Sphinx, Eurosite). A younger traveller is booked as a child,
 * with their age; a child must still be under 18 then (GuestDataService).
 *
 * Judged only where the age at check-in is known: a guest with a date of
 * birth, and a check-in that is a date. The shared parser and Eurosite's
 * own list both fit (its guests keep the date as 'dob', Y-m-d).
 *
 * Pure: no CS-Cart, no clock.
 */
final class AdultAge
{
    /** One year past the oldest child. */
    public const int MINIMUM = TravelConstants::MAX_CHILD_AGE + 1;

    /**
     * The first adult younger than 18 on the check-in date: the guest's key,
     * null when there is none.
     *
     * @param array<array-key, mixed> $guests parsed guests: the shared parser's guests_data ('birthday') or a provider's own list ('dob')
     * @param string $checkIn the stay's check-in, Y-m-d (a time after it is ignored)
     */
    public static function firstUnderage(array $guests, string $checkIn): int|string|null
    {
        $stay = self::date(substr(trim($checkIn), 0, 10));
        if ($stay === null) {
            return null;
        }

        foreach ($guests as $key => $guest) {
            $guest = is_array($guest) ? $guest : [];
            if (GuestTitle::typeOf($key, $guest) !== 'adult') {
                continue;
            }
            $birthday = trim(TypeCoerce::toString($guest['birthday'] ?? '')) ?: trim(TypeCoerce::toString($guest['dob'] ?? ''));
            $born = self::date($birthday);
            if ($born !== null && $born <= $stay && $born->diff($stay)->y < self::MINIMUM) {
                return $key;
            }
        }

        return null;
    }

    /** A real calendar date written Y-m-d, else null. */
    private static function date(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
