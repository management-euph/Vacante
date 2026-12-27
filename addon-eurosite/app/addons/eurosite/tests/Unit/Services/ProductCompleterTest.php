<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Repository\HotelRepository;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\EurositeProductFactory;
use Tygh\Addons\Eurosite\Services\ProductCompleter;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Services\ProductGaps;

/**
 * A product imported with its code, name and SEO name gets the rest from
 * Eurosite; what is already written, and the SEO name, stay as they are. Run
 * against the real SEO engine and the built-in templates, in "Overwrite all"
 * mode (the default).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductCompleterTest extends TestCase
{
    private const array HOTEL = [
        'tourop_code' => 'LA', 'product_code' => 'RO0233', 'name' => 'BULEVARD CM', 'category' => 4, 'product_id' => null,
        'country_code' => 'RO', 'country_name' => 'Romania', 'city_code' => 'ROCNS', 'city_name' => 'Constanta',
        'description' => '<p>Vis-a-vis de Lake View.</p>', 'pictures_json' => '["https://img.example/1.jpg","https://img.example/2.jpg"]',
    ];

    /** @var array<string, array<string, string>> lang_code => column => text written */
    private array $written = [];

    /** @var list<string> */
    private array $queries = [];

    /** @var list<array{0: array<string, mixed>, 1: int}> */
    public static array $productUpdates = [];

    public static int $images = 0;

    private bool $hasCategory = false;

    private int $quantity = 0;

    protected function setUp(): void
    {
        defined('BOOTSTRAP') || define('BOOTSTRAP', true);
        defined('CART_LANGUAGE') || define('CART_LANGUAGE', 'ro');
        eval('namespace Tygh; class Registry {
            public static function get($k) { return $k === "addons.eurosite" ? $GLOBALS["eurosite_test_settings"] : null; }
        }');
        eval('function fn_eurosite_seo_defaults(string $type = "hotels"): array { return \Tygh\Addons\Eurosite\Seo\SeoTemplateDefinitions::defaults($type); }
        function fn_update_product(array $data, int $id, string $lang): int { \\' . self::class . '::$productUpdates[] = [$data, $id]; return $id; }
        function fn_travel_core_get_or_create_child_category(int $parent, string $name): int { return $parent . strlen($name); }
        function fn_travel_core_attach_images_from_urls(int $id, array $urls): int { return \\' . self::class . '::$images = count($urls); }');
        require_once dirname(__DIR__, 7) . '/addon-travel-core/app/addons/travel_core/functions/seo.php';

        self::$productUpdates = [];
        self::$images = 0;
        $this->settings();
        DbStub::reset();
        DbStub::$getFields = static fn (string $q): array => str_contains($q, '?:languages') ? ['en', 'ro'] : [];
        DbStub::$getRow = static fn (string $q): array => str_contains($q, 'FROM ?:products') ? ['product_id' => 14] : [];
        DbStub::$getField = fn (string $q): mixed => match (true) {
            str_contains($q, '?:products_categories') => $this->hasCategory ? 9 : null,
            str_contains($q, '?:images_links') => self::$images,
            default => null,
        };
        DbStub::$query = function (string $q, mixed ...$params): int {
            $this->queries[] = $q;
            if (preg_match('/^UPDATE \?:product_descriptions SET (\w+) = \?s WHERE .* AND \(\?p\)$/', $q, $m) === 1) {
                self::assertIsString($params[0]);
                self::assertIsString($params[2]);
                self::assertIsString($params[3]);
                self::assertStringContainsString("{$m[1]} IS NULL OR TRIM({$m[1]}) = ''", $params[3], 'only while still empty');
                $this->written[$params[2]][$m[1]] = $params[0];

                return 1;
            }
            if (str_starts_with($q, 'UPDATE ?:products SET amount')) {
                self::assertStringContainsString('AND amount = 0', $q);

                return $this->quantity === 0 ? 1 : 0;
            }

            return 0;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        ConfigProvider::resetSettingsCache();
    }

    private function settings(int $root = 0): void
    {
        $GLOBALS['eurosite_test_settings'] = ['hotels_category_id' => $root];
        ConfigProvider::resetSettingsCache();
    }

    /**
     * @param array<string, string> $texts
     *
     * @return array<string, string>
     */
    private static function row(string $lang, array $texts = []): array
    {
        return ['lang_code' => $lang, ...array_fill_keys(ProductGaps::TEXT_FIELDS, ''), ...$texts];
    }

    /**
     * @param list<array<string, string>> $rows the product's texts
     * @param array<string, mixed> $hotel
     *
     * @return array{filled: list<string>, missing: list<string>}
     */
    private function complete(array $rows, array $hotel = []): array
    {
        DbStub::$getArray = static fn (string $q): array => str_contains($q, '?:product_descriptions') ? $rows : [];

        return (new ProductCompleter(new EurositeProductFactory(new HotelRepository())))->complete($hotel + self::HOTEL, 14);
    }

    public function testAnImportedProductGetsItsTextsInEachLanguageUnderItsOwnName(): void
    {
        $result = $this->complete([self::row('ro', ['product' => 'Hotel Bulevard'])]);

        self::assertSame('Hotel Bulevard ★★★★ - Constanta, Romania', $this->written['ro']['page_title'], 'not "BULEVARD CM"');
        self::assertSame('Rezervă Hotel Bulevard în Constanta, Romania.', $this->written['ro']['meta_description']);
        self::assertSame('<p>Vis-a-vis de Lake View.</p>', $this->written['ro']['full_description']);
        self::assertArrayNotHasKey('product', $this->written['ro'], 'its name stays');
        self::assertSame('Hotel Bulevard', $this->written['en']['product'], 'a language that had no row');
        self::assertSame('Book Hotel Bulevard in Constanta, Romania.', $this->written['en']['meta_description']);
        self::assertSame(['product', 'page_title', 'meta_description', 'meta_keywords', 'full_description', 'quantity', 'images'], $result['filled']);
        self::assertSame([], $result['missing']);
    }

    public function testAProductWithoutANameTakesEurosites(): void
    {
        $this->complete([self::row('ro', ['product' => 'EUS-LA-RO0233']), self::row('en')], ['name' => 'EAGLE&#039;S NEST']);

        self::assertSame("EAGLE'S NEST", $this->written['ro']['product'], 'a name that is only the code is no name');
        self::assertSame("EAGLE'S NEST", $this->written['en']['product']);
    }

    public function testWhatIsWrittenStaysEvenInOverwriteAllMode(): void
    {
        $this->settings(500);
        $this->hasCategory = true;
        $this->quantity = 3;
        self::$images = 1;
        $result = $this->complete([
            self::row('ro', ['product' => 'Hotel Bulevard', 'page_title' => 'Titlul meu', 'meta_description' => 'x', 'meta_keywords' => 'x', 'full_description' => 'Textul meu']),
            self::row('en', ['product' => 'Hotel Bulevard', 'meta_description' => 'x', 'meta_keywords' => 'x', 'full_description' => 'My text']),
        ]);

        self::assertArrayNotHasKey('ro', $this->written);
        self::assertSame(['page_title'], array_keys($this->written['en']));
        self::assertSame(['page_title'], $result['filled']);
        self::assertSame([], self::$productUpdates, 'its category stays');
        self::assertSame(1, self::$images, 'its picture stays');
    }

    public function testTheCategoryIsMadeUnderTheRootAndTheSeoNameNeverWritten(): void
    {
        $this->settings(500);
        $result = $this->complete([self::row('ro', ['product' => 'Hotel Bulevard']), self::row('en')]);

        self::assertContains('category', $result['filled']);
        // 500 › Romania › Constanta, by the stub's "parent + length of the name".
        self::assertSame([[['main_category' => 50079, 'category_ids' => [50079]], 14]], self::$productUpdates);
        self::assertSame([], array_filter($this->queries, static fn (string $q): bool => str_contains($q, 'seo_name')));
    }

    public function testWhatEurositeLacksIsReported(): void
    {
        $result = $this->complete([self::row('ro', ['product' => 'Hotel Bulevard'])], ['description' => '', 'pictures_json' => '[]']);

        self::assertSame(['full_description', 'images'], $result['missing']);
        self::assertNotContains('images', $result['filled']);
    }

    public function testTheCategoryCountsAsMissingOnlyWithARoot(): void
    {
        $completer = new ProductCompleter(new EurositeProductFactory(new HotelRepository()));

        self::assertStringNotContainsString('products_categories', $completer->incompleteSql());
        $this->settings(500);
        self::assertStringContainsString('products_categories', $completer->incompleteSql());
        self::assertStringContainsString('pd.page_title', $completer->incompleteSql());
    }
}
