<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingsListView;

/**
 * Feature Mappings › one hotel detail's values: what each row and the
 * selection bar may offer. The bar never offers what the server refuses:
 * Delete for a fixed list's standard values, Link variants with no CS-Cart
 * feature to link to.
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

            return str_contains($condition, "<> 'seed'") ? 1 : 2;
        });

        return $repo;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(int $id, string $source, int $variant = 0, ?string $variantSource = null, string $type = 'stars'): array
    {
        return [
            'map_id' => (string) $id,
            'feature_type' => $type,
            'canonical_code' => (string) $id,
            'display_name_en' => $id . ' Stars',
            'mapping_source' => $source,
            'status' => 'A',
            'cscart_variant_id' => $variant > 0 ? (string) $variant : null,
            'cscart_feature_id' => '9',
            'variant_source' => $variantSource,
        ];
    }

    /**
     * @param array{id: int, name: string, style: string} $feature
     * @return array<string, mixed>
     */
    private function build(FeatureMapRepositoryInterface $repo, FeatureMapListQuery $query, array $feature): array
    {
        return FeatureMappingsListView::build(
            $repo,
            $query,
            'en',
            ['novoton' => 'Novoton', 'sphinx' => 'Sphinx'],
            static fn (string $provider): bool => $provider === 'sphinx',
            50,
            $feature,
        );
    }

    public function testAFixedListOffersDeleteOnlyForTheValuesAnAdminAdded(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', 44), self::row(2, 'auto'), self::row(3, 'seed', 0, 'manual')], 3),
            new FeatureMapListQuery('stars', status: 'A'),
            ['id' => 9, 'name' => 'Property rating', 'style' => 'N'],
        );

        $rows = array_column($view['mappings'], null, 'map_id');
        self::assertFalse($rows['1']['can_delete'], 'a standard value');
        self::assertTrue($rows['2']['can_delete']);
        self::assertTrue($rows['2']['from_provider']);
        self::assertFalse($rows['1']['from_provider']);
        self::assertTrue($rows['1']['linked']);
        self::assertSame('Five stars', $rows['1']['variant_name']);
        self::assertSame(['novoton' => ['5*', '5 stars']], $rows['1']['provider_values']);
        self::assertFalse($rows['1']['can_link'], 'already linked');
        self::assertTrue($rows['2']['can_link']);
        self::assertFalse($rows['3']['can_link'], 'locked by an admin');

        $list = $view['fm_list'];
        self::assertTrue($list['fixed']);
        self::assertTrue($list['filtered']);
        self::assertSame(3, $list['total']);
        self::assertSame(1, $list['deletable'], 'of every value the filters match');
        self::assertSame(2, $list['linkable']);
        self::assertTrue($list['one_value'], 'a Number list: hotels keep the value they have');
        self::assertTrue($list['can_link']);
        self::assertSame(['feature_type' => 'stars', 'status' => 'A'], $list['params']);
        self::assertSame('travel_feature_mappings.manage?feature_type=stars', $list['reset_url']);

        self::assertCount(2, $this->counted);
        foreach ($this->counted as $condition) {
            self::assertStringStartsWith(" AND m.feature_type = 'stars' AND m.status = 'A' AND ", $condition, 'the list\'s own filters');
        }
        self::assertStringContainsString("(m.variant_source IS NULL OR m.variant_source <> 'manual')", $this->counted[1]);

        self::assertSame('travel_core.fmh_field_stars', $view['type_label'], 'the dashboard\'s name, in the admin\'s language');
        self::assertSame(['novoton' => 'Novoton', 'sphinx' => 'Sphinx'], $view['providers']);
        self::assertSame(['sphinx'], array_column($view['missing_providers'], 'provider'), 'Sphinx sends no stars');
        self::assertTrue($view['missing_providers'][0]['reseedable']);
    }

    public function testADynamicListWithNoFeatureCanDeleteEveryValueButLinkNone(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed', type: 'hotel_facility')], 1),
            new FeatureMapListQuery('hotel_facility'),
            ['id' => 0, 'name' => '', 'style' => ''],
        );

        $list = $view['fm_list'];
        self::assertFalse($list['fixed']);
        self::assertFalse($list['filtered']);
        self::assertSame(1, $list['deletable']);
        self::assertSame(0, $list['linkable']);
        self::assertFalse($list['can_link'], 'no CS-Cart feature to link to');
        self::assertFalse($list['one_value']);
        self::assertSame([], $this->counted, 'nothing to count');
        self::assertTrue($view['mappings'][0]['can_delete']);
    }

    public function testPastTheLastPageShowsTheFirst(): void
    {
        $view = $this->build(
            $this->repo([self::row(1, 'seed')], 3),
            new FeatureMapListQuery('stars', page: 4),
            ['id' => 9, 'name' => 'Property rating', 'style' => 'M'],
        );

        self::assertCount(1, $view['mappings']);
        self::assertSame(1, $view['search']['page']);
        self::assertSame(3, $view['search']['total_items']);
        self::assertSame(50, $view['search']['items_per_page']);
        self::assertArrayNotHasKey('page', $view['fm_list']['params']);
        self::assertFalse($view['fm_list']['one_value'], 'checkboxes: hotels can lose a deleted value');
    }
}
