<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\ViewModels\PackageFeaturesWrittenView;

/**
 * The hotel product's Packages tab, "Features written": for each package
 * fact, the feature it is mapped to and the values the product holds now, as
 * the product page shows them.
 */
final class PackageFeaturesWrittenViewTest extends TestCase
{
    public function testEachFactWithTheValuesTheProductHolds(): void
    {
        $rows = (new PackageFeaturesWrittenView())->build(
            ['transport' => 10, 'nights' => 30, 'available' => 50, 'month' => 40, 'departure_city' => 77, 'departure_airport' => 0, 'arrival_airport' => 0],
            [
                ['feature_id' => 10, 'feature_type' => 'M', 'description' => 'Transport'],
                ['feature_id' => 30, 'feature_type' => 'O', 'description' => 'Nopți'],
                ['feature_id' => 50, 'feature_type' => 'C', 'description' => 'Cu transport'],
                ['feature_id' => 40, 'feature_type' => 'M', 'description' => ''],
            ],
            [
                ['feature_id' => 10, 'value' => '', 'value_int' => 501, 'variant' => 'Autocar'],
                ['feature_id' => 10, 'value' => '', 'value_int' => 502, 'variant' => 'Avion'],
                ['feature_id' => 10, 'value' => '', 'value_int' => 502, 'variant' => 'Avion'],
                ['feature_id' => 30, 'value' => '', 'value_int' => '5.00', 'variant' => null],
                ['feature_id' => 50, 'value' => 'Y', 'value_int' => null, 'variant' => null],
            ],
        );

        self::assertSame(PackageFeatureConfig::FIELDS, array_column($rows, 'field'));
        $byField = array_column($rows, null, 'field');
        self::assertSame(['Autocar', 'Avion'], $byField['transport']['values'], 'each value once, in the feature\'s order');
        self::assertSame('Transport', $byField['transport']['feature']);
        self::assertSame(['5'], $byField['nights']['values'], 'a number without its decimals');
        self::assertTrue($byField['available']['checked']);
        self::assertSame([], $byField['available']['values']);
        self::assertSame([40, '', [], false], [$byField['month']['feature_id'], $byField['month']['feature'], $byField['month']['values'], $byField['month']['missing']], 'mapped, nothing written yet');
        self::assertTrue($byField['departure_city']['missing'], 'feature #77 no longer exists');
        self::assertSame([0, false], [$byField['departure_airport']['feature_id'], $byField['departure_airport']['missing']], 'not mapped');
    }

    public function testATextAndAnUntickedCheckbox(): void
    {
        $rows = (new PackageFeaturesWrittenView())->build(
            ['nights' => 12, 'available' => 50],
            [['feature_id' => 12, 'feature_type' => 'T', 'description' => 'Sejur'], ['feature_id' => 50, 'feature_type' => 'C', 'description' => 'Cu transport']],
            [['feature_id' => 12, 'value' => ' 5 nopți, 7 nopți ', 'value_int' => null, 'variant' => null], ['feature_id' => 50, 'value' => 'N', 'value_int' => null, 'variant' => null]],
        );
        $byField = array_column($rows, null, 'field');

        self::assertSame(['5 nopți, 7 nopți'], $byField['nights']['values']);
        self::assertFalse($byField['available']['checked']);
    }
}
