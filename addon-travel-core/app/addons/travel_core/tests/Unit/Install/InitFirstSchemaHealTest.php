<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Install;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Install\StandardValues;

/**
 * An update reaches the store's tables and values whichever of init.php /
 * func.php CS-Cart loads first.
 *
 * Field failure: a store updated by pulling code kept 77 regions known by
 * Sphinx's number and Location's values, which PlaceValuesCleanup removes.
 * The heals of Travel Core, Sphinx and Eurosite asked
 * function_exists('fn_<addon>_ensure_schema'), a function of func.php. Where
 * init.php is included first that is always false, so nothing ran and
 * nothing said so. The language heals had the same fault
 * (InitFirstLanguageHealTest).
 *
 * This boots the real init.php files in the admin area with func.php ABSENT
 * and looks at what the heals ran.
 */
#[CoversNothing]
final class InitFirstSchemaHealTest extends TestCase
{
    /** @var array{heal_failures: list<string>, func_php_loaded: bool, queries: list<string>, stamped: list<string>}|null */
    private static ?array $boot = null;

    /** @return array{heal_failures: list<string>, func_php_loaded: bool, queries: list<string>, stamped: list<string>} */
    private static function boot(): array
    {
        if (self::$boot !== null) {
            return self::$boot;
        }
        $repo = dirname(__DIR__, 7);
        $process = proc_open(
            [
                PHP_BINARY,
                dirname(__DIR__, 2) . '/Fixtures/init_first_boot_sim.php',
                $repo . '/addon-travel-core/app/addons/travel_core/init.php',
                $repo . '/addon-eurosite/app/addons/eurosite/init.php',
                $repo . '/addon-sphinx-holidays/app/addons/sphinx_holidays/init.php',
                $repo . '/addon-novoton-holidays/app/addons/novoton_holidays/init.php',
            ],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['SIM_AREA' => 'A'] + getenv(),
        );
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), "boot failed:\n{$out}\n{$err}");

        $json = strstr($out, '{"');
        $result = json_decode($json === false ? '' : $json, true);
        self::assertIsArray($result, "boot printed no JSON:\n{$out}\n{$err}");

        /** @var array{heal_failures: list<string>, func_php_loaded: bool, queries: list<string>, stamped: list<string>} $result */
        return self::$boot = $result;
    }

    /** @return list<int> where in the run each such statement is */
    private static function positions(string $start): array
    {
        return array_keys(array_filter(self::boot()['queries'], static fn (string $query): bool => str_starts_with($query, $start)));
    }

    public function testEveryHealRunsWithoutFuncPhp(): void
    {
        $boot = self::boot();

        self::assertFalse($boot['func_php_loaded'], 'the simulation must boot WITHOUT func.php, or it proves nothing');
        // The simulation has no tables, and the alias heals say so: that is no failure.
        self::assertSame([], array_values(array_filter($boot['heal_failures'], static fn (string $line): bool => str_contains($line, 'self-heal'))));
        foreach (['travel_core_schema', 'travel_core_values', 'sphinx_schema', 'eurosite_schema', 'novoton_schema'] as $heal) {
            self::assertContains('travel_heal_' . $heal, $boot['stamped'], $heal);
        }
        self::assertNotSame([], self::positions('CREATE TABLE IF NOT EXISTS `?:travel_unmapped_values`'), 'a table of Travel Core');
    }

    public function testTheOldPlacesGoAndTheStandardValuesComeAfter(): void
    {
        $removed = self::positions('DELETE m FROM ?:travel_feature_map m');
        $added = self::positions('INSERT IGNORE INTO ?:travel_feature_map');

        self::assertCount(1, $removed);
        self::assertCount(
            count((array) (new \ReflectionClassConstant(StandardValues::class, 'VALUES'))->getValue()),
            $added,
            'every standard value',
        );
        self::assertGreaterThan($removed[0], $added[0]);
    }
}
