<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Cron;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\DestinationPicker;

/**
 * How long a run took, as a jobs dashboard prints it: "33 s", "15 min 5 s",
 * "2 h 5 min". A log that said "905 s" made the admin do the sum; these read
 * at a glance and line up with the jobs card's own words.
 *
 * Seconds under a minute, minutes and seconds under an hour, hours and
 * minutes above it (a run that long is not timed to the second). A part that
 * is 0 is left out: "15 min", "2 h".
 *
 * The words are labels (travel_core.duration_*), so a pack can spell them its
 * own way.
 */
final class RunDuration
{
    /**
     * @param null|callable(string, array<string, int|string>): string $t a label with its placeholders filled (the
     *                                                                    admin's language when left out)
     */
    public static function words(int $seconds, ?callable $t = null): string
    {
        $t ??= static fn (string $key, array $params): string => DestinationPicker::plurals(TypeCoerce::toString(__($key, $params)));
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return $t('travel_core.duration_s', ['[s]' => $seconds]);
        }
        if ($seconds < 3600) {
            $minutes = intdiv($seconds, 60);
            $rest = $seconds % 60;

            return $rest === 0
                ? $t('travel_core.duration_min', ['[m]' => $minutes])
                : $t('travel_core.duration_min_s', ['[m]' => $minutes, '[s]' => $rest]);
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $minutes === 0
            ? $t('travel_core.duration_h', ['[h]' => $hours])
            : $t('travel_core.duration_h_min', ['[h]' => $hours, '[m]' => $minutes]);
    }
}
