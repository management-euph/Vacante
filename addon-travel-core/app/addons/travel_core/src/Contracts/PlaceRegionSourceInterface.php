<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Contracts;

/**
 * A supplier that knows which region a city is in, for the hotels of one
 * that sends no region (Eurosite). It gives the places as it names them;
 * PlaceRegions matches the names and chooses. Registered with
 * TravelProviderRegistry::setPlaceRegionSource().
 *
 * It reads what the supplier's syncs stored, never its API.
 *
 * @phpstan-type Place array{city: string, region: string, hotels: int, latitude: float|null, longitude: float|null}
 */
interface PlaceRegionSourceInterface
{
    /** The provider name it is registered under. */
    public function provider(): string;

    /**
     * The country's cities with the region each is in: a city twice when the
     * supplier has it in two regions, or has two of that name.
     *
     * @param string $countryCode ISO 3166-1 alpha-2, in capitals
     *
     * @return list<Place> 'hotels': how many hotels say so, 0 when it is not counted; the coordinates: the city's, null when unknown
     */
    public function citiesOf(string $countryCode): array;
}
