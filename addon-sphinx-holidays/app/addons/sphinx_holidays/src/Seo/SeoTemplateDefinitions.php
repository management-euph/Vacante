<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Seo;

/**
 * What Sphinx gives Travel Core's shared SEO Templates page and engine
 * (fn_sphinx_holidays_seo_defaults / _seo_placeholders / _seo_page in
 * func.php return these): a template set per type of product Sphinx sells,
 * its hotels and its circuits.
 */
final class SeoTemplateDefinitions
{
    /** The page's type tabs, in order. */
    public const array TYPES = ['hotels', 'circuits'];

    /**
     * Built-in templates and ticks of a type ("hotels", "circuits"). The
     * single source for the seed routine and the engine's fallback when no
     * template was saved; a "__<lang>" key is that language's own default
     * (_travel_core_seo_template_for).
     *
     * @return array<string, string>
     */
    public static function defaults(string $type = 'hotels'): array
    {
        return $type === 'circuits' ? self::circuitDefaults() : [
            'seo_overwrite_mode' => 'override_all',
            'seo_product_name' => '{{name}}',
            'seo_page_title' => '{{name}} {{classification}}* - {{city}}, {{country}}',
            'seo_meta_description' => 'Book {{name}} in {{city}}, {{country}}. {{classification}}-star {{property_type}} with {{facilities}}.',
            'seo_meta_keywords' => '{{name}}, {{city}}, {{country}}, {{property_type}}, {{classification}} star',
            'seo_name_slug' => '{{name}}-{{city}}-{{country}}',
            'seo_full_description' => '',
            'seo_meta_description__ro' => 'Rezervă {{name}} în {{city}}, {{country}}. {{property_type}} de {{classification}} stele cu {{facilities}}.',
            'seo_meta_keywords__ro' => '{{name}}, {{city}}, {{country}}, {{property_type}}, {{classification}} stele',
            'seo_field_product_name' => 'Y',
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords' => 'Y',
            'seo_field_name_slug' => 'Y',
            'seo_field_full_description' => 'Y',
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
     * CircuitSeoPlaceholders for the circuits (Travel Core labels each bare
     * key travel_core.seo_ph_<key>; a circuit's own meaning gets its label).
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

        return [
            'hotel' => ['name', 'classification', 'stars_emoji', 'property_type', 'rating', 'facilities', 'boards', 'description', 'image_url'],
            'location' => ['city', 'country', 'region', 'address', 'latitude', 'longitude'],
            'contact' => ['phone', 'email', 'website'],
            'other' => ['year'],
        ];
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
