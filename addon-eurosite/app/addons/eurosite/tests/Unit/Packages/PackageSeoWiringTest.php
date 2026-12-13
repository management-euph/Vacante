<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Packages;

use PHPUnit\Framework\TestCase;

/**
 * The Eurosite hotels' Packages SEO texts (SEO Templates › Packages; Travel
 * Core's PackageSeo) follow the package routes: written after every package
 * routes job, even one whose calls all failed, next to the package
 * features, and for a hotel product as soon as it is made.
 */
final class PackageSeoWiringTest extends TestCase
{
    private static function source(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testTheRoutesJobWritesThem(): void
    {
        $job = self::source('src/Cron/Commands/PackageRoutesSyncCommand.php');

        $seo = (int) strpos($job, '$this->writePackageSeo();');
        self::assertGreaterThan((int) strpos($job, '$this->writePackageFeatures();'), $seo, 'after the package features');
        self::assertLessThan((int) strpos($job, "throw new \\RuntimeException(implode('; ', \$errors));"), $seo, 'before a run whose calls all failed ends');
        self::assertStringContainsString("(new PackageSeo())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'));", $job);
        self::assertStringContainsString("'Eurosite: package SEO texts failed: '", $job, 'a failure is logged, never the job\'s undoing');
    }

    public function testANewHotelProductGetsThem(): void
    {
        $factory = self::source('src/Services/EurositeProductFactory.php');

        $features = (int) strpos($factory, "(new PackageFeatures())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'), [\$productId]);");
        $seo = (int) strpos($factory, "(new PackageSeo())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'), [\$productId]);");
        self::assertGreaterThan(0, $features);
        self::assertGreaterThan($features, $seo, 'after its Hotels texts and its package features');
        self::assertStringContainsString('"Eurosite: package SEO texts for {$productCode}: "', $factory, 'on its own: a failure leaves the product made');
    }
}
