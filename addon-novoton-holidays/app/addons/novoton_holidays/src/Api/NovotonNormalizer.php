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

    /**
     * Novoton's room types (hotelinfo's <Type>) written otherwise than ours;
     * SGL, DBL, TRP, STUDIO, SUITE, FAMILY, VILLA and MAISONETTE are the same.
     */
    private const array ROOM_TYPES = [
        'SINGLE' => 'SGL',
        'DOUBLE' => 'DBL',
        'TRIPLE' => 'TRP',
        'TRPL' => 'TRP',
        'QUADRUPLE' => 'QUAD',
        'QUATRIPLE' => 'QUAD',
        'APP' => 'APT',
        'APARTMENT' => 'APT',
        'FAM' => 'FAMILY',
    ];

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

    /**
     * A room's own type (hotelinfo's <Type>: "DBL", "APP", "QUADRUPLE"). One
     * not known here is returned as Novoton writes it, so it shows on
     * Unmapped values.
     */
    #[\Override]
    public function normalizeRoomTypeCode(mixed $rawValue): ?string
    {
        if (preg_match('/^[A-Z]{2,}/', strtoupper(trim(TypeCoerce::toString($rawValue))), $word) !== 1) {
            return null;
        }

        return self::ROOM_TYPES[$word[0]] ?? $word[0];
    }

    #[\Override]
    public function normalizeFacilityCode(mixed $rawValue): ?string
    {
        $id = TypeCoerce::toInt($rawValue);

        return $id > 0 && $id !== self::ALL_INCLUSIVE_FACILITY ? (string) $id : null;
    }

    /** A name ("GUEST HOUSE ELA"), or the type the hotel sync stored for it ("guest_house"). */
    #[\Override]
    public function normalizePropertyType(mixed $rawValue): ?string
    {
        return (new PropertyTypeDetector())->detectFromName(strtr(TypeCoerce::toString($rawValue), '_-', '  '));
    }
}
