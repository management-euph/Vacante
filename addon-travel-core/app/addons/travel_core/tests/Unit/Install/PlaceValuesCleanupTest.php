<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Install\PlaceValuesCleanup;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The mapping rows of Location and of the regions known by number go;
 * nothing of CS-Cart's own does.
 */
final class PlaceValuesCleanupTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testItRemovesOnlyTravelCoresOwnRows(): void
    {
        $deletes = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$deletes): int {
            $deletes[] = [preg_replace('/^DELETE (?:\w )?FROM (\S+).*$/s', '$1', $query), implode(' ', [$query, ...$params])];

            return 1;
        };

        PlaceValuesCleanup::run();

        self::assertSame(['?:travel_api_alias', '?:travel_feature_map', '?:travel_unmapped_values'], array_column($deletes, 0), 'the aliases first: they are found through the values');
        foreach ($deletes as [$table, $query]) {
            self::assertStringContainsString("'resort'", $query, $table);
            self::assertStringContainsString("REGEXP '^[0-9]+$'", $query, $table);
            self::assertStringNotContainsString("'city'", $query, $table);
        }
        self::assertStringContainsString("REGEXP '^region_[0-9]+$'", $deletes[1][1]);
    }

    /** At install and on an update: init.php runs it by itself (InitFirstSchemaHealTest boots it). */
    public function testItRunsAtInstallAndOnAnUpdate(): void
    {
        foreach (['func.php', 'init.php'] as $file) {
            self::assertStringContainsString('PlaceValuesCleanup::run();', (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file), $file);
        }
    }
}
