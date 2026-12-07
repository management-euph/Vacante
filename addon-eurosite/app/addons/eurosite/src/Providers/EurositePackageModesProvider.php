<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Providers;

use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\PackageDepartures;
use Tygh\Addons\Eurosite\Services\PackageHotelRoutes;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;

/**
 * A Eurosite hotel's package modes (board 16.2), from the package routes to
 * its city (PackageDepartures): its page gets "Cu autocarul" / "Cu avionul".
 * A city's dates come from eurosite_booking.package_dates, its offers from
 * eurosite_booking.package_quote.
 *
 * Its routes also fill the hotel product's Packages tab in the admin
 * (PackageHotelRoutes), and give the hotels' package features: every fact
 * but the airports, which Eurosite does not name.
 */
final class EurositePackageModesProvider implements PackageModesProviderInterface, PackageRoutesProviderInterface, PackageFeatureSourceInterface
{
    /** The name Eurosite registers with Travel Core (init.php). */
    public const string PROVIDER = 'eurosite';

    /** The package facts its routes cannot give. */
    private const array NO_FACTS = ['departure_airport', 'arrival_airport'];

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

    #[\Override]
    public function productRoutes(string $today, ?array $productIds = null): iterable
    {
        return PackageHotelRoutes::forProducts($today, ConfigProvider::getPackageNights(), $productIds);
    }

    #[\Override]
    public function packageFeatureFields(): array
    {
        return array_values(array_diff(PackageFeatureConfig::FIELDS, self::NO_FACTS));
    }
}
