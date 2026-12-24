<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Api\SphinxNormalizer;
use Tygh\Addons\SphinxHolidays\Install\SphinxAliasSeedData;

/**
 * The alias seed data extracted from func.php's fn_sphinx_holidays_seed_aliases
 * (its largest inert block). Shape + a few load-bearing mappings the
 * storefront labels depend on.
 */
final class SphinxAliasSeedDataTest extends TestCase
{
    public function testEveryAliasGroupMapsToNonEmptyCanonicalCodes(): void
    {
        $groups = [
            SphinxAliasSeedData::boardAliases(),
            SphinxAliasSeedData::roomAliases(),
            SphinxAliasSeedData::starAliases(),
            SphinxAliasSeedData::propertyTypeAliases(),
            SphinxAliasSeedData::hotelFacilityAliases(),
            SphinxAliasSeedData::roomFacilityAliases(),
        ];

        foreach ($groups as $aliases) {
            self::assertNotSame([], $aliases);
            foreach ($aliases as $canonical) {
                self::assertNotSame('', $canonical);
            }
        }
        // Beach group is a declared-but-empty extension point.
        self::assertSame([], SphinxAliasSeedData::beachAccessAliases());
    }

    public function testLoadBearingBoardMappingsSurviveTheExtraction(): void
    {
        $boards = SphinxAliasSeedData::boardAliases();

        // The Romanian storefront labels hang off these (Demipensiune arc).
        self::assertSame('HB', $boards['Demipensiune']);
        self::assertSame('FB', $boards['Pensiune completă']);
        self::assertSame('BB', $boards['Mic dejun']);
        self::assertSame('UAI', $boards['Ultra All Inclusive']);
    }

    /** boards_json holds the normalizer's codes, so each of them has to resolve. */
    public function testEveryCodeAHotelIsStoredWithIsAValueToo(): void
    {
        $boards = SphinxAliasSeedData::boardAliases();

        foreach (array_unique([...array_values($boards), 'UAI', 'AIL', 'AI', 'FB', 'HB', 'BB', 'RO', 'SC']) as $code) {
            self::assertSame($code, $boards[$code] ?? null);
        }
        $normalizer = new SphinxNormalizer();
        foreach (array_keys($boards) as $name) {
            $code = $normalizer->normalizeBoardCode((string) $name);
            self::assertTrue($code === null || isset($boards[$code]), (string) $name);
        }
    }

    public function testSeederReadsTheDataClassInsteadOfInlineArrays(): void
    {
        // The seeding body lives in Install\FeatureAliasSeeder (func.php only
        // keeps the fn_* shell); the data must keep coming from the data class.
        $seeder = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Install/FeatureAliasSeeder.php');

        self::assertStringContainsString('SphinxAliasSeedData::boardAliases()', $seeder);
        self::assertStringContainsString('SphinxAliasSeedData::hotelFacilityAliases()', $seeder);

        // The big inline facility map stays gone from both homes.
        $func = (string) file_get_contents(dirname(__DIR__, 3) . '/func.php');
        self::assertStringNotContainsString("'124' => 'air_conditioning'", $func);
        self::assertStringNotContainsString("'124' => 'air_conditioning'", $seeder);
    }
}
