<?php

declare(strict_types=1);

/**
 * Novoton Provider Normalizer
 *
 * Sanitizes and normalizes Novoton API values to canonical codes
 * for the feature mapping engine.
 *
 * @package NovotonHolidays
 * @since 3.3.0
 */

namespace Tygh\Addons\NovotonHolidays\Api;

use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\ValueObjects\BoardType;

class NovotonNormalizer implements ProviderNormalizerInterface
{
    /** Novoton lists "All Inclusive" among a hotel's facilities: it is a meal plan, which the hotel's boards already say. */
    private const int ALL_INCLUSIVE_FACILITY = 27;

    #[\Override]
    public function getProviderName(): string
    {
        return 'novoton';
    }

    #[\Override]
    public function normalizeStarRating(mixed $rawValue): ?string
    {
        $numeric = preg_replace('/[^0-9]/', '', trim(TypeCoerce::toString($rawValue)));

        if ($numeric === '' || $numeric === null) {
            return null;
        }

        $stars = (int) $numeric;

        if ($stars < 1 || $stars > 5) {
            return null;
        }

        return (string) $stars;
    }

    #[\Override]
    public function normalizeBoardCode(mixed $rawValue): ?string
    {
        $trimmed = trim(TypeCoerce::toString($rawValue));

        if ($trimmed === '') {
            return null;
        }

        $canonical = BoardType::toCanonicalCode($trimmed);

        return BoardType::isValid($canonical) ? $canonical : null;
    }

    #[\Override]
    public function normalizeRoomTypeCode(mixed $rawValue): ?string
    {
        if (empty($rawValue)) {
            return null;
        }

        $value = trim(TypeCoerce::toString($rawValue));
        if ($value === '') {
            return null;
        }

        $lower = mb_strtolower($value);

        $prefixMap = [
            'single' => 'SGL',
            'double' => 'DBL',
            'twin' => 'TWIN',
            'triple' => 'TRP',
            'quad' => 'QUAD',
            'suite' => 'SUITE',
            'apartment' => 'APT',
            'studio' => 'STUDIO',
            'family' => 'DBL',
        ];

        foreach ($prefixMap as $prefix => $code) {
            if (str_starts_with($lower, $prefix)) {
                return $code;
            }
        }

        // Pass through short codes (DBL, SGL, etc.) as-is if uppercase
        if (preg_match('/^[A-Z]{2,6}$/', $value) === 1) {
            return $value;
        }

        return null;
    }

    #[\Override]
    public function normalizeFacilityCode(mixed $rawValue): ?string
    {
        $id = TypeCoerce::toInt($rawValue);

        return $id > 0 && $id !== self::ALL_INCLUSIVE_FACILITY ? (string) $id : null;
    }

    #[\Override]
    public function normalizePropertyType(mixed $rawValue): ?string
    {
        $trimmed = trim(TypeCoerce::toString($rawValue));

        if ($trimmed === '') {
            return null;
        }

        return (new PropertyTypeDetector())->detectFromName($trimmed);
    }
}
