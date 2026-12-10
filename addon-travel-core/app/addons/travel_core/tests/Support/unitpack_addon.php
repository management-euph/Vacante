<?php

declare(strict_types=1);

/**
 * A supplier add-on, "unitpack", that sells hotels and packages: its SEO
 * Templates page has a Hotels tab and a Packages tab, each with its built-in
 * templates (in Romanian, and in English for the Packages tab), for the
 * tests of the Packages templates (PackageSeoSetTest, PackageSeoTest).
 *
 * Loads the SEO engine, with ?:storage_data stand-ins when no test file
 * bound them first (SeoTemplateSetsTest's note: any of them does).
 */

if (!defined('BOOTSTRAP')) {
    define('BOOTSTRAP', true);
}
if (!defined('CART_LANGUAGE')) {
    define('CART_LANGUAGE', 'en');
}

if (!function_exists('fn_unitpack_seo_defaults')) {
    /** @return array<string, string> */
    function fn_unitpack_seo_defaults(string $type = 'hotels'): array
    {
        return $type === 'packages'
            ? [
                'seo_page_title'           => '{{name}} – sejur {{transport}}',
                'seo_page_title__en'       => '{{name}} – holiday {{transport}}',
                'seo_meta_description'     => 'Sejur la {{name}}, {{transport}} din {{departure_cities}}: {{nights}} nopți, {{season}}.',
                'seo_meta_description__en' => 'Holiday at {{name}}, {{transport}} from {{departure_cities}}: {{nights}} nights, {{season}}.',
                'seo_meta_keywords'        => '',
                // Never written: the Packages templates leave the name to the Hotels ones.
                'seo_product_name'         => 'Sejur {{name}}',
            ]
            : [
                'seo_product_name'     => '{{name}}',
                'seo_page_title'       => '{{name}} {{classification}}* {{city}}',
                'seo_meta_description' => 'Rezervă {{name}} în {{city}}.',
                'seo_meta_keywords'    => '{{name}}, {{city}}',
                'seo_name_slug'        => '{{name}}-{{city}}',
                'seo_full_description' => '',
            ];
    }

    /** @return array<string, array<int|string, string>> */
    function fn_unitpack_seo_placeholders(string $type = 'hotels'): array
    {
        $hotel = ['hotel' => ['name', 'classification'], 'location' => ['city']];

        return $type === 'packages' ? \Tygh\Addons\TravelCore\Services\PackageSeoPlaceholders::GROUP + $hotel : $hotel;
    }

    /** @return array{name: string, dispatch: string, types: list<string>} */
    function fn_unitpack_seo_page(): array
    {
        return ['name' => 'Pack', 'dispatch' => 'unitpack.seo', 'types' => ['hotels', 'packages']];
    }
}

if (!function_exists('fn_get_storage_data')) {
    /** @var array<string, string> $GLOBALS['unit_storage_data'] */
    $GLOBALS['unit_storage_data'] = [];

    function fn_get_storage_data(string $key): string
    {
        return $GLOBALS['unit_storage_data'][$key] ?? '';
    }

    function fn_set_storage_data(string $key, string $value): void
    {
        $GLOBALS['unit_storage_data'][$key] = $value;
    }
}

require_once dirname(__DIR__, 2) . '/functions/seo.php';
