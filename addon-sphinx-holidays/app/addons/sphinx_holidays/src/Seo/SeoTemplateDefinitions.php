<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Seo;

use Tygh\Addons\TravelCore\Services\PackageSeoPlaceholders;

/**
 * What Sphinx gives Travel Core's shared SEO Templates page and engine
 * (fn_sphinx_holidays_seo_defaults / _seo_placeholders / _seo_page in
 * func.php return these): a template set per type of product Sphinx sells,
 * its hotels, its hotels with a departure ahead (their packages: only the
 * page title, meta description and keywords, Travel Core's PackageSeo) and
 * its circuits.
 */
final class SeoTemplateDefinitions
{
    /** The page's type tabs, in order. */
    public const array TYPES = ['hotels', 'packages', 'circuits'];

    /**
     * Built-in templates and ticks of a type ("hotels", "packages",
     * "circuits"). The single source for the seed routine and the engine's
     * fallback when no template was saved; a "__<lang>" key is that
     * language's own default (_travel_core_seo_template_for).
     *
     * @return array<string, string>
     */
    public static function defaults(string $type = 'hotels'): array
    {
        if ($type === 'packages') {
            return self::packageDefaults();
        }

        return $type === 'circuits' ? self::circuitDefaults() : [
            'seo_overwrite_mode' => 'override_all',
            'seo_product_name' => '{{name}}',
            'seo_page_title' => '{{name}} {{classification}}* - {{city}}, {{country_translated}}',
            'seo_meta_description' => 'Book {{name}} in {{city}}, {{country_translated}}. {{classification}}-star {{property_type}} with {{facilities}}.',
            'seo_meta_keywords' => '{{name}}, {{city}}, {{country_translated}}, {{property_type}}, {{classification}} star',
            'seo_name_slug' => '{{name}}-{{city}}-{{country}}',
            'seo_full_description' => '',
            'seo_meta_description__ro' => 'Rezervă {{name}} în {{city}}, {{country_translated}}. {{property_type}} de {{classification}} stele cu {{facilities}}.',
            'seo_meta_keywords__ro' => '{{name}}, {{city}}, {{country_translated}}, {{property_type}}, {{classification}} stele',
            'seo_field_product_name' => 'Y',
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords' => 'Y',
            'seo_field_name_slug' => 'Y',
            'seo_field_full_description' => 'Y',
        ];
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
            'seo_page_title' => '{{name}} {{classification}}* - {{city}}, {{country_translated}} - holiday {{transport}}',
            'seo_meta_description' => 'Holiday at {{name}} {{classification}}* in {{city}}: {{transport}} from {{departure_cities}}, {{nights}} nights, departures {{season}}. Or the stay only.',
            'seo_meta_keywords' => '{{name}}, holiday {{city}}, holiday {{country_translated}} {{transport}}, {{city}} {{year}}',
            'seo_page_title__ro' => '{{name}} {{classification}}* - {{city}}, {{country_translated}} - sejur {{transport}}',
            'seo_meta_description__ro' => 'Sejur la {{name}} {{classification}}* în {{city}}: {{transport}} din {{departure_cities}}, {{nights}} nopți, plecări {{season}}. Sau doar cazare.',
            'seo_meta_keywords__ro' => '{{name}}, sejur {{city}}, sejur {{country_translated}} {{transport}}, {{city}} {{year}}',
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords' => 'Y',
        ];
    }

    /**
     * The circuits' built-in templates: what does not go stale between two
     * "Apply templates now" (the duration, the transport, the route, the
     * cities it leaves from; not the price or the next date). The duration
     * and the transport come in the page's language ("8 zile, 7 nopți",
     * "cu avionul"), so only the words around them need a Romanian default.
     * An empty Full description keeps Sphinx's summary and description.
     *
     * @return array<string, string>
     */
    private static function circuitDefaults(): array
    {
        return [
            'seo_overwrite_mode' => 'override_all',
            'seo_product_name' => '{{name}}',
            'seo_page_title' => '{{name}} - {{duration}}',
            'seo_meta_description' => 'Circuit {{duration}} {{transport}}: {{route}}. Departures from {{departure_cities}}.',
            'seo_meta_keywords' => '{{name}}, {{countries}}, {{route}}, circuit {{transport}}',
            'seo_name_slug' => '{{name}}',
            'seo_full_description' => '',
            'seo_meta_description__ro' => 'Circuit {{duration}} {{transport}}: {{route}}. Plecări din {{departure_cities}}.',
            'seo_field_product_name' => 'Y',
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords' => 'Y',
            'seo_field_name_slug' => 'Y',
            'seo_field_full_description' => 'Y',
        ];
    }

    /**
     * The placeholders of a type, as the page lists them: the ones
     * SphinxProductFactory::buildPlaceholders() fills for the hotels,
     * Travel Core's package ones and those for the packages (with the
     * departures' year in place of today's: PackageSeoPlaceholders::groups()),
     * CircuitSeoPlaceholders for the circuits (Travel Core labels
     * each bare key travel_core.seo_ph_<key>; a circuit's own meaning gets
     * its label).
     *
     * @return array<string, array<int|string, string>>
     */
    public static function placeholders(string $type = 'hotels'): array
    {
        if ($type === 'circuits') {
            return [
                'circuit' => [
                    'name' => 'travel_core.seo_ph_circuit_name',
                    'duration', 'days', 'nights', 'transport', 'difficulty_label', 'group_size', 'stars', 'tags',
                    'circuit_id',
                    'description' => 'travel_core.seo_ph_circuit_description',
                ],
                'route' => ['route', 'countries', 'departure_cities'],
                'departures' => ['next_departure', 'months'],
                'price' => ['min_price' => 'travel_core.seo_ph_circuit_min_price', 'currency'],
                'other' => ['year'],
            ];
        }

        $hotels = [
            'hotel' => ['name', 'classification', 'stars_emoji', 'property_type', 'rating', 'facilities', 'boards', 'description', 'image_url'],
            'location' => ['city', 'country', 'country_translated', 'region', 'address', 'latitude', 'longitude'],
            'contact' => ['phone', 'email', 'website'],
            'other' => ['year'],
        ];

        return $type === 'packages' ? PackageSeoPlaceholders::groups($hotels) : $hotels;
    }

    /**
     * This add-on's entry in the SEO Templates provider row, with its type
     * tabs.
     *
     * @return array{name: string, dispatch: string, types: list<string>}
     */
    public static function page(): array
    {
        return ['name' => 'Sphinx', 'dispatch' => 'sphinx_seo_templates.manage', 'types' => self::TYPES];
    }
}
