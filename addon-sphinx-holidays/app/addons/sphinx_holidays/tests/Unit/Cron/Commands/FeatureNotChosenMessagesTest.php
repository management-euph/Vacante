<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Cron\Commands;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Cron\Commands\AssignBoardsCommand;
use Tygh\Addons\SphinxHolidays\Cron\Commands\DiagnoseProductFeaturesCommand;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Registry;

/**
 * A hotel detail with no CS-Cart feature: both commands send the admin to
 * Feature Mappings, where it is chosen. The settings that hold the choice
 * are hidden on the Travel Core settings page.
 */
final class FeatureNotChosenMessagesTest extends TestCase
{
    protected function setUp(): void
    {
        DbStub::reset();
        Container::reset();
        FeatureMapper::setRepository(self::createStub(FeatureMapRepositoryInterface::class));
        FeatureMapper::clearCache();
        foreach (HotelFeatureSettings::FIELDS as $setting) {
            Registry::set('addons.travel_core.' . $setting, null);
        }
    }

    protected function tearDown(): void
    {
        FeatureMapper::clearCache();
        FeatureMapper::setRepository(null);
        Container::reset();
        DbStub::reset();
    }

    public function testTheDiagnosisOfAHotel(): void
    {
        DbStub::$getRow = static fn (): array => ['hotel_id' => '59841', 'name' => 'Serenis', 'destination_name' => 'Side'];
        $lines = [];
        $command = new DiagnoseProductFeaturesCommand();
        $command->setOutputCallback(static function (string $line) use (&$lines): void {
            $lines[] = trim($line);
        });

        self::assertSame(['success' => true, 'hotel_id' => '59841'], $command->execute(['hotel_id' => '59841']));

        $unset = array_values(array_filter($lines, static fn (string $line): bool => str_contains($line, 'NOT CONFIGURED')));
        self::assertCount(10, $unset, 'stars, property type, resort, region, city, board, the three facilities, travel group');
        foreach ($unset as $line) {
            self::assertStringEndsWith(': NOT CONFIGURED (choose it on Feature Mappings › Hotels)', $line);
        }
        self::assertStringNotContainsString('settings', implode("\n", $lines));
    }

    public function testAssignBoards(): void
    {
        $lines = [];
        $command = new AssignBoardsCommand();
        $command->setOutputCallback(static function (string $line) use (&$lines): void {
            $lines[] = trim($line);
        });

        self::assertSame(['success' => false, 'error' => 'feature_id_meals not configured'], $command->execute());
        self::assertSame(['ERROR: Meal plan has no CS-Cart feature.', 'Choose it on Feature Mappings › Hotels.'], $lines);
    }
}
