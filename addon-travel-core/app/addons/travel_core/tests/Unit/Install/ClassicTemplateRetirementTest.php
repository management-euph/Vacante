<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The classic hotel page ("Travel Core Template") is gone. Wherever a store
 * chose it (a product, a category, Settings → Appearance → "Product
 * detailed page view", per storefront too) it moves to Design A, in the
 * format CS-Cart stored it in; any other template stays as chosen. It runs
 * from init.php in every area, before the storefront picks a page's
 * template, once per version.
 */
final class ClassicTemplateRetirementTest extends TestCase
{
    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        $this->queries = [];
        DbStub::$query = function (string $query, mixed ...$params): int {
            $this->queries[] = [$query, $params];

            return 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    private static function addonRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @param list<string> $tables the tables SHOW TABLES finds */
    private function withTables(array $tables): void
    {
        DbStub::$getField = static function (string $query, mixed ...$params) use ($tables): ?string {
            self::assertSame('SHOW TABLES LIKE ?s', $query);
            $name = stripslashes((string) $params[0]);

            return in_array($name, $tables, true) ? $name : null;
        };
    }

    public function testEveryPlaceTheClassicTemplateWasChosenMovesToDesignA(): void
    {
        $this->withTables(['shop_settings_vendor_values']);

        ClassicTemplateRetirement::run('shop_');

        $like = '%travelcore\\_template%';
        self::assertSame([
            ['UPDATE ?:products SET details_layout = REPLACE(details_layout, ?s, ?s) WHERE details_layout LIKE ?s', ['travelcore_template', 'travelcore_design_a', $like]],
            ['UPDATE ?:categories SET product_details_view = REPLACE(product_details_view, ?s, ?s) WHERE product_details_view LIKE ?s', ['travelcore_template', 'travelcore_design_a', $like]],
            ['UPDATE ?:settings_objects SET value = REPLACE(value, ?s, ?s) WHERE name = ?s AND value LIKE ?s', ['travelcore_template', 'travelcore_design_a', 'default_product_details_view', $like]],
            [
                'UPDATE ?:settings_vendor_values SET value = REPLACE(value, ?s, ?s) WHERE value LIKE ?s AND object_id IN (SELECT object_id FROM ?:settings_objects WHERE name = ?s)',
                ['travelcore_template', 'travelcore_design_a', $like, 'default_product_details_view'],
            ],
        ], $this->queries);
    }

    public function testAStoreWithoutPerStorefrontSettingsSkipsThem(): void
    {
        $this->withTables([]);

        ClassicTemplateRetirement::run('cscart_');

        self::assertCount(3, $this->queries);
        self::assertStringNotContainsString('settings_vendor_values', implode("\n", array_column($this->queries, 0)));
    }

    public function testAStoredChoiceNamesDesignAInTheFormatItWasStoredIn(): void
    {
        foreach ([
            'travelcore_template' => 'travelcore_design_a',
            'travelcore_template.tpl' => 'travelcore_design_a.tpl',
            'addons/travel_core/blocks/product_templates/travelcore_template.tpl' => 'addons/travel_core/blocks/product_templates/travelcore_design_a.tpl',
            'default_template' => 'default_template',
            'travelcore_design_a' => 'travelcore_design_a',
            '' => '',
        ] as $stored => $expected) {
            self::assertSame($expected, ClassicTemplateRetirement::retire((string) $stored), (string) $stored);
        }
    }

    public function testInitRunsItInEveryAreaOncePerVersion(): void
    {
        $init = (string) file_get_contents(self::addonRoot() . '/init.php');

        $due = strpos($init, "fn_travel_core_self_heal_due('travel_core_classic_template', \\Tygh\\Addons\\TravelCore\\Install\\ClassicTemplateRetirement::VERSION)");
        self::assertIsInt($due);
        $block = substr($init, (int) strrpos(substr($init, 0, $due), "\nif ("), 1200);
        self::assertStringNotContainsString("AREA === 'A'", $block, 'a hotel page must not wait for an admin visit');
        self::assertStringContainsString(
            "fn_travel_core_self_heal_guard('travel_core_classic_template', static function (): void {\n"
            . "        \\Tygh\\Addons\\TravelCore\\Install\\ClassicTemplateRetirement::run(\n"
            . "            \\Tygh\\Addons\\TravelCore\\Helpers\\RegistryCoerce::string('config.table_prefix'),\n"
            . "        );\n",
            $block,
        );
        // The request underway read the setting before the move.
        self::assertStringContainsString(
            "        \$view = 'settings.Appearance.' . \\Tygh\\Addons\\TravelCore\\Install\\ClassicTemplateRetirement::SETTING;\n"
            . "        \$chosen = \\Tygh\\Addons\\TravelCore\\Helpers\\RegistryCoerce::string(\$view);\n"
            . "        if (str_contains(\$chosen, \\Tygh\\Addons\\TravelCore\\Install\\ClassicTemplateRetirement::OLD)) {\n"
            . "            Registry::set(\$view, \\Tygh\\Addons\\TravelCore\\Install\\ClassicTemplateRetirement::retire(\$chosen));\n"
            . "        }\n"
            . "    });\n"
            . "    fn_travel_core_self_heal_stamp('travel_core_classic_template', \\Tygh\\Addons\\TravelCore\\Install\\ClassicTemplateRetirement::VERSION);\n",
            $block,
        );
        self::assertLessThan($due, (int) strpos($init, "require_once __DIR__ . '/autoload.php';"));
        self::assertLessThan($due, (int) strpos($init, "require_once __DIR__ . '/functions/self_heal.php';"));
    }

    public function testTheClassicTemplateIsGone(): void
    {
        $repoAddon = dirname(__DIR__, 6);
        foreach (['responsive', 'nova_theme'] as $theme) {
            $dir = $repoAddon . '/design/themes/' . $theme . '/templates/addons/travel_core/blocks/product_templates/';
            self::assertFileDoesNotExist($dir . 'travelcore_template.tpl', $theme);
            self::assertFileExists($dir . 'travelcore_design_a.tpl', $theme);

            $css = (string) file_get_contents($repoAddon . '/design/themes/' . $theme . '/css/addons/travel_core/booking-pages.css');
            foreach (['.travel-pdp-header', '.travel-pdp-columns', '.travel-pdp-reserve'] as $rule) {
                self::assertStringNotContainsString($rule, $css, $theme . ' ' . $rule);
            }
            // Design A's "Book now" and the results' "Change search" still
            // land on the search bar clear of sticky headers.
            self::assertStringContainsString("#travel-booking-root {\n    scroll-margin-top: 90px;\n}", $css, $theme);
        }

        // Its dropdown label and its Reserve button's label go with it.
        $langKeys = require self::addonRoot() . '/lang_keys.php';
        self::assertIsArray($langKeys);
        self::assertArrayNotHasKey('travelcore_template', $langKeys);
        self::assertArrayNotHasKey('travel_core.reserve_now', $langKeys);
        self::assertStringNotContainsString('travelcore_template', (string) file_get_contents(self::addonRoot() . '/addon.xml'));
        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents($repoAddon . '/var/langs/' . $lang . '/addons/travel_core.po');
            self::assertStringNotContainsString('Languages::travelcore_template"', $po, $lang);
            self::assertStringNotContainsString('Languages::travel_core.reserve_now"', $po, $lang);
        }
    }
}
