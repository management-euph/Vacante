<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapBulk;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;

/**
 * Feature Mappings › one feature's values (travel_feature_mappings.manage
 * with feature_type): the CS-Cart feature they are written to, or why they
 * are not, the page of values with each provider's values, the providers
 * that send none, and what the selection bar may offer.
 *
 * The bar never offers what the server would refuse: Delete on a fixed list
 * (FeatureMapBulk::canDelete), Link variants without a CS-Cart feature that
 * can hold the values (VariantResolver).
 */
final class FeatureMappingsListView
{
    /**
     * @param array<string, string> $registered the providers (TravelProviderRegistry) name => label
     * @param callable(string): bool $reseedable whether a provider's aliases can be re-seeded
     * @return array<string, mixed> the template's variables
     */
    public static function build(
        FeatureMapRepositoryInterface $repo,
        FeatureMappingChecks $checks,
        FeatureMapListQuery $query,
        string $lang,
        array $registered,
        callable $reseedable,
        int $defaultPerPage,
    ): array {
        $type = $query->featureType;
        $featureId = $checks->chosen(FeatureUses::HOTELS)[$type] ?? 0;
        $notWritten = self::notWritten($checks, $type, $featureId);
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
            $m['kept'] = TypeCoerce::toString($m['variant_source'] ?? '') === 'manual';
            // Linked in the value's own feature, when it has one
            $m['can_link'] = $notWritten === '' && FeatureMapBulk::canLink($m)
                && $checks->holdsHotelValues(TypeCoerce::toInt($m['cscart_feature_id'] ?? 0) ?: $featureId);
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
            'type_label' => FeatureMappingsView::typeLabel($type),
            // 0 also for a feature that is gone: there is nothing to link to
            'configured_feature_id' => isset($checks->features[$featureId]) ? $featureId : 0,
            'configured_feature_name' => $checks->features[$featureId]['name'] ?? '',
            'providers' => $providers,
            'coverage' => $coverage,
            'missing_providers' => $missing,
            'fm_list' => [
                'fixed' => FeatureMapBulk::isFixedList($type),
                'can_delete' => FeatureMapBulk::canDelete($type),
                'filtered' => $query->hasFilters(),
                'total' => $total,
                // Of every value the filters match ("Select all N values"):
                // the ones Link variants would link
                'linkable' => $notWritten === '' ? $repo->countMappings($condition . self::linkable()) : 0,
                // Of every value in use: the ones "Link variants now" links
                'unlinked' => $notWritten === '' ? $repo->countMappings((new FeatureMapListQuery($type, status: 'A'))->condition() . self::linkable()) : 0,
                'can_link' => $notWritten === '',
                'not_written' => $notWritten,
                'params' => $shown->params(),
                'reset_url' => 'travel_feature_mappings.manage?feature_type=' . rawurlencode($type),
            ],
        ];
    }

    /**
     * Why no sync writes the detail's values to the feature chosen for it, in
     * the admin's language: none is chosen, it is gone, or it cannot hold
     * them; '' when they are written.
     */
    private static function notWritten(FeatureMappingChecks $checks, string $type, int $featureId): string
    {
        $kind = $checks->skipped(FeatureUses::HOTELS, $type);
        foreach ($checks->problems(FeatureUses::HOTELS, $type) as $problem) {
            if ($problem['kind'] === $kind) {
                return $kind === FeatureMappingChecks::NO_FEATURE
                    ? TypeCoerce::toString(__('travel_core.fml_no_feature'))
                    : FeatureMappingText::problem($problem, FeatureUses::HOTELS, $type, $featureId);
            }
        }

        return '';
    }

    /** The values Link variants would link, as each row's 'can_link' says it, for the query's condition. */
    private static function linkable(): string
    {
        return ' AND (m.cscart_variant_id IS NULL OR m.cscart_variant_id = 0)'
            . " AND (m.variant_source IS NULL OR m.variant_source <> 'manual')"
            . db_quote(
                ' AND (m.cscart_feature_id IS NULL OR m.cscart_feature_id = 0'
                . ' OR EXISTS (SELECT 1 FROM ?:product_features f WHERE f.feature_id = m.cscart_feature_id AND f.feature_type IN (?a)))',
                FeatureValueWriter::STYLES['list'],
            );
    }
}
