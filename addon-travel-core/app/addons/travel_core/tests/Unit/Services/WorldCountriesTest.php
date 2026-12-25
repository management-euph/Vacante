<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\PlaceNames;
use Tygh\Addons\TravelCore\Services\WorldCountries;

/**
 * The countries a circuit visits, one name each in English and in Romanian,
 * whatever the supplier calls them.
 */
final class WorldCountriesTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: string}> what a supplier sends => the English name, the Romanian name */
    public static function names(): array
    {
        return [
            'English' => ['Greece', 'Greece', 'Grecia'],
            'Romanian' => ['Grecia', 'Greece', 'Grecia'],
            'capitals' => ['TURKEY', 'Turkey', 'Turcia'],
            'its new name' => ['Türkiye', 'Turkey', 'Turcia'],
            'French, as Sphinx sends one' => ['Maroc', 'Morocco', 'Maroc'],
            'an older name' => ['Czech Republic', 'Czechia', 'Cehia'],
            'as people say it' => ['Netherlands', 'Netherlands', 'Olanda'],
            'Eurosite\'s own' => ['Virgin Islands (USA)', 'U.S. Virgin Islands', 'Insulele Virgine Americane'],
            'not a country: its own name' => ['Scandinavia', 'Scandinavia', 'Scandinavia'],
        ];
    }

    #[DataProvider('names')]
    public function testACountryHasOneNameInEachLanguage(string $sent, string $en, string $ro): void
    {
        $country = WorldCountries::identify($sent);

        self::assertSame(['code' => PlaceNames::code($en), 'en' => $en, 'ro' => $ro], $country);
    }

    public function testAnEmptyNameIsNoCountry(): void
    {
        self::assertNull(WorldCountries::identify(' - '));
    }

    /** A name listed for two countries would give one of them the other's value. */
    public function testNoNameMeansTwoCountries(): void
    {
        $countries = (new \ReflectionClassConstant(WorldCountries::class, 'COUNTRIES'))->getValue();
        self::assertIsArray($countries);
        $seen = [];
        foreach ($countries as $en => $names) {
            foreach (array_unique(array_map(PlaceNames::code(...), [$en, ...$names])) as $code) {
                self::assertArrayNotHasKey($code, $seen, "{$en}: also {$code}");
                $seen[$code] = $en;
            }
        }
        self::assertGreaterThan(200, count($countries));
    }
}
