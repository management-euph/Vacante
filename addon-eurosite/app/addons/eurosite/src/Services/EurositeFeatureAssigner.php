<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\Eurosite\Api\EurositeNormalizer;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\PlaceRegions;
use Tygh\Addons\TravelCore\Services\TravelGroupResolver;
use Tygh\Addons\TravelCore\Traits\CsCartFeatureAssignment;

/**
 * Gives a Eurosite product the shared travel features (Feature Mappings):
 * star rating, property type, board, room types, city, region, facilities and the travel
 * groups derived from them, the same features Novoton and Sphinx products get.
 *
 * Every value goes through FeatureMapper as source "eurosite", so what a
 * value becomes is set on the Feature Mappings pages, never here: a value
 * without an alias is logged to the Unmapped values page, and assigned once
 * it is linked there. A new city or region is registered at once.
 *
 * Inputs, all from the hotel row + details cache (HotelRepository details):
 *  - category        <ProductCategory>, 1–5 stars
 *  - hotel_class     the offers' <Class> (Hotel, Vila, Apartament…), else the name
 *  - meals           the meal plans the offers sold ("Demipensiune|Mic dejun")
 *  - rooms_json      the hotel's room list, code => name ("Dubla sea view"); a
 *                    name that says no type ("Premium Room") gives none and
 *                    is not listed as unmapped: they are hotels' own names
 *  - city_name       the city; its region is the one the same city has at
 *                    Novoton or Sphinx (PlaceRegions): Eurosite sends none
 *  - payload_json    ['facilities']: the operator's words from <DescriptionDet>;
 *                    ['latitude'], ['longitude']: tell cities of one name apart
 */
final class EurositeFeatureAssigner
{
    use CsCartFeatureAssignment;

    public const string SOURCE = 'eurosite';

    private readonly EurositeNormalizer $normalizer;

    private readonly PlaceRegions $regions;

    public function __construct(?EurositeNormalizer $normalizer = null, ?PlaceRegions $regions = null)
    {
        $this->normalizer = $normalizer ?? new EurositeNormalizer();
        $this->regions = $regions ?? new PlaceRegions();
    }

    /**
     * The form facility labels are aliased in: lower case, Romanian
     * diacritics folded, spaces collapsed, trailing punctuation dropped.
     *
     * What the operator adds to a facility is left out: a remark in brackets
     * ("Masaj (contra cost)", "Sala de conferinte (cca 120 locuri)"), a price
     * remark ("Telefon contracost") and a count ("5 piscine exterioare").
     * Parking and Wi-Fi keep whether they are free, a value of its own.
     */
    public static function facilityKey(string $label): string
    {
        $key = mb_strtolower(trim($label), 'UTF-8');
        $key = strtr($key, ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);
        $key = (string) preg_replace(['/\bwi\s*-?\s*fi\b/u', '/\bcontracost\b/u'], ['wi-fi', 'contra cost'], $key);

        $paid = str_contains($key, 'contra cost') || str_contains($key, 'cu taxa');
        $free = !$paid && str_contains($key, 'gratuit');
        // "Seif (la receptie)" is the hotel's, not the room's
        $key = (string) preg_replace('/^seif \(\s*la receptie/u', 'seif la receptie (', $key);
        $key = (string) preg_replace(['/\([^)]*\)?/u', '/\bcontra cost\b/u', '/^\d+\s+/u', '/\s+/u'], [' ', ' ', '', ' '], $key);
        $key = trim($key, " \t.,;:!");
        if (preg_match('/^(?:parcare|wi-fi|internet)\b/u', $key) === 1 && ($paid || ($free && !str_contains($key, 'gratuit')))) {
            $key .= $paid ? ' contra cost' : ' gratuit';
        }

        return $key;
    }

    /**
     * The codes each feature type gets for a hotel (pure: the normalizer only);
     * facilities as facilityKey => the operator's label.
     *
     * @param array<string, mixed> $hotel
     * @return array{stars: list<string>, property_type: list<string>, board: list<string>, room_type: list<string>, facilities: array<string, string>}
     */
    public function codes(array $hotel): array
    {
        $stars = $this->normalizer->normalizeStarRating(TypeCoerce::toString($hotel['category'] ?? ''));
        $class = trim(TypeCoerce::toString($hotel['hotel_class'] ?? ''));
        $property = $this->normalizer->normalizePropertyType($class !== '' ? $class : TypeCoerce::toString($hotel['name'] ?? ''));

        $board = [];
        foreach (explode('|', TypeCoerce::toString($hotel['meals'] ?? '')) as $meal) {
            $code = $this->normalizer->normalizeBoardCode($meal);
            if ($code !== null) {
                $board[$code] = true;
            }
        }

        $rooms = json_decode(TypeCoerce::toString($hotel['rooms_json'] ?? ''), true);
        $roomTypes = [];
        foreach (is_array($rooms) ? $rooms : [] as $room) {
            $code = $this->normalizer->normalizeRoomTypeCode($room);
            if ($code !== null) {
                $roomTypes[$code] = $code;
            }
        }

        $payload = json_decode(TypeCoerce::toString($hotel['payload_json'] ?? ''), true);
        $facilities = [];
        foreach (is_array($payload) && is_array($payload['facilities'] ?? null) ? $payload['facilities'] : [] as $label) {
            $label = trim(TypeCoerce::toString($label));
            $key = self::facilityKey($label);
            if ($key !== '') {
                $facilities[$key] = $label;
            }
        }

        return [
            'stars' => $stars !== null ? [$stars] : [],
            'property_type' => $property !== null ? [$property] : [],
            'board' => array_map('strval', array_keys($board)),
            'room_type' => array_values($roomTypes),
            'facilities' => $facilities,
        ];
    }

