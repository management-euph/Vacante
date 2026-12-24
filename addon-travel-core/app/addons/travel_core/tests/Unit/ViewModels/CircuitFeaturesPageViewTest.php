<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;
use Tygh\Addons\TravelCore\ViewModels\CircuitFeaturesPageView;

/**
 * Feature Mappings › Circuits: a row per circuit detail with the feature it
 * is written to and what is wrong with it, the values to link, "Needs
 * attention" and what "Apply to all circuits" writes.
 */
final class CircuitFeaturesPageViewTest extends TestCase
{
    public function testARowPerCircuitDetail(): void
    {
        $page = CircuitFeaturesPageView::build(FeatureChecks::store(
            hotels: ['city' => 10],
            circuits: ['features' => ['transport' => 41, 'departure_city' => 10, 'countries' => 44, 'tags' => 99], 'values' => ['transport' => ['flight' => 701]]],
        ));

        self::assertSame(CircuitFeatureConfig::FIELDS, array_column($page['rows'], 'field'), 'every detail, in the page\'s order');
        self::assertSame(['Hotel', 'Package', 'Circuit', ''], array_column($page['optgroups'], 'name'), 'every feature, by CS-Cart group');
        self::assertSame(['flight', 'bus'], $page['transports']);
        self::assertSame(701, $page['values']['transport']['flight']);
        self::assertSame([701 => 'Avion', 702 => 'Autocar'], $page['transport_variants']);
        self::assertSame([], $page['month_variants'], 'no month feature chosen: nothing to link');

        $rows = array_column($page['rows'], null, 'field');
        self::assertSame([41, 'S', '', false], [$rows['transport']['choice']['feature_id'], $rows['transport']['choice']['style'], $rows['transport']['choice']['also'], $rows['transport']['choice']['misfit']]);
        self::assertSame('travel_core.fgu_also_one', $rows['departure_city']['choice']['also'], 'the hotels\' City');
        self::assertTrue($rows['countries']['choice']['misfit'], 'a number holds no country');
        self::assertTrue($rows['tags']['choice']['gone']);
        self::assertSame(0, $rows['stars']['choice']['feature_id']);
        self::assertSame(['countries', 'month', 'departure_city', 'tags', 'included', 'not_included'], array_keys(array_filter(array_column($page['rows'], 'several', 'field'))), 'the ones with several values');

        self::assertSame(2, $page['apply']['count'], 'the transport and the city, which it shares');
        self::assertCount(4, $page['attention'], 'the unset ones in one line, then the city, the countries and the tags');
    }

    public function testNothingMappedYet(): void
    {
        $page = CircuitFeaturesPageView::build(FeatureChecks::store());

        self::assertSame(0, $page['apply']['count'], '"Apply" is not offered');
        self::assertSame(['travel_core.fgu_attention_none_circuits'], $page['attention']);
        self::assertSame([], $page['transport_variants']);
    }
}
