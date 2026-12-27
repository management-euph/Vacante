<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Packages;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Providers\EurositePackageModesProvider;
use Tygh\Addons\Eurosite\Repository\HotelRepository;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\PackageSeoSourceInterface;

/**
 * What Eurosite gives Travel Core's PackageSeo: the SEO Templates page whose
 * Packages tab writes its hotels' texts, and each hotel product's own
 * placeholders, the ones its product was made with.
 */
#[CoversClass(EurositePackageModesProvider::class)]
#[CoversClass(HotelRepository::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PackageSeoSourceTest extends TestCase
{
    protected function setUp(): void
    {
        eval('namespace Tygh; class Registry {
            public static function get($k) { return ["addons.eurosite" => ["commission" => "10"], "addons.travel_core.round_prices" => "Y"][$k] ?? null; }
        }');
        ConfigProvider::resetSettingsCache();
        DbStub::reset();
        Container::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        Container::reset();
    }

    public function testItsPackagesTabIsOnTheEurositePage(): void
    {
        $provider = new EurositePackageModesProvider();

        self::assertInstanceOf(PackageSeoSourceInterface::class, $provider);
        self::assertSame('eurosite', $provider->seoAddon());
    }

    public function testEachProductGetsItsHotelsPlaceholders(): void
    {
        $queries = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$queries): array {
            $queries[] = [$query, $params];

            return [
                ['product_id' => '601', 'tourop_code' => 'EUS', 'product_code' => 'MAMAIA1', 'name' => 'Hotel Rex', 'category' => '5', 'city_code' => 'MAM', 'city_name' => 'Mamaia', 'country_code' => 'RO', 'country_name' => 'România', 'sync_status' => 'active', 'min_price' => '460.00', 'price_currency' => 'EUR'],
                ['product_id' => '601', 'tourop_code' => 'EUS', 'product_code' => 'MAMAIA2', 'name' => 'Hotel Rex (old)', 'category' => '5', 'city_code' => 'MAM', 'city_name' => 'Mamaia', 'country_code' => 'RO', 'country_name' => 'România', 'sync_status' => 'inactive'],
                ['product_id' => '602', 'tourop_code' => 'EUS', 'product_code' => 'GOLDEN', 'name' => 'Golden Tulip', 'category' => '4', 'city_code' => 'SUN', 'city_name' => '', 'country_code' => 'BG', 'country_name' => 'Bulgaria', 'sync_status' => 'inactive'],
            ];
        };

        $placeholders = (new EurositePackageModesProvider())->hotelSeoPlaceholders([601, 602]);

        self::assertSame([601, 602], array_keys($placeholders), 'one hotel per product');
        self::assertSame('Hotel Rex', $placeholders[601]['name'], 'an active one first');
        self::assertSame('5', $placeholders[601]['classification']);
        self::assertSame('★★★★★', $placeholders[601]['stars_emoji']);
        self::assertSame('Mamaia', $placeholders[601]['city']);
        self::assertSame('România', $placeholders[601]['country']);
        self::assertSame('506', $placeholders[601]['min_price'], 'with the commission of the add-on\'s settings');
        self::assertSame('SUN', $placeholders[602]['city'], 'a city with no name: its code, as the product was made');
        self::assertSame(date('Y'), $placeholders[602]['year']);
        self::assertCount(1, $queries, 'one read for every product');
        self::assertStringContainsString('WHERE h.product_id IN (?n)', $queries[0][0]);
        self::assertStringContainsString("ORDER BY h.product_id, h.sync_status = 'active' DESC", $queries[0][0]);
        self::assertStringNotContainsString("AND h.sync_status = 'active'", $queries[0][0], 'a hotel no longer listed still gets its Hotels texts back');
        self::assertStringContainsString('COALESCE(ci.name, \'\') AS city_name', $queries[0][0], 'the columns linkedBatchForSeo() reads');
        self::assertSame([[601, 602]], $queries[0][1]);
    }

    public function testNoProductNoRead(): void
    {
        DbStub::$getArray = static fn (): array => self::fail('nothing to read');

        self::assertSame([], (new EurositePackageModesProvider())->hotelSeoPlaceholders([]));
    }
}