    /**
     * Assign every feature the hotel has a value for.
     *
     * @param array<string, mixed> $hotel
     * @return int feature values the product now carries from this run
     */
    public function assign(int $productId, array $hotel): int
    {
        if ($productId <= 0) {
            return 0;
        }
        $codes = $this->codes($hotel);

        $assigned = 0;
        foreach (['stars', 'property_type', 'board', 'room_type'] as $type) {
            $assigned += $this->assignType($productId, $type, $codes[$type]);
        }
        $assigned += $this->assignPlaces($productId, $hotel);

        // Facilities: each label is looked up across the facility types.
        $wanted = [];
        $resolvedCodes = [];
        foreach ($codes['facilities'] as $key => $label) {
            $mapping = FeatureMapper::resolveWithVariantFacility(self::SOURCE, $key);
            if ($mapping === null || $mapping === []) {
                FeatureMapper::handleUnmapped(self::SOURCE, 'hotel_facility', $key, $label);
                continue;
            }
            $resolvedCodes[] = TypeCoerce::toString($mapping['canonical_code'] ?? '');
            $this->collect($wanted, $mapping);
        }
        $assigned += $this->write($productId, $wanted);

        // Travel groups, derived from the facilities (resolved by code).
        $assigned += $this->assignType($productId, 'travel_group', array_values(TravelGroupResolver::derive(array_values(array_filter($resolvedCodes)))));

        FeatureMapper::clearCache();

        return $assigned;
    }

    /**
     * The hotel's City and Region. The city goes first: Feature Mappings then
     * knows it, with the names the admin joined to it.
     *
     * @param array<string, mixed> $hotel
     */
    private function assignPlaces(int $productId, array $hotel): int
    {
        $city = trim(TypeCoerce::toString($hotel['city_name'] ?? ''));
        if ($city === '') {
            return 0;
        }
        $assigned = $this->assignPlaceNames($productId, self::SOURCE, ['city' => $city]);

        $payload = json_decode(TypeCoerce::toString($hotel['payload_json'] ?? ''), true);
        $payload = is_array($payload) ? $payload : [];

        return $assigned + $this->assignPlaceNames($productId, self::SOURCE, ['region' => $this->regions->regionOf(
            self::SOURCE,
            TypeCoerce::toString($hotel['country_code'] ?? ''),
            $city,
            TypeCoerce::toFloat($payload['latitude'] ?? 0),
            TypeCoerce::toFloat($payload['longitude'] ?? 0),
        )]);
    }

    /**
     * @param list<string> $codes
     */
    private function assignType(int $productId, string $type, array $codes): int
    {
        $wanted = [];
        foreach ($codes as $code) {
            $mapping = FeatureMapper::resolveWithVariant(self::SOURCE, $type, $code);
            if ($mapping === null || $mapping === []) {
                FeatureMapper::handleUnmapped(self::SOURCE, $type, $code);
                continue;
            }
            $this->collect($wanted, $mapping);
        }

        return $this->write($productId, $wanted);
    }

    /**
     * @param array<int, list<int>> $wanted feature_id => variant ids
     * @param array<string, mixed> $mapping
     */
    private function collect(array &$wanted, array $mapping): void
    {
        $featureId = TypeCoerce::toInt($mapping['cscart_feature_id'] ?? 0);
        $variantId = TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0);
        if ($featureId > 0 && $variantId > 0) {
            $wanted[$featureId][] = $variantId;
        }
    }

    /**
     * A list of one value, or a brand: the first value. Multiple checkboxes:
     * exactly these values (a value the hotel no longer has is removed). A
     * number list holds no words.
     *
     * @param array<int, list<int>> $wanted
     */
    private function write(int $productId, array $wanted): int
    {
        $count = 0;
        foreach ($wanted as $featureId => $variantIds) {
            $variantIds = array_values(array_unique($variantIds));
            $count += match ($this->featureType($featureId)) {
                'S', 'E' => $this->assignSelectBoxValue($productId, $featureId, $variantIds[0]) ? 1 : 0,
                'M' => $this->syncCheckboxValues($productId, $featureId, $variantIds),
                default => 0,
            };
        }

        return $count;
    }
}
