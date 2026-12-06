<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Providers;

use Tygh\Addons\SphinxHolidays\Services\PackageDepartures;
use Tygh\Addons\SphinxHolidays\Services\PackageHotelRoutes;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;

/**
 * A Sphinx hotel's package modes (board 16.2), from the saved routes
 * (PackageDepartures): its page gets "Cu autocarul" / "Cu avionul". A
 * city's dates come from sphinx_booking.package_dates, its offers from
 * sphinx_booking.package_quote.
 *
 * Its routes also fill the hotel product's Packages tab in the admin
 * (PackageHotelRoutes), and give the hotels' package features: every fact,
 * a flight's airports included.
 */
final class SphinxPackageModesProvider implements PackageModesProviderInterface, PackageRoutesProviderInterface, PackageFeatureSourceInterface
{
    /** The name Sphinx registers with Travel Core (init.php). */
    public const string PROVIDER = 'sphinx';

    #[\Override]
    public function packageModes(string $hotelId): array
    {
        return PackageDepartures::cities(PackageDepartures::forHotel($hotelId, date('Y-m-d')));
    }

    #[\Override]
    public function packageRoutes(string $hotelId, string $today): PackageRouteSet
    {
        return PackageHotelRoutes::find($hotelId, $today);
    }

    #[\Override]
    public function productRoutes(string $today, ?array $productIds = null): iterable
    {
        return PackageHotelRoutes::forProducts($today, $productIds);
    }

    #[\Override]
    public function packageFeatureFields(): array
    {
        return PackageFeatureConfig::FIELDS;
    }
}
