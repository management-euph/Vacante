<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Seo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Seo\SeoTemplateDefinitions;
use Tygh\Addons\TravelCore\Services\PackageSeoPlaceholders;

/**
 * Eurosite's template sets on Travel Core's SEO Templates page: its hotels,
 * as before, and its hotels with a departure ahead (their packages), each
 * with its own built-in templates and placeholders.
 */
#[CoversClass(SeoTemplateDefinitions::class)]
final class SeoTemplateDefinitionsTest extends TestCase
{
    public function testThePageHasATabForTheHotelsAndOneForTheirPackages(): void
    {
        self::assertSame(['hotels', 'packages'], SeoTemplateDefinitions::page()['types']);
    }

    /**
     * The hotels' words name the country in the page's language (the
     * store's "România", "Grecia"); their address and name are what they
     * were made with.
     */
    public function testTheHotelsTemplatesNameTheCountryInThePagesLanguage(): void
    {
        self::assertSame([
            'seo_overwrite_mode'         => 'override_all',
            'seo_product_name'           => '{{name}}',
            'seo_page_title'             => '{{name}} {{stars_emoji}} - {{city}}, {{country_translated}}',
            'seo_meta_description'       => 'Book {{name}} in {{city}}, {{country_translated}}.',
            'seo_meta_keywords'          => '{{name}}, {{city}}, {{country_translated}}, hotel',
            'seo_name_slug'              => '{{name}}-{{city}}',
            'seo_full_description'       => '',
            'seo_meta_description__ro'   => 'Rezervă {{name}} în {{city}}, {{country_translated}}.',
            'seo_meta_keywords__ro'      => '{{name}}, {{city}}, {{country_translated}}, hotel',
            'seo_field_product_name'     => 'Y',
            'seo_field_page_title'       => 'Y',
            'seo_field_meta_description' => 'Y',
            'seo_field_meta_keywords'    => 'Y',
            'seo_field_name_slug'        => 'Y',
            'seo_field_full_description' => 'Y',
        ], SeoTemplateDefinitions::defaults());
        self::assertSame(SeoTemplateDefinitions::defaults(), SeoTemplateDefinitions::defaults('hotels'));
        self::assertSame(SeoTemplateDefinitions::HOTEL_PLACEHOLDERS, SeoTemplateDefinitions::placeholders());
    }

    /**
     * The packages write a hotel's page title, meta description and keywords
     * alone, with no mode, and nothing that changes every day.
     */
    public function testThePackagesTemplatesWriteThreeFields(): void
    {
        $defaults = SeoTemplateDefinitions::defaults('packages');

        self::assertSame([
            'seo_page_title', 'seo_meta_description', 'seo_meta_keywords',
            'seo_page_title__ro', 'seo_meta_description__ro', 'seo_meta_keywords__ro',
            'seo_field_page_title', 'seo_field_meta_description', 'seo_field_meta_keywords',
        ], array_keys($defaults));
        self::assertSame('{{name}} {{stars_emoji}} - {{city}}, {{country_translated}} - sejur {{transport}}', $defaults['seo_page_title__ro']);
        self::assertStringContainsString('{{transport}} din {{departure_cities}}', $defaults['seo_meta_description__ro']);
        self::assertStringContainsString('Sau doar cazare.', $defaults['seo_meta_description__ro'], 'the hotel is sold without transport too');
        foreach ($defaults as $key => $template) {
            self::assertStringNotContainsString('{{next_departure', $template, $key . ': the next date changes every day');
            self::assertStringNotContainsString('{{country}}', $template, $key . ': the country in the page\'s language');
        }
        foreach (['seo_meta_description', 'seo_meta_description__ro'] as $key) {
            self::assertStringNotContainsString('{{country', $defaults[$key], $key . ': the title has it; the description keeps short');
        }
    }

    public function testThePackagesPlaceholdersComeFirstThenTheHotels(): void
    {
        $groups = SeoTemplateDefinitions::placeholders('packages');

        self::assertSame(['package', 'hotel', 'location', 'price'], array_keys($groups), 'the year is the departures\', in the package group');
        self::assertSame(PackageSeoPlaceholders::GROUP['package'], $groups['package']);
        self::assertSame(SeoTemplateDefinitions::HOTEL_PLACEHOLDERS['hotel'], $groups['hotel']);
        self::assertContains('country_translated', $groups['location']);
    }

    /** A built-in template names only placeholders its own tab lists. */
    public function testEachTypesTemplatesUseItsOwnPlaceholders(): void
    {
        foreach (SeoTemplateDefinitions::TYPES as $type) {
            $known = [];
            foreach (SeoTemplateDefinitions::placeholders($type) as $group) {
                foreach ($group as $key => $label) {
                    $known[] = is_string($key) ? $key : $label;
                }
            }
            foreach (SeoTemplateDefinitions::defaults($type) as $templateKey => $template) {
                preg_match_all('/\{\{\s*([a-z_]+)/', $template, $m);
                foreach ($m[1] as $placeholder) {
                    self::assertContains($placeholder, $known, "{$type} {$templateKey}: {{{$placeholder}}}");
                }
            }
        }
    }
}
