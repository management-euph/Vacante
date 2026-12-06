<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Everything the saved routes (?:sphinx_package_routes) say about one hotel,
 * for the admin product page's Packages tab (Travel Core's
 * PackageRoutesProviderInterface; docs/packages-features-seo-plan.md §5).
 *
 * The places are the ones the hotel's page looks routes up for
 * (PackageDepartures::forHotel()): the hotel's destination, then each one
 * above it. Every route to one of them is listed, even one whose dates have
 * all passed, so the tab can say why a hotel is accommodation only. No API
 * call.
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

        return self::build(
            $chain,
            TypeCoerce::toRowList(db_get_array(
                'SELECT destination_id, name, type FROM ?:sphinx_destinations WHERE destination_id IN (?n)',
                $chain,
            )),
            TypeCoerce::toRowList(db_get_array(
                'SELECT transport_type, departure_name, departure_iata, arrival_id, arrival_name, arrival_iata, available_dates, duration
                 FROM ?:sphinx_package_routes WHERE arrival_id IN (?n)',
                $chain,
            )),
            $today,
            $syncedAt,
        );
    }

    /**
     * The routes as the tab lists them: one per saved route (a transport, a
     * departure city, a destination and a length), with its dates from
     * $today on. A route the hotel's page could not offer (another
     * transport, no length) is left out, as PackageDepartures::group() does.
     *
     * @param list<int> $chain the hotel's destination, then each one above it (PackageDepartures::chain())
     * @param list<array<string, mixed>> $destinations rows of ?:sphinx_destinations for $chain
     * @param list<array<string, mixed>> $routes rows of ?:sphinx_package_routes going to one of $chain
     * @param string $syncedAt when the routes were last synced ('' before the first sync)
     */
    public static function build(array $chain, array $destinations, array $routes, string $today, string $syncedAt): PackageRouteSet
    {
        /** @var array<int, array<string, mixed>> $named */
        $named = [];
        foreach ($destinations as $destination) {
            $named[TypeCoerce::toInt($destination['destination_id'] ?? 0)] = $destination;
        }

        $list = [];
        /** @var array<int, int> $perPlace */
        $perPlace = [];
        foreach ($routes as $route) {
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
                fromCode: TypeCoerce::toString($route['departure_iata'] ?? ''),
                toName: TypeCoerce::toString($route['arrival_name'] ?? ''),
                toCode: TypeCoerce::toString($route['arrival_iata'] ?? ''),
                nights: [$nights],
                dates: self::datesAhead(TypeCoerce::toString($route['available_dates'] ?? ''), $today),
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
