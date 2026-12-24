<?php

declare(strict_types=1);

// The hotel's stored data (functions/hotels.php is not loaded in unit tests):
// a hotel with none, its row alone tells what the supplier sends.
namespace {
    if (!function_exists('fn_novoton_holidays_get_hotel_data')) {
        /** @return array<string, mixed>|null */
        function fn_novoton_holidays_get_hotel_data(string|int|null $hotel_id, bool $force = false): ?array
        {
            return null;
        }
    }
}

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Cron\Commands {
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\NovotonHolidays\Api\Contracts\NovotonApiKitInterface;
    use Tygh\Addons\NovotonHolidays\Cron\Commands\DiagnoseFeaturesCommand;
    use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
    use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
    use Tygh\Addons\TravelCore\Services\FeatureMapper as CoreFeatureMapper;
    use Tygh\Registry;

    /**
     * diagnose_features names the feature each hotel detail is written to:
     * the one chosen on Feature Mappings › Hotels, with why nothing is
     * written to it when it cannot hold the detail or is gone.
     */
    final class DiagnoseFeaturesCommandTest extends TestCase
    {
        /** detail => [its setting, the feature chosen for it, that feature's CS-Cart type] */
        private const array CHOSEN = [
            'stars' => ['feature_id_property_rating', 9, 'M'],
            'board' => ['feature_id_meals', 23, 'O'],
            'city' => ['feature_id_city', 66, ''],
        ];

        protected function setUp(): void
        {
            DbStub::reset();
            CoreFeatureMapper::setRepository(self::createStub(FeatureMapRepositoryInterface::class));
            foreach (self::CHOSEN as [$setting, $featureId]) {
                Registry::set('addons.travel_core.' . $setting, $featureId);
            }
            CoreFeatureMapper::clearCache();
        }

        protected function tearDown(): void
        {
            foreach (self::CHOSEN as [$setting]) {
                Registry::del('addons.travel_core.' . $setting);
            }
            CoreFeatureMapper::clearCache();
            CoreFeatureMapper::setRepository(null);
            DbStub::reset();
        }

        public function testItSaysWhichFeatureEachDetailIsWrittenToOrWhyNothingIs(): void
        {
            DbStub::$getRow = static fn (): array => ['hotel_id' => '476', 'hotel_name' => 'Admiral', 'product_id' => 0];
            $types = array_column(self::CHOSEN, 2, 1);
            DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') && is_int($params[0]) ? $types[$params[0]] : null;
            $lines = [];
            $command = new DiagnoseFeaturesCommand(self::createStub(NovotonApiKitInterface::class), null, ['hotel_id' => '476']);
            $command->setOutputCallback(static function (string $line) use (&$lines): void {
                $lines[] = $line;
            });

            self::assertSame(['success' => false], $command->execute(), 'the hotel has no product yet');

            self::assertContains('  stars          #9', $lines);
            self::assertContains('  board          #23  ← cannot hold this detail, so nothing is written to it', $lines);
            self::assertContains('  city           #66  ← no longer exists in CS-Cart, so nothing is written to it', $lines);
            self::assertContains('  region         0  ← not configured', $lines);
        }
    }
}
