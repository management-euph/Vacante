<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Contracts\PlaceRegionSourceInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The region of a city, for a hotel whose supplier sends none (Eurosite):
 * the region the same city has at another supplier. They are asked in the
 * order they are registered, Novoton before Sphinx: Novoton's own hotels say
 * where they are, while Sphinx's list puts a few cities in the wrong region
 * (Borovets in Kyustendil).
 *
 * The same city is the same place (PlaceNames), or one the admin joined with
 * it on Feature Mappings. No region is better than a guessed one: when a
 * supplier has the name in several regions (four Romanian counties have a
 * Zărnești) and neither the hotel's coordinates nor the supplier's hotels
 * settle it, there is none.
 *
 * @phpstan-import-type Place from PlaceRegionSourceInterface
 */
final class PlaceRegions
{
    /** A city of the hotel's name farther from the hotel than this is another one. */
    private const float NEAR_KM = 50.0;

    private const float EARTH_RADIUS_KM = 6371.0;

    /** @var array<string, array<string, list<Place>>> "<provider>|<country>" => a city's code => its places */
    private array $places = [];

    /**
     * @param array<string, PlaceRegionSourceInterface>|null $sources null: the registered suppliers
     */
    public function __construct(private readonly ?array $sources = null)
    {
    }

    /**
     * @param string $apiSource the hotel's supplier (eurosite), whose name the city is
     * @param string $countryCode ISO 3166-1 alpha-2
     * @param string $city the supplier's name for it
     * @param float $latitude the hotel's, 0 when unknown
     * @param float $longitude the hotel's, 0 when unknown
     *
     * @return string the region's name, '' when no supplier settles it
     */
    public function regionOf(string $apiSource, string $countryCode, string $city, float $latitude = 0.0, float $longitude = 0.0): string
    {
        $countryCode = strtoupper(trim($countryCode));
        $codes = $this->codes($apiSource, $city);
        if ($countryCode === '' || $codes === []) {
            return '';
        }

        foreach ($this->sources ?? TravelProviderRegistry::placeRegionSources() as $source) {
            $known = $this->places[$source->provider() . '|' . $countryCode] ??= self::byCity($source->citiesOf($countryCode));
            $region = self::choose(array_merge(...array_values(array_intersect_key($known, $codes))), $latitude, $longitude);
            if ($region !== '') {
                return $region;
            }
        }

        return '';
    }

    /**
     * The codes of the city: its name's, its value's on Feature Mappings (a
     * name added to it by hand), and those of the values with the same
     * CS-Cart value (joined by the admin).
     *
     * @return array<string, true>
     */
    private function codes(string $apiSource, string $city): array
    {
        $place = PlaceNames::identify($city);
        if ($place === null) {
            return [];
        }
        $codes = [$place['code'] => true];

        $mapping = FeatureMapper::resolve($apiSource, 'city', trim($city));
        if ($mapping !== null) {
            $codes[TypeCoerce::toString($mapping['canonical_code'] ?? '')] = true;
            $variantId = TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0);
            foreach ($variantId > 0 ? FeatureMapper::getRepository()->codesOfVariant('city', $variantId) : [] as $code) {
                $codes[$code] = true;
            }
        }

        return $codes;
    }

    /**
     * @param list<Place> $places
     *
     * @return array<string, list<Place>>
     */
    private static function byCity(array $places): array
    {
        $byCity = [];
        foreach ($places as $place) {
            $code = trim($place['region']) !== '' ? (PlaceNames::identify($place['city'])['code'] ?? '') : '';
            if ($code !== '') {
                $byCity[$code][] = $place;
            }
        }

        return $byCity;
    }

    /**
     * The region of the one that is the hotel's city: near the hotel, where
     * both have coordinates; of several regions the nearest, else the one
     * most of the supplier's hotels say.
     *
     * @param array<Place> $places the ones of the city's name
     */
    private static function choose(array $places, float $latitude, float $longitude): string
    {
        $regions = [];
        foreach ($places as $place) {
            $km = self::distance($place, $latitude, $longitude);
            $region = PlaceNames::identify($place['region']);
            if ($region === null || ($km !== null && $km > self::NEAR_KM)) {
                continue;
            }
            $seen = $regions[$region['code']] ?? ['name' => $region['en'], 'hotels' => 0, 'km' => null];
            $regions[$region['code']] = [
                'name' => $seen['name'],
                'hotels' => $seen['hotels'] + $place['hotels'],
                'km' => $km !== null && $seen['km'] !== null ? min($km, $seen['km']) : ($km ?? $seen['km']),
            ];
        }
        if (count($regions) <= 1) {
            return array_values($regions)[0]['name'] ?? '';
        }

        $far = array_column($regions, 'km', 'name');
        if (!in_array(null, $far, true)) {
            asort($far);

            return (string) array_key_first($far);
        }
        $hotels = array_column($regions, 'hotels', 'name');
        arsort($hotels);
        [$most, $next] = array_values($hotels);

        return $most > $next ? (string) array_key_first($hotels) : '';
    }

    /**
     * How far the hotel is from the city, in kilometres; null when either has
     * no coordinates.
     *
     * @param Place $place
     */
    private static function distance(array $place, float $latitude, float $longitude): ?float
    {
        $cityLatitude = $place['latitude'] ?? 0.0;
        $cityLongitude = $place['longitude'] ?? 0.0;
        if (($latitude === 0.0 && $longitude === 0.0) || ($cityLatitude === 0.0 && $cityLongitude === 0.0)) {
            return null;
        }
        $dLat = deg2rad($cityLatitude - $latitude) / 2;
        $dLng = deg2rad($cityLongitude - $longitude) / 2;
        $a = sin($dLat) ** 2 + cos(deg2rad($latitude)) * cos(deg2rad($cityLatitude)) * sin($dLng) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }
}
