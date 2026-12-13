<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Providers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\PackageSeoSourceInterface;

/**
 * What Sphinx gives Travel Core's PackageSeo: the SEO Templates page whose
 * Packages tab writes its hotels' texts, and each hotel product's own
 * placeholders, the ones its product was made with.
 */
#[CoversClass(SphinxPackageModesProvider::class)]
final class SphinxPackageSeoSourceTest extends TestCase
{
    protected function setUp(): void
    {
        DbStub::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testItsPackagesTabIsOnTheSphinxPage(): void
    {
        $provider = new SphinxPackageModesProvider();

        self::assertInstanceOf(PackageSeoSourceInterface::class, $provider);
        self::assertSame('sphinx_holidays', $provider->seoAddon());
    }

    /**
     * In a process of its own: SphinxProductFactory::buildPlaceholders() draws
     * the stars with Travel Core's SEO engine, which the other tests run
     * without (CircuitColumnsAndDescriptionsTest).
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testEachProductGetsItsHotelsPlaceholders(): void
    {
        if (!defined('BOOTSTRAP')) {
            define('BOOTSTRAP', true);
        }
        require_once dirname(__DIR__, 7) . '/addon-travel-core/app/addons/travel_core/functions/seo.php';
        require_once dirname(__DIR__, 2) . '/Fixtures/store_country_names.php';

        $queries = [];
        DbStub::$getArray = static function (string $query, ...$params) use (&$queries): array {
            $queries[] = [$query, $params];

            return [
                ['hotel_id' => '3612', 'product_id' => '501', 'name' => 'Serenis', 'classification' => '5', 'destination_name' => 'Side', 'country_name' => 'Turkey', 'country_code' => 'TR', 'region_name' => 'Antalya'],
                ['hotel_id' => '4410', 'product_id' => '502', 'name' => 'Limak', 'classification' => '4', 'destination_name' => 'Belek', 'country_name' => 'Turkey', 'country_code' => null, 'region_name' => 'Antalya'],
            ];
        };

        $placeholders = (new SphinxPackageModesProvider())->hotelSeoPlaceholders([501, 502]);

        self::assertSame([501, 502], array_keys($placeholders));
        self::assertSame('Serenis', $placeholders[501]['name']);
        self::assertSame('5', $placeholders[501]['classification']);
        self::assertSame('★★★★★', $placeholders[501]['stars_emoji']);
        self::assertSame('Side', $placeholders[501]['city']);
        self::assertSame('Turkey', $placeholders[501]['country'], 'Sphinx\'s name: the address is made from it');
        $translated = $placeholders[501]['country_translated'];
        self::assertInstanceOf(\Closure::class, $translated);
        self::assertSame('Turcia', $translated('ro'), 'the store\'s name in the page\'s language');
        self::assertSame('Turkey', $translated('en'));
        $noCode = $placeholders[502]['country_translated'];
        self::assertInstanceOf(\Closure::class, $noCode);
        self::assertSame('Turkey', $noCode('ro'), 'no country code: Sphinx\'s name');
        self::assertSame('Belek', $placeholders[502]['city']);
        self::assertSame(date('Y'), $placeholders[502]['year']);
        self::assertCount(1, $queries, 'one read for every product');
        self::assertSame([[501, 502]], $queries[0][1]);
    }

    public function testNoProductNoRead(): void
    {
        DbStub::$getArray = static fn (): array => self::fail('nothing to read');

        self::assertSame([], (new SphinxPackageModesProvider())->hotelSeoPlaceholders([]));
    }
}
