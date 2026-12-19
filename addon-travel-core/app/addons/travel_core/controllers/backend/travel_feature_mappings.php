<?php
declare(strict_types=1);
/**
 * Travel Core - Feature Mappings Controller
 *
 * Admin controller for managing the travel_feature_map + travel_api_alias tables.
 * Supports listing, editing, the lists' bulk actions (FeatureMapBulk) with
 * Undo, restoring the standard values, linking CS-Cart variants, and
 * managing aliases.
 *
 * @package TravelCore
 */

use Tygh\Tygh;
use Tygh\Registry;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\SessionAccessor;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Services\FeatureMapBulk;
use Tygh\Addons\TravelCore\Services\FeatureMapBulkResult;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\FeatureMapUndo;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
use Tygh\Addons\TravelCore\TravelConstants;
use Tygh\Addons\TravelCore\ViewModels\FeatureMapBulkNotice;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingsListView;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingsView;
use Tygh\Addons\TravelCore\ViewModels\HotelFeaturesCardView;
use Tygh\Addons\TravelCore\ViewModels\UnmappedValuesView;

/** @var \Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface $repo */
$repo = FeatureMapper::getRepository();

if (!defined('BOOTSTRAP')) { exit('Access denied'); }

if (fn_allowed_for('MULTIVENDOR') || (defined('RESTRICTED_ADMIN') && RESTRICTED_ADMIN)) {
    return [CONTROLLER_STATUS_DENIED];
}

/** @var \Smarty $view */
$view = Tygh::$app['view'];

// Valid feature types — derived from FeatureMapper to stay in sync automatically
$validFeatureTypes = array_merge(FeatureMapper::STRICT_FEATURE_TYPES, FeatureMapper::DYNAMIC_FEATURE_TYPES);

