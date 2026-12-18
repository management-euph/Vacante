<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Schema;

use PHPUnit\Framework\TestCase;

/**
 * Every backend controller the add-on adds is named in its admin permission
 * schema, with a string privilege for every mode it answers: CS-Cart lets
 * any administrator open a controller the schema leaves out.
 */
final class AdminPermissionsTest extends TestCase
{
    private const string ADDON_DIR = __DIR__ . '/../../app/addons/netopia_payments';

    /** Controllers that extend a core controller (*.post.php) use core's privileges. */
    private const array CORE_EXTENSIONS = ['orders', 'payments'];

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        if (!defined('BOOTSTRAP')) {
            define('BOOTSTRAP', true);
        }
        $schema = [];
        $result = require self::ADDON_DIR . '/schemas/permissions/admin.post.php';
        self::assertIsArray($result);

        return $result;
    }

    /**
     * @return array<string, string> controller => source
     */
    private static function addonControllers(): array
    {
        $controllers = [];
        foreach (glob(self::ADDON_DIR . '/controllers/backend/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            if (str_ends_with($name, '.post') || str_ends_with($name, '.pre')) {
                self::assertContains(strtok($name, '.'), self::CORE_EXTENSIONS, "{$name}: a new core extension needs a look at its privileges");
                continue;
            }
            $controllers[$name] = (string) file_get_contents($file);
        }

        return $controllers;
    }

    public function testEveryAddonControllerIsInTheSchema(): void
    {
        $controllers = self::addonControllers();
        self::assertNotEmpty($controllers);

        $schema = self::schema();
        foreach (array_keys($controllers) as $controller) {
            self::assertArrayHasKey($controller, $schema, "{$controller} is open to every administrator");
            self::assertIsString($schema[$controller]['permissions'] ?? null, "{$controller}: a string fallback privilege");
        }
    }

    public function testEveryModeAControllerAnswersHasAStringPrivilege(): void
    {
        $schema = self::schema();
        foreach (self::addonControllers() as $controller => $source) {
            preg_match_all('/\$mode\s*!==\s*\'([a-z_]+)\'/', $source, $m);
            self::assertNotEmpty($m[1], "{$controller}: no mode guard found");
            foreach ($m[1] as $mode) {
                $modes = $schema[$controller]['modes'] ?? [];
                self::assertIsArray($modes);
                self::assertIsString($modes[$mode]['permissions'] ?? null, "{$controller}.{$mode} needs a string privilege");
            }
        }
    }

    public function testMoneyAndCustomerEmailNeedEditOrder(): void
    {
        $schema = self::schema();
        self::assertSame('edit_order', $schema['netopia_refund']['modes']['process']['permissions']);
        self::assertSame('edit_order', $schema['netopia_payment_link']['modes']['generate']['permissions']);
        self::assertSame('edit_order', $schema['netopia_payment_link']['modes']['send']['permissions']);
        self::assertSame('manage_payments', $schema['netopia_config']['modes']['test']['permissions']);
    }
}
