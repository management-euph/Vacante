<?php

declare(strict_types=1);

namespace Tygh\Addons\FgoInvoicing\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\FgoInvoicing\Tests\Support\DbStub;

require_once __DIR__ . '/../../../functions/install.php';

/**
 * The install adds the billing columns to user_profiles, each only when
 * information_schema says it is missing. The table name went in through ?p,
 * unquoted, so MariaDB read `cscart_user_profiles` as a column ("Unknown
 * column … in 'WHERE'") and CS-Cart refused the install.
 */
final class PostInstallTest extends TestCase
{
    protected function setUp(): void
    {
        DbStub::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testEachColumnIsLookedUpWithTheTableNameQuotedAndTheStoresPrefix(): void
    {
        DbStub::$field = 0;

        fn_fgo_invoicing_post_install();

        $lookups = DbStub::calls('information_schema.COLUMNS');
        self::assertCount(4, $lookups);
        foreach ($lookups as $lookup) {
            self::assertStringContainsString("TABLE_NAME = '?:user_profiles'", $lookup['query'], 'a string, with CS-Cart\'s ?: prefix');
            self::assertStringNotContainsString('?p', $lookup['query']);
            self::assertStringNotContainsString('cscart_', $lookup['query'], 'the store\'s own prefix, not a fixed one');
        }
        self::assertSame(
            [['fgo_billing_cui'], ['fgo_billing_reg'], ['fgo_billing_company'], ['fgo_billing_tip']],
            array_column($lookups, 'params'),
            'one placeholder: the column name',
        );
        self::assertCount(4, DbStub::calls('ALTER TABLE ?:user_profiles ADD COLUMN'), 'each missing column is added');
    }

    public function testAColumnThatExistsIsLeftAlone(): void
    {
        DbStub::$field = 1;

        fn_fgo_invoicing_post_install();

        self::assertSame([], DbStub::calls('ALTER TABLE'), 'a re-install adds nothing');
    }
}