// ── POST actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Update mapping
    if ($mode === 'update') {
        $mapId = RequestCoerce::int($_REQUEST, 'map_id');
        if ($mapId > 0 && !empty($_REQUEST['mapping_data']) && is_array($_REQUEST['mapping_data'])) {
            $data = TypeCoerce::toStringMap($_REQUEST['mapping_data']);
            $updateData = [];

            // Allowed editable fields
            if (isset($data['display_name_en'])) {
                $updateData['display_name_en'] = TypeCoerce::toString($data['display_name_en']);
            }
            if (isset($data['display_name_ro'])) {
                $updateData['display_name_ro'] = TypeCoerce::toString($data['display_name_ro']);
            }
            if (isset($data['cscart_feature_id'])) {
                $updateData['cscart_feature_id'] = TypeCoerce::toInt($data['cscart_feature_id']) ?: null;
            }
            if (isset($data['cscart_variant_id'])) {
                $updateData['cscart_variant_id'] = TypeCoerce::toInt($data['cscart_variant_id']) ?: null;
                // "Keep this variant" (variant_lock) decides; older forms without it lock any picked variant
                if (isset($data['variant_lock'])) {
                    $updateData['variant_source'] = $data['variant_lock'] === 'Y' ? 'manual' : 'auto';
                } elseif (TypeCoerce::toInt($data['cscart_variant_id']) > 0) {
                    $updateData['variant_source'] = 'manual';
                }
            }
            if (isset($data['position'])) {
                $updateData['position'] = TypeCoerce::toInt($data['position']);
            }
            if (isset($data['status'])) {
                $updateData['status'] = TypeCoerce::toString($data['status']) === 'A' ? 'A' : 'D';
            }

            if (!empty($updateData)) {
                $repo->updateMapping($mapId, $updateData);
                FeatureMapper::clearCache();
                fn_set_notification('N', __('notice'), __('travel_core.fm_mapping_updated'));
            }
        }

        $redirectParams = !empty($_REQUEST['feature_type_filter']) ? '&feature_type=' . urlencode(TypeCoerce::toString($_REQUEST['feature_type_filter'])) : '';
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage' . $redirectParams];
    }

    $bulk = new FeatureMapBulk($repo, FeatureMapper::getVariantResolver());

    // A bulk action's notices, with Undo when it can be undone
    $notify = static function (FeatureMapBulkResult $result, FeatureMapListQuery $back) use ($repo): void {
        $undoHref = $result->undo === [] ? '' : TypeCoerce::toString(fn_url('travel_feature_mappings.undo?' . http_build_query(
            ['token' => (new FeatureMapUndo(new SessionAccessor()))->remember($result->undo)] + $back->params(),
        )));
        $featureId = $back->featureType !== '' ? FeatureMapper::getFeatureId($back->featureType) : 0;
        $featureName = $featureId > 0 ? $repo->getFeatureNames([$featureId], TypeCoerce::toString(DESCR_SL))[$featureId] ?? '' : '';
        foreach (FeatureMapBulkNotice::messages($result, FeatureMappingsView::TYPE_LABELS[$back->featureType] ?? '', $featureName, $undoHref) as [$type, $message]) {
            fn_set_notification($type, $type === 'W' ? __('warning') : __('notice'), $message);
        }
    };

    // Bulk actions on one feature's values: the ticked ones, or every value
    // the list's filters match ("Select all N values")
    if ($mode === 'bulk_update') {
        $query = FeatureMapListQuery::fromRequest($_REQUEST);
        if (in_array($query->featureType, $validFeatureTypes, true)) {
            $result = $bulk->applyRequest($_REQUEST, $query);
            FeatureMapper::clearCache();
            $notify($result, $query);
        }
        return [CONTROLLER_STATUS_REDIRECT, $query->url()];
    }

    // Undo the last bulk action (its notice's link)
    if ($mode === 'undo') {
        $rows = (new FeatureMapUndo(new SessionAccessor()))->take(RequestCoerce::string($_REQUEST, 'token'));
        if ($rows !== null) {
            $restored = $bulk->restore($rows);
            FeatureMapper::clearCache();
            fn_set_notification('N', __('notice'), __('travel_core.fm_done_undone', ['[count]' => $restored]));
        } else {
            fn_set_notification('W', __('warning'), __('travel_core.fm_done_undo_gone'));
        }
        return [CONTROLLER_STATUS_REDIRECT, FeatureMapListQuery::fromRequest($_REQUEST)->url()];
    }

    // "CS-Cart features for hotel details": the addon's feature_id_* settings
    if ($mode === 'update_features') {
        HotelFeatureSettings::saveFromRequest($_REQUEST['hotel_features'] ?? null, TypeCoerce::toString(DESCR_SL));
        fn_set_notification('N', __('notice'), __('travel_core.fmh_saved'));
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage'];
    }

    // Restore standard values: the ones that are missing
    if ($mode === 'reseed') {
        fn_travel_core_seed_feature_map();
        fn_set_notification('N', __('notice'), __('travel_core.fm_restored'));
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage'];
    }

    // Link variants: every active value with no CS-Cart variant yet, of one
    // feature (its list) or of all (the dashboard), as a sync links it
    if ($mode === 'resolve_variants') {
        $query = FeatureMapListQuery::fromRequest($_REQUEST);
        if (!in_array($query->featureType, $validFeatureTypes, true)) {
            $query = new FeatureMapListQuery('');
        }
        $result = $bulk->linkMissing($query->featureType);
        FeatureMapper::clearCache();
        $notify($result, $query);
        return [CONTROLLER_STATUS_REDIRECT, $query->url()];
    }

    // Add alias
    if ($mode === 'add_alias') {
        $mapId = RequestCoerce::int($_REQUEST, 'map_id');
        $apiSource = (string) preg_replace('/[^a-z0-9_]/', '', strtolower(RequestCoerce::string($_REQUEST, 'api_source')));
        $apiValue = RequestCoerce::string($_REQUEST, 'api_value');
        $validMatchTypes = ['exact', 'prefix', 'contains'];
        $matchType = RequestCoerce::string($_REQUEST, 'match_type', 'exact');
        if (!in_array($matchType, $validMatchTypes, true)) {
            $matchType = 'exact';
        }

        if ($mapId > 0 && $apiSource !== '' && $apiValue !== '') {
            FeatureMapper::addAlias($apiSource, $apiValue, $mapId, $matchType);
            FeatureMapper::clearCache();
            fn_set_notification('N', __('notice'), __('travel_core.fm_alias_added'));
        }
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.edit&map_id=' . $mapId];
    }

    // Re-arm a provider's alias self-heal: its init.php re-seeds on the redirect
    if ($mode === 'reseed_aliases') {
        $provider = (string) preg_replace('/[^a-z0-9_]/', '', strtolower(RequestCoerce::string($_REQUEST, 'provider')));
        if ($provider !== '' && fn_travel_core_self_heal_known($provider . '_aliases')) {
            fn_travel_core_self_heal_reset($provider . '_aliases');
            fn_set_notification('N', __('notice'), __('travel_core.fm_aliases_reseeded', ['[provider]' => ucfirst($provider)]));
        }
        $featureType = RequestCoerce::string($_REQUEST, 'feature_type');
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage' . ($featureType !== '' ? '&feature_type=' . urlencode($featureType) : '')];
    }

    // Delete alias
    if ($mode === 'delete_alias') {
        $aliasId = RequestCoerce::int($_REQUEST, 'alias_id');
        $mapId = RequestCoerce::int($_REQUEST, 'map_id');
        if ($aliasId > 0) {
            $repo->deleteAlias($aliasId);
            FeatureMapper::clearCache();
            fn_set_notification('N', __('notice'), __('travel_core.fm_alias_deleted'));
        }
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.edit&map_id=' . $mapId];
    }

    // Promote unmapped value to a real mapping
    if ($mode === 'map_unmapped') {
        $unmappedId = RequestCoerce::int($_REQUEST, 'unmapped_id');
        if ($unmappedId > 0) {
            $row = $repo->getUnmappedById($unmappedId);
            if (!empty($row)) {
                $mapId = FeatureMapper::registerUnmapped(
                    TypeCoerce::toString($row['api_source'] ?? ''),
                    TypeCoerce::toString($row['feature_type'] ?? ''),
                    TypeCoerce::toString($row['api_value'] ?? ''),
                    TypeCoerce::toString($row['api_label'] ?? '')
                );
                if (!empty($mapId)) {
                    fn_set_notification('N', __('notice'), __('travel_core.fm_unmapped_promoted'));
                    return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.edit&map_id=' . $mapId];
                }
            }
        }
        fn_set_notification('E', __('error'), __('travel_core.fm_unmapped_promote_failed'));
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.unmapped'];
    }

    // Link a raw value to an existing mapping: an alias of its provider
    if ($mode === 'link_unmapped') {
        $row = $repo->getUnmappedById(RequestCoerce::int($_REQUEST, 'unmapped_id'));
        $target = $repo->getMappingById(RequestCoerce::int($_REQUEST, 'map_id'));
        $source = TypeCoerce::toString($row['api_source'] ?? '');
        if ($row !== null && $target !== null && in_array(TypeCoerce::toString($target['feature_type'] ?? ''), UnmappedValuesView::linkTargetTypes(TypeCoerce::toString($row['feature_type'] ?? '')), true)) {
            FeatureMapper::addAlias($source, TypeCoerce::toString($row['api_value'] ?? ''), TypeCoerce::toInt($target['map_id'] ?? 0), 'exact');
            $repo->deleteUnmapped($source, TypeCoerce::toString($row['feature_type'] ?? ''), TypeCoerce::toString($row['api_value'] ?? ''));
            FeatureMapper::clearCache();
            fn_set_notification('N', __('notice'), __('travel_core.fm_unmapped_linked', ['[value]' => TypeCoerce::toString($row['api_value'] ?? ''), '[mapping]' => TypeCoerce::toString($target['display_name_en'] ?? '') ?: TypeCoerce::toString($target['canonical_code'] ?? ''), '[provider]' => ucfirst($source)]));
        } else {
            fn_set_notification('E', __('error'), __('travel_core.fm_unmapped_link_failed'));
        }
        return [CONTROLLER_STATUS_REDIRECT, UnmappedValuesView::returnUrl(UnmappedValuesView::filters($_REQUEST))];
    }

    // Dismiss raw values (they come back if a provider sends them again)
    if ($mode === 'dismiss_unmapped') {
        $ids = RequestCoerce::intList($_REQUEST, 'unmapped_ids');
        $repo->deleteUnmappedByIds($ids);
        if ($ids !== []) {
            fn_set_notification('N', __('notice'), __('travel_core.fm_unmapped_dismissed', ['[count]' => count($ids)]));
        }
        return [CONTROLLER_STATUS_REDIRECT, UnmappedValuesView::returnUrl(UnmappedValuesView::filters($_REQUEST))];
    }

    // Batch scan provider hotel facilities → populate travel_unmapped_values
    if ($mode === 'scan_facilities') {
        $provider = (string) preg_replace('/[^a-z0-9_]/', '', strtolower(RequestCoerce::string($_REQUEST, 'scan_provider')));
        $batchSize = min(max(RequestCoerce::int($_REQUEST, 'batch_size', TravelConstants::BATCH_SIZE_DEFAULT), TravelConstants::BATCH_SIZE_MIN), TravelConstants::BATCH_SIZE_MAX);
        $offset = max(0, RequestCoerce::int($_REQUEST, 'scan_offset'));

        if ($provider === '') {
            fn_set_notification('E', __('error'), 'No provider specified.');
            return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage'];
        }

        // Provider-specific: determine source table and JSON column
        $scanConfig = TravelProviderRegistry::getScanConfig($provider);
        if ($scanConfig === null) {
            fn_set_notification('E', __('error'), "Provider '" . htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') . "' does not support facility scanning.");
            return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage'];
        }

        $scanTable = $scanConfig['table'];
        $scanIdCol = $scanConfig['id_col'];
        $scanJsonCol = $scanConfig['json_col'];

        // Count total hotels (only on first batch)
        $totalHotels = $repo->countHotelsWithJsonFacilities($scanTable, $scanJsonCol);

        // Fetch batch of hotels
        $hotels = $repo->findHotelsBatchForScan(
            $scanTable,
            $scanIdCol,
            $scanJsonCol,
            $offset,
            $batchSize
        );

        $newUnmapped = 0;
        $totalFacilities = 0;

        foreach ($hotels as $hotel) {
            $hotelMap = TypeCoerce::toStringMap($hotel);
            $facilities = json_decode(TypeCoerce::toString($hotelMap[$scanJsonCol] ?? ''), true);
            if (!is_array($facilities)) {
                continue;
            }

            foreach ($facilities as $facility) {
                $facilityMap = TypeCoerce::toStringMap($facility);
                $facilityId = TypeCoerce::toString($facilityMap['id'] ?? '');
                $facilityName = TypeCoerce::toString($facilityMap['name'] ?? '');
                if ($facilityId === '') {
                    continue;
                }
                $totalFacilities++;

                // Check if already mapped (facility could be hotel_facility, room_facility, or beach_access)
                $mapping = FeatureMapper::resolveFacility($provider, $facilityId);
                if (empty($mapping)) {
                    // Track as unmapped — default to hotel_facility
                    FeatureMapper::trackUnmapped($provider, 'hotel_facility', $facilityId, $facilityName);
                    $newUnmapped++;
                }
            }
        }

        // Clear resolve cache to free memory between batches
        FeatureMapper::clearCache();

        $processedSoFar = $offset + count($hotels);
        $isComplete = count($hotels) < $batchSize || $processedSoFar >= $totalHotels;

        if ($isComplete) {
            $condition = db_quote(" AND api_source = ?s AND feature_type IN (?a)", $provider, FeatureMapper::FACILITY_TYPES);
            $unmappedResult = $repo->getPaginatedUnmapped($condition, 0, 0);
            $unmappedTotal = $unmappedResult['total'];
            fn_set_notification('N', __('notice'), __('travel_core.fm_scan_complete', [
                '[provider]' => $provider,
                '[hotels]' => $processedSoFar,
                '[unmapped]' => $unmappedTotal,
            ]));
            return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.unmapped&api_source=' . $provider . '&feature_type=facility'];
        }

        // Not complete — redirect back with progress to continue
        $redirectUrl = 'travel_feature_mappings.scan_progress'
            . '&scan_provider=' . $provider
            . '&scan_offset=' . $processedSoFar
            . '&scan_total=' . $totalHotels
            . '&batch_size=' . $batchSize;

        return [CONTROLLER_STATUS_REDIRECT, $redirectUrl];
    }
}

