<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Dto\Package;

/**
 * Everything a supplier's saved package routes say about one hotel, for the
 * admin product page's Packages tab (PackageRoutesProviderInterface): the
 * places a route was looked for, the routes that go to one of them, and
 * when the routes were last synced.
 */
final readonly class PackageRouteSet
{
    /**
     * @param list<array{name: string, type: string, routes: int}> $places the places a route was looked for: the hotel's own first, then each one above it; type is the supplier's (city, region, country…, '' when unknown); routes: how many of $routes go there
     * @param list<PackageRoute> $routes the saved routes that reach the hotel, each going to one of $places (the supplier says which: an area's routes that only repeat its places' do not), even one with no date ahead
     * @param string $syncedAt when the supplier's routes were last synced (Y-m-d H:i:s); '' before the first sync
     */
    public function __construct(
        public array $places,
        public array $routes,
        public string $syncedAt = '',
    ) {
    }
}
