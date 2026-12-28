<?php

declare(strict_types=1);
/**
 * Eurosite Touring — backend admin controller.
 *
 * Modes:
 *   - manage (default): dashboard — at a glance, needs attention, tools (the
 *     API connection, the availability probe), destinations, availability,
 *     the scheduled jobs (Travel Core's jobs and commands cards), recent
 *     sync activity (paged), recent bookings
 *   - whitelist: the destination whitelist (Travel Core's destination picker:
 *     per country Not sold / All cities / Own cities / Only selected)
 *   - whitelist_body (AJAX GET): one country's cities for the picker, as {html}
 *   - search_destinations (AJAX GET): cities matching q, as picker hits
 *   - hotels: the listed (whitelisted) hotels — availability, images,
 *     products; filters, sorting and CS-Cart paging
 *   - create_products (POST): products for the selected hotels (hotel_keys[])
 *   - check_availability (POST): run the availability check for the selected
 *     hotels' destinations (all listed destinations when none is selected)
 *   - run_job (POST): run one cron job from the dashboard (Travel Core's
 *     jobs card: the job's row shows how it ends, its log behind View log)
 *   - run_sync (POST): run one cron command inline (sync_type param), from
 *     the whitelist editor
 *   - save_whitelist (POST): replace the whitelist (the picker's dest_json)
 *   - disable_outside (POST): disable the live products outside the saved
 *     whitelist that the admin confirmed (Save never touches products)
 *   - test_connection (POST): cheap auth probe (getRoomTypes)
 *   - seo_templates: SEO Templates (Travel Core's shared page), on the type
 *     tab asked for (?type=hotels, packages), each its own template set
 *   - save_seo_templates (POST): mode, "Apply" ticks, per-language templates
 *     of the type
 *   - apply_seo_templates (POST): save, then re-apply to every linked product
 *     (the Packages tab: Travel Core's PackageSeo, to the hotels with a
 *     departure ahead)
 */

use Tygh\Addons\Eurosite\Cron\CronDispatcher;
use Tygh\Addons\Eurosite\Providers\EurositePackageModesProvider;
use Tygh\Addons\Eurosite\Repository\HotelListingRepository;
use Tygh\Addons\Eurosite\Repository\PackageRouteListing;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\CronPlanBuilder;
use Tygh\Addons\Eurosite\Services\DashboardSummary;
use Tygh\Addons\Eurosite\Services\DestinationsPicker;
use Tygh\Addons\Eurosite\Services\HotelEntries;
use Tygh\Addons\Eurosite\Services\HotelListView;
use Tygh\Addons\Eurosite\Services\PackageRoutesView;
use Tygh\Addons\Eurosite\Services\SellingPrice;
use Tygh\Addons\Eurosite\Services\SyncActivity;
use Tygh\Addons\TravelCore\Cron\CronHealth;
use Tygh\Addons\TravelCore\Cron\CronRunLog;
use Tygh\Addons\TravelCore\Cron\CronRunOutput;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\DestinationPicker;
use Tygh\Addons\TravelCore\Services\PackageSeo;
use Tygh\Tygh;

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

/** @var \Smarty $view */
$view = Tygh::$app['view'];

// The init.php schema self-heal is stamp-gated and, by design, skips a failed
// ALTER quietly: a store can reach this controller without the columns its
// pages read (the whitelist's first_seen_at). Apply the deltas here too, like
// the cron controller does. SchemaMigrator::ensure() runs once per request and
// only ALTERs what is missing (two INFORMATION_SCHEMA reads). An ALTER that
// fails now stops the page with its own error instead of "Unknown column".
if (function_exists('fn_eurosite_ensure_schema')) {
    fn_eurosite_ensure_schema();
}

/**
 * The destination whitelist as DestinationsPicker::build() sees it: every
 * country (or one), its synced cities with their figures, the saved rows and
 * the live products.
 *
 * @return array{configured: bool, countries: list<array<string, mixed>>, totals: array<string, int>, outside: list<array{product_id: int, label: string}>}
 */
function _eurosite_dest_build(string $country = ''): array
{
    $countries = Container::countries()->findAll();
    if ($country !== '') {
        $countries = array_values(array_filter($countries, static fn (array $row): bool => strtoupper(TypeCoerce::toString($row['country_code'] ?? '')) === $country));
    }
    $whitelist = Container::whitelist();

    return DestinationsPicker::build(
        $countries,
        Container::cities()->pickerRows($country),
        $whitelist->findAll(),
        $whitelist->lastSavedAt(),
        $country === '' ? $whitelist->liveProducts() : [],
    );
}