// ── GET: Manage (dashboard or paginated list) ──
if ($mode === 'manage') {
    $featureTypeFilter = RequestCoerce::string($_REQUEST, 'feature_type');

    // ── Dashboard mode (no feature_type selected) ──
    if (empty($featureTypeFilter) || !in_array($featureTypeFilter, $validFeatureTypes, true)) {

        // Per-type stats for dashboard cards
        $typeStats = $repo->getTypeStats();

        // Enrich with configured feature IDs
        foreach ($typeStats as $ft => &$stat) {
            $stat['feature_id'] = FeatureMapper::getFeatureId($ft);
            $stat['total'] = TypeCoerce::toInt($stat['total'] ?? 0);
            $stat['active'] = TypeCoerce::toInt($stat['active'] ?? 0);
            $stat['unmapped'] = TypeCoerce::toInt($stat['unmapped'] ?? 0);
            $stat['auto_registered'] = TypeCoerce::toInt($stat['auto_registered'] ?? 0);
        }
        unset($stat);

        // Unmapped values count
        $unmappedCount = $repo->getUnmappedCount();

        // Global stats
        $stats = $repo->getGlobalStats();

        // Which providers' values reach each type (chips per row)
        $aliasCounts = $repo->getAliasCountsBySource();
        $providers = FeatureMappingsView::providers(array_map(static fn (array $p): string => $p['label'], TravelProviderRegistry::all()), $aliasCounts);
        $featureNames = $repo->getFeatureNames(array_values(array_filter(array_map(static fn (array $st): int => TypeCoerce::toInt($st['feature_id']), $typeStats))), TypeCoerce::toString(DESCR_SL));
        foreach ($typeStats as $ft => &$stat) {
            $stat['coverage'] = FeatureMappingsView::coverage($providers, $aliasCounts, (string) $ft);
            $stat['feature_name'] = $featureNames[TypeCoerce::toInt($stat['feature_id'])] ?? '';
        }
        unset($stat);

        // Providers with scan config (for "Scan Facilities" dropdown)
        $scanProviders = array_keys(TravelProviderRegistry::getAllScanConfigs());

        $view->assign('view_mode', 'dashboard');
        $view->assign('type_stats', $typeStats);
        $view->assign('type_labels', FeatureMappingsView::TYPE_LABELS);
        $view->assign('alias_providers', count(array_filter($aliasCounts, static fn (array $c): bool => array_sum($c) > 0)));
        $view->assign('unmapped_count', $unmappedCount);
        $view->assign('mapping_stats', $stats);
        $view->assign('feature_types', $validFeatureTypes);
        $view->assign('scan_providers', $scanProviders);
        $view->assign('alias_gaps', \Tygh\Addons\TravelCore\Services\AliasCoverage::gaps($aliasCounts));
        $view->assign('hotel_card', HotelFeaturesCardView::load(TypeCoerce::toString(DESCR_SL), $typeStats));
    } else {
        // ── List mode (feature_type selected, paginated) ──
        $lang = TypeCoerce::toString(DESCR_SL);
        $featureId = FeatureMapper::getFeatureId($featureTypeFilter);
        $feature = FeatureCatalog::features($lang)[$featureId] ?? null;
        $listVars = FeatureMappingsListView::build(
            $repo,
            FeatureMapListQuery::fromRequest($_REQUEST),
            $lang,
            array_map(static fn (array $p): string => $p['label'], TravelProviderRegistry::all()),
            static fn (string $provider): bool => fn_travel_core_self_heal_known($provider . '_aliases'),
            TypeCoerce::toInt(Registry::get('settings.Appearance.admin_elements_per_page')) ?: 25,
            ['id' => $featureId, 'name' => $feature['name'] ?? '', 'style' => $feature['style'] ?? ''],
        );
        foreach ($listVars as $name => $value) {
            $view->assign($name, $value);
        }
        $view->assign('feature_types', $validFeatureTypes);
    }
}

