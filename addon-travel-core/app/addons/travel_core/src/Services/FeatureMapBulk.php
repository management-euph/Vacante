<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Contracts\VariantResolverInterface;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Feature Mappings' bulk actions on one feature's values: activate, disable,
 * delete, link to CS-Cart variants; and Undo.
 *
 * A fixed list (FeatureMapper::STRICT_FEATURE_TYPES: stars, meal plan, room
 * type, property type, travel group) never grows from what providers send:
 * its standard values are seeded and every provider's values are mapped to
 * them. Those can't be deleted (disabling one stops giving it to hotels);
 * a value an admin added to the list from Unmapped values can.
 *
 * Linking does what a sync does the first time it gives a hotel a value
 * (VariantResolver): the CS-Cart variant with the same name, or a new one.
 */
final class FeatureMapBulk
{
    public const string ACTIVATE = 'activate';
    public const string DEACTIVATE = 'deactivate';
    public const string DELETE = 'delete';
    public const string LINK = 'link';

    /** @var list<string> the fields Undo puts back */
    private const array UNDO_FIELDS = ['status', 'cscart_variant_id', 'variant_source'];

    public function __construct(
        private readonly FeatureMapRepositoryInterface $repo,
        private readonly VariantResolverInterface $resolver,
    ) {
    }

    /** A fixed list: set values that providers' values are mapped to. */
    public static function isFixedList(string $featureType): bool
    {
        return in_array($featureType, FeatureMapper::STRICT_FEATURE_TYPES, true);
    }

    /**
     * Every value can be deleted but a fixed list's standard ones.
     *
     * @param array<string, mixed> $row a travel_feature_map row
     */
    public static function canDelete(array $row): bool
    {
        return !self::isFixedList(TypeCoerce::toString($row['feature_type'] ?? ''))
            || TypeCoerce::toString($row['mapping_source'] ?? 'seed') !== 'seed';
    }

    /**
     * A value Link variants would link: one with no CS-Cart variant yet that
     * an admin did not lock as it is ("Keep this variant" with none: automatic
     * matching never changes it, VariantResolver).
     *
     * @param array<string, mixed> $row a travel_feature_map row
     */
    public static function canLink(array $row): bool
    {
        return TypeCoerce::toInt($row['cscart_variant_id'] ?? 0) <= 0
            && TypeCoerce::toString($row['variant_source'] ?? '') !== 'manual';
    }

    /**
     * An action as the list posts it: bulk_action and the ticked values
     * (map_ids[]), or select_all=Y for every value the list's filters match.
     * With deletable_only=Y (the delete dialog's "Disable instead") it acts
     * on the ones among them that can be deleted: the ones that dialog is about.
     *
     * @param array<array-key, mixed> $request
     */
    public function applyRequest(array $request, FeatureMapListQuery $query): FeatureMapBulkResult
    {
        $mapIds = RequestCoerce::string($request, 'select_all') === 'Y'
            ? $this->repo->getMapIds($query->condition())
            : RequestCoerce::intList($request, 'map_ids');

        return $this->apply(
            RequestCoerce::string($request, 'bulk_action'),
            $mapIds,
            $query->featureType,
            RequestCoerce::string($request, 'deletable_only') === 'Y',
        );
    }

    /**
     * @param list<int> $mapIds the values asked for; only the feature's own are touched
     * @param bool $deletableOnly only the ones among them that can be deleted
     */
    public function apply(string $action, array $mapIds, string $featureType, bool $deletableOnly = false): FeatureMapBulkResult
    {
        $rows = $mapIds === [] || $featureType === '' ? [] : $this->repo->getMappingsByIds($mapIds, $featureType);
        if ($deletableOnly) {
            $rows = array_values(array_filter($rows, self::canDelete(...)));
        }

        return match ($action) {
            self::ACTIVATE => $this->setStatus($rows, 'A', $action),
            self::DEACTIVATE => $this->setStatus($rows, 'D', $action),
            self::DELETE => $this->delete($rows),
            self::LINK => $this->link($rows),
            default => new FeatureMapBulkResult($action),
        };
    }

    /**
     * Link every active value that has no CS-Cart variant yet: of one
     * feature, or of all ('').
     */
    public function linkMissing(string $featureType = ''): FeatureMapBulkResult
    {
        return $this->link($this->repo->getUnlinkedMappings($featureType));
    }

