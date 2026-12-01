<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;

/**
 * The add-on installs before its init.php ever runs: CS-Cart loads func.php
 * and calls the install functions from there. On CS-Cart 4.22.1 the console
 * installer died on "Class Tygh\Addons\NovotonHolidays\Install\SchemaMigrator not found" when only init.php registered
 * the autoloader. autoload.php registers it for both files.
 */
final class InstallAutoloadTest extends TestCase
{
    private const string ADDON = __DIR__ . '/../../..';

    public function testFuncPhpAndInitPhpBothRegisterTheAutoloader(): void
    {
        foreach (['func.php', 'init.php'] as $file) {
            self::assertStringContainsString(
                "require_once __DIR__ . '/autoload.php';",
                (string) file_get_contents(self::ADDON . '/' . $file),
                $file,
            );
        }
        self::assertStringNotContainsString('spl_autoload_register', (string) file_get_contents(self::ADDON . '/init.php'), 'one autoloader, in autoload.php');
    }

    /** In a clean PHP process (no CS-Cart, no init.php, no Composer): only autoload.php. */
    public function testAutoloadPhpAloneFindsTheClassesTheInstallNeeds(): void
    {
        $script = <<<'PHP'
            <?php
            define('BOOTSTRAP', true);
            require $argv[1];
            foreach (array_slice($argv, 2) as $class) {
                echo $class, '=', class_exists($class) ? 'yes' : 'no', "\n";
            }
            PHP;
        $tmp = tempnam(sys_get_temp_dir(), 'autoload') . '.php';
        file_put_contents($tmp, $script);

        try {
            $classes = [\Tygh\Addons\NovotonHolidays\Install\SchemaMigrator::class, \Tygh\Addons\NovotonHolidays\Install\AliasSeeder::class, \Tygh\Addons\NovotonHolidays\Constants::class];
            $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp) . ' ' . escapeshellarg(self::ADDON . '/autoload.php');
            foreach ($classes as $class) {
                $cmd .= ' ' . escapeshellarg($class);
            }
            exec($cmd . ' 2>&1', $lines, $exitCode);
        } finally {
            @unlink($tmp);
        }

        $output = implode("\n", $lines);
        self::assertSame(0, $exitCode, $output);
        foreach ($classes as $class) {
            self::assertStringContainsString($class . '=yes', $output);
        }
    }
}
