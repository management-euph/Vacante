<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Contracts\PlaceRegionSourceInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The region of each city in Sphinx's destination list, where every city
 * hangs directly off its region. The list has every town of a country, so a
 * name can be there several times, in different regions; the coordinates tell
 * them apart.
 */
final class SphinxPlaceRegions implements PlaceRegionSourceInterface
{
    #[\Override]
    public function provider(): string
    {
        return 'sphinx';
    }

    #[\Override]
    public function citiesOf(string $countryCode): array
    {
        return array_map(
            static fn (array $row): array => [
                'city' => TypeCoerce::toString($row['city'] ?? ''),
                'region' => TypeCoerce::toString($row['region'] ?? ''),
                'hotels' => 0,
                'latitude' => isset($row['latitude']) ? TypeCoerce::toFloat($row['latitude']) : null,
                'longitude' => isset($row['longitude']) ? TypeCoerce::toFloat($row['longitude']) : null,
            ],
            TypeCoerce::toRowList(db_get_array(
                "SELECT c.name AS city, r.name AS region, c.latitude, c.longitude
                 FROM ?:sphinx_destinations c
                 JOIN ?:sphinx_destinations r ON r.destination_id = c.parent_id AND r.type = 'region'
                 WHERE c.country_code = ?s AND c.type IN (?a)",
                $countryCode,
                HotelLocationResolver::CITY_LEVEL_TYPES,
            )),
        );
    }
}
