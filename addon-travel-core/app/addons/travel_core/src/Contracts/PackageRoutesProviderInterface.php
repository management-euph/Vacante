<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Contracts;

use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * The saved package routes that reach one hotel, for the admin product
 * page's read-only "Packages" tab (docs/packages-features-seo-plan.md §5).
 *
 * A provider's PackageModesProviderInterface implementation that also
 * implements this one gets the tab on its hotels' products
 * (TravelProviderRegistry::packageRoutes()). The hotel page's own contract
 * stays as it is: the tab needs more than the page's modes (where each
 * route goes, its stays, the routes with no date ahead, the places looked
 * at).
 */
interface PackageRoutesProviderInterface
{
    /**
     * Read from stored data: no API call. An empty set (no place, no route)
     * when the hotel is not one of this provider's or has no known place.
     *
     * @param string $hotelId the provider's hotel id (HotelSeoData::$hotelId)
     * @param string $today Y-m-d: earlier departure dates are gone
     */
    public function packageRoutes(string $hotelId, string $today): PackageRouteSet;
}
