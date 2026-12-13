<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\CountryNames;

/**
 * {{country_translated}}: the store's own name for a hotel's country in the
 * page's language, where the supplier sends one name for every language;
 * the supplier's name where the store has none.
 */
final class CountryNamesTest extends TestCase
{
    /** The store's country list: code => language => name. */
    private static function store(): \Closure
    {
        $names = [
            'TR' => ['ro' => 'Turcia', 'en' => 'Turkey'],
            'GR' => ['ro' => 'Grecia', 'en' => 'Greece'],
        ];

        return static fn (string $code, string $lang): string => $names[$code][$lang] ?? '';
    }

    public function testTheStoresNameInThePagesLanguage(): void
    {
        $country = CountryNames::placeholder('TR', 'Turkey', self::store());

        self::assertSame('Turcia', $country('ro'));
        self::assertSame('Turkey', $country('en'));
        self::assertSame('Grecia', CountryNames::placeholder(' gr ', 'Greece', self::store())('ro'), 'the code in any case');
    }

    public function testTheSuppliersNameWhereTheStoreHasNone(): void
    {
        self::assertSame('Turkey', CountryNames::placeholder('TR', 'Turkey', self::store())('de'), 'no name in that language');
        self::assertSame('Egypt', CountryNames::placeholder('EG', 'Egypt', self::store())('ro'), 'no name for that code');
        self::assertSame('Turkey', CountryNames::placeholder('', 'Turkey', self::store())('ro'), 'no code');
        self::assertSame('Turkey', CountryNames::placeholder('TUR', 'Turkey', self::store())('ro'), 'not a two-letter code');
    }

    public function testTheSuppliersNameWithoutTheStoresCountryList(): void
    {
        self::assertFalse(function_exists('fn_get_country_name'), 'outside CS-Cart');
        self::assertSame('Turkey', CountryNames::placeholder('TR', 'Turkey')('ro'));
    }
}
