<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Repository\FeatureMapRepository;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/** What leaves the Unmapped values page once it has a value. */
final class FeatureMapUnmappedTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** A supplier's facility waits as a hotel facility; "Hair dryer" gets its value in the rooms' list. */
    public function testAFacilityLeavesWhicheverFacilityListItIsIn(): void
    {
        $ran = [];
        DbStub::$query = static function (string $q, mixed ...$p) use (&$ran): int {
            $ran[] = [(string) preg_replace('/\s+/', ' ', $q), $p];

            return 1;
        };

        (new FeatureMapRepository())->purgeResolvedUnmapped([]);

        self::assertCount(1, $ran, 'no code types asked');
        self::assertStringContainsString('(m.feature_type = u.feature_type OR (u.feature_type IN (?a) AND m.feature_type IN (?a)))', $ran[0][0]);
        self::assertSame([FeatureMapper::FACILITY_TYPES, FeatureMapper::FACILITY_TYPES], $ran[0][1]);
        self::assertContains('hotel_facility', FeatureMapper::FACILITY_TYPES);
        self::assertContains('room_facility', FeatureMapper::FACILITY_TYPES);
    }
}
