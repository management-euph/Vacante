<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services\Categories;

use Tygh\Addons\NovotonHolidays\Services\DashboardSummary;

/**
 * The names a country category is created with: each store language's name
 * for the countries Novoton sells (RO Grecia, EN Greece). Other languages get
 * the English name, and a country not listed here gets Novoton's name in
 * title case. With "Country names per language" off, every language gets
 * that English name.
 *
 * The names are only used when a category is created: it can be renamed
 * afterwards and stays in use (HotelCategoryResolver remembers its ID).
 */
final class CountryNames
{
    /** One entry per Constants::COUNTRIES (CountryNamesTest keeps them in step). */
    public const array NAMES = [
        'ALBANIA' => ['en' => 'Albania', 'ro' => 'Albania'],
        'BULGARIA' => ['en' => 'Bulgaria', 'ro' => 'Bulgaria'],
        'CYPRUS' => ['en' => 'Cyprus', 'ro' => 'Cipru'],
        'EGYPT' => ['en' => 'Egypt', 'ro' => 'Egipt'],
        'FRANCE' => ['en' => 'France', 'ro' => 'Franța'],
        'GREECE' => ['en' => 'Greece', 'ro' => 'Grecia'],
        'ITALY' => ['en' => 'Italy', 'ro' => 'Italia'],
        'MALDIVES' => ['en' => 'Maldives', 'ro' => 'Maldive'],
        'SPAIN' => ['en' => 'Spain', 'ro' => 'Spania'],
        'TURKEY' => ['en' => 'Turkey', 'ro' => 'Turcia'],
        'UNITED ARAB EMIRATES' => ['en' => 'United Arab Emirates', 'ro' => 'Emiratele Arabe Unite'],
        'UNITED KINGDOM' => ['en' => 'United Kingdom', 'ro' => 'Regatul Unit'],
    ];

    /**
     * @param string $country as Novoton sends it (GREECE)
     * @param list<string> $languages the store's languages
     * @param bool $perLanguage the "Country names per language" setting
     *
     * @return array<string, string> lang_code => name
     */
    public static function forLanguages(string $country, array $languages, bool $perLanguage): array
    {
        $own = self::NAMES[$country] ?? null;
        $english = $own !== null ? $own['en'] : DashboardSummary::displayName($country);

        $names = [];
        foreach ($languages as $language) {
            $names[$language] = $perLanguage && $own !== null ? ($own[$language] ?? $english) : $english;
        }

        return $names;
    }
}
