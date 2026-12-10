<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Repository\PackageSeoRepository;

/**
 * The table of the hotel products the Packages templates write
 * (PackageSeo) reaches every store as the circuits' departures do: fresh
 * installs and upgrades through addon.xml, stores updated by pulling code
 * through the runtime heal. All three must create the same table, so
 * addon.xml's statements are pinned to the repository's.
 */
final class PackageSeoTableTest extends TestCase
{
    private static function squash(string $sql): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $sql));
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public function testAddonXmlCreatesTheSameTableForInstallAndUpgrade(): void
    {
        $xml = simplexml_load_file(self::root() . '/addon.xml');
        self::assertNotFalse($xml);

        $items = [];
        foreach ($xml->xpath('//queries/item') ?: [] as $item) {
            $sql = (string) $item;
            if (str_contains($sql, 'CREATE TABLE IF NOT EXISTS `?:travel_package_seo`')) {
                $items[] = ['for' => (string) ($item['for'] ?? ''), 'sql' => self::squash($sql)];
            }
        }

        $expected = self::squash(PackageSeoRepository::CREATE_SQL);
        self::assertSame([['for' => '', 'sql' => $expected], ['for' => 'upgrade', 'sql' => $expected]], $items);
    }

    public function testTheRuntimeHealCreatesTheTable(): void
    {
        $func = (string) file_get_contents(self::root() . '/func.php');
        $heal = substr($func, (int) strpos($func, 'function fn_travel_core_ensure_schema('));

        self::assertStringContainsString("require_once __DIR__ . '/src/Repository/PackageSeoRepository.php';", $heal, 'by path: post_install runs before the autoloader');
        self::assertStringContainsString('PackageSeoRepository::ensureTable();', $heal);
    }

    public function testUninstallDropsTheTable(): void
    {
        $func = (string) file_get_contents(self::root() . '/func.php');
        $uninstall = substr($func, (int) strpos($func, 'function fn_travel_core_uninstall('), 3000);

        self::assertStringContainsString("db_query('DROP TABLE IF EXISTS ?:travel_package_seo');", $uninstall);
        self::assertStringContainsString(
            '<item for="uninstall">DROP TABLE IF EXISTS `?:travel_package_seo`</item>',
            (string) file_get_contents(self::root() . '/addon.xml'),
        );
    }

    /** One row per product, whichever supplier holds it; its fields before, in every language. */
    public function testAProductIsHeldOnce(): void
    {
        $create = self::squash(PackageSeoRepository::CREATE_SQL);

        self::assertStringContainsString('PRIMARY KEY (`product_id`)', $create);
        self::assertStringContainsString('KEY `idx_provider` (`provider`)', $create);
        self::assertStringContainsString('`previous` MEDIUMTEXT NOT NULL', $create);
    }
}
