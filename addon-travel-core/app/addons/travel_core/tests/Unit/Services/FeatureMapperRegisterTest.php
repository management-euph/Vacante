<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * A city, region or facility a supplier sends for the first time becomes a
 * value of its own, tied to the CS-Cart feature chosen for its detail. Not
 * to one Feature Mappings flags: nothing is written there, and the value
 * would keep it after the admin chooses another.
 */
final class FeatureMapperRegisterTest extends TestCase
{
    protected function tearDown(): void
    {
        Registry::del('addons.travel_core.feature_id_city');
        FeatureMapper::setRepository(null);
        FeatureMapper::clearCache();
        DbStub::reset();
    }

    /** @return array<string, array{0: int, 1: string, 2: ?int}> the chosen feature, its style => the one the new value has */
    public static function features(): array
    {
        return [
            'checkboxes' => [11, 'M', 11],
            'a list of one value' => [11, 'S', 11],
            'a brand' => [11, 'E', 11],
            'a text cannot hold a list of words' => [11, 'T', null],
            'nor can a number list' => [11, 'N', null],
            'a feature that is gone' => [11, '', null],
            'none chosen' => [0, 'M', null],
        ];
    }

    #[DataProvider('features')]
    public function testANewValueHasTheFeatureChosenForItsDetailWhenThatCanHoldIt(int $chosen, string $style, ?int $expected): void
    {
        Registry::set('addons.travel_core.feature_id_city', $chosen);
        FeatureMapper::clearCache();
        DbStub::$getField = static fn (string $query): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? $style : null;
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::once())->method('insertMapping')->with('city', 'side', 'Side', 'Side', $expected)->willReturn(7);
        FeatureMapper::setRepository($repo);

        self::assertSame(7, FeatureMapper::registerUnmapped('novoton', 'city', 'SIDE'));
    }

    /** @return array<string, array{0: string, 1: list<string>}> the type a caller names => the types looked in */
    public static function switchedOffTypes(): array
    {
        return [
            'a facility is in any of the three' => ['hotel_facility', FeatureMapper::FACILITY_TYPES],
            'a place is in its own' => ['city', ['city']],
            'a star rating too' => ['stars', ['stars']],
        ];
    }

    /** @param list<string> $types */
    #[DataProvider('switchedOffTypes')]
    public function testAValueThatIsSwitchedOffStaysOff(string $type, array $types): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::once())->method('hasInactiveAlias')->with('sphinx', $types, '12')->willReturn(true);
        $repo->expects(self::never())->method('insertMapping');
        $repo->expects(self::never())->method('trackUnmapped');
        FeatureMapper::setRepository($repo);

        self::assertNull(FeatureMapper::handleUnmapped('sphinx', $type, '12', 'Casino'));
        self::assertNull(FeatureMapper::handleUnmapped('sphinx', $type, '12', 'Casino'));
    }

    /** Whoever sends it, and however they write it: one value, with the name customers know. */
    public function testAPlaceIsOneValueForEverySupplier(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::exactly(3))->method('insertMapping')->with('city', 'golden_sands', 'Golden Sands', 'Nisipurile de Aur', null)->willReturnOnConsecutiveCalls(7, 0, 0);
        $repo->method('findMapId')->with('city', 'golden_sands')->willReturn(7);
        FeatureMapper::setRepository($repo);

        self::assertSame(7, FeatureMapper::registerUnmapped('novoton', 'city', 'GOLDEN SANDS'));
        self::assertSame(7, FeatureMapper::registerUnmapped('sphinx', 'city', 'Nisipurile de Aur'));
        self::assertSame(7, FeatureMapper::registerUnmapped('novoton', 'city', 'ЗЛАТНИ ПЯСЪЦИ'));
        self::assertNull(FeatureMapper::registerUnmapped('novoton', 'city', ' - '), 'nothing left of it');
    }

    /** The first hotel of a new city gets it in the same sync, not in the next one. */
    public function testANewPlaceIsReadyForTheHotelThatBroughtIt(): void
    {
        $known = false;
        $repo = self::createStub(FeatureMapRepositoryInterface::class);
        $repo->method('findByAlias')->willReturnCallback(static function (string $source, string $type) use (&$known): ?array {
            return $known && $type === 'city' ? ['map_id' => 7, 'feature_type' => 'city', 'canonical_code' => 'side', 'cscart_feature_id' => 11, 'cscart_variant_id' => 99] : null;
        });
        $repo->method('insertMapping')->willReturnCallback(static function () use (&$known): int {
            $known = true;

            return 7;
        });
        FeatureMapper::setRepository($repo);
        DbStub::$getField = static fn (string $query): int|string|null => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? 'S' : 99;

        self::assertSame(99, FeatureMapper::resolveOrRegister('novoton', 'city', 'SIDE')['cscart_variant_id'] ?? null);
        self::assertNull(FeatureMapper::resolveOrRegister('novoton', 'stars', '9'), 'a fixed list gets no new value');
    }

    public function testAPlaceThatIsSwitchedOffIsNotMadeAgain(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->method('hasInactiveAlias')->willReturn(true);
        $repo->expects(self::never())->method('insertMapping');
        FeatureMapper::setRepository($repo);

        self::assertNull(FeatureMapper::resolveOrRegister('novoton', 'city', 'SIDE'));
    }

    /** Eurosite's facilities are free text: each phrase would be one more value of the filter. */
    public function testAnUnknownFacilityWaitsForTheAdmin(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->method('hasInactiveAlias')->willReturn(false);
        $repo->expects(self::never())->method('insertMapping');
        $repo->expects(self::once())->method('trackUnmapped')->with('eurosite', 'hotel_facility', 'etaje', 'Hotelul are 6 etaje');
        FeatureMapper::setRepository($repo);

        self::assertNull(FeatureMapper::handleUnmapped('eurosite', 'hotel_facility', 'etaje', 'Hotelul are 6 etaje'));
    }

    /** "Create new" on the Unmapped values page. */
    public function testTheAdminCanMakeAFacilityOfIt(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::once())->method('insertMapping')->with('hotel_facility', 'aerobic', 'Aerobic', 'Aerobic', null)->willReturn(8);
        $repo->expects(self::once())->method('deleteUnmapped')->with('eurosite', 'hotel_facility', 'aerobic');
        FeatureMapper::setRepository($repo);

        self::assertSame(8, FeatureMapper::registerUnmapped('eurosite', 'hotel_facility', 'aerobic', 'Aerobic'));
    }
}
