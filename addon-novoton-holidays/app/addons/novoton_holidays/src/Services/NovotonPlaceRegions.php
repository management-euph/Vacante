<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\TravelCore\Contracts\PlaceRegionSourceInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The region of each city Novoton has hotels in, from the hotels themselves:
 * its hotel list names the region of every hotel, and a few hotels of a city
 * name another ("PAMPOROVO" is in Plovdiv 27 times and in Smolyan 12 times),
 * so each is counted.
 */
final class NovotonPlaceRegions implements PlaceRegionSourceInterface
{
    /** ISO country code => the name ?:novoton_hotels has (Constants::COUNTRIES). */
    public const array COUNTRIES = [
        'AL' => 'ALBANIA',
        'BG' => 'BULGARIA',
        'CY' => 'CYPRUS',
        'EG' => 'EGYPT',
        'FR' => 'FRANCE',
        'GR' => 'GREECE',
        'IT' => 'ITALY',
        'MV' => 'MALDIVES',
        'ES' => 'SPAIN',
        'TR' => 'TURKEY',
        'AE' => 'UNITED ARAB EMIRATES',
        'GB' => 'UNITED KINGDOM',
    ];

    #[\Override]
    public function provider(): string
    {
        return 'novoton';
    }

    #[\Override]
    public function citiesOf(string $countryCode): array
    {
        $country = self::COUNTRIES[$countryCode] ?? '';
        if ($country === '') {
            return [];
        }

        return array_map(
            static fn (array $row): array => [
                'city' => TypeCoerce::toString($row['city'] ?? ''),
                'region' => TypeCoerce::toString($row['region'] ?? ''),
                'hotels' => TypeCoerce::toInt($row['hotels'] ?? 0),
                'latitude' => null,
                'longitude' => null,
            ],
            TypeCoerce::toRowList(db_get_array(
                "SELECT city, region, COUNT(*) AS hotels FROM ?:novoton_hotels
                 WHERE country = ?s AND city <> '' AND region <> '' GROUP BY city, region",
                $country,
            )),
        );
    }
}
