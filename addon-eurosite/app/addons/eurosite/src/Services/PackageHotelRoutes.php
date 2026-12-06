<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Everything the package routes (?:eurosite_package_routes) say about one
 * Eurosite hotel, for the admin product page's Packages tab (Travel Core's
 * PackageRoutesProviderInterface; docs/packages-features-seo-plan.md §5).
 *
 * As on the hotel's page (PackageDepartures::forHotel()), a route goes to a
 * city, so the one place looked at is the hotel's city; each date offers
 * the stays the store chose ("Packages: nights offered"). Every route to the
 * city is listed, even one whose dates have all passed. No API call.
 */
final class PackageHotelRoutes
{
    /**
     * @param string $productCode the Eurosite hotel's product code (HotelSeoData::$hotelId)
     * @param string $today Y-m-d: earlier departure dates are gone
     * @param list<int> $nights the stays offered on each date (ConfigProvider::getPackageNights())
     */
    public static function find(string $productCode, string $today, array $nights): PackageRouteSet
    {
        $syncedAt = TypeCoerce::toString(db_get_field('SELECT MAX(last_synced_at) FROM ?:eurosite_package_routes'));
        $hotel = TypeCoerce::toStringMap(db_get_row(
            "SELECT h.city_code, COALESCE(ci.name, '') AS city_name
             FROM ?:eurosite_hotels h
             LEFT JOIN ?:eurosite_cities ci ON ci.city_code = h.city_code
             WHERE h.product_code = ?s AND h.sync_status = 'active' AND h.product_id > 0
             LIMIT 1",
            $productCode,
        ));
        $cityCode = TypeCoerce::toString($hotel['city_code'] ?? '');
        if ($cityCode === '') {
            return new PackageRouteSet([], [], $syncedAt);
        }

        return self::build(
            $cityCode,
            TypeCoerce::toString($hotel['city_name'] ?? ''),
            TypeCoerce::toRowList(db_get_array(
                'SELECT transport, dep_city_code, dep_city_name, city_name, dates_json
                 FROM ?:eurosite_package_routes WHERE city_code = ?s',
                $cityCode,
            )),
            $today,
            $nights,
            $syncedAt,
        );
    }

    /**
     * The routes as the tab lists them: one per saved route (a transport and
     * a departure city), with its dates from $today on. A transport the
     * hotel's page does not offer is left out, as PackageDepartures::group()
     * does.
     *
     * @param string $cityCode the hotel's city
     * @param string $cityName its name ('' when the cities sync has none)
     * @param list<array<string, mixed>> $routes rows of ?:eurosite_package_routes to the city
     * @param list<int> $nights the stays offered on each date
     * @param string $syncedAt when the routes were last synced ('' before the first sync)
     */
    public static function build(string $cityCode, string $cityName, array $routes, string $today, array $nights, string $syncedAt): PackageRouteSet
    {
        $stays = array_values(array_unique(array_filter($nights, static fn (int $length): bool => $length > 0)));
        sort($stays);

        // The city as the cities sync names it, else as its routes do.
        foreach ($routes as $named) {
            if ($cityName !== '') {
                break;
            }
            $cityName = TypeCoerce::toString($named['city_name'] ?? '');
        }

        $list = [];
        foreach ($routes as $route) {
            $transport = PackageDepartures::TRANSPORTS[TypeCoerce::toString($route['transport'] ?? '')] ?? '';
            $code = strtoupper(TypeCoerce::toString($route['dep_city_code'] ?? ''));
            if ($transport === '' || $code === '') {
                continue;
            }
            $list[] = new PackageRoute(
                transport: $transport,
                fromName: TypeCoerce::toString($route['dep_city_name'] ?? ''),
                fromCode: $code,
                toName: $cityName,
                toCode: $cityCode,
                nights: $stays,
                dates: self::datesAhead(TypeCoerce::toString($route['dates_json'] ?? ''), $today),
            );
        }

        return new PackageRouteSet(
            [['name' => $cityName !== '' ? $cityName : $cityCode, 'type' => 'city', 'routes' => count($list)]],
            $list,
            $syncedAt,
        );
    }

    /**
     * A route's departure dates from $today on, in order (its dates_json).
     *
     * @return list<string>
     */
    private static function datesAhead(string $json, string $today): array
    {
        $decoded = json_decode($json, true);
        $dates = [];
        foreach (TypeCoerce::toStringList(is_array($decoded) ? $decoded : []) as $date) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date >= $today) {
                $dates[] = $date;
            }
        }
        $dates = array_values(array_unique($dates));
        sort($dates);

        return $dates;
    }
}
