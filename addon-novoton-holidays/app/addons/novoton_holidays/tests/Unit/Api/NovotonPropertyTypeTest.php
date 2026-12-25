<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Api\NovotonNormalizer;
use Tygh\Addons\NovotonHolidays\Api\PropertyTypeDetector;
use Tygh\Addons\NovotonHolidays\Install\NovotonAliasSeedData;

/**
 * The hotel sync stores the type it reads in a hotel's name, and the product
 * jobs read that stored type back: every type must come through both.
 */
final class NovotonPropertyTypeTest extends TestCase
{
    /** @return list<array{0: string, 1: string}> a hotel's name => its type */
    public static function hotelNames(): array
    {
        return [
            ['ALION 21', 'hotel'], ['VILLA MARE', 'villa'], ['APARTHOTEL SUN', 'apartment'], ['CHALET ALPIN', 'chalet'],
            ['GUEST HOUSE ELA', 'guest_house'], ['PENSION MARIA', 'guest_house'], ['GRAND RESORT', 'resort'], ['HOSTEL ONE', 'hostel'],
            ['MOTEL SEVER', 'motel'], ['BOARDING HOUSE CENTRAL', 'boarding_house'], ['BUNGALOWS SOZOPOL', 'cabin'],
        ];
    }

    #[DataProvider('hotelNames')]
    public function testTheStoredTypeIsReadBack(string $name, string $type): void
    {
        self::assertSame($type, (new PropertyTypeDetector())->detect($name));
        self::assertSame($type, (new NovotonNormalizer())->normalizePropertyType($type));
        self::assertArrayHasKey($type, NovotonAliasSeedData::propertyTypeAliases(), 'it has a value');
    }

    public function testEveryTypeWithAValueIsTried(): void
    {
        self::assertEqualsCanonicalizing(array_keys(NovotonAliasSeedData::propertyTypeAliases()), array_values(array_unique(array_column(self::hotelNames(), 1))));
    }

    public function testNoTypeIsNone(): void
    {
        self::assertNull((new NovotonNormalizer())->normalizePropertyType(''));
        self::assertNull((new NovotonNormalizer())->normalizePropertyType(null));
    }
}
