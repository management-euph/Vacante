<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\ProductGaps;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * What counts as missing on a product, and that only that is written. The
 * suppliers' own ProductCompleterTests run it through their hotels.
 */
#[CoversClass(ProductGaps::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductGapsTest extends TestCase
{
    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    /** @var list<array{0: array<string, mixed>, 1: int}> */
    public static array $productUpdates = [];

    protected function setUp(): void
    {
        defined('BOOTSTRAP') || define('BOOTSTRAP', true);
        defined('CART_LANGUAGE') || define('CART_LANGUAGE', 'en');
        require_once dirname(__DIR__, 3) . '/functions/seo.php';
        eval('function fn_unitgaps_seo_defaults(): array { return [
            "seo_overwrite_mode" => "override_all", "seo_product_name" => "{{name}}",
            "seo_page_title" => "{{name}} - {{city}}", "seo_name_slug" => "{{name}}-{{city}}",
        ]; }
        function fn_update_product(array $data, int $id, string $lang): int { \\' . self::class . '::$productUpdates[] = [$data, $id]; return $id; }');

        self::$productUpdates = [];
        DbStub::reset();
        DbStub::$query = function (string $q, mixed ...$params): int {
            $this->queries[] = [$q, array_values($params)];

            return 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        Registry::set('addons.unitgaps', null);
    }

    public function testOnlyTheEmptyTextsAreWrittenEachWhileStillEmpty(): void
    {
        DbStub::$getArray = static fn (): array => [
            ['lang_code' => 'en', 'product' => 'X12', 'page_title' => 'Mine', 'meta_description' => null, 'meta_keywords' => ' ', 'full_description' => ''],
        ];
        $gaps = new ProductGaps('unitgaps');
        $rows = $gaps->texts(14, 'X12', ['en', 'ro']);

        self::assertSame('', $rows['en']['product'], 'a name that is only the code is no name');
        self::assertSame(['en', 'ro'], array_keys($rows));
        self::assertStringStartsWith('INSERT IGNORE INTO ?:product_descriptions', $this->queries[0][0], 'the language that had no row');

        $this->queries = [];
        $result = $gaps->fillTexts(
            14,
            'X12',
            '12',
            $rows,
            static fn (string $lang): array => ['name' => 'Admiral', 'city' => $lang === 'ro' ? 'Nisipurile de Aur' : 'Golden Sands'],
            ['product' => 'Admiral', 'full_description' => ''],
        );

        self::assertSame(['filled' => ['product', 'page_title'], 'missing' => ['full_description']], $result);
        self::assertSame(
            [['Admiral', 14, 'en'], ['Admiral', 14, 'ro'], ['Admiral - Nisipurile de Aur', 14, 'ro']],
            array_map(static fn (array $q): array => array_slice($q[1], 0, 3), $this->queries),
            'the page title in English stays; the SEO name is never written',
        );
        self::assertSame("product IS NULL OR TRIM(product) = '' OR product = 'X12'", $this->queries[0][1][3]);
        self::assertSame("page_title IS NULL OR TRIM(page_title) = ''", $this->queries[2][1][3]);
    }

    public function testACategoryCsCartPutItInByDefaultDoesNotCount(): void
    {
        $asked = '';
        DbStub::$getField = static function (string $q) use (&$asked): mixed {
            $asked = $q;

            return str_starts_with($q, 'SHOW COLUMNS') ? 'is_default' : null;
        };
        $gaps = new ProductGaps('unitgaps');

        self::assertFalse($gaps->hasCategory(14));
        self::assertStringContainsString("c.is_default != 'Y'", $asked);
        $gaps->putInCategory(14, 70);
        self::assertSame([[['main_category' => 70, 'category_ids' => [70]], 14]], self::$productUpdates, 'no SEO name in the data');
        self::assertFalse($gaps->hasPhotos(14));
    }

    public function testTheCategoryAndThePageTitleCountOnlyWhereTheyAreFilled(): void
    {
        $gaps = new ProductGaps('unitgaps');
        self::assertStringNotContainsString('products_categories', $gaps->incompleteSql(false));
        self::assertStringContainsString('products_categories', $gaps->incompleteSql(true));
        self::assertStringContainsString('pd.page_title', $gaps->incompleteSql(true));

        Registry::set('addons.unitgaps', ['seo_field_page_title' => 'N']);
        self::assertStringNotContainsString('pd.page_title', $gaps->incompleteSql(true));
    }
}
