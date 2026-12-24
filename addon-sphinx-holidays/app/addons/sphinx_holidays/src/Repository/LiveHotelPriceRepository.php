<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Repository;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\RowNarrowingTrait;

/**
 * sphinx_live_prices: the cheapest price a live search found for a hotel's
 * stay (two adults, one room), 0 when it found no room.
 *
 * One row per hotel, check-in date and nights. The latest search counts; a
 * search arrives in parts, and among its parts the cheapest price counts.
 */
class LiveHotelPriceRepository
{
    use RowNarrowingTrait;

    private const int CHUNK = 200;

    /** Whether the row already there stays: a later search's, or a cheaper price of this one. */
    private const string KEEP = '(?:sphinx_live_prices.seen_at > VALUES(seen_at) OR (?:sphinx_live_prices.seen_at = VALUES(seen_at)'
        . ' AND ?:sphinx_live_prices.price > 0 AND (VALUES(price) = 0 OR ?:sphinx_live_prices.price <= VALUES(price))))';

    /** `seen_at` last: MySQL sets the columns in order, and the others compare the old one. */
    private const string ON_DUPLICATE = ' ON DUPLICATE KEY UPDATE'
        . ' currency = IF(' . self::KEEP . ', ?:sphinx_live_prices.currency, VALUES(currency)),'
        . ' price = IF(' . self::KEEP . ', ?:sphinx_live_prices.price, VALUES(price)),'
        . ' seen_at = GREATEST(?:sphinx_live_prices.seen_at, VALUES(seen_at))';

    /**
     * @param array<array-key, array{price: float, currency: string}> $prices hotel id => its cheapest offer
     * @param string $seenAt when the search started, Y-m-d H:i:s
     */
    public function save(array $prices, string $checkIn, int $nights, string $seenAt): void
    {
        foreach (array_chunk($prices, self::CHUNK, true) as $chunk) {
            $params = [];
            foreach ($chunk as $hotelId => $offer) {
                array_push($params, (string) $hotelId, $checkIn, $nights, number_format($offer['price'], 2, '.', ''), $offer['currency'], $seenAt);
            }
            db_query(
                'INSERT INTO ?:sphinx_live_prices (hotel_id, check_in, nights, price, currency, seen_at) VALUES '
                . implode(', ', array_fill(0, count($chunk), '(?s, ?s, ?i, ?s, ?s, ?s)'))
                . self::ON_DUPLICATE,
                ...$params,
            );
        }
    }

    /** A search of the whole destination ended: its hotels with a product it did not name have no room. */
    public function markWithoutRooms(int $destinationId, string $checkIn, int $nights, string $seenAt): void
    {
        db_query(
            "INSERT INTO ?:sphinx_live_prices (hotel_id, check_in, nights, price, currency, seen_at)
             SELECT h.hotel_id, ?s, ?i, 0, '', ?s FROM ?:sphinx_hotels h
             WHERE h.destination_id = ?i AND h.sync_status = 'active' AND h.product_id > 0"
            . self::ON_DUPLICATE,
            $checkIn,
            $nights,
            $seenAt,
            $destinationId,
        );
    }

    /**
     * A hotel's prices of one length of stay seen since then.
     *
     * @return array<string, array{price: float, currency: string}> check-in date => price (0: no room)
     */
    public function forHotel(string $hotelId, int $nights, string $since, string $fromDate): array
    {
        $prices = [];
        foreach (self::asRowList(db_get_array(
            'SELECT check_in, price, currency FROM ?:sphinx_live_prices
             WHERE hotel_id = ?s AND nights = ?i AND seen_at >= ?s AND check_in >= ?s ORDER BY check_in',
            $hotelId,
            $nights,
            $since,
            $fromDate,
        )) as $row) {
            $prices[TypeCoerce::toString($row['check_in'] ?? '')] = [
                'price' => TypeCoerce::toFloat($row['price'] ?? 0),
                'currency' => TypeCoerce::toString($row['currency'] ?? ''),
            ];
        }

        return $prices;
    }

    /** @return int the rows removed */
    public function deleteBefore(string $seenAt): int
    {
        return TypeCoerce::toInt(db_query('DELETE FROM ?:sphinx_live_prices WHERE seen_at < ?s', $seenAt));
    }
}
