<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Api\EurositeNormalizer;

/**
 * Pins the Eurosite → canonical normalization so Eurosite hotels resolve into
 * the same star/board/room/property vocabulary as novoton and sphinx.
 */
final class EurositeNormalizerTest extends TestCase
{
    private EurositeNormalizer $n;

    protected function setUp(): void
    {
        $this->n = new EurositeNormalizer();
    }

    public function testProviderName(): void
    {
        self::assertSame('eurosite', $this->n->getProviderName());
    }

    public function testStarRatingFromProductCategory(): void
    {
        self::assertSame('4', $this->n->normalizeStarRating('4'));
        self::assertSame('5', $this->n->normalizeStarRating(5));
        self::assertSame('3', $this->n->normalizeStarRating('3*'));
        self::assertNull($this->n->normalizeStarRating(''));
        self::assertNull($this->n->normalizeStarRating('0'));
    }

    public function testBoardCodesRomanianAndEnglish(): void
    {
        self::assertSame('BB', $this->n->normalizeBoardCode('Mic dejun'));
        self::assertSame('HB', $this->n->normalizeBoardCode('Demipensiune'));
        self::assertSame('FB', $this->n->normalizeBoardCode('Pensiune completa'));
        self::assertSame('AI', $this->n->normalizeBoardCode('All Inclusive'));
        self::assertSame('UAI', $this->n->normalizeBoardCode('Ultra All Inclusive'));
        self::assertSame('AI', $this->n->normalizeBoardCode('All Inclusive Plus'));
        self::assertNull($this->n->normalizeBoardCode('Unknown plan'));
    }

    /** @return list<array{0: string, 1: string|null}> room names of real Eurosite hotels => the room type */
    public static function roomNames(): array
    {
        return [
            ['Dubla sea view', 'DBL'], ['Dublă superioară', 'DBL'], ['Camera matrimoniala', 'DBL'], ['Queen cu balcon', 'DBL'], ['Dubla in regim single', 'DBL'],
            ['Dubla standard vila', 'DBL'], ['Single park view', 'SGL'], ['Dubla Twin', 'TWIN'], ['Camera tripla cu balcon', 'TRP'], ['Cvadruplă', 'QUAD'],
            ['Dubla quad superior', 'QUAD'], ['Apartament 1 dormitor', 'APT'], ['Family Apartment', 'APT'], ['Apartament in vila B', 'APT'], ['Penthouse suite', 'APT'],
            ['Garsonieră', 'STUDIO'], ['Studio  single use', 'STUDIO'], ['Junior Suite', 'SUITE'], ['Suită 2 dormitoare', 'SUITE'], ['Family suite', 'SUITE'],
            ['Family room park view', 'FAMILY'], ['Cameră de familie', 'FAMILY'], ['Dubla family', 'FAMILY'],
            ['Maisonnette 2 dormitoare', 'MAISONETTE'], ['Suite duplex triple', 'MAISONETTE'], ['Vila cu 2 dormitoare', 'VILLA'],
            // A short word inside another is no type: "ap" in "Apelor"
            ['Dubla STEAUA APELOR 1 - 4*', 'DBL'], ['Tripla STEAUA APELOR 2 - 4*', 'TRP'], ['Suite STEAUA APELOR 2 - 4*', 'SUITE'],
            // Names that say no type
            ['Premium room', null], ['Camera standard cu balcon 3*', null], ['Pachet Aqua Detox Spa', null], ['Bungalow', null],
        ];
    }

    #[DataProvider('roomNames')]
    public function testARoomsNameSaysItsType(string $name, ?string $type): void
    {
        self::assertSame($type, $this->n->normalizeRoomTypeCode($name));
    }

    public function testRoomTypeCodes(): void
    {
        self::assertSame('DBL', $this->n->normalizeRoomTypeCode('DB'));
        self::assertSame('DBL', $this->n->normalizeRoomTypeCode('Dubla'));
        self::assertSame('TRP', $this->n->normalizeRoomTypeCode('Tripla'));
        self::assertSame('APT', $this->n->normalizeRoomTypeCode('Apartament'));
        self::assertNull($this->n->normalizeRoomTypeCode(''));
    }

    public function testPropertyTypeFromClass(): void
    {
        self::assertSame('hotel', $this->n->normalizePropertyType('Hotel'));
        self::assertSame('villa', $this->n->normalizePropertyType('Vila'));
        self::assertSame('apartment', $this->n->normalizePropertyType('Apartament'));
        // Unknown/blank falls back to hotel (never null for a present value).
        self::assertSame('hotel', $this->n->normalizePropertyType('Something'));
        self::assertNull($this->n->normalizePropertyType(''));
    }

    public function testFacilityCodePassesNumericIdsOnly(): void
    {
        self::assertSame('6', $this->n->normalizeFacilityCode('6'));
        self::assertSame('124', $this->n->normalizeFacilityCode(124));
        self::assertNull($this->n->normalizeFacilityCode('wifi'));
        self::assertNull($this->n->normalizeFacilityCode(''));
    }
}
