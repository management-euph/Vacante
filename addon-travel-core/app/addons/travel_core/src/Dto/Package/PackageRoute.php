<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Dto\Package;

/**
 * One saved package route that reaches a hotel (board 16.2): a transport
 * from a departure city to the hotel's place or one above it, with the
 * stays it offers and its departure dates. What the admin product page's
 * Packages tab lists (PackageRoutesProviderInterface), and what a hotel's
 * package features are made of (PackageFeatureFacts).
 */
final readonly class PackageRoute
{
    /** By plane. */
    public const string FLIGHT = 'flight';

    /** By coach. */
    public const string BUS = 'bus';

    /** The transports, in the order the hotel's page shows them: the coach, then the plane. */
    public const array TRANSPORTS = [self::BUS, self::FLIGHT];

    /**
     * @param string $transport self::BUS or self::FLIGHT
     * @param string $fromName the departure city
     * @param string $fromCode the supplier's code for it (an airport for a Sphinx flight, a city for Eurosite); '' when none
     * @param string $toName where the route goes: the hotel's place or one above it
     * @param string $toCode the supplier's code for it; '' when none
     * @param list<int> $nights the stays it offers, ascending
     * @param list<string> $dates its departure dates (Y-m-d) from today on, ascending; [] when none is ahead
     * @param string $fromAirport the IATA code of the airport a flight leaves from, when the supplier gives airports; '' otherwise
     * @param string $toAirport the IATA code of the airport a flight lands at, when the supplier gives airports; '' otherwise
     */
    public function __construct(
        public string $transport,
        public string $fromName,
        public string $fromCode,
        public string $toName,
        public string $toCode,
        public array $nights,
        public array $dates,
        public string $fromAirport = '',
        public string $toAirport = '',
    ) {
    }
}
