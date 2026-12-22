<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;
use Tygh\Addons\TravelCore\ViewModels\FeatureDashboardView;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingEditView;

/**
 * The two Feature Mappings pages of the hotel values: the Hotels dashboard,
 * and one value's Edit page.
 */
final class FeatureDashboardViewTest extends TestCase
{
    /** What the template of the dashboard reads. */
    public function testTheHotelsDashboard(): void
    {
        $repo = $this->createStub(FeatureMapRepositoryInterface::class);
        $repo->method('getTypeStats')->willReturn(['stars' => ['total' => 5, 'active' => 5, 'unmapped' => 2], 'board' => ['total' => 9]]);
        $repo->method('getUnmappedCount')->willReturn(3);
        $repo->method('getGlobalStats')->willReturn(['total' => 14, 'active' => 14, 'manual' => 0]);

        $page = FeatureDashboardView::build(
            $repo,
            FeatureChecks::store(hotels: ['stars' => 9]),
            ['novoton' => ['board' => 7], 'sphinx' => ['board' => 4, 'stars' => 5], 'eurosite' => []],
            ['novoton' => 'Novoton', 'sphinx' => 'Sphinx', 'eurosite' => 'Eurosite'],
            ['sphinx'],
        );

        self::assertSame(['view_mode', 'type_stats', 'type_labels', 'alias_providers', 'unmapped_count', 'mapping_stats', 'scan_providers', 'alias_gaps', 'hotel_card'], array_keys($page));
        self::assertSame(['dashboard', 2, 3, ['sphinx']], [$page['view_mode'], $page['alias_providers'], $page['unmapped_count'], $page['scan_providers']], 'two providers send values');
        self::assertContains('stars', array_column($page['alias_gaps'], 'feature_type'), 'Novoton sends no stars');

        $stars = array_column($page['hotel_card']['rows'], null, 'type')['stars'];
        self::assertSame([5, 2], [$stars['values'], $stars['unlinked']]);
        self::assertSame(['novoton' => 'missing', 'sphinx' => 'ok'], array_column($stars['providers'], 'state', 'provider'), 'the chips come from the same counts');
    }

    /** "Spa", one hotel facility, written to a feature of its own. */
    public function testAValuesEditPage(): void
    {
        $asked = [];
        $repo = $this->createStub(FeatureMapRepositoryInterface::class);
        $repo->method('getAliasCountsBySource')->willReturn(['novoton' => ['hotel_facility' => 30]]);
        $repo->method('getAliasesForMapping')->willReturnCallback(static function (int $mapId) use (&$asked): array {
            $asked['aliases'] = $mapId;

            return [];
        });
        $repo->method('findVariantsForFeature')->willReturnCallback(static function (int $featureId, string $lang) use (&$asked): array {
            $asked['variants'] = [$featureId, $lang];

            return [['variant_id' => 12, 'variant' => 'Spa']];
        });
        $checks = FeatureChecks::store(hotels: ['stars' => 9], hotelValues: [['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Spa']]);
        $spa = ['map_id' => '77', 'feature_type' => 'hotel_facility', 'cscart_feature_id' => '50', 'mapping_source' => 'manual'];

        $page = FeatureMappingEditView::build($repo, $checks, $spa, ['novoton' => 'Novoton'], 'ro');

        self::assertSame($spa, $page['mapping']);
        self::assertSame([50, false, ''], [$page['feature_choice']['feature_id'], $page['feature_choice']['misfit'], $page['feature_choice']['also']]);
        self::assertSame(['Hotel', 'Package', 'Circuit', ''], array_column($page['feature_optgroups'], 'name'), 'every feature, as on the tabs');
        self::assertSame([['variant_id' => 12, 'variant' => 'Spa']], $page['feature_variants']);
        self::assertSame(['variants' => [50, 'ro'], 'aliases' => 77], $asked);
        self::assertSame(['novoton'], array_column($page['alias_cards'], 'provider'));

        $asked = [];
        $unset = FeatureMappingEditView::build($repo, $checks, ['cscart_feature_id' => null] + $spa, [], 'ro');
        self::assertSame([[], 0], [$unset['feature_variants'], $unset['feature_choice']['feature_id']]);
        self::assertArrayNotHasKey('variants', $asked, 'no feature, no values to look for');
    }
}
