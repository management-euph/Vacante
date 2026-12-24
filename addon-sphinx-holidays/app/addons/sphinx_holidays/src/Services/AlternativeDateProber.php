<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Probes nearby date windows when a hotel search comes back empty — the
 * sphinx counterpart of novoton's AlternativeDateSearcher UX ("try these
 * dates instead" links under the no-results message).
 *
 * Reads the offers Sphinx saves (SavedHotelOffers: one request per candidate
 * window, no cursor polling), fresh ones only, for the guests of the search.
 * Prices returned are RAW (the offer's currency, no commission) — callers
 * apply commission for display, like every other sphinx price path.
 */
class AlternativeDateProber
{
    /** Check-in shifts (days) probed around the requested date, in order. */
    public const array SHIFTS_DAYS = [-7, -3, 3, 7, 14];
    public const int MAX_ALTERNATIVES = 3;

    public function __construct(private readonly SavedHotelOffers $saved)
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
     * Only for one room: Sphinx takes several rooms as "any of these", so the
     * price would be one room's.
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
        $id = TypeCoerce::toInt($hotelId);
        if ($id <= 0 || count($rooms) !== 1) {
            return [];
        }
        $room = TypeCoerce::toStringMap(reset($rooms));

        $alternatives = [];
        foreach (self::candidateWindows($checkIn, $nights, $today) as $window) {
            $offer = $this->saved->forStay(['hotel_ids' => [$id]], $window['check_in'], $nights, $room)['offers'][$id] ?? null;
            if ($offer !== null) {
                $alternatives[] = $window + ['price' => $offer['price'], 'currency' => $offer['currency']];
            }
            if (count($alternatives) >= self::MAX_ALTERNATIVES) {
                break;
            }
        }

        return $alternatives;
    }
}
