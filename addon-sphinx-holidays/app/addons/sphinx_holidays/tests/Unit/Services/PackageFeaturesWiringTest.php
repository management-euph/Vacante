<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;

/**
 * The Sphinx hotels' package features (Feature Mappings › Packages;
 * docs/packages-features-seo-plan.md §3) are written after every package
 * routes sync, failed API calls included, and for a hotel product as soon as
 * it is made; both under the name Sphinx registers its packages with.
 */
final class PackageFeaturesWiringTest extends TestCase
{
    private static function source(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testTheRoutesSyncWritesThem(): void
    {
        $sync = self::source('src/Services/PackageRouteSyncService.php');

        $upsert = (int) strpos($sync, '$this->upsertBatch($batch)');
        $write = (int) strpos($sync, '$this->writePackageFeatures();');
        self::assertGreaterThan(0, $upsert);
        self::assertGreaterThan($upsert, $write, 'after the routes are saved');
        self::assertLessThan((int) strpos($sync, "\$stats['success'] = empty(\$stats['error']);"), $write, 'whatever the API answered');
        self::assertStringContainsString("(new PackageFeatures())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'));", $sync);
        self::assertStringContainsString("'Sphinx: package features failed: '", $sync, 'a failure is logged, never the sync\'s undoing');
    }

    public function testANewHotelProductGetsThem(): void
    {
        $factory = self::source('src/Helpers/SphinxProductFactory.php');

        $link = (int) strpos($factory, '$this->hotelRepo->linkToProduct($hotelId, $productId);');
        $write = (int) strpos($factory, "(new PackageFeatures())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'), [\$productId]);");
        self::assertGreaterThan(0, $link);
        self::assertGreaterThan($link, $write, 'once the product is linked to its hotel');
    }

    public function testUnderTheNameSphinxRegistersItsPackagesWith(): void
    {
        self::assertMatchesRegularExpression(
            "/setPackageModesProvider\\(\\s*'" . SphinxPackageModesProvider::PROVIDER . "',\\s*new \\\\Tygh\\\\Addons\\\\SphinxHolidays\\\\Providers\\\\SphinxPackageModesProvider\\(\\)/",
            self::source('init.php'),
        );
    }
}
