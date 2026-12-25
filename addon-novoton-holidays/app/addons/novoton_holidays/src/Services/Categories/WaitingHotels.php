<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

use Tygh\Addons\NovotonHolidays\Repository\HotelSearchRepositoryInterface;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;

/**
 * How many priced hotels (all of them with "Also add hotels without
 * prices") are waiting to become products in the destinations
 * sold: what the product runs would add once a root category is chosen. The
 * number the "no root category" warning shows.
 */
final class WaitingHotels
{
    /**
     * @param list<string> $countries the countries sold (ConfigProvider::getSelectedCountries())
     */
    public static function count(DestinationScope $scope, HotelSearchRepositoryInterface $hotels, array $countries): int
    {
        $waiting = 0;
        foreach (array_unique(array_map(strtoupper(...), $countries)) as $country) {
            $query = $scope->productQuery($country);
            if (!$query['skip']) {
                $waiting += $hotels->countUnlinkedWithPrices($country, $query['exclude'], $query['only'], $scope->addsHotelsWithoutPrices());
            }
        }

        return $waiting;
    }
}
