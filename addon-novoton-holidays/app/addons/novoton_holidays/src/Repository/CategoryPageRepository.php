<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Repository;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * What the Categories page reads besides the resolver: where the Novoton
 * products are now, and the hotels "Test a hotel" looks up.
 */
final class CategoryPageRepository
{
    /**
     * Every product linked to a Novoton hotel, with the hotel's place and the
     * product's main category (0 when it has none).
     *
     * @return list<array{product_id: int, country: string, resort: string, category_id: int}>
     */
    public function productPlaces(): array
    {
        $places = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            "SELECT h.product_id, h.country, h.city, pc.category_id
             FROM ?:novoton_hotels h
             INNER JOIN ?:products p ON p.product_id = h.product_id
             LEFT JOIN ?:products_categories pc ON pc.product_id = h.product_id AND pc.link_type = 'M'
             WHERE h.product_id > 0",
        )) as $row) {
            $places[] = [
                'product_id' => TypeCoerce::toInt($row['product_id'] ?? 0),
                'country' => mb_strtoupper(trim(TypeCoerce::toString($row['country'] ?? ''))),
                'resort' => trim(TypeCoerce::toString($row['city'] ?? '')),
                'category_id' => TypeCoerce::toInt($row['category_id'] ?? 0),
            ];
        }

        return $places;
    }

    /**
     * Hotels for "Test a hotel": by code (NVT10482 or 10482), else by a part
     * of the name.
     *
     * @return list<array{hotel_id: string, hotel_name: string, country: string, resort: string, product_id: int, category_id: int}>
     */
    public function findHotels(string $query, int $limit = 5): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        // p.product_id: 0 when the linked product no longer exists.
        $select = 'SELECT h.hotel_id, h.hotel_name, h.country, h.city, p.product_id, pc.category_id
             FROM ?:novoton_hotels h
             LEFT JOIN ?:products p ON p.product_id = h.product_id
             LEFT JOIN ?:products_categories pc ON pc.product_id = p.product_id AND pc.link_type = ?s';
        $rows = preg_match('/^(?:NVT)?\s*(\d+)$/i', $query, $m) === 1
            ? db_get_array($select . ' WHERE h.hotel_id = ?s LIMIT 1', 'M', $m[1])
            : db_get_array($select . ' WHERE h.hotel_name LIKE ?l ORDER BY h.hotel_name LIMIT ?i', 'M', '%' . $query . '%', max(1, $limit));

        $hotels = [];
        foreach (TypeCoerce::toRowList($rows) as $row) {
            $hotels[] = [
                'hotel_id' => TypeCoerce::toString($row['hotel_id'] ?? ''),
                'hotel_name' => TypeCoerce::toString($row['hotel_name'] ?? ''),
                'country' => mb_strtoupper(trim(TypeCoerce::toString($row['country'] ?? ''))),
                'resort' => trim(TypeCoerce::toString($row['city'] ?? '')),
                'product_id' => TypeCoerce::toInt($row['product_id'] ?? 0),
                'category_id' => TypeCoerce::toInt($row['category_id'] ?? 0),
            ];
        }

        return $hotels;
    }
}
