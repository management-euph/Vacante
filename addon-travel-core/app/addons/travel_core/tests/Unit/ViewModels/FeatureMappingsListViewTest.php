<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingsListView;

/**
 * Feature Mappings › one hotel detail's values: where they are written, or
 * why they are not, and what each row and the selection bar may offer. The
 * bar never offers what the server refuses: Delete on a fixed list, Link
 * variants with no CS-Cart feature that can hold the values.
 */
final class FeatureMappingsListViewTest extends TestCase
{
    /** @var list<string> the conditions countMappings() was asked */
    private array $counted = [];

    /**
     * @param list<array<string, mixed>> $items
     */
    private function repo(array $items, int $total): FeatureMapRepositoryInterface
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->method('getPaginatedMappings')->willReturnCallback(
            static fn (string $condition, int $offset, int $limit): array => ['items' => $offset < $total ? $items : [], 'total' => $total],
        );
        $repo->method('getVariantNames')->willReturn([44 => 'Five stars']);
        $repo->method('getFeatureNames')->willReturn([]);
        $repo->method('getAliasesForMappings')->willReturn([
            ['map_id' => '1', 'api_source' => 'novoton', 'api_value' => '5*'],
            ['map_id' => '1', 'api_source' => 'novoton', 'api_value' => '5 stars'],
        ]);
        $repo->method('getAliasCountsBySource')->willReturn(['novoton' => ['stars' => 2], 'sphinx' => ['board' => 9]]);
        $repo->method('getTypeStatsSingle')->willReturn(['total' => $total, 'active' => $total, 'unmapped' => 1]);
        $repo->method('countMappings')->willReturnCallback(function (string $condition): int {
            $this->counted[] = $condition;

            return 2 * count($this->counted);
        });

        return $repo;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(int $id, string $source, int $variant = 0, ?string $variantSource = null, string $type = 'stars', ?int $feature = 9): array
    {
        return [
            'map_id' => (string) $id,
            'feature_type' => $type,
            'canonical_code' => (string) $id,
            'display_name_en' => $id . ' Stars',
            'mapping_source' => $source,
            'status' => 'A',
            'cscart_variant_id' => $variant > 0 ? (string) $variant : null,
            'cscart_feature_id' => $feature === null ? null : (string) $feature,
            'variant_source' => $variantSource,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function build(FeatureMapRepositoryInterface $repo, FeatureMapListQuery $query, FeatureMappingChecks $checks): array
    {
        return FeatureMappingsListView::build(
            $repo,
            $checks,
            $query,
            'en',
            ['novoton' => 'Novoton', 'sphinx' => 'Sphinx'],
            static fn (string $provider): bool => $provider === 'sphinx',
            50,
        );
    }

    public function testAFixedListOffersNoDelete(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', 44), self::row(2, 'auto'), self::row(3, 'seed', 0, 'manual')], 3),
            new FeatureMapListQuery('stars', q: 'star', status: 'D'),
            FeatureChecks::store(hotels: ['stars' => 9]),
        );

        $rows = array_column($view['mappings'], null, 'map_id');
        self::assertArrayNotHasKey('can_delete', $rows['2'], 'every value of a list can be deleted, or none');
        self::assertTrue($rows['2']['from_provider']);
        self::assertFalse($rows['1']['from_provider']);
        self::assertTrue($rows['1']['linked']);
        self::assertSame('Five stars', $rows['1']['variant_name']);
        self::assertSame(['novoton' => ['5*', '5 stars']], $rows['1']['provider_values']);
        self::assertFalse($rows['1']['can_link'], 'already linked');
        self::assertTrue($rows['2']['can_link']);
        self::assertFalse($rows['3']['can_link'], 'locked by an admin');
        self::assertSame([false, false, true], array_column($view['mappings'], 'kept'), 'the row says so');

        $list = $view['fm_list'];
        self::assertTrue($list['fixed']);
        self::assertFalse($list['can_delete'], 'not even a value added from Unmapped values');
        self::assertTrue($list['filtered']);
        self::assertSame(3, $list['total']);
        self::assertSame(2, $list['linkable'], 'of every value the filters match');
        self::assertTrue($list['can_link']);
        self::assertSame([9, 'Property rating', ''], [$view['configured_feature_id'], $view['configured_feature_name'], $list['not_written']]);
        self::assertSame(['feature_type' => 'stars', 'q' => 'star', 'status' => 'D'], $list['params']);
        self::assertSame('travel_feature_mappings.manage?feature_type=stars', $list['reset_url']);

        $links = ' AND (m.cscart_variant_id IS NULL OR m.cscart_variant_id = 0)'
            . " AND (m.variant_source IS NULL OR m.variant_source <> 'manual')"
            . " AND (m.cscart_feature_id IS NULL OR m.cscart_feature_id = 0 OR EXISTS (SELECT 1 FROM ?:product_features f WHERE f.feature_id = m.cscart_feature_id AND f.feature_type IN ('S', 'E', 'M')))";
        self::assertCount(2, $this->counted, 'only what Link variants would link: a value with a feature of its own, by its style');
        self::assertStringStartsWith(" AND m.feature_type = 'stars' AND m.status = 'D' AND (m.canonical_code LIKE ", $this->counted[0], 'the bar: the list\'s own filters');
        self::assertStringEndsWith($links, $this->counted[0]);
        self::assertSame(" AND m.feature_type = 'stars' AND m.status = 'A'" . $links, $this->counted[1], 'the box above the list: every value in use, as its button does');
        self::assertSame(4, $list['unlinked']);

        self::assertSame('travel_core.fmh_field_stars', $view['type_label'], 'the dashboard\'s name, in the admin\'s language');
        self::assertSame(['novoton' => 'Novoton', 'sphinx' => 'Sphinx'], $view['providers']);
        self::assertSame(['sphinx'], array_column($view['missing_providers'], 'provider'), 'Sphinx sends no stars');
        self::assertTrue($view['missing_providers'][0]['reseedable']);
    }

    public function testADynamicListWithNoFeatureCanDeleteButLinkNone(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', type: 'hotel_facility')], 1),
            new FeatureMapListQuery('hotel_facility'),
            FeatureChecks::store(),
        );

        $list = $view['fm_list'];
        self::assertFalse($list['fixed']);
        self::assertTrue($list['can_delete'], 'it grows from what providers send');
        self::assertFalse($list['filtered']);
        self::assertSame([0, 0], [$list['linkable'], $list['unlinked']]);
        self::assertFalse($list['can_link'], 'no CS-Cart feature to link to');
        self::assertSame([], $this->counted, 'nothing to count');
        self::assertSame([0, '', 'travel_core.fml_no_feature'], [$view['configured_feature_id'], $view['configured_feature_name'], $list['not_written']]);
    }

