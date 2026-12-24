<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The standard values reach a store updated by pulling code, not only a new
 * one: a supplier's code linked to a value the store does not have links
 * nothing.
 */
final class StandardValuesSeedTest extends TestCase
{
    private static function body(string $function): string
    {
        $func = (string) file_get_contents(dirname(__DIR__, 3) . '/func.php');
        $start = (int) strpos($func, "function {$function}(");

        return substr($func, $start, (int) strpos($func, "\n}\n", $start) - $start);
    }

    public function testTheRuntimeHealSeedsThemAndTheInstallRunsTheHeal(): void
    {
        self::assertStringContainsString('fn_travel_core_seed_feature_map();', self::body('fn_travel_core_ensure_schema'));
        self::assertStringContainsString('fn_travel_core_ensure_schema();', self::body('fn_travel_core_post_install'));
        self::assertStringContainsString('INSERT IGNORE INTO ?:travel_feature_map', self::body('fn_travel_core_seed_feature_map'), 'what the admin renamed stays');
    }

    public function testNoValueIsListedTwice(): void
    {
        preg_match_all("/^        \\['([a-z_]+)',\\s*'([^']+)',/m", self::body('fn_travel_core_seed_feature_map'), $rows, PREG_SET_ORDER);
        $keys = array_map(static fn (array $row): string => strtolower("{$row[1]}.{$row[2]}"), $rows);

        self::assertGreaterThan(150, count($keys));
        self::assertSame([], array_diff_assoc($keys, array_unique($keys)));
    }
}