/**
 * The picker page data (fn_travel_core_dest_page()) around a build().
 *
 * @param array{configured: bool, countries: list<array<string, mixed>>, totals: array<string, int>, outside: list<array{product_id: int, label: string}>} $built
 * @return array<string, mixed>
 */
function _eurosite_dest_page(array $built, bool $lazy = true): array
{
    $page = DestinationsPicker::page($built, fn_travel_core_dest_words([
        'search' => __('eurosite.dest_search'),
        'filter' => __('eurosite.dest_filter'),
        'item_type' => __('eurosite.dest_item_type'),
        'gone' => __('eurosite.dest_gone'),
        'no_match' => __('eurosite.dest_no_match'),
        'fold' => __('eurosite.dest_fold'),
    ]), [
        'save' => TypeCoerce::toString(fn_url('eurosite.save_whitelist')),
        'outside' => TypeCoerce::toString(fn_url('eurosite.disable_outside')),
        'body' => TypeCoerce::toString(fn_url('eurosite.whitelist_body')),
        'search' => TypeCoerce::toString(fn_url('eurosite.search_destinations')),
    ]);
    $page['lazy_bodies'] = $lazy;

    return fn_travel_core_dest_page($page);
}

// The dashboard is a first-class entry point for schema-dependent reads —
// apply any pending deltas before touching the eurosite tables (per-request
// guarded; also covers stores whose init-time heal was stamped early).
if (function_exists('fn_eurosite_ensure_schema')) {
    fn_eurosite_ensure_schema();
}

