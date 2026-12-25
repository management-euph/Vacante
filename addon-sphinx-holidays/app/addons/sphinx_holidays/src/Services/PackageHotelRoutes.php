<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Everything the saved routes (?:sphinx_package_routes) say about one hotel,
 * for the admin product page's Packages tab (Travel Core's
 * PackageRoutesProviderInterface; docs/packages-features-seo-plan.md §5),
 * and about every hotel product at once, for the hotels' package features
 * (PackageFeatureSourceInterface, §3).
 *
 * The places are the ones the hotel's page looks routes up for
 * (PackageDepartures::forHotel()): the hotel's destination, then each one
 * above it. The routes listed are the ones that reach the hotel, as its page
 * takes them (PackageDepartures::reaching()), even one whose dates have all
 * passed, so the tab can say why a hotel is accommodation only. No API call.
 */
final class PackageHotelRoutes
{
    /**
     * @param string $hotelId the Sphinx hotel id
     * @param string $today Y-m-d: earlier departure dates are gone
     */
    public static function find(string $hotelId, string $today): PackageRouteSet
    {
        $syncedAt = TypeCoerce::toString(db_get_field('SELECT MAX(last_synced_at) FROM ?:sphinx_package_routes'));
        $chain = PackageDepartures::chain(TypeCoerce::toInt(db_get_field(
            "SELECT destination_id FROM ?:sphinx_hotels WHERE hotel_id = ?s AND sync_status = 'active'",
            $hotelId,
        )));
        if ($chain === []) {
            return new PackageRouteSet([], [], $syncedAt);
        }
        $destinations = TypeCoerce::toRowList(db_get_array(
            'SELECT destination_id, name, type FROM ?:sphinx_destinations WHERE destination_id IN (?n)',
            $chain,
        ));
        $routes = TypeCoerce::toRowList(db_get_array(
            'SELECT transport_type, departure_name, departure_iata, arrival_id, arrival_name, arrival_iata, available_dates, duration
             FROM ?:sphinx_package_routes WHERE arrival_id IN (?n)',
            $chain,
        ));

        return self::build(
            $chain,
            $destinations,
            $routes,
            $routes !== [] ? PackageDepartures::sums(array_slice($chain, 1)) : [],
            $today,
            $syncedAt,
        );
    }