    /**
     * Undo: put back the fields an action changed.
     *
     * @param array<array-key, mixed> $undo map_id => fields, as FeatureMapBulkResult::$undo
     * @return int the values put back
     */
    public function restore(array $undo): int
    {
        $restored = 0;
        foreach ($undo as $mapId => $fields) {
            $mapId = TypeCoerce::toInt($mapId);
            if ($mapId <= 0 || !is_array($fields)) {
                continue;
            }
            $data = [];
            foreach (self::UNDO_FIELDS as $field) {
                if (array_key_exists($field, $fields)) {
                    $data[$field] = self::undoValue($field, $fields[$field]);
                }
            }
            if ($data !== []) {
                $this->repo->updateMapping($mapId, $data);
                $restored++;
            }
        }

        return $restored;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function setStatus(array $rows, string $status, string $action): FeatureMapBulkResult
    {
        $undo = [];
        foreach ($rows as $row) {
            $mapId = TypeCoerce::toInt($row['map_id'] ?? 0);
            $was = TypeCoerce::toString($row['status'] ?? '');
            if ($mapId > 0 && $was !== $status) {
                $undo[$mapId] = ['status' => $was === 'A' ? 'A' : 'D'];
            }
        }
        if ($undo !== []) {
            $this->repo->bulkUpdateStatus(array_keys($undo), $status);
        }

        return new FeatureMapBulkResult(
            $action,
            selected: count($rows),
            changed: count($undo),
            unchanged: count($rows) - count($undo),
            name: self::nameOfOnly($rows, array_keys($undo)),
            undo: $undo,
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function delete(array $rows): FeatureMapBulkResult
    {
        $ids = [];
        foreach ($rows as $row) {
            $mapId = TypeCoerce::toInt($row['map_id'] ?? 0);
            if ($mapId > 0 && self::canDelete($row)) {
                $ids[] = $mapId;
            }
        }
        $aliases = 0;
        if ($ids !== []) {
            $aliases = $this->repo->countAliases($ids);
            $this->repo->deleteMappings($ids);
        }

        return new FeatureMapBulkResult(
            self::DELETE,
            selected: count($rows),
            changed: count($ids),
            unchanged: count($rows) - count($ids),
            aliases: $aliases,
            name: self::nameOfOnly($rows, $ids),
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function link(array $rows): FeatureMapBulkResult
    {
        $undo = [];
        $failed = 0;
        foreach ($rows as $row) {
            $mapId = TypeCoerce::toInt($row['map_id'] ?? 0);
            if ($mapId <= 0 || !self::canLink($row)) {
                continue;
            }
            if ($this->resolver->ensureVariantExists($row) > 0) {
                $source = $row['variant_source'] ?? null;
                $undo[$mapId] = ['cscart_variant_id' => null, 'variant_source' => is_string($source) ? $source : null];
            } else {
                $failed++;
            }
        }

        return new FeatureMapBulkResult(
            self::LINK,
            selected: count($rows),
            changed: count($undo),
            unchanged: count($rows) - count($undo) - $failed,
            failed: $failed,
            name: self::nameOfOnly($rows, array_keys($undo)),
            undo: $undo,
        );
    }

    /**
     * The name of the one value an action changed ('' for none or several).
     *
     * @param list<array<string, mixed>> $rows
     * @param list<int> $changed
     */
    private static function nameOfOnly(array $rows, array $changed): string
    {
        if (count($changed) !== 1) {
            return '';
        }
        foreach ($rows as $row) {
            if (TypeCoerce::toInt($row['map_id'] ?? 0) === $changed[0]) {
                return TypeCoerce::toString($row['display_name_en'] ?? '') ?: TypeCoerce::toString($row['canonical_code'] ?? '');
            }
        }

        return '';
    }

    private static function undoValue(string $field, mixed $value): int|string|null
    {
        return match ($field) {
            'status' => $value === 'A' ? 'A' : 'D',
            'cscart_variant_id' => TypeCoerce::toInt($value) > 0 ? TypeCoerce::toInt($value) : null,
            default => is_string($value) && in_array($value, ['auto', 'manual'], true) ? $value : null,
        };
    }
}