    /** @return array<string, array{0: int, 1: string, 2: string}> feature => its name on the page, why nothing is written to it */
    public static function flagged(): array
    {
        return [
            'a number cannot hold "4 Stars"' => [44, 'Group size', 'travel_core.fmp_needs_list'],
            'nor can a number list, which the packages use too' => [45, 'Hotel stars', 'travel_core.fmp_needs_list'],
            'a feature that is gone' => [66, '', 'travel_core.fm_feature_missing'],
        ];
    }

    /** What the row on the Hotels tab flags: the syncs write nothing there, and Link variants makes nothing there. */
    #[DataProvider('flagged')]
    public function testAFlaggedFeatureIsNotWrittenToAndLinksNothing(int $featureId, string $name, string $why): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', feature: null), self::row(2, 'seed', feature: 9)], 2),
            new FeatureMapListQuery('stars'),
            FeatureChecks::store(hotels: ['stars' => $featureId], packages: ['features' => ['nights' => 45]]),
        );

        self::assertSame([$name === '' ? 0 : $featureId, $name], [$view['configured_feature_id'], $view['configured_feature_name']]);
        self::assertSame([$why, false, 0, 0], [$view['fm_list']['not_written'], $view['fm_list']['can_link'], $view['fm_list']['linkable'], $view['fm_list']['unlinked']]);
        self::assertSame([false, false], array_column($view['mappings'], 'can_link'));
        self::assertSame([false, false], array_column($view['mappings'], 'kept'), 'not because an admin locked it');
        self::assertSame([], $this->counted, 'nothing to count');
    }

    /** Sharing a feature is flagged too, but the hotels' values are written. */
    public function testASharedFeatureIsStillWrittenTo(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', feature: null)], 1),
            new FeatureMapListQuery('stars'),
            FeatureChecks::store(hotels: ['stars' => 21], packages: ['features' => ['transport' => 21]]),
        );

        self::assertSame(['', true], [$view['fm_list']['not_written'], $view['fm_list']['can_link']]);
        self::assertTrue($view['mappings'][0]['can_link']);
    }

    /** A value with a feature of its own is linked there, not in the detail's (VariantResolver). */
    public function testAValueIsLinkedInItsOwnFeatureWhenThatCanHoldIt(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', feature: null), self::row(2, 'seed', feature: 50), self::row(3, 'seed', feature: 44), self::row(4, 'seed', feature: 66)], 4),
            new FeatureMapListQuery('stars'),
            FeatureChecks::store(hotels: ['stars' => 9]),
        );

        self::assertSame([true, true, false, false], array_column($view['mappings'], 'can_link'), 'the detail\'s own, another list, a number, one that is gone');
    }

    public function testPastTheLastPageShowsTheFirst(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed')], 3),
            new FeatureMapListQuery('stars', page: 4),
            FeatureChecks::store(hotels: ['stars' => 9]),
        );

        self::assertCount(1, $view['mappings']);
        self::assertSame(1, $view['search']['page']);
        self::assertSame(3, $view['search']['total_items']);
        self::assertSame(50, $view['search']['items_per_page']);
        self::assertArrayNotHasKey('page', $view['fm_list']['params']);
    }
}
