<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Packages;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Providers\EurositePackageModesProvider;

/**
 * The Eurosite hotels' package features (Feature Mappings › Packages;
 * docs/packages-features-seo-plan.md §3) are written after every package
 * routes job, even one whose calls all failed, and for a hotel product as
 * soon as it is made; both under the name Eurosite registers its packages
 * with.
 */
final class PackageFeaturesWiringTest extends TestCase
{
    private static function source(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testTheRoutesJobWritesThem(): void
    {
        $job = self::source('src/Cron/Commands/PackageRoutesSyncCommand.php');

        $write = (int) strpos($job, '$this->writePackageFeatures();');
        self::assertGreaterThan((int) strpos($job, 'foreach (self::TRANSPORTS as $transport) {'), $write, 'after both transports');
        self::assertLessThan((int) strpos($job, "throw new \\RuntimeException(implode('; ', \$errors));"), $write, 'before a run whose calls all failed ends');
        self::assertStringContainsString("(new PackageFeatures())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'));", $job);
        self::assertStringContainsString("'Eurosite: package features failed: '", $job, 'a failure is logged, never the job\'s undoing');
    }

    public function testANewHotelProductGetsThem(): void
    {
        $factory = self::source('src/Services/EurositeProductFactory.php');

        $link = (int) strpos($factory, '$this->hotels->linkProduct($tourop, $code, $productId);');
        $write = (int) strpos($factory, "(new PackageFeatures())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'), [\$productId]);");
        self::assertGreaterThan(0, $link);
        self::assertGreaterThan($link, $write, 'once the product is linked to its hotel');
    }

    public function testUnderTheNameEurositeRegistersItsPackagesWith(): void
    {
        self::assertMatchesRegularExpression(
            "/setPackageModesProvider\\(\\s*'" . EurositePackageModesProvider::PROVIDER . "',\\s*new \\\\Tygh\\\\Addons\\\\Eurosite\\\\Providers\\\\EurositePackageModesProvider\\(\\)/",
            self::source('init.php'),
        );
    }
}