// ─── POST handlers ───

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /*
     * Mode: run_job — run one cron job from the dashboard, as the signed-in admin.
     *
     * The jobs card's Run and its ⋯ items post here (a CS-Cart POST with its
     * security_hash), so no cron key reaches the browser and a GET cannot
     * start a job. Only the flags of an action the job's menu offers reach
     * the command (CronPlanBuilder::runParams). The log streams as plain
     * text, as the cron URL prints it (CronRunOutput), to the job's row
     * ("View log"); the job runs to its end even if the admin leaves the
     * page. Not paced (Api\RequestPacer): only a scheduled run is.
     */
    if ($mode === 'run_job') {
        if (!fn_check_permissions('manage_catalog', 'update', 'admin')) {
            return [CONTROLLER_STATUS_DENIED];
        }
        $job = (string) preg_replace('/[^a-z0-9_]/', '', strtolower(RequestCoerce::string($_REQUEST, 'job')));
        if (!array_key_exists($job, CronDispatcher::getAvailableModes())) {
            fn_set_notification('E', __('error'), __('eurosite.jobs_unknown', ['[job]' => $job]));

            return [CONTROLLER_STATUS_REDIRECT, 'eurosite.manage'];
        }
        $params = CronPlanBuilder::runParams($job, RequestCoerce::string($_REQUEST, 'job_action'));

        CronRunOutput::open();
        echo CronRunOutput::startLine('Eurosite', $job);
        try {
            CronRunOutput::dispatch(new CronDispatcher(), $job, $params);
        } catch (\Throwable $e) {
            echo 'ERROR: ' . $e->getMessage() . "\n";
        }
        exit;
    }

    if ($mode === 'run_sync') {
        $syncType = (string) preg_replace('/[^a-z0-9_]/', '', strtolower(RequestCoerce::string($_REQUEST, 'sync_type')));
        $dispatcher = new CronDispatcher();
        if (!$dispatcher->hasMode($syncType)) {
            fn_set_notification('E', __('error'), "Unknown sync type: {$syncType}");

            return [CONTROLLER_STATUS_REDIRECT, 'eurosite.manage'];
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }
        // The dispatcher echoes progress lines (cron context); buffer them
        // away so they never leak into the admin page.
        ob_start();
        try {
            // A plain run: the whitelist editor syncs one catalog. The whole
            // pipeline, every step due or not, is the jobs card's "Run every
            // catalog now" (eurosite.run_job, force=1).
            $result = $dispatcher->dispatch($syncType);
        } finally {
            ob_end_clean();
        }

        // A sync fired from the whitelist editor or the package routes
        // returns there, not to the dashboard — being bounced off the page
        // you were working on is how you lose your place in an 86-row list.
        $returnTo = match (RequestCoerce::string($_REQUEST, 'return_to')) {
            'whitelist' => 'eurosite.whitelist',
            'package_routes' => 'eurosite.package_routes',
            default => 'eurosite.manage',
        };

        $success = TypeCoerce::toBool($result['success'] ?? false);
        $stats = TypeCoerce::toStringMap($result['stats'] ?? []);
        $summary = TypeCoerce::toInt($stats['synced'] ?? 0) . '/' . TypeCoerce::toInt($stats['total'] ?? 0) . ' synced';
        if (!empty($result['busy'])) {
            fn_set_notification('W', __('warning'), TypeCoerce::toString($result['message'] ?? 'Sync already running.'));
        } elseif ($success) {
            fn_set_notification('N', __('notice'), "Eurosite sync '{$syncType}' completed: {$summary}");
        } else {
            fn_set_notification('E', __('error'), "Eurosite sync '{$syncType}' failed: " . TypeCoerce::toString($result['error'] ?? 'unknown error'));
        }

        return [CONTROLLER_STATUS_REDIRECT, $returnTo];
    }

    if ($mode === 'save_whitelist') {
        $known = [];
        foreach (Container::countries()->findAll() as $row) {
            $known[strtoupper(TypeCoerce::toString($row['country_code'] ?? ''))] = true;
        }
        $synced = [];
        foreach (Container::cities()->pickerRows() as $row) {
            $synced[strtoupper($row['country_code'])][strtoupper($row['city_code'])] = true;
        }
        $whitelist = Container::whitelist();
        $rows = DestinationsPicker::rows(DestinationPicker::readPost($_POST), $known, $synced, DestinationsPicker::scope($whitelist->findAll()));
        $countries = array_filter($rows, static fn (array $r): bool => $r['city_code'] === '');

        // An empty whitelist stops every hotel sync ("Configure the whitelist
        // first"): choosing to sell nothing is not something Save does.
        if ($countries === []) {
            fn_set_notification('E', __('error'), __('travel_core.dest_none_sold'));

            return [CONTROLLER_STATUS_REDIRECT, 'eurosite.whitelist'];
        }

        try {
            $whitelist->replaceAll($rows);
            fn_set_notification('N', __('notice'), __('eurosite.dest_saved', [
                '[countries]' => count($countries),
                '[cities]' => count($rows) - count($countries),
            ]));
        } catch (\Throwable $e) {
            error_log('eurosite: could not save the destination whitelist — ' . $e->getMessage());
            fn_set_notification('E', __('error'), __('travel_core.dest_save_failed'));
        }

        return [CONTROLLER_STATUS_REDIRECT, 'eurosite.whitelist'];
    }

    if ($mode === 'disable_outside') {
        // Only the products the admin confirmed AND still outside the saved
        // whitelist: a stale page never disables something now sold.
        $confirmed = DestinationPicker::productIds($_POST['product_ids'] ?? '');
        $outside = array_map(static fn (array $p): int => $p['product_id'], _eurosite_dest_build()['outside']);
        $ids = array_values(array_intersect($outside, $confirmed));
        $n = Container::whitelist()->disableProducts($ids);
        fn_set_notification('N', __('notice'), __('travel_core.dest_disabled', ['[n]' => $n]));

        return [CONTROLLER_STATUS_REDIRECT, 'eurosite.whitelist'];
    }

    if ($mode === 'test_connection') {
        try {
            $rooms = Container::getApi()->getRoomTypes();
            fn_set_notification('N', __('notice'), 'Eurosite API OK — room-type catalog answered with ' . count($rooms) . ' entries.');
        } catch (\Throwable $e) {
            fn_set_notification('E', __('error'), 'Eurosite API error: ' . $e->getMessage());
        }

        return [CONTROLLER_STATUS_REDIRECT, 'eurosite.manage'];
    }

    if ($mode === 'save_seo_templates') {
        // The templates of the type tab the form was on (Hotels, Packages).
        $seoType = fn_travel_core_seo_page_type('eurosite', $_REQUEST);
        fn_travel_core_seo_page_save(fn_travel_core_seo_set('eurosite', $seoType), $_REQUEST);

        return [CONTROLLER_STATUS_REDIRECT, 'eurosite.seo_templates?type=' . $seoType];
    }

    if ($mode === 'apply_seo_templates') {
        $seoType = fn_travel_core_seo_page_type('eurosite', $_REQUEST);
        $seoSet = fn_travel_core_seo_set('eurosite', $seoType);
        $seoPage = 'eurosite.seo_templates?type=' . $seoType;
        if ($seoType === 'packages') {
            return fn_travel_core_seo_page_package_apply($seoSet, EurositePackageModesProvider::PROVIDER, $_REQUEST, $seoPage);
        }
        $hotelRepo = Container::hotels();
        $prices = SellingPrice::forStore();

        return fn_travel_core_seo_page_bulk_apply(
            $seoSet,
            $_REQUEST,
            static fn (int $offset, int $batch): array => $hotelRepo->linkedBatchForSeo($offset, $batch),
            static fn (array $hotel): array => \Tygh\Addons\Eurosite\Services\EurositeProductFactory::placeholders(TypeCoerce::toStringMap($hotel), $prices),
            $seoPage,
        );
    }

    if ($mode === 'create_products' || $mode === 'check_availability') {
        $keys = [];
        foreach ((array) ($_REQUEST['hotel_keys'] ?? []) as $key) {
            $key = strtoupper((string) preg_replace('/[^A-Za-z0-9_:]/', '', TypeCoerce::toString($key)));
            if (str_contains($key, ':')) {
                $keys[$key] = $key;
            }
        }
        $returnTo = HotelListView::returnUrl(RequestCoerce::string($_REQUEST, 'return_query'));
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }

        if ($mode === 'create_products') {
            if ($keys === []) {
                fn_set_notification('W', __('warning'), __('eurosite.hotels_select_first', ['[default]' => 'Select the hotels first.']));

                return [CONTROLLER_STATUS_REDIRECT, $returnTo];
            }
            $r = Container::hotelProducts()->createFor(Container::hotels()->findManyWithDetails(array_values($keys)));
            [$type, $message] = HotelListView::createdNotice($r);
            fn_set_notification($type, __($type === 'E' ? 'error' : ($type === 'W' ? 'warning' : 'notice')), $message);

            return [CONTROLLER_STATUS_REDIRECT, $returnTo];
        }

        // check_availability: one run per destination of the selection.
        $cities = [];
        foreach (Container::hotels()->findManyWithDetails(array_values($keys)) as $row) {
            $cities[TypeCoerce::toString($row['city_code'] ?? '')] = true;
        }
        $cities = array_filter(array_map('strval', array_keys($cities)), static fn (string $c): bool => $c !== '');
        $dispatcher = new CronDispatcher();
        $ok = 0;
        $failed = [];
        ob_start();
        try {
            foreach ($cities === [] ? [''] : $cities as $city) {
                $result = $dispatcher->dispatch('availability', $city === '' ? [] : ['city' => $city]);
                if (!empty($result['success'])) {
                    $ok++;
                } else {
                    $failed[] = ($city !== '' ? $city . ': ' : '') . TypeCoerce::toString($result['error'] ?? $result['message'] ?? 'failed');
                }
            }
        } finally {
            ob_end_clean();
        }
        if ($failed === []) {
            fn_set_notification('N', __('notice'), __('eurosite.hotels_checked', ['[default]' => 'Availability checked.']));
        } else {
            fn_set_notification('E', __('error'), TypeCoerce::toString(__('eurosite.hotels_check_failed', ['[default]' => 'The availability check failed:'])) . ' ' . implode('; ', array_slice($failed, 0, 3)));
        }

        return [CONTROLLER_STATUS_REDIRECT, $returnTo];
    }

    return [CONTROLLER_STATUS_REDIRECT, 'eurosite.manage'];
}

