<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;

/**
 * The Sphinx hotels' Packages SEO texts (SEO Templates › Packages; Travel
 * Core's PackageSeo) follow the package routes: written after every package
 * routes sync, next to the package features, and for a hotel product as
 * soon as it is made; the Packages tab's "Apply templates now" writes them
 * too, and its preview shows a hotel with a departure ahead.
 */
final class PackageSeoWiringTest extends TestCase
{
    private static function source(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testTheRoutesSyncWritesThem(): void
    {
        $sync = self::source('src/Services/PackageRouteSyncService.php');

        $features = (int) strpos($sync, '$this->writePackageFeatures();');
        $seo = (int) strpos($sync, '$this->writePackageSeo();');
        self::assertGreaterThan($features, $seo, 'after the package features');
        self::assertLessThan((int) strpos($sync, "\$stats['success'] = empty(\$stats['error']);"), $seo, 'whatever the API answered');
        self::assertStringContainsString("(new PackageSeo())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'));", $sync);
        self::assertStringContainsString("'Sphinx: package SEO texts failed: '", $sync, 'a failure is logged, never the sync\'s undoing');
    }

    public function testANewHotelProductGetsThem(): void
    {
        $factory = self::source('src/Helpers/SphinxProductFactory.php');

        $features = (int) strpos($factory, "(new PackageFeatures())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'), [\$productId]);");
        $seo = (int) strpos($factory, "(new PackageSeo())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'), [\$productId]);");
        self::assertGreaterThan(0, $features);
        self::assertGreaterThan($features, $seo, 'after its Hotels texts and its package features');
        self::assertStringContainsString('"Sphinx: package SEO texts failed for hotel {$hotelId}: "', $factory, 'on its own: a failure leaves the product made');
    }

    public function testThePackagesTabAppliesAndPreviewsThem(): void
    {
        $controller = self::source('controllers/backend/sphinx_seo_templates.php');

        self::assertStringContainsString('return fn_travel_core_seo_page_package_apply($seoSet, SphinxPackageModesProvider::PROVIDER, $_REQUEST, $seoPage);', $controller);
        self::assertStringContainsString("\$sample = (new PackageSeo())->sample(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'));", $controller);
    }
}
