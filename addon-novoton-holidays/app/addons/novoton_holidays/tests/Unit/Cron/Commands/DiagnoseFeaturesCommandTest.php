<?php

declare(strict_types=1);

// The hotel's stored data (functions/hotels.php is not loaded in unit tests):
// a hotel with none, its row alone tells what the supplier sends, unless a test gives it some.
namespace {
    if (!function_exists('fn_novoton_holidays_get_hotel_data')) {
        /** @return array<string, mixed>|null */
        function fn_novoton_holidays_get_hotel_data(string|int|null $hotel_id, bool $force = false): ?array
        {
            return \Tygh\Addons\NovotonHolidays\Tests\Unit\Cron\Commands\DiagnoseFeaturesCommandTest::$hotelData;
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
        /** @var array<string, mixed>|null the hotel's stored hotelinfo */
        public static ?array $hotelData = null;

        /** detail => [its setting, the feature chosen for it, that feature's CS-Cart type] */
        private const array CHOSEN = [
            'stars' => ['feature_id_property_rating', 9, 'M'],
            'board' => ['feature_id_meals', 23, 'O'],
            'city' => ['feature_id_city', 66, ''],
        ];

        protected function setUp(): void
        {
            self::$hotelData = null;
            DbStub::reset();
            CoreFeatureMapper::setRepository(self::createStub(FeatureMapRepositoryInterface::class));
            foreach (self::CHOSEN as [$setting, $featureId]) {
                Registry::set('addons.travel_core.' . $setting, $featureId);
            }
            CoreFeatureMapper::clearCache();
        }

        protected function tearDown(): void
        {
            self::$hotelData = null;
            foreach (self::CHOSEN as [$setting]) {
                Registry::del('addons.travel_core.' . $setting);
            }
            CoreFeatureMapper::clearCache();
            CoreFeatureMapper::setRepository(null);
            DbStub::reset();
        }

        public function testItSaysWhichFeatureEachDetailIsWrittenToOrWhyNothingIs(): void
        {
            $types = array_column(self::CHOSEN, 2, 1);
            DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') && is_int($params[0]) ? $types[$params[0]] : null;
            $lines = self::diagnosis();

            self::assertContains('  stars          #9', $lines);
            self::assertContains('  board          #23  ← cannot hold this detail, so nothing is written to it', $lines);
            self::assertContains('  city           #66  ← no longer exists in CS-Cart, so nothing is written to it', $lines);
            self::assertContains('  region         0  ← not configured', $lines);
            self::assertContains('  room_type      0  ← not configured', $lines);
            self::assertContains('  rooms          (none in stored hotel_data — re-sync hotel info to fill Tip cameră)', $lines);
        }

        public function testItSaysWhichRoomTypesTheHotelsRoomListGives(): void
        {
            self::$hotelData = ['rooms' => [['IdRoom' => 'DBL 2+0', 'Type' => 'DBL'], ['IdRoom' => '1-BR APP 2+2', 'Type' => 'APP']]];

            self::assertContains('  rooms          DBL, APT', self::diagnosis());
        }

        /** @return list<string> what the command says of a hotel that has no product yet */
        private static function diagnosis(): array
        {
            DbStub::$getRow = static fn (): array => ['hotel_id' => '476', 'hotel_name' => 'Admiral', 'product_id' => 0];
            $lines = [];
            $command = new DiagnoseFeaturesCommand(self::createStub(NovotonApiKitInterface::class), null, ['hotel_id' => '476']);
            $command->setOutputCallback(static function (string $line) use (&$lines): void {
                $lines[] = $line;
            });

            self::assertSame(['success' => false], $command->execute(), 'the hotel has no product yet');

            return $lines;
        }
    }
}