    /**
     * Every Sphinx hotel product with the routes that reach it, for its
     * package features. A product linked to several hotels takes the first,
     * as its page does (SphinxHotelProductProvider). The hotels of one
     * destination share one set of routes, built once, and the sets are made
     * one at a time. A product whose hotel is no longer synced, or that no
     * route reaches, gets an empty set: its package features are cleared.
     *
     * @param string $today Y-m-d: earlier departure dates are gone
     * @param list<int>|null $productIds null: every hotel product
     *
     * @return iterable<array{product_ids: list<int>, routes: PackageRouteSet}>
     */
    public static function forProducts(string $today, ?array $productIds = null): iterable
    {
        if ($productIds === []) {
            return;
        }
        /** @var array<int, list<int>> $byDestination destination (0: none) => its hotel products */
        $byDestination = [];
        $seen = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            'SELECT hotel_id, product_id, destination_id, sync_status FROM ?:sphinx_hotels
             WHERE product_id > 0 ?p ORDER BY product_id, hotel_id',
            $productIds !== null ? db_quote(' AND product_id IN (?n)', $productIds) : '',
        )) as $hotel) {
            $productId = TypeCoerce::toInt($hotel['product_id'] ?? 0);
            if ($productId <= 0 || isset($seen[$productId])) {
                continue;
            }
            $seen[$productId] = true;
            $active = TypeCoerce::toString($hotel['sync_status'] ?? '') === 'active';
            $byDestination[$active ? TypeCoerce::toInt($hotel['destination_id'] ?? 0) : 0][] = $productId;
        }
        if ($byDestination === []) {
            return;
        }

        $syncedAt = TypeCoerce::toString(db_get_field('SELECT MAX(last_synced_at) FROM ?:sphinx_package_routes'));
        $chains = PackageDepartures::chains(array_keys($byDestination));
        $places = array_values(array_unique(array_merge(...array_values($chains))));
        $named = [];
        $routesTo = [];
        $sums = [];
        if ($places !== []) {
            foreach (TypeCoerce::toRowList(db_get_array(
                'SELECT destination_id, name, type FROM ?:sphinx_destinations WHERE destination_id IN (?n)',
                $places,
            )) as $destination) {
                $named[TypeCoerce::toInt($destination['destination_id'] ?? 0)] = $destination;
            }
            foreach (TypeCoerce::toRowList(db_get_array(
                'SELECT transport_type, departure_name, departure_iata, arrival_id, arrival_name, arrival_iata, available_dates, duration
                 FROM ?:sphinx_package_routes WHERE arrival_id IN (?n)',
                $places,
            )) as $route) {
                $routesTo[TypeCoerce::toInt($route['arrival_id'] ?? 0)][] = $route;
            }
            if ($routesTo !== []) {
                $sums = PackageDepartures::sums($places);
            }
        }

        foreach ($byDestination as $destinationId => $products) {
            $chain = $chains[$destinationId] ?? [];
            $destinations = [];
            $routes = [];
            foreach ($chain as $placeId) {
                if (isset($named[$placeId])) {
                    $destinations[] = $named[$placeId];
                }
                array_push($routes, ...($routesTo[$placeId] ?? []));
            }
            yield [
                'product_ids' => $products,
                'routes' => $chain === []
                    ? new PackageRouteSet([], [], $syncedAt)
                    : self::build($chain, $destinations, $routes, $sums, $today, $syncedAt),
            ];
        }
    }

    /**
     * The routes as the tab lists them: one per saved route that reaches the
     * hotel (PackageDepartures::reaching(): a transport, a departure city, a
     * destination and a length), with its dates from $today on, and a
     * flight's airports. A route the hotel's page could not offer (another
     * transport, no length) is left out, as PackageDepartures::group() does.
     *
     * @param list<int> $chain the hotel's destination, then each one above it (PackageDepartures::chain())
     * @param list<array<string, mixed>> $destinations rows of ?:sphinx_destinations for $chain
     * @param list<array<string, mixed>> $routes rows of ?:sphinx_package_routes going to one of $chain
     * @param array<int, array<string, true>> $sums the places whose routes are a sum, per transport (PackageDepartures::sums())
     * @param string $syncedAt when the routes were last synced ('' before the first sync)
     */
    public static function build(array $chain, array $destinations, array $routes, array $sums, string $today, string $syncedAt): PackageRouteSet
    {
        /** @var array<int, array<string, mixed>> $named */
        $named = [];
        foreach ($destinations as $destination) {
            $named[TypeCoerce::toInt($destination['destination_id'] ?? 0)] = $destination;
        }

        $list = [];
        /** @var array<int, int> $perPlace */
        $perPlace = [];
        foreach (PackageDepartures::reaching($chain, $routes, $sums) as $route) {
            $transport = TypeCoerce::toString($route['transport_type'] ?? '');
            $nights = TypeCoerce::toInt($route['duration'] ?? 0);
            if (!in_array($transport, PackageDepartures::TRANSPORTS, true) || $nights <= 0) {
                continue;
            }
            $arrivalId = TypeCoerce::toInt($route['arrival_id'] ?? 0);
            $perPlace[$arrivalId] = ($perPlace[$arrivalId] ?? 0) + 1;
            $list[] = new PackageRoute(
                transport: $transport,
                fromName: TypeCoerce::toString($route['departure_name'] ?? ''),
                fromCode: self::departureCode($route),
                toName: TypeCoerce::toString($route['arrival_name'] ?? ''),
                toCode: TypeCoerce::toString($route['arrival_iata'] ?? ''),
                nights: [$nights],
                dates: self::datesAhead(TypeCoerce::toString($route['available_dates'] ?? ''), $today),
                fromAirport: $transport === PackageRoute::FLIGHT ? self::departureCode($route) : '',
                toAirport: $transport === PackageRoute::FLIGHT ? TypeCoerce::toString($route['arrival_iata'] ?? '') : '',
            );
        }

        $places = [];
        foreach ($chain as $destinationId) {
            $name = TypeCoerce::toString($named[$destinationId]['name'] ?? '');
            $places[] = [
                'name' => $name !== '' ? $name : '#' . $destinationId,
                'type' => TypeCoerce::toString($named[$destinationId]['type'] ?? ''),
                'routes' => $perPlace[$destinationId] ?? 0,
            ];
        }

        return new PackageRouteSet($places, $list, $syncedAt);
    }

    /**
     * The code of the place a route leaves from. Sphinx gives Baia Mare the
     * code of Oradea's airport (OMR); its own is BAY.
     *
     * @param array<string, mixed> $route
     */
    private static function departureCode(array $route): string
    {
        $code = TypeCoerce::toString($route['departure_iata'] ?? '');

        return $code === 'OMR' && TypeCoerce::toString($route['departure_name'] ?? '') === 'Baia Mare' ? 'BAY' : $code;
    }

    /**
     * A route's departure dates from $today on, in order (its
     * available_dates, a JSON list).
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