// ── GET: Unmapped values ──
if ($mode === 'unmapped') {
    $itemsPerPage = RequestCoerce::int($_REQUEST, 'items_per_page') ?: (TypeCoerce::toInt(Registry::get('settings.Appearance.admin_elements_per_page')) ?: 25);
    $providers = array_map(static fn (array $p): string => $p['label'], TravelProviderRegistry::all());
    foreach (UnmappedValuesView::build($repo, UnmappedValuesView::filters($_REQUEST), min($itemsPerPage, 250), $providers) as $name => $value) {
        $view->assign($name, $value);
    }
}

// ── GET: Scan progress (intermediate page between batches) ──
if ($mode === 'scan_progress') {
    $provider = preg_replace('/[^a-z0-9_]/', '', strtolower(RequestCoerce::string($_REQUEST, 'scan_provider')));
    $scanOffset = max(0, RequestCoerce::int($_REQUEST, 'scan_offset'));
    $scanTotal = max(0, RequestCoerce::int($_REQUEST, 'scan_total'));
    $batchSize = min(max(RequestCoerce::int($_REQUEST, 'batch_size', TravelConstants::BATCH_SIZE_DEFAULT), TravelConstants::BATCH_SIZE_MIN), TravelConstants::BATCH_SIZE_MAX);

    $percent = $scanTotal > 0 ? round($scanOffset / $scanTotal * 100, 1) : 0;

    $view->assign('scan_provider', $provider);
    $view->assign('scan_offset', $scanOffset);
    $view->assign('scan_total', $scanTotal);
    $view->assign('scan_percent', $percent);
    $view->assign('batch_size', $batchSize);
}