// ─── GET modes ───

if ($mode === 'whitelist_body') {
    // AJAX: one country's cities for the picker, rendered by Travel Core's
    // destination_country_body.tpl. A country with no synced city gets the
    // live getCityRequest list (not stored), so it can be picked before the
    // first cities sync.
    $country = strtoupper((string) preg_replace('/[^A-Za-z]/', '', RequestCoerce::string($_REQUEST, 'country')));
    $html = '';
    if ($country !== '') {
        $built = _eurosite_dest_build($country);
        if ($built['countries'] !== [] && ($built['countries'][0]['groups'] ?? []) === []) {
            try {
                $items = [];
                foreach (Container::getApi()->getCities($country) as $city) {
                    $items[] = [
                        'city_code' => TypeCoerce::toString($city['code']), 'country_code' => $country, 'name' => TypeCoerce::toString($city['name']),
                        'is_own' => false, 'first_seen_at' => '', 'last_synced_at' => '', 'hotels' => 0, 'priced' => 0, 'instant' => 0, 'live' => 0,
                    ];
                }
                $whitelist = Container::whitelist();
                $built = DestinationsPicker::build(Container::countries()->findAll(), $items, $whitelist->findAll(), $whitelist->lastSavedAt(), []);
                $built['countries'] = array_values(array_filter($built['countries'], static fn (array $c): bool => $c['key'] === $country));
            } catch (\Throwable) {
                // No API: the body says no cities are synced yet.
            }
        }
        $dest = _eurosite_dest_page($built, false);
        foreach (is_array($dest['countries'] ?? null) ? $dest['countries'] : [] as $c) {
            if (is_array($c) && ($c['key'] ?? '') === $country) {
                $view->assign('dest', $dest);
                $view->assign('country', $c);
                $html = TypeCoerce::toString($view->fetch('addons/travel_core/components/destination_country_body.tpl'));
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['html' => $html]);
    exit;
}

if ($mode === 'probe_availability') {
    // "Find dates with offers": run the read-only probe here, in the admin,
    // and print its report as plain text in the window the form opened. The
    // form used to post to the storefront cron endpoint, which the admin's
    // form handling refused ("Couldn't upload the file") — and needed the key.
    @set_time_limit(600);
    header('Content-Type: text/plain; charset=utf-8');
    $probe = new \Tygh\Addons\Eurosite\Cron\Commands\ProbeAvailabilityCommand();
    $probe->setOutputCallback(static function (string $message, bool $newline = true): void {
        echo $message, $newline ? "\n" : '';
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    });
    $probeParams = [];
    foreach (['country', 'city', 'from', 'months', 'step', 'nights', 'max_calls'] as $key) {
        $value = trim(RequestCoerce::string($_REQUEST, $key));
        if ($value !== '') {
            $probeParams[$key] = $value;
        }
    }
    $probe->execute($probeParams);
    exit;
}

if ($mode === 'search_destinations') {
    // AJAX for the picker's search box: cities by name OR code, from the
    // synced catalog (countries are matched on the page itself). Each hit
    // names its country, so the picker can load that body and tick the city.
    $query = trim(RequestCoerce::string($_REQUEST, 'q'));
    $hits = [];
    if (mb_strlen($query) >= 2) {
        foreach (Container::cities()->search($query, 30) as $row) {
            $cc = strtoupper(TypeCoerce::toString($row['country_code'] ?? ''));
            $code = TypeCoerce::toString($row['city_code'] ?? '');
            $name = trim(TypeCoerce::toString($row['name'] ?? ''));
            $hits[] = [
                'country' => $cc,
                'item' => $code,
                'label' => ($name !== '' ? $name : $code) . (TypeCoerce::toString($row['is_own'] ?? 'N') === 'Y' ? ' ★' : ''),
                'path' => $code,
            ];
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['hits' => $hits]);
    exit;
}

// The apply address opened or reloaded as a page (it only takes a POST): back
// to the templates, not a 404.
if ($mode === 'apply_seo_templates') {
    return [CONTROLLER_STATUS_REDIRECT, 'eurosite.seo_templates?type=' . fn_travel_core_seo_page_type('eurosite', $_REQUEST)];
}

if ($mode === 'seo_templates') {
    // The preview uses a hotel that is a product, else any listed hotel; the
    // Packages tab a hotel with a departure ahead.
    $seoType = fn_travel_core_seo_page_type('eurosite', $_REQUEST);
    if ($seoType === 'packages') {
        $sample = (new PackageSeo())->sample(EurositePackageModesProvider::PROVIDER, date('Y-m-d'));
    } else {
        $sampleRow = Container::hotels()->sampleForSeo();
        $sample = $sampleRow === null ? null : \Tygh\Addons\Eurosite\Services\EurositeProductFactory::placeholders($sampleRow, SellingPrice::forStore());
    }
    fn_travel_core_seo_page_assign(
        fn_travel_core_seo_set('eurosite', $seoType),
        $sample,
        [
            'save'  => 'eurosite.save_seo_templates',
            'apply' => 'eurosite.apply_seo_templates',
            'title' => TypeCoerce::toString(__('eurosite.seo_templates_title', ['[default]' => 'Eurosite — SEO Templates'])),
        ],
    );
}

if ($mode === 'hotels') {
    $perPageRaw = \Tygh\Registry::get('settings.Appearance.admin_elements_per_page');
    $listing = new HotelListingRepository(is_numeric($perPageRaw) && (int) $perPageRaw > 0 ? (int) $perPageRaw : 50);
    $hotelRepo = Container::hotels();
    $rows = [];
    $entries = new HotelEntries([]);
    $search = $listing->normalize($_REQUEST) + ['total_items' => 0];
    $summary = HotelListView::emptySummary();
    try {
        [$rows, $search] = $listing->getListing($_REQUEST);
        $entries = $hotelRepo->entriesFor($rows);
        $summary = HotelListView::summary(
            $hotelRepo->countActive(),
            $hotelRepo->countByAvailability(),
            $listing->imageCounts(),
            $hotelRepo->countProducts(),
            $hotelRepo->countGateHidden(),
            $hotelRepo->countNotWhitelisted(),
            $hotelRepo->countsByCity(),
            Container::syncLog()->getLastPerType(),
        );
    } catch (\Throwable $e) {
        fn_set_notification('E', __('error'), 'Eurosite hotel list unavailable: ' . $e->getMessage());
    }

    // Pre-formatted for Smarty 5 (modifiers throw inside the admin capture).
    $view->assign('eurosite_hotels', HotelListView::rows($rows, ConfigProvider::allowProductsWithoutImages(), $entries));
    $view->assign('search', $search);
    $view->assign('eurosite_hotel_summary', $summary);
    $view->assign('eurosite_hotel_chips', HotelListView::chips($search, $summary));
    $view->assign('eurosite_hotels_url', HotelListView::listUrl($search));
    // "Sort by images" starts ascending (no images first), then toggles.
    $view->assign('eurosite_images_sort_order', ($search['sort_by'] ?? '') === 'images' ? ($search['sort_order_rev'] ?? 'asc') : 'asc');
    $view->assign('eurosite_hotels_query', HotelListView::filterQuery($search));
    $view->assign('eurosite_root_category_set', ConfigProvider::getHotelsCategoryId() > 0);
    $view->assign('eurosite_without_images_allowed', ConfigProvider::allowProductsWithoutImages());

    return;
}

if ($mode === 'package_routes') {
    // Eurosite → Package routes: where the packages go, from where and on
    // which dates, as the weekly package_routes job keeps them.
    $perPageRaw = \Tygh\Registry::get('settings.Appearance.admin_elements_per_page');
    $listing = new PackageRouteListing(is_numeric($perPageRaw) && (int) $perPageRaw > 0 ? (int) $perPageRaw : 50);
    $rows = [];
    $search = $listing->normalize($_REQUEST) + ['total_items' => 0];
    $total = 0;
    $lastSynced = '';
    try {
        [$rows, $search] = $listing->getListing($_REQUEST);
        $total = Container::packageRoutes()->count();
        $lastSynced = Container::packageRoutes()->getLastSyncedAt();
    } catch (\Throwable $e) {
        fn_set_notification('E', __('error'), 'Eurosite package routes unavailable: ' . $e->getMessage());
    }

    $view->assign('eurosite_package_routes', PackageRoutesView::rows($rows, ConfigProvider::getPackageNights(), date('Y-m-d')));
    $view->assign('search', $search);
    $view->assign('eurosite_routes_total', $total);
    $view->assign('eurosite_routes_last_synced', PackageRoutesView::when($lastSynced));
    // The column links keep the filters.
    $view->assign('eurosite_routes_url', 'eurosite.package_routes?' . http_build_query(array_filter([
        'transport' => TypeCoerce::toString($search['transport'] ?? ''),
        'departure' => TypeCoerce::toString($search['departure'] ?? ''),
        'arrival' => TypeCoerce::toString($search['arrival'] ?? ''),
    ], static fn (string $v): bool => $v !== '')));

    return;
}

if ($mode === 'whitelist') {
    $countries = Container::countries()->findAll();

    // Self-heal the country catalog before rendering.
    //
    // Two states put the editor in front of an unusable list: an empty catalog
    // (no `countries` sync has ever run) and — the one seen in the field — a
    // catalog whose rows carry a code but no name, which renders as a column of
    // bare "TT" / "VC" and makes the search box useless, because it matches on
    // name. Both are repaired the same way the city list already repairs itself:
    // ask the API and upsert what comes back. getCountryRequest is a small,
    // static call, and this only runs while the catalog is unusable.
    // "Unusable" means EVERY row is nameless — one odd row is not worth an API
    // round trip on each page load.
    $namesMissing = $countries !== [];
    foreach ($countries as $row) {
        if (trim(TypeCoerce::toString($row['name'] ?? '')) !== '') {
            $namesMissing = false;
            break;
        }
    }

    $healFailed = '';
    if ($countries === [] || $namesMissing) {
        try {
            $live = Container::getApi()->getCountries();
            if ($live !== []) {
                Container::countries()->upsertBatch($live);
                $countries = Container::countries()->findAll();
                $namesMissing = false;
            }
        } catch (\Throwable $e) {
            // No API (unconfigured store, network, bad credentials) is not a
            // reason to 503 the editor — it still works off codes.
            $healFailed = $e->getMessage();
        }
    }

    $view->assign('eurosite_destinations', _eurosite_dest_page(_eurosite_dest_build()));
    $view->assign('eurosite_countries_synced', $countries !== []);
    $view->assign('eurosite_country_names_missing', $countries !== [] && $namesMissing);
    $view->assign('eurosite_country_heal_error', $healFailed);
    $view->assign('eurosite_countries_last_synced', Container::countries()->getLastSyncedAt());
    $view->assign('eurosite_wl_country_count', count($countries));
    $view->assign('eurosite_wl_city_count', Container::cities()->count());
    $view->assign('eurosite_wl_own_city_count', Container::cities()->count(true));

    return;
}

if ($mode === 'manage' || empty($mode)) {
    // Never 503 the dashboard: any data failure (missing table on a store
    // whose heal has not run yet, DB hiccough) degrades to an error banner
    // on an otherwise-rendered page, so the admin sees WHAT is wrong.
    $counts = [
        'countries' => 0, 'cities' => 0, 'own_cities' => 0, 'hotels' => 0,
        'room_types' => 0, 'tags' => 0, 'package_routes' => 0, 'cache' => 0, 'whitelist' => 0, 'bookings' => 0,
        'immediate' => 0, 'products' => 0,
    ];
    $legacyRuns = [];
    $recentBookings = [];
    $destCard = [];
    $destBuilt = ['configured' => false, 'countries' => [], 'totals' => [], 'outside' => []];
    $hotelFigures = ['listed' => 0, 'availability' => [], 'products' => 0, 'hidden' => 0, 'immediate_without' => 0];
    $activity = SyncActivity::none();
    try {
        $syncLog = Container::syncLog();
        $hotelRepo = Container::hotels();
        $availability = $hotelRepo->countByAvailability();

        $counts = [
            'countries'  => Container::countries()->count(),
            'cities'     => Container::cities()->count(),
            'own_cities' => Container::cities()->count(true),
            'hotels'     => $hotelRepo->countActive(),
            'room_types' => Container::roomTypes()->count(),
            'tags'       => Container::tags()->count(),
            'package_routes' => Container::packageRoutes()->count(),
            'cache'      => Container::productInfoCache()->count(),
            'whitelist'  => Container::whitelist()->count(),
            'bookings'   => Container::bookings()->count(),
            // The rows for the availability check and the product jobs.
            'immediate'  => $availability['IM'],
            'products'   => $hotelRepo->countProducts(),
        ];
        // What the At a glance tiles and Needs attention read.
        $hotelFigures = [
            'listed' => $counts['hotels'],
            'availability' => $availability,
            'products' => $counts['products'],
            'hidden' => $hotelRepo->countGateHidden(),
            'immediate_without' => $hotelRepo->countImmediateWithoutProduct(),
        ];

        // Destinations: what we sell per country, and what needs a look.
        $destBuilt = _eurosite_dest_build();
        $destCard = DestinationsPicker::card($destBuilt, TypeCoerce::toString(fn_url('eurosite.whitelist')));

        // A job's last run from the sync log, for one the run log has not
        // seen yet (a monthly catalog last synced before it existed).
        $legacyRuns = CronPlanBuilder::legacyRuns($syncLog->getLastPerType());

        // Recent sync activity, All or Problems, paged: $search drives common/pagination.tpl.
        $activity = SyncActivity::page($syncLog, $_REQUEST, time());

        foreach (Container::bookings()->getRecent(10) as $row) {
            $recentBookings[] = [
                'booking_id'  => TypeCoerce::toInt($row['booking_id'] ?? 0),
                'hotel_name'  => TypeCoerce::toString($row['hotel_name'] ?? ''),
                'check_in'    => TypeCoerce::toString($row['check_in'] ?? ''),
                'status'      => TypeCoerce::toString($row['status'] ?? ''),
                'total'       => number_format(TypeCoerce::toFloat($row['total_price'] ?? 0), 2)
                    . ' ' . TypeCoerce::toString($row['currency'] ?? 'EUR'),
                'order_id'    => TypeCoerce::toInt($row['order_id'] ?? 0),
                'created_at'  => TypeCoerce::toString($row['created_at'] ?? ''),
            ];
        }
    } catch (\Throwable $e) {
        fn_set_notification('E', __('error'), 'Eurosite dashboard data unavailable: ' . $e->getMessage());
        fn_log_event('general', 'runtime', ['message' => 'Eurosite dashboard error: ' . $e->getMessage()]);
    }

    // ── Scheduled jobs: Travel Core's shared cards, from the plan ──
    //
    // One row per job, in the order they run (CronPlanBuilder), with the
    // size of its catalog. The page never prints a command with the key in
    // it: the ⋯ menus and Copy all copy the real ones, the commands card
    // shows them masked, and Run posts to eurosite.run_job. The commands
    // come in two plans, the catalogs through one nightly `full` line or
    // each on its own; the card shows one at a time.
    $cronKey = ConfigProvider::getCronAccessKey();
    $baseUrl = TypeCoerce::toString(\Tygh\Registry::get('config.http_location')) . '/';
    $plan = new CronPlanBuilder($baseUrl, $cronKey, defined('DIR_ROOT') ? TypeCoerce::toString(constant('DIR_ROOT')) : '');
    $cronModes = CronDispatcher::getAvailableModes();
    $cronRecords = CronRunLog::getEach(CronPlanBuilder::ADDON, array_keys($cronModes));
    $generatedOn = date('Y-m-d') . ', server time ' . date_default_timezone_get();
    $cronPlans = [];
    foreach (CronPlanBuilder::PLANS as $planKey) {
        $planCli = $plan->crontabFor($planKey, $cronModes, 'cli', $generatedOn);
        $cronPlans[] = [
            'key' => $planKey,
            'label' => __('eurosite.jobs_plan_' . $planKey),
            'hint' => __('eurosite.jobs_plan_' . $planKey . '_hint'),
            'cli' => $planCli,
            'url' => $plan->crontabFor($planKey, $cronModes, 'url', $generatedOn),
            'masked' => $cronKey === '' ? $planCli : str_replace($cronKey, '••••••••', $planCli),
            'count' => CronPlanBuilder::commandCount($planCli),
        ];
    }
    $jobStages = CronPlanBuilder::withCounts($plan->stages($cronModes, $cronRecords, $legacyRuns, time()), $counts);
    $view->assign('eurosite_job_stages', $jobStages);
    $view->assign('eurosite_on_demand_jobs', $plan->onDemandRows($cronModes, $cronRecords, time()));
    $view->assign('eurosite_cron_has_key', $plan->hasKey());
    $view->assign('eurosite_cron_key', $cronKey);
    $view->assign('eurosite_cron_plans', $cronPlans);

    // At a glance and Needs attention (Services\DashboardSummary), from the figures
    // above, the jobs' runs, a wrong key refused since the last good scheduled run
    // (CronHealth) and, from three late jobs, one line for them (CronStoppedAlert).
    $view->assign('eurosite_glance', DashboardSummary::glance($destBuilt, $hotelFigures, $jobStages));
    $view->assign('eurosite_attention', DashboardSummary::attention(
        $jobStages,
        CronHealth::refusedAt($cronRecords, CronRunLog::lastWrongKeyRefusal(CronPlanBuilder::ADDON), time()),
        $counts['whitelist'],
        $hotelFigures,
    ));
    $view->assign('eurosite_cron_stopped', \Tygh\Addons\TravelCore\Cron\CronStoppedAlert::build($jobStages));

    $apiUser = ConfigProvider::getApiUser();
    $view->assign('eurosite_counts', $counts);
    $view->assign('eurosite_dest_card', $destCard);
    // Its hotels per availability state, from Travel Core's weekly review.
    $view->assign('eurosite_availability_card', \Tygh\Addons\TravelCore\Services\AvailabilityCard::build('eurosite'));
    $view->assign('eurosite_recent_bookings', $recentBookings);
    $view->assign('eurosite_activity', $activity);
    $view->assign('search', $activity['search']);
    $view->assign('eurosite_api_url', ConfigProvider::getApiUrl());
    $view->assign('eurosite_api_user', $apiUser);
    $view->assign('eurosite_is_configured', $apiUser !== '' && $apiUser !== 'YourUser');

    return;
}
