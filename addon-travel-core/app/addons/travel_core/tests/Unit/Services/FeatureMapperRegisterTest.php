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
 * A resort, city or facility a supplier sends for the first time becomes a
 * value of its own, tied to the CS-Cart feature chosen for its detail. Not
 * to one Feature Mappings flags: nothing is written there, and the value
 * would keep it after the admin chooses another.
 */
final class FeatureMapperRegisterTest extends TestCase
{
    protected function tearDown(): void
    {
        Registry::del('addons.travel_core.feature_id_location');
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
        Registry::set('addons.travel_core.feature_id_location', $chosen);
        FeatureMapper::clearCache();
        DbStub::$getField = static fn (string $query): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') ? $style : null;
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::once())->method('insertMapping')->with('resort', 'side', 'Side', 'Side', $expected)->willReturn(7);
        FeatureMapper::setRepository($repo);

        self::assertSame(7, FeatureMapper::registerUnmapped('novoton', 'resort', 'SIDE'));
    }

    /** @return array<string, array{0: string, 1: list<string>}> the type a caller names => the types looked in */
    public static function switchedOffTypes(): array
    {
        return [
            'a facility is in any of the three' => ['hotel_facility', FeatureMapper::FACILITY_TYPES],
            'a place is in its own' => ['resort', ['resort']],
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

    public function testANewFacilityIsStillRegistered(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->method('hasInactiveAlias')->willReturn(false);
        $repo->expects(self::once())->method('insertMapping')->willReturn(8);
        FeatureMapper::setRepository($repo);

        self::assertSame(8, FeatureMapper::handleUnmapped('sphinx', 'hotel_facility', '12', 'Casino'));
    }
}
