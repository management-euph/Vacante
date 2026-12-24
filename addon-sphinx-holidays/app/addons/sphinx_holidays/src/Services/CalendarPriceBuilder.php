<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

/**
 * Builds per-date "from" prices for the booking-engine calendar, the sphinx
 * counterpart of novoton's CalendarPriceBuilder.
 *
 * Novoton computes calendar prices from locally stored priceinfo; sphinx has
 * no local price data, so this reads the offers Sphinx saves
 * (SavedHotelOffers), one check-in date at a time for every destination
 * together: a 60-day horizon costs 60 requests, plus one for every 500
 * hotels more on a date.
 *
 * Prices are stored RAW (the offer's own currency, no commission); the
 * storefront applies commission at read time, mirroring novoton's
 * raw-storage semantics.
 *
 * @phpstan-import-type SavedOffer from SavedHotelOffers
 */
class CalendarPriceBuilder
{
    public const int DEFAULT_DAYS_AHEAD = 60;
    public const int DEFAULT_NIGHTS = 7;

    /** Destinations asked about in one request. */
    private const int DESTINATIONS_PER_REQUEST = 400;

    public function __construct(private readonly SavedHotelOffers $saved)
    {
    }

    /**
     * Check-in dates from tomorrow to +$daysAhead.
     *
     * @return list<string>
     */
    public static function checkInDates(int $daysAhead, string $fromDate = 'today'): array
    {
        $base = strtotime($fromDate);
        if ($base === false) {
            return [];
        }
        $dates = [];
        for ($offset = 1; $offset <= $daysAhead; $offset++) {
            // Calendar days, not 86400 s: the clocks change in the horizon.
            $dates[] = date('Y-m-d', (int) strtotime("+{$offset} days", $base));
        }

        return $dates;
    }

    /**
     * The hotels' fresh saved prices over the horizon: `prices` by hotel id
     * and check-in date, `outdated` counting the offers left out as too old.
     *
     * A date Sphinx did not answer for is in `failed`, and the next dates are
     * still asked. An HTTP 4xx ends the run: Sphinx would refuse the same
     * request for every date, or still gets too many from us.
     *
     * @param array<array-key, int> $hotels hotel id => destination id
     * @return array{prices: array<array-key, array<string, SavedOffer>>, outdated: int, failed: list<string>, error: string}
     */
    public function build(
        array $hotels,
        int $daysAhead = self::DEFAULT_DAYS_AHEAD,
        int $nights = self::DEFAULT_NIGHTS,
        string $fromDate = 'today',
    ): array {
        $result = ['prices' => [], 'outdated' => 0, 'failed' => [], 'error' => ''];
        $groups = array_chunk(array_values(array_unique($hotels)), self::DESTINATIONS_PER_REQUEST);

        foreach (self::checkInDates($daysAhead, $fromDate) as $checkIn) {
            try {
                foreach ($groups as $destinationIds) {
                    $stay = $this->saved->forStay(['destination_ids' => $destinationIds], $checkIn, $nights);
                    $result['outdated'] += $stay['outdated'];
                    foreach (array_intersect_key($stay['offers'], $hotels) as $hotelId => $offer) {
                        $result['prices'][$hotelId][$checkIn] = $offer;
                    }
                }
            } catch (\RuntimeException $e) {
                $result['failed'][] = $checkIn;
                $result['error'] = $e->getMessage();
                if ($e->getCode() >= 400 && $e->getCode() < 500) {
                    break;
                }
            }
        }

        return $result;
    }
}
