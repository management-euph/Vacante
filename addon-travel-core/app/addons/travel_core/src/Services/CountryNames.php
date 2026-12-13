<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * A country's name in each storefront language, from the store's own
 * country list (CS-Cart's Countries, which an admin can rename in each
 * language): the SEO templates' {{country_translated}}, "Turcia" on a
 * Romanian page where the supplier sends "Turkey".
 *
 * The supplier's name stays {{country}}: the addresses and categories made
 * from it keep their words whatever the page's language.
 */
final class CountryNames
{
    /** @var array<string, string> "<code>|<language>" => the store's name, '' for none */
    private static array $names = [];

    /**
     * The placeholder: a closure the engine calls with the page's language
     * (fn_travel_core_seo_placeholders_in()). The supplier's name where the
     * store has no name for the code in that language, or there is no code.
     *
     * @param string $code ISO 3166-1 alpha-2, as the supplier sends it ("TR", "tr")
     * @param string $supplierName the supplier's name for it
     * @param (\Closure(string, string): string)|null $lookup code, language => the store's name, '' for none; null: the store's country list
     *
     * @return \Closure(string): string
     */
    public static function placeholder(string $code, string $supplierName, ?\Closure $lookup = null): \Closure
    {
        $code = strtoupper(trim($code));
        $lookup ??= self::stored(...);

        return static function (string $lang) use ($code, $supplierName, $lookup): string {
            $name = preg_match('/^[A-Z]{2}$/', $code) === 1 ? trim($lookup($code, $lang)) : '';

            return $name !== '' ? $name : $supplierName;
        };
    }

    /** The store's name for a country in a language, '' for none: read once per code and language. */
    private static function stored(string $code, string $lang): string
    {
        $key = $code . '|' . $lang;
        if (!isset(self::$names[$key])) {
            self::$names[$key] = function_exists('fn_get_country_name') ? TypeCoerce::toString(fn_get_country_name($code, $lang)) : '';
        }

        return self::$names[$key];
    }
}
