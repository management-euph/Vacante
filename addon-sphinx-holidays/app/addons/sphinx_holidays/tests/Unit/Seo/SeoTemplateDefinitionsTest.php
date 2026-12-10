<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Seo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Seo\SeoTemplateDefinitions;
use Tygh\Addons\TravelCore\Services\PackageSeoPlaceholders;

/**
 * Sphinx's template sets on Travel Core's SEO Templates page: its hotels, as
 * before, its hotels with a departure ahead (their packages) and its
 * circuits, each with its own built-in templates and placeholders.
 */
#[CoversClass(SeoTemplateDefinitions::class)]
final class SeoTemplateDefinitionsTest extends TestCase
{
    public function testThePageHasATabForTheHotelsTheirPackagesAndTheCircuits(): void
    {
        self::assertSame(
            ['name' => 'Sphinx', 'dispatch' => 'sphinx_seo_templates.manage', 'types' => ['hotels', 'packages', 'circuits']],
            SeoTemplateDefinitions::page(),
        );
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
        self::assertSame('{{name}} {{classification}}* - {{city}}, {{country}} - sejur {{transport}}', $defaults['seo_page_title__ro']);
        self::assertStringContainsString('{{transport}} din {{departure_cities}}', $defaults['seo_meta_description__ro']);
        self::assertStringContainsString('Sau rezervă doar cazarea.', $defaults['seo_meta_description__ro'], 'the hotel is sold without transport too');
        foreach ($defaults as $key => $template) {
            self::assertStringNotContainsString('{{next_departure', $template, $key . ': the next date changes every day');
        }
    }

    public function testThePackagesPlaceholdersComeFirstThenTheHotels(): void
    {
        $groups = SeoTemplateDefinitions::placeholders('packages');

        self::assertSame(['package', 'hotel', 'location', 'contact', 'other'], array_keys($groups));
        self::assertSame(PackageSeoPlaceholders::GROUP['package'], $groups['package']);
        self::assertSame(SeoTemplateDefinitions::placeholders()['hotel'], $groups['hotel']);
    }

    public function testTheHotelsKeepTheirTemplates(): void
    {
        self::assertSame(SeoTemplateDefinitions::defaults(), SeoTemplateDefinitions::defaults('hotels'));
        self::assertSame('{{name}}-{{city}}-{{country}}', SeoTemplateDefinitions::defaults()['seo_name_slug']);
        self::assertSame(SeoTemplateDefinitions::placeholders(), SeoTemplateDefinitions::placeholders('hotels'));
    }

    public function testTheCircuitsTemplatesAvoidWhatGoesStale(): void
    {
        $defaults = SeoTemplateDefinitions::defaults('circuits');

        self::assertSame('{{name}}', $defaults['seo_product_name']);
        self::assertSame('{{name}} - {{duration}}', $defaults['seo_page_title']);
        self::assertSame('', $defaults['seo_full_description'], 'an empty Full description keeps Sphinx\'s text');
        self::assertSame('override_all', $defaults['seo_overwrite_mode']);
        self::assertStringContainsString('Plecări din {{departure_cities}}', $defaults['seo_meta_description__ro']);
        foreach ($defaults as $key => $template) {
            self::assertStringNotContainsString('{{min_price', $template, $key . ': a price changes between two applies');
            self::assertStringNotContainsString('{{next_departure', $template, $key . ': so does the next date');
        }
    }

    /** A built-in template uses only placeholders its own type has. */
    public function testEachTypesTemplatesUseItsOwnPlaceholders(): void
    {
        foreach (SeoTemplateDefinitions::TYPES as $type) {
            $keys = [];
            foreach (SeoTemplateDefinitions::placeholders($type) as $items) {
                foreach ($items as $key => $label) {
                    $keys[] = is_int($key) ? $label : $key;
                }
            }
            foreach (SeoTemplateDefinitions::defaults($type) as $setting => $template) {
                preg_match_all('/\{\{([a-z_][a-z0-9_]*)/', $template, $m);
                foreach ($m[1] as $used) {
                    self::assertContains($used, $keys, $type . ' ' . $setting . ' uses {{' . $used . '}}');
                }
            }
        }
    }
}
