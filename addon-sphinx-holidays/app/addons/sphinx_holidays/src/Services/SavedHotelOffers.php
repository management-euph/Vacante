<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\SphinxHolidays\SphinxApi;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The hotel offers Sphinx saves (`POST /api/v1/cache/hotels`): one request
 * for many destinations, one saved offer per hotel. The only source allowed
 * for prices shown without a search: Sphinx's documentation asks not to
 * build price lists from its live searches.
 *
 * What the endpoint takes differs from the live search, and it refuses or
 * silently ignores the live search's fields: `destination_ids` (a list; a
 * single `destination_id` is ignored and every hotel comes back), `nights`
 * (a list), each room as text ("a,a,8" = two adults and a child of 8) and
 * `pagination.size`. There is no currency to ask for: each offer comes in
 * its own (`seller_price.currency`).
 *
 * Sphinx refreshes the list in its own time, and an old offer can be far
 * from today's price, so only offers it updated in the last MAX_AGE_HOURS
 * count, here and where the stored prices are shown (SphinxIndicativePrice).
 *
 * @phpstan-type SavedOffer array{price: float, currency: string, updated_at: string}
 */
class SavedHotelOffers
{
    public const int MAX_AGE_HOURS = 48;

    /** Two adults, no children: what the "from" prices are for. */
    public const array TWO_ADULTS = ['adults' => 2, 'children_ages' => []];

    private const int PAGE_SIZE = 500;

    /** A stop, should Sphinx ever repeat its last page. */
    private const int MAX_PAGES = 100;

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * @param SphinxApi $api Sphinx's API
     * @param (\Closure(): int)|null $clock the time now; tests pin it
     */
    public function __construct(private readonly SphinxApi $api, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * The request for one stay of one room.
     *
     * @param array<string, list<int>> $where `destination_ids` or `hotel_ids`
     * @param array<string, mixed> $room adults, children_ages (a live search's room)
     * @return array<string, mixed>
     */
    public static function request(array $where, string $checkIn, int $nights, array $room, int $page = 1): array
    {
        $guests = array_fill(0, max(1, TypeCoerce::toInt($room['adults'] ?? 0)), 'a');
        foreach (TypeCoerce::toList($room['children_ages'] ?? []) as $age) {
            $guests[] = (string) TypeCoerce::toInt($age);
        }

        return $where + [
            'check_in' => $checkIn,
            'nights' => [$nights],
            'occupancy' => [implode(',', $guests)],
            'pagination' => ['page' => $page, 'size' => self::PAGE_SIZE],
        ];
    }

    /**
     * Each hotel's fresh saved offer for a stay; `outdated` counts the
     * hotels whose offer is too old to use.
     *
     * @param array<string, list<int>> $where `destination_ids` or `hotel_ids`
     * @param array<string, mixed> $room adults, children_ages
     * @return array{offers: array<array-key, SavedOffer>, outdated: int} hotel id => offer
     *
     * @throws \RuntimeException when Sphinx refuses or does not answer; its code is the HTTP status
     */
    public function forStay(array $where, string $checkIn, int $nights, array $room = self::TWO_ADULTS): array
    {
        $offers = [];
        $outdated = [];
        $page = 1;
        do {
            $response = $this->api->cacheHotels(self::request($where, $checkIn, $nights, $room, $page));
            if ($response === null) {
                $client = $this->api->getHttpClient();
                throw new \RuntimeException($client->getLastError() ?: 'no answer', $client->getLastHttpCode());
            }
            $rows = TypeCoerce::toRowList($response['results'] ?? []);
            foreach ($rows as $row) {
                $hotelId = TypeCoerce::toString($row['id'] ?? '');
                $offer = self::offer($row);
                // Another stay's offer: a filter Sphinx ignored.
                if ($hotelId === '' || $offer === null || !self::isForStay($row, $checkIn, $nights)) {
                    continue;
                }
                if (!self::isFresh($offer['updated_at'], ($this->clock)())) {
                    $outdated[$hotelId] = true;
                    continue;
                }
                $offers[$hotelId] = self::cheaper($offers[$hotelId] ?? null, $offer);
            }
            $meta = TypeCoerce::toStringMap($response['meta'] ?? null);
            // `total` is the number of pages.
            $pages = TypeCoerce::toInt(TypeCoerce::toStringMap($meta['pagination'] ?? null)['total'] ?? 1);
        } while ($rows !== [] && $page++ < min($pages, self::MAX_PAGES));

        return ['offers' => $offers, 'outdated' => count(array_diff_key($outdated, $offers))];
    }

    /** Whether an offer Sphinx updated then may still be shown at $now. */
    public static function isFresh(string $updatedAt, int $now): bool
    {
        $updated = $updatedAt !== '' ? strtotime($updatedAt) : false;

        return $updated !== false && $updated >= $now - self::MAX_AGE_HOURS * 3600;
    }

    /**
     * A row's price for the whole stay, in its own currency; null without one.
     *
     * @param array<string, mixed> $row
     * @return SavedOffer|null
     */
    private static function offer(array $row): ?array
    {
        $seller = TypeCoerce::toStringMap($row['seller_price'] ?? null);
        $price = TypeCoerce::toFloat($seller['selling_price'] ?? 0);
        $currency = strtoupper(TypeCoerce::toString($seller['currency'] ?? ''));

        return $price > 0 && $currency !== ''
            ? ['price' => $price, 'currency' => $currency, 'updated_at' => TypeCoerce::toString($row['updated_at'] ?? '')]
            : null;
    }

    /** @param array<string, mixed> $row */
    private static function isForStay(array $row, string $checkIn, int $nights): bool
    {
        return TypeCoerce::toString($row['check_in'] ?? '') === $checkIn && TypeCoerce::toInt($row['nights'] ?? 0) === $nights;
    }

    /**
     * The lower of two offers of a hotel; the first when their currencies differ.
     *
     * @param SavedOffer|null $known
     * @param SavedOffer $other
     * @return SavedOffer
     */
    private static function cheaper(?array $known, array $other): array
    {
        return $known === null || ($other['currency'] === $known['currency'] && $other['price'] < $known['price']) ? $other : $known;
    }
}
