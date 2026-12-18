<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Contracts\VariantResolverInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapBulk;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;
use Tygh\Addons\TravelCore\Services\FeatureMapper;

/**
 * Feature Mappings' bulk actions (the list's selection bar, a row's status
 * menu, Link variants) and their Undo. A fixed list keeps its standard
 * values: Delete leaves them, whatever the page sent.
 */
final class FeatureMapBulkTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function row(int $id, string $type, string $source = 'seed', string $status = 'A', int $variant = 0, ?string $variantSource = null): array
    {
        return [
            'map_id' => (string) $id,
            'feature_type' => $type,
            'canonical_code' => 'code_' . $id,
            'display_name_en' => 'Value ' . $id,
            'mapping_source' => $source,
            'status' => $status,
            'cscart_variant_id' => $variant > 0 ? (string) $variant : null,
            'variant_source' => $variantSource,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows what getMappingsByIds() finds
     */
    private static function repo(TestCase $test, array $rows): FeatureMapRepositoryInterface
    {
        $repo = $test->createMock(FeatureMapRepositoryInterface::class);
        $repo->method('getMappingsByIds')->willReturn($rows);

        return $repo;
    }

    private function resolver(): VariantResolverInterface
    {
        return $this->createMock(VariantResolverInterface::class);
    }

    public function testTheFixedListsAreTheOnesProvidersValuesAreMappedTo(): void
    {
        foreach (FeatureMapper::STRICT_FEATURE_TYPES as $type) {
            self::assertTrue(FeatureMapBulk::isFixedList($type), $type);
        }
        foreach (['stars', 'board', 'room_type', 'property_type', 'travel_group'] as $type) {
            self::assertTrue(FeatureMapBulk::isFixedList($type), $type);
        }
        foreach (['hotel_facility', 'room_facility', 'resort', 'region', 'city', 'beach_access', ''] as $type) {
            self::assertFalse(FeatureMapBulk::isFixedList($type), $type);
        }
    }

    public function testOnlyAFixedListsStandardValuesCantBeDeleted(): void
    {
        self::assertFalse(FeatureMapBulk::canDelete(self::row(1, 'stars')));
        self::assertFalse(FeatureMapBulk::canDelete(['feature_type' => 'board']), 'no source: a seeded row');
        self::assertTrue(FeatureMapBulk::canDelete(self::row(2, 'stars', 'auto')), 'added from Unmapped values');
        self::assertTrue(FeatureMapBulk::canDelete(self::row(3, 'board', 'manual')));
        self::assertTrue(FeatureMapBulk::canDelete(self::row(4, 'hotel_facility')), 'a dynamic list');
    }

    public function testLinkVariantsSkipsLinkedAndLockedValues(): void
    {
        self::assertTrue(FeatureMapBulk::canLink(self::row(1, 'stars')));
        self::assertTrue(FeatureMapBulk::canLink(self::row(1, 'stars', 'seed', 'D', 0, 'auto')), 'a disabled value too');
        self::assertFalse(FeatureMapBulk::canLink(self::row(1, 'stars', 'seed', 'A', 9)));
        self::assertFalse(FeatureMapBulk::canLink(self::row(1, 'stars', 'seed', 'A', 0, 'manual')), '"Keep this variant" with none');
    }

    public function testDeleteLeavesAFixedListsStandardValues(): void
    {
        $repo = self::repo($this, [self::row(1, 'stars'), self::row(2, 'stars', 'auto'), self::row(3, 'stars')]);
        $repo->expects(self::once())->method('countAliases')->with([2])->willReturn(4);
        $repo->expects(self::once())->method('deleteMappings')->with([2]);

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::DELETE, [1, 2, 3], 'stars');

        self::assertSame(FeatureMapBulk::DELETE, $result->action);
        self::assertSame(3, $result->selected);
        self::assertSame(1, $result->changed);
        self::assertSame(2, $result->unchanged, 'the standard values stay');
        self::assertSame(4, $result->aliases);
        self::assertSame('Value 2', $result->name);
        self::assertSame([], $result->undo, 'a delete has no Undo');
    }

    public function testDeleteOnADynamicListDeletesEveryValue(): void
    {
        $repo = self::repo($this, [self::row(5, 'hotel_facility'), self::row(6, 'hotel_facility', 'auto')]);
        $repo->method('countAliases')->willReturn(7);
        $repo->expects(self::once())->method('deleteMappings')->with([5, 6]);

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::DELETE, [5, 6], 'hotel_facility');

        self::assertSame(2, $result->changed);
        self::assertSame(0, $result->unchanged);
        self::assertSame('', $result->name, 'several');
    }

    public function testDeleteWithOnlyStandardValuesTouchesNothing(): void
    {
        $repo = self::repo($this, [self::row(1, 'board'), self::row(2, 'board')]);
        $repo->expects(self::never())->method('countAliases');
        $repo->expects(self::never())->method('deleteMappings');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::DELETE, [1, 2], 'board');

        self::assertSame(0, $result->changed);
        self::assertSame(2, $result->unchanged);
    }

    public function testNoValuesOrNoFeatureReadsNothing(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::never())->method('getMappingsByIds');
        $bulk = new FeatureMapBulk($repo, $this->resolver());

        self::assertSame(0, $bulk->apply(FeatureMapBulk::DELETE, [], 'stars')->selected);
        self::assertSame(0, $bulk->apply(FeatureMapBulk::ACTIVATE, [1], '')->selected);
    }

    public function testAnUnknownActionChangesNothing(): void
    {
        $repo = self::repo($this, [self::row(1, 'hotel_facility')]);
        $repo->expects(self::never())->method('deleteMappings');
        $repo->expects(self::never())->method('bulkUpdateStatus');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply('drop', [1], 'hotel_facility');

        self::assertSame('drop', $result->action);
        self::assertSame(0, $result->changed);
    }

    public function testDisableChangesOnlyTheActiveValuesAndRemembersThem(): void
    {
        $repo = self::repo($this, [self::row(1, 'board'), self::row(2, 'board', 'seed', 'D'), self::row(3, 'board')]);
        $repo->expects(self::once())->method('bulkUpdateStatus')->with([1, 3], 'D');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::DEACTIVATE, [1, 2, 3], 'board');

        self::assertSame(2, $result->changed);
        self::assertSame(1, $result->unchanged, 'already disabled');
        self::assertSame([1 => ['status' => 'A'], 3 => ['status' => 'A']], $result->undo);
    }

    public function testActivatingOneValueNamesIt(): void
    {
        $repo = self::repo($this, [self::row(1, 'stars', 'seed', 'D'), self::row(2, 'stars')]);
        $repo->expects(self::once())->method('bulkUpdateStatus')->with([1], 'A');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::ACTIVATE, [1, 2], 'stars');

        self::assertSame(1, $result->changed);
        self::assertSame('Value 1', $result->name);
        self::assertSame([1 => ['status' => 'D']], $result->undo);
    }

    public function testNothingToChangeWritesNothing(): void
    {
        $repo = self::repo($this, [self::row(1, 'stars')]);
        $repo->expects(self::never())->method('bulkUpdateStatus');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::ACTIVATE, [1], 'stars');

        self::assertSame(0, $result->changed);
        self::assertSame(1, $result->unchanged);
        self::assertSame([], $result->undo);
    }

    public function testTheListPostsTheTickedValues(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::never())->method('getMapIds');
        $repo->expects(self::once())->method('getMappingsByIds')->with([1, 2], 'stars')->willReturn([self::row(1, 'stars'), self::row(2, 'stars', 'auto')]);
        $repo->expects(self::once())->method('bulkUpdateStatus')->with([1, 2], 'D');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->applyRequest(
            ['bulk_action' => 'deactivate', 'map_ids' => ['1', '2']],
            new FeatureMapListQuery('stars'),
        );

        self::assertSame(FeatureMapBulk::DEACTIVATE, $result->action);
        self::assertSame(2, $result->changed, 'the bar\'s Disable: standard values too');
    }

    public function testSelectAllTakesEveryValueTheListsFiltersMatch(): void
    {
        $query = new FeatureMapListQuery('stars', status: 'A');
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::once())->method('getMapIds')->with($query->condition())->willReturn([4, 5]);
        $repo->expects(self::once())->method('getMappingsByIds')->with([4, 5], 'stars')->willReturn([self::row(4, 'stars', 'auto'), self::row(5, 'stars')]);
        $repo->expects(self::once())->method('deleteMappings')->with([4]);

        $result = (new FeatureMapBulk($repo, $this->resolver()))->applyRequest(
            ['bulk_action' => 'delete', 'select_all' => 'Y', 'map_ids' => ['9']],
            $query,
        );

        self::assertSame(2, $result->selected, 'not the ticked values: every one the filters match');
        self::assertSame(1, $result->changed);
        self::assertSame(1, $result->unchanged, 'the standard value stays');
    }

    public function testDisableInsteadDisablesOnlyTheValuesTheDeleteDialogIsAbout(): void
    {
        $repo = self::repo($this, [self::row(1, 'stars'), self::row(2, 'stars', 'auto'), self::row(3, 'stars', 'manual', 'D')]);
        $repo->expects(self::once())->method('bulkUpdateStatus')->with([2], 'D');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->applyRequest(
            ['bulk_action' => 'deactivate', 'map_ids' => ['1', '2', '3'], 'deletable_only' => 'Y'],
            new FeatureMapListQuery('stars'),
        );

        self::assertSame(2, $result->selected, 'not the standard value the dialog says stays');
        self::assertSame(1, $result->changed);
        self::assertSame(1, $result->unchanged, 'already disabled');
        self::assertSame([2 => ['status' => 'A']], $result->undo);
    }

    public function testDisableInsteadOnADynamicListDisablesEveryTickedValue(): void
    {
        $repo = self::repo($this, [self::row(5, 'hotel_facility'), self::row(6, 'hotel_facility', 'auto')]);
        $repo->expects(self::once())->method('bulkUpdateStatus')->with([5, 6], 'D');

        $result = (new FeatureMapBulk($repo, $this->resolver()))->apply(FeatureMapBulk::DEACTIVATE, [5, 6], 'hotel_facility', deletableOnly: true);

        self::assertSame(2, $result->changed);
    }

    public function testLinkLinksWhatItCanAndCountsWhatFailed(): void
    {
        $repo = self::repo($this, [
            self::row(1, 'room_type', 'seed', 'A', 0, 'auto'),
            self::row(2, 'room_type', 'seed', 'A', 44),
            self::row(3, 'room_type', 'seed', 'A', 0, 'manual'),
            self::row(4, 'room_type', 'seed', 'D'),
        ]);
        $resolver = $this->resolver();
        $asked = [];
        $resolver->method('ensureVariantExists')->willReturnCallback(static function (array $mapping) use (&$asked): int {
            $asked[] = (int) $mapping['map_id'];

            return (int) $mapping['map_id'] === 1 ? 61 : 0;
        });

        $result = (new FeatureMapBulk($repo, $resolver))->apply(FeatureMapBulk::LINK, [1, 2, 3, 4], 'room_type');

        self::assertSame([1, 4], $asked, 'never a linked value, nor one an admin locked');
        self::assertSame(1, $result->changed);
        self::assertSame(1, $result->failed);
        self::assertSame(2, $result->unchanged);
        self::assertSame('Value 1', $result->name);
        self::assertSame([1 => ['cscart_variant_id' => null, 'variant_source' => 'auto']], $result->undo);
    }

    public function testLinkMissingVariantsTakesTheFeaturesUnlinkedValues(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $repo->expects(self::once())->method('getUnlinkedMappings')->with('board')->willReturn([self::row(8, 'board'), self::row(9, 'board')]);
        $resolver = $this->resolver();
        $resolver->method('ensureVariantExists')->willReturn(12);

        $result = (new FeatureMapBulk($repo, $resolver))->linkMissing('board');

        self::assertSame(FeatureMapBulk::LINK, $result->action);
        self::assertSame(2, $result->changed);
        self::assertSame([8, 9], array_keys($result->undo));
    }

    public function testUndoPutsBackOnlyTheFieldsItKept(): void
    {
        $repo = $this->createMock(FeatureMapRepositoryInterface::class);
        $written = [];
        $repo->method('updateMapping')->willReturnCallback(static function (int $mapId, array $data) use (&$written): void {
            $written[$mapId] = $data;
        });

        $restored = (new FeatureMapBulk($repo, $this->resolver()))->restore([
            1 => ['status' => 'A'],
            2 => ['status' => 'X'],
            '3' => ['cscart_variant_id' => null, 'variant_source' => 'auto'],
            4 => ['cscart_variant_id' => '12', 'variant_source' => 'bogus'],
            0 => ['status' => 'A'],
            5 => 'status',
            6 => ['display_name_en' => 'Not this'],
        ]);

        self::assertSame(4, $restored);
        self::assertSame([
            1 => ['status' => 'A'],
            2 => ['status' => 'D'],
            3 => ['cscart_variant_id' => null, 'variant_source' => 'auto'],
            4 => ['cscart_variant_id' => 12, 'variant_source' => null],
        ], $written);
    }
}
