<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Seo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Seo\SeoTemplateDefinitions;

/**
 * Sphinx's template sets on Travel Core's SEO Templates page: its hotels, as
 * before, and its circuits, each with its own built-in templates and
 * placeholders.
 */
#[CoversClass(SeoTemplateDefinitions::class)]
final class SeoTemplateDefinitionsTest extends TestCase
{
    public function testThePageHasATabForTheHotelsAndOneForTheCircuits(): void
    {
        self::assertSame(
            ['name' => 'Sphinx', 'dispatch' => 'sphinx_seo_templates.manage', 'types' => ['hotels', 'circuits']],
            SeoTemplateDefinitions::page(),
        );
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
