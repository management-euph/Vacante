<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Cron\Commands;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Cron\Commands\AddProductsCommand;
use Tygh\Addons\SphinxHolidays\Cron\Commands\AssignBoardsCommand;
use Tygh\Addons\SphinxHolidays\Cron\Commands\DiagnoseProductFeaturesCommand;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Registry;

/**
 * A hotel detail with no CS-Cart feature, or with one that cannot hold it:
 * the commands say so and send the admin to Feature Mappings, where it is
 * chosen. The settings that hold the choice are hidden on the Travel Core
 * settings page.
 */
final class FeatureNotChosenMessagesTest extends TestCase
{
    protected function setUp(): void
    {
        DbStub::reset();
        Container::reset();
        FeatureMapper::setRepository(self::createStub(FeatureMapRepositoryInterface::class));
        FeatureMapper::setVariantResolver(null);
        self::choose(array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), null));
        (new AssignBoardsCommand())->execute(['reset' => 1]);
    }

    protected function tearDown(): void
    {
        self::choose(array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), null));
        FeatureMapper::setRepository(null);
        FeatureMapper::setVariantResolver(null);
        Container::reset();
        DbStub::reset();
        (new AssignBoardsCommand())->execute(['reset' => 1]);
    }

    /** @param array<string, int|null> $features detail => feature */
    private static function choose(array $features): void
    {
        foreach ($features as $type => $featureId) {
            Registry::set('addons.travel_core.' . HotelFeatureSettings::FIELDS[$type], $featureId);
        }
        FeatureMapper::clearCache();
    }

    /** @param array<string, mixed> $mapping what each of the hotel's values resolves to */
    private static function resolveTo(array $mapping): void
    {
        $repository = self::createStub(FeatureMapRepositoryInterface::class);
        $repository->method('findByAlias')->willReturn($mapping);
        FeatureMapper::setRepository($repository);
        FeatureMapper::clearCache();
    }

    /** @return list<string> what the diagnosis of the hotel says */
    private static function diagnosis(string $regionName = 'Antalya'): array
    {
        DbStub::$getRow = static fn (): array => ['hotel_id' => '59841', 'name' => 'Serenis', 'classification' => '5', 'property_type' => 'hotel', 'destination_name' => 'Side', 'region_id' => '12', 'region_name' => $regionName];
        $lines = [];
        $command = new DiagnoseProductFeaturesCommand();
        $command->setOutputCallback(static function (string $line) use (&$lines): void {
            $lines[] = trim($line);
        });

        self::assertSame(['success' => true, 'hotel_id' => '59841'], $command->execute(['hotel_id' => '59841']));

        return $lines;
    }

    public function testTheDiagnosisOfAHotel(): void
    {
        $lines = self::diagnosis();

        $unset = array_values(array_filter($lines, static fn (string $line): bool => str_contains($line, 'NOT CONFIGURED')));
        self::assertCount(10, $unset, 'stars, property type, resort, region, city, board, the three facilities, travel group');
        foreach ($unset as $line) {
            self::assertStringEndsWith(': NOT CONFIGURED (choose it on Feature Mappings › Hotels)', $line);
        }
        self::assertStringNotContainsString('settings', implode("\n", $lines));
    }

    /** #23 is a number: the syncs write no hotel detail to it, and make nothing in it. */
    public function testTheDiagnosisSaysWhyNothingIsWrittenToAFeature(): void
    {
        self::choose(array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), 23));
        self::resolveTo(['map_id' => 7, 'canonical_code' => 'x', 'cscart_variant_id' => null, 'cscart_feature_id' => null]);
        DbStub::$getField = static fn (string $query): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? 'O' : null;

        $lines = self::diagnosis();

        $flagged = array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'feature_id')));
        self::assertCount(10, $flagged, 'stars, property type, resort, region, city, board, the three facilities, travel group');
        foreach ($flagged as $line) {
            self::assertStringEndsWith(': 23 — cannot hold this detail, so nothing is written to it (choose another on Feature Mappings › Hotels)', $line);
        }
        self::assertCount(4, array_filter($lines, static fn (string $line): bool => str_ends_with($line, 'variant_id=none)')), 'the stars, the property type, the resort and the region resolve');
        self::assertStringNotContainsString('a sync', implode("\n", $lines), 'nor is anything made there');
    }

    public function testTheDiagnosisSaysWhatASyncDoesWithAValueThatIsNotLinkedYet(): void
    {
        self::choose(['stars' => 9, 'property_type' => 23, 'resort' => 11, 'region' => 23, 'city' => 10]);
        self::resolveTo(['map_id' => 7, 'canonical_code' => 'x', 'cscart_variant_id' => null, 'cscart_feature_id' => 12]);
        DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? ($params === [23] ? 'O' : 'M') : null;

        $lines = self::diagnosis();

        self::assertContains('feature_id  : 9', $lines);
        self::assertContains('variant     : NOT FOUND (will be auto-created on assignment)', $lines, 'the city');
        self::assertSame([
            'resolve     : OK (map_id=7, canonical=x, variant_id=not yet — a sync uses the variant of its name, or makes one)',
            'resolve     : OK (map_id=7, canonical=x, variant_id=none)',
            'resolve     : OK (map_id=7, canonical=x, variant_id=none — link it with "Link variants" on Feature Mappings › Hotels › Location)',
            'resolve     : OK (map_id=7, canonical=x, variant_id=not yet — a sync uses the variant of its name, or makes one)',
        ], array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'resolve     : OK'))), 'the stars; the property type goes to the feature chosen, not to the value\'s own; a resort is written only once it is linked; a region goes to its own feature');
    }

    /** A region whose own feature cannot hold it goes to the one chosen by its name, when the hotel has one. */
    public function testTheDiagnosisOfARegionInAFeatureThatCannotHoldIt(): void
    {
        self::choose(['region' => 11]);
        self::resolveTo(['map_id' => 7, 'canonical_code' => 'x', 'cscart_variant_id' => null, 'cscart_feature_id' => 23]);
        DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? ($params === [23] ? 'O' : 'M') : null;

        self::assertContains('resolve     : OK (map_id=7, canonical=x, variant_id=not yet — a sync uses the variant of its name, or makes one)', self::diagnosis());
        self::assertNotContains('resolve     : OK (map_id=7, canonical=x, variant_id=not yet — a sync uses the variant of its name, or makes one)', self::diagnosis(''));

        self::choose(['region' => 23]);
        self::assertNotContains('resolve     : OK (map_id=7, canonical=x, variant_id=not yet — a sync uses the variant of its name, or makes one)', self::diagnosis());
    }

    /** A value the admin keeps as "Not mapped" is not written, except a region: a hotel that names one gets it. */
    public function testTheDiagnosisOfAValueKeptAsNotMapped(): void
    {
        $said = static fn (string $regionName): array => array_values(array_filter(self::diagnosis($regionName), static fn (string $line): bool => str_starts_with($line, 'resolve     : OK')));
        self::choose(['stars' => 9, 'property_type' => 23, 'resort' => 11, 'region' => 11]);
        self::resolveTo(['map_id' => 7, 'canonical_code' => 'x', 'cscart_variant_id' => null, 'cscart_feature_id' => null, 'variant_source' => 'manual']);
        DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? ($params === [23] ? 'O' : 'M') : null;

        $kept = 'resolve     : OK (map_id=7, canonical=x, variant_id=none — kept as "Not mapped" on Feature Mappings';
        self::assertSame([$kept . ')', $kept . ')', $kept . ')', $kept . '; the hotel gets the region by its name)'], $said('Antalya'), 'the stars, the property type, the resort, the region');
        self::assertSame(array_fill(0, 4, $kept . ')'), $said(''));

        self::choose(['region' => 23]);
        self::assertSame(array_fill(0, 4, $kept . ')'), $said('Antalya'), 'and nothing goes to a number');
    }

    public function testAddProductsDebug(): void
    {
        self::choose(['region' => 23, 'city' => 10]);
        DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? ($params === [23] ? 'O' : 'M') : null;
        $lines = [];
        $command = new AddProductsCommand();
        $command->setOutputCallback(static function (string $line) use (&$lines): void {
            $lines[] = trim($line);
        });

        $command->execute(['debug' => 1]);
        self::assertContains('feature_id_region = 23 (cannot hold this detail, so nothing is written to it)', $lines);
        self::assertContains('feature_id_city = 10 (OK)', $lines);

        self::choose(['region' => 0]);
        $command->execute(['debug' => 1]);
        self::assertContains('feature_id_region = 0 (NOT CONFIGURED)', $lines);
    }

    public function testAssignBoards(): void
    {
        $lines = [];
        $command = new AssignBoardsCommand();
        $command->setOutputCallback(static function (string $line) use (&$lines): void {
            $lines[] = trim($line);
        });

        $why = 'Meal plan has no CS-Cart feature. Choose it on Feature Mappings › Hotels.';
        self::assertSame(['success' => false, 'error' => $why], $command->execute());
        self::assertSame(['ERROR: ' . $why], $lines);
    }

    /** The job that refreshes a hotel's other details each night goes on with them, then says why no meal plan was written. */
    public function testAssignBoardsWithAFeatureThatCannotHoldTheMealPlan(): void
    {
        self::choose(['stars' => 9, 'board' => 23]);
        self::resolveTo(['map_id' => 7, 'canonical_code' => 'x', 'cscart_variant_id' => 481, 'cscart_feature_id' => null]);
        DbStub::$getField = static fn (string $query, mixed ...$params): int|string|null => match (true) {
            str_starts_with($query, 'SELECT feature_type FROM ?:product_features') => $params === [23] ? 'O' : 'S',
            str_contains($query, 'COUNT(*)') => 1,
            default => null,
        };
        DbStub::$getArray = static fn (string $query): array => str_contains($query, 'boards_json') ? [['hotel_id' => '59841', 'product_id' => 5, 'classification' => '5', 'boards_json' => '["AI"]']] : [];
        $written = [];
        $log = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$written, &$log): int {
            if (str_starts_with($query, 'INSERT INTO ?:product_features_values') && is_array($params[0])) {
                $written[] = $params[0]['feature_id'] ?? null;
            } elseif (str_starts_with($query, 'INSERT INTO ?:sphinx_sync_log')) {
                $log[] = $params;
            }

            return 1;
        };
        $lines = [];
        $command = new AssignBoardsCommand();
        $command->setOutputCallback(static function (string $line) use (&$lines): void {
            $lines[] = trim($line);
        });

        $result = $command->execute();

        $why = 'Meal plan: feature #23 cannot hold this detail, so nothing is written to it. Choose another on Feature Mappings › Hotels.';
        self::assertSame([false, $why, 'completed'], [$result['success'], $result['error'] ?? '', $result['status'] ?? '']);
        self::assertSame(['ERROR: ' . $why, "The hotels' other details are still written."], array_slice($lines, 0, 2));
        self::assertSame([9], array_values(array_unique($written)), 'the stars are written, nothing goes to #23');
        self::assertSame([['failed', 1, 1, 0, $why]], array_map(static fn (array $row): array => array_slice($row, 0, 5), $log), 'Recent sync activity says the same');

        self::choose(['board' => 13]);
        $lines = [];
        $result = $command->execute();
        self::assertSame([true, false], [$result['success'], isset($result['error'])], 'a feature that can hold it');
        self::assertSame('Using CS-Cart feature ID: 13 for board/meals', $lines[0]);
        self::assertSame(['completed', 1, 1, 0, ''], array_slice($log[1], 0, 5));
    }

    /** Whether it starts, goes on with a run that stopped or has no hotel to do. */
    #[DataProvider('runs')]
    public function testAssignBoardsFailsInEveryRunWithSuchAFeature(int $hotels, int $done): void
    {
        self::choose(['board' => 23]);
        DbStub::$getField = static fn (string $query): int|string|null => match (true) {
            str_starts_with($query, 'SELECT feature_type FROM ?:product_features') => 'O',
            str_contains($query, 'COUNT(*)') => $hotels,
            default => null,
        };
        self::leftOff($hotels, $done, 23);
        $log = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$log): int {
            if (str_starts_with($query, 'INSERT INTO ?:sphinx_sync_log')) {
                $log[] = [$params[0], $params[4]];
            }

            return 1;
        };

        $result = (new AssignBoardsCommand())->execute();

        $why = 'Meal plan: feature #23 cannot hold this detail, so nothing is written to it. Choose another on Feature Mappings › Hotels.';
        self::assertSame([false, $why], [$result['success'], $result['error'] ?? '']);
        self::assertSame($hotels > 0 ? [['failed', $why]] : [], $log, 'Recent sync activity: a run with hotels');
    }

    /** @return array<string, array{0: int, 1: int}> the hotels, how many of them the run that stopped did */
    public static function runs(): array
    {
        return [
            'the first' => [2, 0],
            'a run that goes on' => [2, 1],
            'no hotels' => [0, 0],
        ];
    }

    /** The hotels a run has done have no meal plan in a feature chosen after it stopped, so the next one does them too. */
    public function testAssignBoardsStartsAgainWhenAnotherFeatureIsChosen(): void
    {
        self::choose(['board' => 13]);
        DbStub::$getField = static fn (string $query): int|string|null => match (true) {
            str_starts_with($query, 'SELECT feature_type FROM ?:product_features') => 'M',
            str_contains($query, 'COUNT(*)') => 2,
            default => null,
        };
        $batches = [];
        $progress = new \ReflectionMethod(AssignBoardsCommand::class, 'loadState');
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$batches, $progress): array {
            $batches[] = [end($params), $progress->invoke(new AssignBoardsCommand())['feature_id'] ?? 0];

            return [];
        };

        $said = [];
        $command = new AssignBoardsCommand();
        $command->setOutputCallback(static function (string $line) use (&$said): void {
            $said[] = trim($line);
        });

        foreach ([23, 13, null] as $featureId) {
            self::leftOff(2, 1, $featureId);
            self::assertTrue($command->execute()['success']);
        }

        self::assertSame([
            'The run that stopped was for feature #23. Starting again from the first hotel.',
            'Resuming board assignment: 1/2 (50%) done',
            'Resuming board assignment: 1/2 (50%) done',
        ], array_values(array_filter($said, static fn (string $line): bool => str_contains($line, 'again from') || str_starts_with($line, 'Resuming'))));
        self::assertSame([[' LIMIT 0, 100', 13], [' LIMIT 1, 100', 13], [' LIMIT 1, 100', 0]], $batches, 'from the first hotel, and it notes the feature; from where it stopped with the same one, or when the run did not note which');
    }

    /** A run stopped at its time limit, with this many hotels done. */
    private static function leftOff(int $hotels, int $done, ?int $featureId): void
    {
        if ($done > 0) {
            $state = ['status' => 'in_progress', 'started_at' => date('Y-m-d H:i:s'), 'last_run_at' => date('Y-m-d H:i:s'), 'total' => $hotels, 'processed' => $done]
                + ($featureId === null ? [] : ['feature_id' => $featureId]);
            (new \ReflectionMethod(AssignBoardsCommand::class, 'saveState'))->invoke(new AssignBoardsCommand(), $state);
        }
    }
}
