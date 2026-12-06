<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Providers;

use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\PackageDepartures;
use Tygh\Addons\Eurosite\Services\PackageHotelRoutes;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * A Eurosite hotel's package modes (board 16.2), from the package routes to
 * its city (PackageDepartures): its page gets "Cu autocarul" / "Cu avionul".
 * A city's dates come from eurosite_booking.package_dates, its offers from
 * eurosite_booking.package_quote.
 *
 * Its routes also fill the hotel product's Packages tab in the admin
 * (PackageHotelRoutes).
 */
final class EurositePackageModesProvider implements PackageModesProviderInterface, PackageRoutesProviderInterface
{
    #[\Override]
    public function packageModes(string $hotelId): array
    {
        return PackageDepartures::cities(
            PackageDepartures::forHotel(strtoupper(trim($hotelId)), date('Y-m-d'), ConfigProvider::getPackageNights()),
        );
    }

    #[\Override]
    public function packageRoutes(string $hotelId, string $today): PackageRouteSet
    {
        return PackageHotelRoutes::find(strtoupper(trim($hotelId)), $today, ConfigProvider::getPackageNights());
    }
}