// ── GET: Edit single mapping ──
if ($mode === 'edit') {
    $mapId = RequestCoerce::int($_REQUEST, 'map_id');

    if ($mapId <= 0) {
        fn_set_notification('E', __('error'), __('travel_core.fm_mapping_not_found'));
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage'];
    }

    $mapping = $repo->getMappingById($mapId);
    if (empty($mapping)) {
        fn_set_notification('E', __('error'), __('travel_core.fm_mapping_not_found'));
        return [CONTROLLER_STATUS_REDIRECT, 'travel_feature_mappings.manage'];
    }

    // Load all CS-Cart product features for the feature dropdown
    $allFeatures = $repo->findAllCsCartFeatures(TypeCoerce::toString(DESCR_SL));

    // Load variants for the currently selected feature
    $featureVariants = [];
    if (!empty($mapping['cscart_feature_id'])) {
        $featureVariants = $repo->findVariantsForFeature(TypeCoerce::toInt($mapping['cscart_feature_id']), TypeCoerce::toString(DESCR_SL));
    }

    // Load aliases for this mapping, grouped into one card per provider
    $aliases = $repo->getAliasesForMapping($mapId);
    $aliasCounts = $repo->getAliasCountsBySource();
    $providers = FeatureMappingsView::providers(array_map(static fn (array $p): string => $p['label'], TravelProviderRegistry::all()), $aliasCounts);
    $mappingType = TypeCoerce::toString($mapping['feature_type'] ?? '');

    $view->assign('alias_cards', FeatureMappingsView::aliasCards($providers, $aliasCounts, $mappingType, $aliases));
    $view->assign('type_label', FeatureMappingsView::TYPE_LABELS[$mappingType] ?? $mappingType);
    $view->assign('created_by_key', FeatureMappingsView::createdByKey(TypeCoerce::toString($mapping['mapping_source'] ?? '')));
    $view->assign('mapping', $mapping);
    $view->assign('all_features', $allFeatures);
    $view->assign('feature_variants', $featureVariants);
    $view->assign('aliases', $aliases);
}

// ── GET: AJAX — load variants for a feature (used by edit page) ──
if ($mode === 'get_variants') {
    $featureId = RequestCoerce::int($_REQUEST, 'feature_id');
    $variants = [];

    if ($featureId > 0) {
        $variants = $repo->findVariantsForFeature($featureId, TypeCoerce::toString(DESCR_SL));
    }

    if (defined('AJAX_REQUEST')) {
        $ajax = Tygh::$app['ajax'];
        if (is_object($ajax) && method_exists($ajax, 'assign')) {
            $ajax->assign('variants', $variants);
        }
    } else {
        header('Content-Type: application/json');
        fn_echo(json_encode($variants));
        exit;
    }
}
