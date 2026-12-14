<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Install\RetiredLabels;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * Labels nothing asks for any more leave the store's database: the language
 * seeders only add and update, so a label removed from an add-on's language
 * files would otherwise stay in every store. Each one on the list is gone
 * from every add-on's language files (or the seeders would bring it back)
 * and from the code (or a page would show its raw key). It runs from
 * init.php in the admin area, once per version of the list.
 */
final class RetiredLabelsTest extends TestCase
{
    private const ADDONS = [
        'travel_core' => 'addon-travel-core',
        'novoton_holidays' => 'addon-novoton-holidays',
        'sphinx_holidays' => 'addon-sphinx-holidays',
        'eurosite' => 'addon-eurosite',
    ];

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

    private static function repo(): string
    {
        return dirname(__DIR__, 7);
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

    public function testTheLabelsAndTheirSourceTextsAreDeleted(): void
    {
        $this->withTables(['shop_original_values']);

        RetiredLabels::run('shop_');

        self::assertSame([
            ['DELETE FROM ?:language_values WHERE name IN (?a)', [RetiredLabels::NAMES]],
            ['DELETE FROM ?:original_values WHERE msgctxt IN (?a)', [array_map(static fn (string $name): string => 'Languages::' . $name, RetiredLabels::NAMES)]],
        ], $this->queries);
        self::assertContains('Languages::travelcore_template', $this->queries[1][1][0]);
    }

    public function testAStoreWithoutSourceTextsSkipsThem(): void
    {
        $this->withTables([]);

        RetiredLabels::run('cscart_');

        self::assertSame([['DELETE FROM ?:language_values WHERE name IN (?a)', [RetiredLabels::NAMES]]], $this->queries);
    }

    public function testTheListNamesEachLabelOnce(): void
    {
        self::assertSame(array_values(array_unique(RetiredLabels::NAMES)), RetiredLabels::NAMES);
        foreach (['travelcore_template', 'travel_core.reserve_now', 'novoton_holidays.mr_book_all', 'sphinx_holidays.terms_due_by', 'eurosite.book_now'] as $name) {
            self::assertContains($name, RetiredLabels::NAMES);
        }
    }

    public function testNoAddOnDefinesThemAnyMore(): void
    {
        $defined = [];
        foreach (self::ADDONS as $addon => $dir) {
            $base = self::repo() . '/' . $dir;
            $keys = require $base . '/app/addons/' . $addon . '/lang_keys.php';
            self::assertIsArray($keys);
            foreach (array_keys($keys) as $name) {
                $defined[(string) $name] = $addon . ' lang_keys.php';
            }
            foreach (['en', 'ro'] as $lang) {
                preg_match_all('/^msgctxt "Languages::([^"]+)"/m', (string) file_get_contents($base . '/var/langs/' . $lang . '/addons/' . $addon . '.po'), $po);
                foreach ($po[1] as $name) {
                    $defined[$name] = $addon . ' ' . $lang . '.po';
                }
            }
            preg_match_all('/<item lang="[^"]+" id="([^"]+)">/', (string) file_get_contents($base . '/app/addons/' . $addon . '/addon.xml'), $xml);
            foreach ($xml[1] as $name) {
                $defined[$name] = $addon . ' addon.xml';
            }
        }

        self::assertGreaterThan(1000, count($defined));
        self::assertSame([], array_intersect_key($defined, array_flip(RetiredLabels::NAMES)), 'a seeder would bring these back');
    }

    public function testNothingAsksForThem(): void
    {
        $code = self::code();
        self::assertGreaterThan(100000, strlen($code));

        foreach (RetiredLabels::NAMES as $name) {
            self::assertDoesNotMatchRegularExpression('/["\']' . preg_quote($name, '/') . '["\']/', $code, $name);
            // Nor a key built from a variable add-on prefix ("`$_bp`.rooms",
            // $langPrefix . '.room') that could end in this one.
            $suffix = substr($name, (int) strpos($name, '.') + 1);
            if (str_contains($name, '.')) {
                self::assertStringNotContainsString('`.' . $suffix . '"', $code, $name);
                self::assertStringNotContainsString(". '." . $suffix . "'", $code, $name);
            }
        }
    }

    public function testInitRunsItInTheAdminAreaOncePerVersion(): void
    {
        $init = (string) file_get_contents(self::repo() . '/addon-travel-core/app/addons/travel_core/init.php');

        self::assertStringContainsString(
            "if (defined('AREA') && AREA === 'A' && function_exists('fn_travel_core_self_heal_due')\n"
            . "    && fn_travel_core_self_heal_due('travel_core_retired_labels', \\Tygh\\Addons\\TravelCore\\Install\\RetiredLabels::VERSION)) {\n"
            . "    fn_travel_core_self_heal_guard('travel_core_retired_labels', static function (): void {\n"
            . "        \\Tygh\\Addons\\TravelCore\\Install\\RetiredLabels::run(\n"
            . "            \\Tygh\\Addons\\TravelCore\\Helpers\\RegistryCoerce::string('config.table_prefix'),\n"
            . "        );\n"
            . "    });\n"
            . "    fn_travel_core_self_heal_stamp('travel_core_retired_labels', \\Tygh\\Addons\\TravelCore\\Install\\RetiredLabels::VERSION);\n"
            . "}\n",
            $init,
        );
        self::assertLessThan(
            (int) strpos($init, "fn_travel_core_self_heal_due('travel_core_retired_labels'"),
            (int) strpos($init, "require_once __DIR__ . '/functions/self_heal.php';"),
        );
    }

    /**
     * Every add-on's code, templates and scripts: not its tests, its
     * language files, the bundles, or the two classes that name what went.
     */
    private static function code(): string
    {
        $skip = '~/(vendor|node_modules|tests|var)/|/lang_keys\.php$|/src/Install/(RetiredLabels|ClassicTemplateRetirement)\.php$|react19-bundle\.js$|react-vendor\.js$|\.min\.js$~';
        $code = '';
        foreach (self::ADDONS as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::repo() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = $file instanceof \SplFileInfo ? $file->getPathname() : '';
                if (preg_match('/\.(php|tpl|js|jsx|xml)$/', $path) !== 1 || preg_match($skip, $path) === 1) {
                    continue;
                }
                $text = (string) file_get_contents($path);
                if (str_ends_with($path, '/addon.xml')) {
                    $text = (string) preg_replace('~<language_variables>.*?</language_variables>~s', '', $text);
                }
                $code .= $text . "\n";
            }
        }

        return $code;
    }
}
