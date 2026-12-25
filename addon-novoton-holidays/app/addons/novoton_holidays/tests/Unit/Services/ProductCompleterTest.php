<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Api\Contracts\HotelApiClientInterface;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\NovotonHolidays\Services\HotelImageSync;
use Tygh\Addons\NovotonHolidays\Services\ProductCompleter;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryMemoryTable;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryTreeFake;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
use Tygh\Addons\NovotonHolidays\Tests\Support\FakeProductImages;
use Tygh\Addons\NovotonHolidays\Tests\Support\PhotoTable;

/**
 * A product imported with its code and SEO name alone gets the rest from
 * Novoton; what is already written, and the SEO name, stay as they are. Run
 * against the real SEO engine, in "Overwrite all" mode (the default).
 */
#[CoversClass(ProductCompleter::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductCompleterTest extends TestCase
{
    private const array HOTEL = [
        'hotel_id' => '476', 'hotel_name' => 'ADMIRAL', 'property_type' => 'hotel', 'star_rating' => 5,
        'city' => 'GOLDEN SANDS', 'region' => 'VARNA', 'country' => 'BULGARIA',
    ];

    /** @var array<string, array<string, string>> lang_code => column => text written */
    private array $written = [];

    /** @var list<string> */
    private array $queries = [];

    /** @var list<array{0: array<string, mixed>, 1: int}> */
    public static array $productUpdates = [];

    private bool $hasCategory = false;

    private bool $hasImage = false;

    protected function setUp(): void
    {
        defined('BOOTSTRAP') || define('BOOTSTRAP', true);
        $core = dirname(__DIR__, 7) . '/addon-travel-core/app/addons/travel_core/functions/seo.php';
        require_once $core;
        require_once dirname(__DIR__, 3) . '/src/Services/ServiceLoader.php';
        require_once dirname(__DIR__, 3) . '/functions/formatting.php';
        if (!defined('CART_LANGUAGE')) {
            define('CART_LANGUAGE', 'en');
        }
        eval('function fn_novoton_holidays_seo_defaults(): array { return [
            "seo_overwrite_mode" => "override_all",
            "seo_product_name" => "{{name}}",
            "seo_page_title" => "{{name}} - {{city}}, {{country}}",
            "seo_name_slug" => "{{name}}-{{city}}-{{country}}",
        ]; }
        function fn_update_product(array $data, int $id, string $lang): int { \\' . self::class . '::$productUpdates[] = [$data, $id]; return $id; }');

        self::$productUpdates = [];
        DbStub::reset();
        DbStub::$getField = fn (string $q): mixed => match (true) {
            str_contains($q, '?:products_categories') => $this->hasCategory ? 9 : null,
            str_contains($q, '?:images_links') => $this->hasImage ? 7 : null,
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
            }

            return 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** @param array<string, string> $texts */
    private static function row(string $lang, array $texts = []): array
    {
        return ['lang_code' => $lang, ...array_fill_keys(ProductCompleter::TEXT_FIELDS, ''), ...$texts];
    }

    /**
     * @param list<array<string, string>> $rows the product's texts
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     */
    private function complete(array $rows, string $description = '<Description><p>By the sea.</p></Description>', bool $root = false): array
    {
        DbStub::$getArray = static fn (string $q): array => str_contains($q, '?:product_descriptions') ? $rows : [];
        $api = $this->createStub(HotelApiClientInterface::class);
        $api->method('getHotelDescription')->willReturn(new \SimpleXMLElement($description === 'refused'
            ? '<error><err>Invalid username or password!</err></error>'
            : "<hotel_description>{$description}</hotel_description>"));
        $api->method('getHotelImages')->willReturn(new \SimpleXMLElement('<hotel_images><url>/a.jpg</url></hotel_images>'));
        $photos = new HotelImageSync(new PhotoTable(), new FakeProductImages(), static fn (string $url): string => (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        ), true);
        $tree = new CategoryTreeFake();
        $tree->add(500, 0, ['en' => 'Hotels']);

        return (new ProductCompleter($api, new HotelCategoryResolver($root ? 500 : 0, true, $tree, new CategoryMemoryTable()), $photos))
            ->complete(self::HOTEL, 14);
    }

    public function testAnImportedShellGetsItsTextsInEachLanguage(): void
    {
        $result = $this->complete([self::row('en'), self::row('ro', ['product' => 'NVT476'])]);

        self::assertSame('Admiral Hotel', $this->written['ro']['product'], 'a name that is only the code is no name');
        self::assertSame('Admiral Hotel - Nisipurile de Aur, Bulgaria', $this->written['ro']['page_title']);
        self::assertSame('Admiral Hotel - Golden Sands, Bulgaria', $this->written['en']['page_title']);
        self::assertStringContainsString('By the sea.', $this->written['ro']['full_description']);
        self::assertContains('product', $result['filled']);
        self::assertContains('photos', $result['filled']);
        self::assertSame([], $result['missing']);
        self::assertTrue($result['answered']);
    }

    public function testWhatIsWrittenStaysEvenInOverwriteAllMode(): void
    {
        $this->hasCategory = true;
        $this->hasImage = true;
        $result = $this->complete([
            self::row('en', ['product' => 'My name', 'page_title' => 'My title', 'full_description' => 'My text']),
            self::row('ro', ['product' => 'Numele meu', 'full_description' => 'Textul meu']),
        ], root: true);

        self::assertArrayNotHasKey('en', $this->written);
        self::assertSame(['page_title'], array_keys($this->written['ro']));
        self::assertSame(['page_title'], $result['filled']);
        self::assertSame([], self::$productUpdates, 'its category stays');
    }

    public function testTheSeoNameIsNeverWritten(): void
    {
        $this->complete([self::row('en'), self::row('ro')], root: true);

        self::assertSame([], array_filter($this->queries, static fn (string $q): bool => str_contains($q, 'seo_name')));
        self::assertCount(1, self::$productUpdates);
        self::assertSame(['main_category', 'category_ids'], array_keys(self::$productUpdates[0][0]));
        self::assertSame(14, self::$productUpdates[0][1]);
    }

    public function testWhatNovotonLacksIsReportedAndARefusalIsNoAnswer(): void
    {
        $none = $this->complete([self::row('en')], '<Description/>');
        self::assertSame(['full_description'], $none['missing']);
        self::assertTrue($none['answered']);

        $refused = $this->complete([self::row('en')], 'refused');
        self::assertFalse($refused['answered']);
        self::assertStringNotContainsString('Invalid', $this->written['en']['full_description'] ?? '');
    }

    public function testTheCategoryCountsOnlyWithARoot(): void
    {
        $api = $this->createStub(HotelApiClientInterface::class);
        $tree = new CategoryTreeFake();
        $tree->add(500, 0, ['en' => 'Hotels']);
        $sql = static fn (int $root): string => (new ProductCompleter(
            $api,
            new HotelCategoryResolver($root, true, $tree, new CategoryMemoryTable()),
        ))->incompleteSql();

        self::assertStringNotContainsString('products_categories', $sql(0));
        self::assertStringContainsString('products_categories', $sql(500));
    }
}
