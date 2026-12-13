<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Seo;

use Tygh\Addons\TravelCore\Services\PackageSeoPlaceholders;

/**
 * What Eurosite gives Travel Core's shared SEO Templates page and engine
 * (fn_eurosite_seo_defaults / _seo_placeholders / _seo_page in func.php
 * return these): a template set for its hotels and one for its hotels with
 * a departure ahead (their packages: only the page title, meta description
 * and keywords, Travel Core's PackageSeo).
 */
final class SeoTemplateDefinitions
{
    /** The page's type tabs, in order. */
    public const array TYPES = ['hotels', 'packages'];

    /**
     * The placeholders EurositeProductFactory::placeholders() fills, as the
     * page lists them (travel_core labels each bare key).
     */
    public const array HOTEL_PLACEHOLDERS = [
        'hotel' => ['name', 'classification', 'stars_emoji', 'property_type', 'rooms', 'code', 'description', 'image_url'],
        'location' => ['city', 'country', 'country_translated', 'city_code', 'country_code', 'latitude', 'longitude'],
        'price' => ['min_price', 'currency'],
        'other' => ['year'],
    ];

    /**
     * Built-in templates and ticks of a type ("hotels", "packages"):
     * fn_travel_core_apply_seo_fields() falls back to them for every
     * template not saved on Eurosite → SEO Templates, and "Restore default"
     * puts them back. A "__<lang>" key is that language's own default.
     *
     * @return array<string, string>
     */
    public static function defaults(string $type = 'hotels'): array
    {
        return $type === 'packages' ? self::packageDefaults() : [
            'seo_overwrite_mode' => 'override_all',
            'seo_product_name' => '{{name}}',
            'seo_page_title' => '{{name}} {{stars_emoji}} - {{city}}, {{country_translated}}',
            'seo_meta_description' => 'Book {{name}} in {{city}}, {{country_translated}}.',
            'seo_meta_keywords' => '{{name}}, {{city}}, {{country_translated}}, hotel',
            'seo_name_slug' => '{{name}}-{{city}}',
            'seo_full_description' => '',
            'seo_meta_description__ro' => 'Rezervă {{name}} în {{city}}, {{country_translated}}.',
            'seo_meta_keywords__ro' => '{{name}}, {{city}}, {{country_translated}}, hotel',
            'seo_field_product_name' => 'Y',
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords' => 'Y',
            'seo_field_name_slug' => 'Y',
            'seo_field_full_description' => 'Y',
        ];
    }

    /**
     * The placeholders of a type: the packages' own first ({{transport}},
     * {{departure_cities}}, …), then the hotel's, with the departures' year
     * in place of today's (PackageSeoPlaceholders::groups()).
     *
     * @return array<string, array<int|string, string>>
     */
    public static function placeholders(string $type = 'hotels'): array
    {
        return $type === 'packages' ? PackageSeoPlaceholders::groups(self::HOTEL_PLACEHOLDERS) : self::HOTEL_PLACEHOLDERS;
    }

    /**
     * Eurosite's tab in the SEO Templates provider row, and its type tabs.
     *
     * @return array{name: string, dispatch: string, types: list<string>}
     */
    public static function page(): array
    {
        return ['name' => 'Eurosite', 'dispatch' => 'eurosite.seo_templates', 'types' => self::TYPES];
    }

    /**
     * The packages' built-in templates: the hotels' page title, meta
     * description and keywords while they have a departure ahead (the
     * Hotels templates write their name, address and description). The
     * transport, the season and the country come in the page's language
     * ("cu avionul", "decembrie, aprilie – octombrie", "Turcia"); the words
     * around them have a Romanian default. What changes every day (the next
     * date) is left out, and the description leaves the country to the
     * title, to keep within the 150-odd characters Google shows.
     *
     * @return array<string, string>
     */
    private static function packageDefaults(): array
    {
        return [
            'seo_page_title' => '{{name}} {{stars_emoji}} - {{city}}, {{country_translated}} - holiday {{transport}}',
            'seo_meta_description' => 'Holiday at {{name}} in {{city}}: {{transport}} from {{departure_cities}}, {{nights}} nights, departures {{season}}. Or the stay only.',
            'seo_meta_keywords' => '{{name}}, holiday {{city}}, holiday {{country_translated}} {{transport}}, {{city}} {{year}}',
            'seo_page_title__ro' => '{{name}} {{stars_emoji}} - {{city}}, {{country_translated}} - sejur {{transport}}',
            'seo_meta_description__ro' => 'Sejur la {{name}} în {{city}}: {{transport}} din {{departure_cities}}, {{nights}} nopți, plecări {{season}}. Sau doar cazare.',
            'seo_meta_keywords__ro' => '{{name}}, sejur {{city}}, sejur {{country_translated}} {{transport}}, {{city}} {{year}}',
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords' => 'Y',
        ];
    }
}
