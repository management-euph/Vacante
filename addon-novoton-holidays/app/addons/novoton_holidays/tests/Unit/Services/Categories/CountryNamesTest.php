<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services\Categories;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Constants;
use Tygh\Addons\NovotonHolidays\Services\Categories\CountryNames;

/**
 * Country categories are named in each store language (RO Grecia, EN
 * Greece), or with Novoton's English name everywhere when that is turned off.
 */
final class CountryNamesTest extends TestCase
{
    public function testEveryCountryNovotonSellsHasItsNames(): void
    {
        $countries = Constants::COUNTRIES;
        $named = array_keys(CountryNames::NAMES);
        sort($countries);
        sort($named);

        self::assertSame($countries, $named);
        foreach (CountryNames::NAMES as $country => $names) {
            self::assertNotSame('', $names['en'], $country);
            self::assertNotSame('', $names['ro'], $country);
        }
    }

    public function testEachLanguageGetsItsOwnNameAndOthersTheEnglishOne(): void
    {
        self::assertSame(
            ['ro' => 'Grecia', 'en' => 'Greece', 'de' => 'Greece'],
            CountryNames::forLanguages('GREECE', ['ro', 'en', 'de'], true),
        );
        self::assertSame(
            ['ro' => 'Emiratele Arabe Unite', 'en' => 'United Arab Emirates'],
            CountryNames::forLanguages('UNITED ARAB EMIRATES', ['ro', 'en'], true),
        );
    }

    public function testTurnedOffEveryLanguageGetsTheEnglishName(): void
    {
        self::assertSame(['ro' => 'Greece', 'en' => 'Greece'], CountryNames::forLanguages('GREECE', ['ro', 'en'], false));
    }

    public function testACountryNotListedGetsNovotonsNameInTitleCase(): void
    {
        self::assertSame(
            ['ro' => 'Montenegro', 'en' => 'Montenegro'],
            CountryNames::forLanguages('MONTENEGRO', ['ro', 'en'], true),
        );
        self::assertSame(['en' => 'Dominican Republic'], CountryNames::forLanguages('DOMINICAN REPUBLIC', ['en'], true));
    }
}
