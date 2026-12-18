<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapBulk;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;

/**
 * Feature Mappings › one feature's values (travel_feature_mappings.manage
 * with feature_type): the page of values with each provider's values, the
 * providers that send none, and what the selection bar may offer.
 *
 * The bar never offers what the server would refuse: Delete only for values
 * that can be deleted (FeatureMapBulk::canDelete), Link variants only once
 * the feature is written to a CS-Cart feature.
 */
final class FeatureMappingsListView
{
    /** A CS-Cart feature of these styles holds one value per product. */
    private const array ONE_VALUE_STYLES = ['S', 'N', 'E'];

    /**
     * @param array<string, string> $registered the providers (TravelProviderRegistry) name => label
     * @param callable(string): bool $reseedable whether a provider's aliases can be re-seeded
     * @param array{id: int, name: string, style: string} $feature the CS-Cart feature its values are written to
     * @return array<string, mixed> the template's variables
     */
    public static function build(
        FeatureMapRepositoryInterface $repo,
        FeatureMapListQuery $query,
        string $lang,
        array $registered,
        callable $reseedable,
        int $defaultPerPage,
        array $feature,
    ): array {
        $type = $query->featureType;
        $perPage = min($query->itemsPerPage > 0 ? $query->itemsPerPage : $defaultPerPage, 250);
        $condition = $query->condition();

        $page = $query->page;
        $result = $repo->getPaginatedMappings($condition, ($page - 1) * $perPage, $perPage);
        if (($page - 1) * $perPage >= $result['total'] && $result['total'] > 0) {
            // Past the last page (after a delete, or a filter): the first one.
            $page = 1;
            $result = $repo->getPaginatedMappings($condition, 0, $perPage);
        }
        $mappings = $result['items'];
        $total = $result['total'];

        // Variant + feature names, and each provider's values, for display
        $idsOf = static fn (string $col): array => array_values(array_filter(array_unique(array_map(static fn (mixed $v): int => TypeCoerce::toInt($v), array_column($mappings, $col)))));
        $variantNames = $repo->getVariantNames($idsOf('cscart_variant_id'), $lang);
        $featureNames = $repo->getFeatureNames($idsOf('cscart_feature_id'), $lang);
        $valuesByMap = FeatureMappingsView::groupAliases($repo->getAliasesForMappings($idsOf('map_id')));
        foreach ($mappings as &$m) {
            $m['variant_name'] = $variantNames[TypeCoerce::toInt($m['cscart_variant_id'] ?? 0)] ?? '';
            $m['feature_name'] = $featureNames[TypeCoerce::toInt($m['cscart_feature_id'] ?? 0)] ?? '';
            $m['provider_values'] = $valuesByMap[TypeCoerce::toInt($m['map_id'] ?? 0)] ?? [];
            $m['linked'] = TypeCoerce::toInt($m['cscart_variant_id'] ?? 0) > 0;
            $m['can_link'] = FeatureMapBulk::canLink($m);
            $m['can_delete'] = FeatureMapBulk::canDelete($m);
            $m['from_provider'] = TypeCoerce::toString($m['mapping_source'] ?? '') === 'auto';
        }
        unset($m);

        // Providers whose values never reach this type (banner + re-seed)
        $aliasCounts = $repo->getAliasCountsBySource();
        $providers = FeatureMappingsView::providers($registered, $aliasCounts);
        $coverage = FeatureMappingsView::coverage($providers, $aliasCounts, $type);
        $missing = FeatureMappingsView::missing($coverage);
        foreach ($missing as &$gap) {
            $gap['reseedable'] = $reseedable($gap['provider']);
        }
        unset($gap);

        $fixed = FeatureMapBulk::isFixedList($type);
        $shown = new FeatureMapListQuery($type, $query->q, $query->status, $query->mappingSource, $query->provider, $page, $query->itemsPerPage);

        return [
            'view_mode' => 'list',
            'mappings' => $mappings,
            // CS-Cart's pagination reads these keys of $search
            'search' => [
                'feature_type' => $type,
                'status' => $query->status,
                'mapping_source' => $query->mappingSource,
                'provider' => $query->provider,
                'q' => $query->q,
                'page' => $page,
                'items_per_page' => $perPage,
                'total_items' => $total,
            ],
            'type_stats' => $repo->getTypeStatsSingle($type),
            'type_label' => FeatureMappingsView::TYPE_LABELS[$type] ?? $type,
            'configured_feature_id' => $feature['id'],
            'configured_feature_name' => $feature['name'],
            'providers' => $providers,
            'coverage' => $coverage,
            'missing_providers' => $missing,
            'fm_list' => [
                'fixed' => $fixed,
                'filtered' => $query->hasFilters(),
                'total' => $total,
                // Of every value the filters match ("Select all N values"):
                // the ones Delete would delete, and Link variants would link
                'deletable' => $fixed ? $repo->countMappings($condition . " AND m.mapping_source <> 'seed'") : $total,
                'linkable' => $feature['id'] > 0 ? $repo->countMappings(
                    $condition . ' AND (m.cscart_variant_id IS NULL OR m.cscart_variant_id = 0)'
                    . " AND (m.variant_source IS NULL OR m.variant_source <> 'manual')",
                ) : 0,
                'one_value' => in_array($feature['style'], self::ONE_VALUE_STYLES, true),
                'can_link' => $feature['id'] > 0,
                'params' => $shown->params(),
                'reset_url' => 'travel_feature_mappings.manage?feature_type=' . rawurlencode($type),
            ],
        ];
    }
}
