<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Everything the package routes (?:eurosite_package_routes) say about one
 * Eurosite hotel, for the admin product page's Packages tab (Travel Core's
 * PackageRoutesProviderInterface; docs/packages-features-seo-plan.md §5),
 * and about every hotel product at once, for the hotels' package features
 * (PackageFeatureSourceInterface, §3).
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
     * Every Eurosite hotel product with the routes to its city, for its
     * package features. A product made from several hotels takes the first.
     * The hotels of one city share one set of routes, built once, and the
     * sets are made one at a time. A product whose hotel is no longer synced,
     * or has no city, gets an empty set: its package features are cleared.
     *
     * @param string $today Y-m-d: earlier departure dates are gone
     * @param list<int> $nights the stays offered on each date (ConfigProvider::getPackageNights())
     * @param list<int>|null $productIds null: every hotel product
     *
     * @return iterable<array{product_ids: list<int>, routes: PackageRouteSet}>
     */
    public static function forProducts(string $today, array $nights, ?array $productIds = null): iterable
    {
        if ($productIds === []) {
            return;
        }
        // A list, not a map by city code: a numeric code would turn into an
        // int key.
        /** @var list<array{city: string, name: string}> $groups */
        $groups = [];
        /** @var array<int, list<int>> $products group => its hotel products */
        $products = [];
        /** @var array<string, int> $at city code (upper case) => its group */
        $at = [];
        $seen = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            "SELECT h.product_id, h.city_code, h.sync_status, COALESCE(ci.name, '') AS city_name
             FROM ?:eurosite_hotels h
             LEFT JOIN ?:eurosite_cities ci ON ci.city_code = h.city_code
             WHERE h.product_id > 0 ?p
             ORDER BY h.product_id, h.product_code",
            $productIds !== null ? db_quote(' AND h.product_id IN (?n)', $productIds) : '',
        )) as $hotel) {
            $productId = TypeCoerce::toInt($hotel['product_id'] ?? 0);
            if ($productId <= 0 || isset($seen[$productId])) {
                continue;
            }
            $seen[$productId] = true;
            $city = TypeCoerce::toString($hotel['sync_status'] ?? '') === 'active' ? TypeCoerce::toString($hotel['city_code'] ?? '') : '';
            $key = strtoupper($city);
            if (!isset($at[$key])) {
                $at[$key] = count($groups);
                $groups[] = ['city' => $city, 'name' => TypeCoerce::toString($hotel['city_name'] ?? '')];
            }
            $products[$at[$key]][] = $productId;
        }
        if ($groups === []) {
            return;
        }

        $syncedAt = TypeCoerce::toString(db_get_field('SELECT MAX(last_synced_at) FROM ?:eurosite_package_routes'));
        $cities = [];
        foreach ($groups as $group) {
            if ($group['city'] !== '') {
                $cities[] = $group['city'];
            }
        }
        /** @var array<string, list<array<string, mixed>>> $routesTo city code (upper case) => its routes */
        $routesTo = [];
        if ($cities !== []) {
            foreach (TypeCoerce::toRowList(db_get_array(
                'SELECT transport, dep_city_code, dep_city_name, city_code, city_name, dates_json
                 FROM ?:eurosite_package_routes WHERE city_code IN (?a)',
                $cities,
            )) as $route) {
                $routesTo[strtoupper(TypeCoerce::toString($route['city_code'] ?? ''))][] = $route;
            }
        }

        foreach ($groups as $i => $group) {
            yield [
                'product_ids' => $products[$i] ?? [],
                'routes' => $group['city'] === ''
                    ? new PackageRouteSet([], [], $syncedAt)
                    : self::build($group['city'], $group['name'], $routesTo[strtoupper($group['city'])] ?? [], $today, $nights, $syncedAt),
            ];
        }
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
