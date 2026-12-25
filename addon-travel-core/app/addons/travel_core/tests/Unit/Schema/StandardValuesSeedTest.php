<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Install\StandardValues;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The standard values reach a store updated by pulling code, not only a new
 * one: a supplier's code linked to a value the store does not have links
 * nothing.
 */
final class StandardValuesSeedTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testTheInstallAndTheUpdateSeedThem(): void
    {
        $func = (string) file_get_contents(dirname(__DIR__, 3) . '/func.php');
        $init = (string) file_get_contents(dirname(__DIR__, 3) . '/init.php');

        self::assertSame(2, substr_count($func, 'StandardValues::seed();'), 'the install, and the syncs by the function they call');
        self::assertStringContainsString('StandardValues::seed();', $init);
        self::assertStringNotContainsString("function_exists('fn_travel_core_ensure_schema')", $init, 'func.php may not be loaded yet');
    }

    public function testNoValueIsListedTwiceAndTheAdminsNamesStay(): void
    {
        $keys = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$keys): int {
            self::assertStringContainsString('INSERT IGNORE INTO ?:travel_feature_map', $query, 'what the admin renamed stays');
            $keys[] = strtolower(implode('.', array_slice($params, 0, 2)));

            return 1;
        };

        StandardValues::seed();

        self::assertGreaterThan(150, count($keys));
        self::assertSame([], array_diff_assoc($keys, array_unique($keys)));
    }
}
