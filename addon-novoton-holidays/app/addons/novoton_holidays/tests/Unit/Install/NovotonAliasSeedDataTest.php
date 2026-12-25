<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Install;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Api\NovotonNormalizer;
use Tygh\Addons\NovotonHolidays\Install\NovotonAliasSeedData;

/**
 * The alias seed data extracted from functions/install.php's
 * fn_novoton_holidays_seed_travel_aliases (its largest inert block) —
 * novoton's twin of sphinx's SphinxAliasSeedData. Shape + a few
 * load-bearing mappings the storefront labels depend on.
 */
final class NovotonAliasSeedDataTest extends TestCase
{
    public function testEveryAliasGroupMapsToNonEmptyCanonicalCodes(): void
    {
        foreach ([
            NovotonAliasSeedData::boardAliases(),
            NovotonAliasSeedData::roomAliases(),
            NovotonAliasSeedData::propertyTypeAliases(),
            NovotonAliasSeedData::hotelFacilityAliases(),
            NovotonAliasSeedData::roomFacilityAliases(),
        ] as $aliases) {
            self::assertNotSame([], $aliases);
            foreach ($aliases as $canonical) {
                self::assertNotSame('', $canonical);
            }
        }
    }

    /** @return array<string, array{0: string, 1: array<int|string, string>}> */
    public static function aliasGroups(): array
    {
        return [
            'meal plans' => ['board', NovotonAliasSeedData::boardAliases()],
            'rooms' => ['room_type', NovotonAliasSeedData::roomAliases()],
            'property types' => ['property_type', NovotonAliasSeedData::propertyTypeAliases()],
            'hotel facilities' => ['hotel_facility', NovotonAliasSeedData::hotelFacilityAliases()],
            'room facilities' => ['room_facility', NovotonAliasSeedData::roomFacilityAliases()],
            'the beach' => ['beach_access', NovotonAliasSeedData::beachAccessAliases()],
        ];
    }

    /**
     * A code in the wrong list links nothing, and its hotels get no value.
     *
     * @param array<int|string, string> $aliases
     */
    #[DataProvider('aliasGroups')]
    public function testEveryCodeIsAStandardValueOfItsOwnList(string $type, array $aliases): void
    {
        $values = (string) file_get_contents(dirname(__DIR__, 7) . '/addon-travel-core/app/addons/travel_core/src/Install/StandardValues.php');
        foreach (array_unique($aliases) as $code) {
            self::assertMatchesRegularExpression("/\\['{$type}',\\s*'{$code}',/", $values, "{$type}: {$code}");
        }
    }

    public function testLoadBearingBoardMappingsSurviveTheExtraction(): void
    {
        $boards = NovotonAliasSeedData::boardAliases();

        self::assertContains('HB', $boards);
        self::assertContains('BB', $boards);
        self::assertContains('AI', $boards);
    }

    /** Novoton's "Parking" does not say it is free, and its "All Inclusive" is a meal plan. */
    public function testParkingIsNotSaidToBeFreeAndAMealPlanIsNoFacility(): void
    {
        self::assertSame('parking', NovotonAliasSeedData::hotelFacilityAliases()['2']);

        $normalizer = new NovotonNormalizer();
        self::assertNull($normalizer->normalizeFacilityCode('27'));
        self::assertSame(['2', '28'], [$normalizer->normalizeFacilityCode('2'), $normalizer->normalizeFacilityCode(28)]);
        self::assertNull($normalizer->normalizeFacilityCode(''));
    }

    public function testTheSeederReadsTheDataClassInsteadOfInlineArrays(): void
    {
        $install = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Install/AliasSeeder.php');

        self::assertStringContainsString('NovotonAliasSeedData::boardAliases()', $install);
        self::assertStringContainsString('NovotonAliasSeedData::hotelFacilityAliases()', $install);
    }
}
