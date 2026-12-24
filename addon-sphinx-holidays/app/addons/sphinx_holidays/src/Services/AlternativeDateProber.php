<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

/**
 * Probes nearby date windows when a hotel search comes back empty — the
 * sphinx counterpart of novoton's AlternativeDateSearcher UX ("try these
 * dates instead" links under the no-results message).
 *
 * Reads the prices known without a live search (StayFromPrice: what live
 * searches found lately, else the offers Sphinx saves, one request per
 * candidate window), fresh ones only, for the guests of the search.
 * Prices returned are RAW (the offer's currency, no commission) — callers
 * apply commission for display, like every other sphinx price path.
 */
class AlternativeDateProber
{
    /** Check-in shifts (days) probed around the requested date, in order. */
    public const array SHIFTS_DAYS = [-7, -3, 3, 7, 14];
    public const int MAX_ALTERNATIVES = 3;

    public function __construct(private readonly StayFromPrice $prices)
    {
    }

    /**
     * Shifted candidate windows; past check-ins are skipped, the original
     * window is never included.
     *
     * @return list<array{check_in: string, check_out: string}>
     */
    public static function candidateWindows(string $checkIn, int $nights, string $today = 'today'): array
    {
        $base = strtotime($checkIn);
        $todayTs = strtotime($today);
        if ($base === false || $todayTs === false || $nights < 1) {
            return [];
        }

        $windows = [];
        foreach (self::SHIFTS_DAYS as $shift) {
            $start = (int) strtotime("{$shift} days", $base);
            if ($start <= $todayTs) {
                continue;
            }
            $windows[] = [
                'check_in' => date('Y-m-d', $start),
                'check_out' => date('Y-m-d', (int) strtotime("+{$nights} days", $start)),
            ];
        }

        return $windows;
    }

    /**
     * Probe candidate windows for the hotel; stops after MAX_ALTERNATIVES hits.
     *
     * Only for one room (StayFromPrice).
     *
     * @param array<array-key, mixed> $rooms the search's rooms (adults, children_ages)
     * @param string $today Clock floor for candidate windows — injectable so
     *                      tests stay deterministic as the real date moves.
     * @return list<array{check_in: string, check_out: string, price: float, currency: string}>
     *
     * @throws \RuntimeException when Sphinx refuses or does not answer
     */
    public function probe(string $hotelId, string $checkIn, int $nights, array $rooms, string $today = 'today'): array
    {
        $windows = array_column(self::candidateWindows($checkIn, $nights, $today), null, 'check_in');
        $alternatives = [];
        foreach ($this->prices->forStays($hotelId, array_keys($windows), $nights, $rooms, self::MAX_ALTERNATIVES) as $date => $price) {
            $alternatives[] = $windows[$date] + $price;
        }

        return $alternatives;
    }
}
