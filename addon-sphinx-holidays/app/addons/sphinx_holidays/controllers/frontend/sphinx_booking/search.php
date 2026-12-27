<?php

declare(strict_types=1);

/**
 * Sphinx Booking Controller — Search Mode
 *
 * A hotel's results, for its page (Travel Core · Design A): the page's
 * booking engine asks with design=a and shows them under its search bar.
 * There is no results page of its own: a search without design=a, or for a
 * hotel that is not synced, has no page.
 *
 * Opens the search (SharedHotelSearch: one another hotel of the destination
 * started for the same dates and guests, else a new one). Cached or already
 * finished results render at once as the room cards (DesignARates); a running
 * search renders a live container that the page's script fills by polling
 * sphinx_booking.search_poll (design=a), so the PHP thread never waits on
 * the API's cursor, nor for a free search when Sphinx's limit is reached: the
 * container says so and the poll starts it. Several rooms: one offer books
 * them all, a card per combination of rooms.
 *
 * @package SphinxHolidays
 * @since   1.0.0
 */

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

use Tygh\Addons\SphinxHolidays\Helpers\OfferAvailability;
use Tygh\Addons\SphinxHolidays\Helpers\SearchMetrics;
use Tygh\Addons\SphinxHolidays\Helpers\SearchOfferNormalizer;
use Tygh\Addons\SphinxHolidays\Services\CacheService;
use Tygh\Addons\SphinxHolidays\Services\ConfigProvider;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Services\DesignARates;
use Tygh\Addons\SphinxHolidays\Services\LiveHotelPrices;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\SphinxHolidays\Services\SharedHotelSearch;
use Tygh\Addons\SphinxHolidays\Services\SphinxAvailabilityRecorder;
use Tygh\Addons\SphinxHolidays\Services\StayFromPrice;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;
use Tygh\Tygh;

// A hotel's results show on its page only.
if (!DesignA::requested($_REQUEST)) {
    return [CONTROLLER_STATUS_NO_PAGE];
}

try {
    $requestStartedMs = (int) round(microtime(true) * 1000);
    $api = Container::getApi();
    /** @var \Smarty $view */
    $view = Tygh::$app['view'];

    $check_in = RequestCoerce::string($_REQUEST, 'check_in');
    $check_out = RequestCoerce::string($_REQUEST, 'check_out');
    $hotel_id = RequestCoerce::string($_REQUEST, 'hotel_id');
    $product_id = max(0, RequestCoerce::int($_REQUEST, 'product_id'));
    $destination_id = RequestCoerce::int($_REQUEST, 'destination_id');
    $adults = max(1, RequestCoerce::int($_REQUEST, 'adults', 2));
    $children = max(0, RequestCoerce::int($_REQUEST, 'children'));
    $children_ages_str = RequestCoerce::string($_REQUEST, 'children_ages');
    $rooms = max(1, RequestCoerce::int($_REQUEST, 'rooms', 1));

    if (empty($check_out) && !empty($check_in)) {
        $nights = max(1, RequestCoerce::int($_REQUEST, 'nights', 7));
        $check_out = date('Y-m-d', (int) strtotime($check_in . " + {$nights} days"));
    }

    // The hotel being searched: reused below for the destination_id and here
    // for its name, which the no-results request form posts.
    $hotelRow = $hotel_id !== ''
        ? Container::getHotelRepository()->findById($hotel_id)
        : null;
    if ($hotelRow === null) {
        return [CONTROLLER_STATUS_NO_PAGE];
    }

    $hotel_name = TypeCoerce::toString($hotelRow['name'] ?? '');

    $templateParams = [
        'hotel_id' => $hotel_id,
        'product_id' => $product_id,
        'destination_id' => $destination_id,
        'check_in' => $check_in,
        'check_out' => $check_out,
        'adults' => $adults,
        'children' => $children,
        'children_ages' => $children_ages_str,
        'rooms' => $rooms,
        // The rooms as the page searched them, for the cards' links (a way
        // back to the hotel page finds each room's guests).
        'rooms_data' => RequestCoerce::string($_REQUEST, 'rooms_data'),
        'nights' => (TypeCoerce::toBool(strtotime($check_out ?: 'now')) && TypeCoerce::toBool(strtotime($check_in ?: 'now')))
            ? (int) round((strtotime($check_out) - strtotime($check_in)) / 86400) : 0,
    ];

    $view->assign('sphinx_search_params', $templateParams);
    $view->assign('sphinx_hotel_name', $hotel_name);
    $view->assign('sphinx_search_status', 'idle');
    $view->assign('sphinx_from_price', null);
    $view->assign('travel_design_a_results', []);
    $view->assign('sphinx_design_a_live', []);

    if (empty($check_in)) {
        fn_set_notification(
            'W',
            __('warning'),
            __(
                'sphinx_holidays.please_fill_required_fields',
                ['[default]' => 'Please fill in the required search fields.'],
            ),
        );
        return;
    }

    // Per-room occupancy from the widget's rooms_data JSON (API spec:
    // occupancy is one {adults, children_ages} entry PER ROOM). The old
    // inline build replicated the totals into every room, dropped a lone
    // infant age "0" (!empty("0")), and sent an empty occupancy for rooms=0.
    $occupancy = \Tygh\Addons\SphinxHolidays\Helpers\SearchOccupancyResolver::resolve(
        RequestCoerce::string($_REQUEST, 'rooms_data'),
        $adults,
        $rooms,
        $children_ages_str,
    );

    $searchParams = [
        'check_in' => $check_in,
        'check_out' => $check_out,
        'occupancy' => $occupancy,
        'currency' => ConfigProvider::getDefaultCurrency(),
    ];

    // ── Search strategy ───────────────────────────────────────────────────
    // Product-page search (hotel_id present): query the API by the hotel's
    // destination_id, then narrow the results back to this hotel (initial
    // results below + search_poll's filter_hotel_id step).
    //
    // Sending hotel_ids does NOT work: verified against the live API, any
    // request carrying hotel_ids returns zero offers — even as an integer and
    // even alongside destination_id. Only a destination_id-only query runs the
    // live availability search. destination_id is always known for a synced
    // hotel (the hotels cron stores it on $hotelRow; findById() does SELECT *).
    if (!empty($hotel_id)) {
        $hotelDestinationId = TypeCoerce::toInt($hotelRow['destination_id'] ?? 0);
        if ($hotelDestinationId <= 0) {
            $hotelDestinationId = $destination_id; // fall back to the request param
        }
        if ($hotelDestinationId > 0) {
            $searchParams['destination_id'] = $hotelDestinationId;
        }
    }

    $ignoreDomains = ConfigProvider::getIgnoreDomains();
    if (!empty($ignoreDomains)) {
        $searchParams['ignore_domains'] = $ignoreDomains;
    }

    // The API query matches $searchParams exactly. Because a product-page search
    // queries the whole destination, the client-side hotel_id narrowing (initial
    // results below + search_poll's filter_hotel_id step) is what reduces the
    // stream back to this hotel before display and caching.
    $apiSearchParams = $searchParams;

    // Cache key must be hotel-specific. The API params are destination-scoped and
    // identical for every hotel in the destination, but the cached results are
    // narrowed to one hotel, so two hotels in the same destination must not share
    // a cache entry. hotel_id goes into the KEY only — never into the API query.
    $cacheParams = $searchParams;
    if ($hotel_id !== '') {
        $cacheParams['filter_hotel_id'] = $hotel_id;
    }

    // Check cache — if hit, render results inline (no polling needed)
    $cacheEnabled = ConfigProvider::isApiCacheEnabled();
    $cacheTtl = ConfigProvider::getCacheTtlSearch();

    // refresh=1 (set by the booking form's offer-rejected redirect): the cached
    // set contained expired offer_ids — evict it and run a live search so the
    // customer gets bookable offers instead of the same stale cards.
    $forceRefresh = RequestCoerce::bool($_REQUEST, 'refresh');

    if ($cacheEnabled && $cacheTtl > 0) {
        $cacheKey = CacheService::buildSearchKey($cacheParams);
        if ($forceRefresh) {
            Container::getCacheService()->delete($cacheKey);
        }
        $cached = $forceRefresh ? null : Container::getCacheService()->get($cacheKey);
        if ($cached !== null) {
            $cachedMap = TypeCoerce::toStringMap($cached);
            $cachedResults = TypeCoerce::toRowList($cachedMap['results'] ?? []);
            // Heal the snapshots for a result set that was cached without them
            // — by a deploy that predates them, or by any path that skips the
            // write. Without this, a cache entry keeps serving cards whose
            // Book-now button falls back to the broken verify for the rest of
            // its TTL. Skipped entirely when they are already present.
            \Tygh\Addons\SphinxHolidays\Services\OfferSnapshotStore::rememberIfMissing($cachedResults, $cacheTtl);
            $view->assign('sphinx_search_status', 'completed');
            // The room of a booking this guest is changing is marked on the
            // view only: the cache holds the offers, the same for everybody.
            $view->assign('travel_design_a_results', fn_travel_core_mark_current_choice(DesignARates::view($cachedResults, $templateParams), $templateParams));
            SearchMetrics::record(SearchMetrics::EVENT_CACHE_HIT, [
                'hotel_id' => $hotel_id,
                'offers' => count($cachedResults),
                'elapsed_ms' => (int) round(microtime(true) * 1000) - $requestStartedMs,
            ]);
            return;
        }
    }

    // The destination's search: a kept one, else a new one. JS will poll for
    // its results; with the limit reached, the poll starts it.
    $sharedSearch = SharedHotelSearch::forStore($api);
    $opened = $sharedSearch->open($apiSearchParams, $forceRefresh);
    $searchState = $opened['state'];
    $searchResponse = $opened['answer'];
    $searchWait = $opened['wait'];

    if ($searchState['token'] === '' && $searchWait === 0) {
        $httpClient = $api->getHttpClient();
        fn_log_event('general', 'runtime', [
            'message' => 'Sphinx searchHotels returned no search token (cursor/search_id)',
            'http_code' => $httpClient->getLastHttpCode(),
            'api_error' => $httpClient->getLastError(),
            'raw_response' => substr($httpClient->getLastResponseRaw() ?? '', 0, 500),
            'search_params' => $searchParams,
        ]);
        fn_set_notification(
            'E',
            __('error'),
            __('sphinx_holidays.search_error', ['[default]' => 'Search failed. Please try again.']),
        );
        // 'error' (NOT the initial 'idle'): the template renders the
        // no-results block only for completed/error and the live cards only
        // for pending — leaving 'idle' here rendered a completely BLANK
        // results area, hiding the failure from the customer.
        $view->assign('sphinx_search_status', 'error');
        return;
    }

    // The page's own id for this search: two hotels read the same one.
    $searchIdStr = bin2hex(random_bytes(16));
    $searchNights = TypeCoerce::toInt($templateParams['nights']);
    $initialStatus = TypeCoerce::toString($searchResponse['status'] ?? 'pending');
    $initialResults = TypeCoerce::toRowList($searchResponse['results'] ?? []);
    // The whole destination's offers, for Travel Core's availability records
    // and the prices shown without a search.
    (new SphinxAvailabilityRecorder())->searchFound($initialResults, $check_in, date('Y-m-d H:i:s'));
    if (LiveHotelPrices::isForTwo($occupancy)) {
        (new LiveHotelPrices())->found($initialResults, $check_in, $searchNights, $searchState['started_at']);
    }

    // Narrow to the requested hotel when this is a product-page (hotel_id)
    // search — searching by destination can return the whole destination.
    if ($hotel_id !== '' && !empty($initialResults)) {
        $initialResults = array_values(array_filter(
            $initialResults,
            static fn (array $r): bool => TypeCoerce::toString($r['hotel_id'] ?? $r['id'] ?? '') === $hotel_id,
        ));
    }

    // Show only offers with immediate availability (confirmation=immediate).
    // Filter raw offers here, before flatten/commission/cache, so the field is
    // still present and cached entries store the filtered set.
    if (ConfigProvider::shouldRequireImmediateAvailability() && !empty($initialResults)) {
        $preFilterResults = $initialResults;
        $initialResults = OfferAvailability::filterImmediate($initialResults);
        if ($initialResults === [] ) {
            // Filter emptied a non-empty initial set: without this line the
            // customer-facing "no availability" would be indistinguishable
            // from a genuinely empty API response in Administration → Logs.
            $confirmations = [];
            foreach ($preFilterResults as $droppedOffer) {
                $confirmations[TypeCoerce::toString($droppedOffer['confirmation'] ?? '(missing)')] = true;
            }
            fn_log_event('general', 'runtime', [
                'message' => 'Sphinx search: immediate-availability filter dropped ALL initial offers',
                'hotel_id' => $hotel_id,
                'dropped' => count($preFilterResults),
                'confirmation_values' => implode(', ', array_keys($confirmations)),
            ]);
        }
    }

    // If the API returns final results synchronously, render inline and skip polling.
    if ($initialStatus === 'completed' && !empty($initialResults)) {
        // Flatten the nested API offer shape (pricing.selling_price,
        // meal_type_name, rooms[]) to the flat keys the room cards read.
        $initialResults = SearchOfferNormalizer::flattenAll($initialResults);
        $cartService = Container::getCartService();
        foreach ($initialResults as &$result) {
            if (isset($result['price'])) {
                $result['original_price'] = $result['price'];
                $result['price'] = $cartService->applyCommission(TypeCoerce::toFloat($result['price']));
            }
            // The price before the discount, on the same scale (the struck price).
            if (TypeCoerce::toFloat($result['marketing_price'] ?? 0) > 0) {
                $result['marketing_price'] = $cartService->applyCommission(TypeCoerce::toFloat($result['marketing_price']));
            }
        }
        unset($result);

        if ($cacheEnabled && $cacheTtl > 0) {
            Container::getCacheService()->set(CacheService::buildSearchKey($cacheParams), [
                'results' => $initialResults,
                'search_id' => $searchIdStr,
                'complete' => true,
            ], $cacheTtl);
            // Per-offer snapshots, same TTL: the booking form is reached by URL
            // and cannot trust a price from it, so this is where a server-owned
            // price comes from when an offer says must_verify=false and does
            // not need the (currently 500ing) verify round trip.
            \Tygh\Addons\SphinxHolidays\Services\OfferSnapshotStore::remember($initialResults, $cacheTtl);
        }

        $view->assign('sphinx_search_status', 'completed');
        // Marked after the cache is written, as above.
        $view->assign('travel_design_a_results', fn_travel_core_mark_current_choice(DesignARates::view($initialResults, $templateParams), $templateParams));
        SearchMetrics::record(SearchMetrics::EVENT_SYNC_COMPLETE, [
            'hotel_id' => $hotel_id,
            'offers' => count($initialResults),
        ]);
        return;
    }

    // Diagnostic: log when the API immediately reports no availability
    // (helps differentiate "API has no offers" from "polling lost results").
    if ($initialStatus === 'completed' && empty($initialResults)) {
        fn_log_event('general', 'runtime', [
            'message' => 'Sphinx search returned completed with zero results',
            'search_params' => $searchParams,
            'api_response' => json_encode($searchResponse),
        ]);
    }

    // While Sphinx searches: the price of this very stay known without it
    // (StayFromPrice), as "from". Asked after the search is on its way.
    $fromPriceMs = 0;
    if ($searchState['total'] === null) {
        $fromPriceStart = microtime(true);
        try {
            $fromPrice = (new StayFromPrice(new SavedHotelOffers($api)))->forStays($hotel_id, [$check_in], $searchNights, $occupancy, 1)[$check_in] ?? null;
            if ($fromPrice !== null) {
                $view->assign('sphinx_from_price', [
                    'price' => Container::getCartService()->applyCommission($fromPrice['price']),
                    'currency' => $fromPrice['currency'],
                ]);
            }
        } catch (\RuntimeException) {
            // Sphinx gave no saved offer: the live ones are on their way.
        }
        $fromPriceMs = (int) round((microtime(true) - $fromPriceStart) * 1000);
    }

    // Store search params in session so search_poll can cache completed results
    /** @var array<string, mixed> $session */
    $session = &Tygh::$app['session'];
    $session['sphinx_search_' . $searchIdStr] = [
        'params' => $searchParams,
        // The search read (SharedHotelSearch), and how often the page waited
        // for a free one.
        'search' => $searchState,
        'waits' => $searchWait > 0 ? 1 : 0,
        'cache_key' => $cacheEnabled && $cacheTtl > 0 ? CacheService::buildSearchKey($cacheParams) : '',
        'cache_ttl' => $cacheTtl,
        'filter_hotel_id' => $hotel_id,
        // For the alternative-date probe on terminal-empty polls (with the
        // rooms of 'params'):
        'check_in' => $check_in,
        'nights' => $searchNights,
        // P0b metrics: search start + poll counter, read back by search_poll to
        // time first-offer/complete. docs/adr/0001-availability-early-render-and-metrics.md
        'started_at_ms' => $requestStartedMs,
        'poll_index' => 0,
        // The search the room cards are built for (their links), read back
        // by search_poll as the page polls (design=a).
        'design_a' => $templateParams,
    ];

    SearchMetrics::record(SearchMetrics::EVENT_SEARCH_START, [
        'hotel_id' => $hotel_id,
        'from_price_ms' => $fromPriceMs,
        'cache' => match (true) {
            $searchWait > 0 => 'wait',
            $searchState['shared'] => 'shared',
            default => 'miss',
        },
    ]);

    $view->assign('sphinx_search_status', 'pending');
    $view->assign('sphinx_design_a_live', [
        'url' => fn_url('sphinx_booking.search_poll?' . http_build_query([
            'search_id' => $searchIdStr,
            DesignA::PARAM => DesignA::VALUE,
        ])),
        'interval' => 250,
        'max_polls' => ConfigProvider::getSearchMaxPolls(),
        // Seconds before the first poll: the limit is reached.
        'wait' => $searchWait,
    ]);
} catch (\Throwable $e) {
    fn_log_event('general', 'runtime', [
        'message' => 'Sphinx Search Error: ' . $e->getMessage(),
        'file' => $e->getFile() . ':' . $e->getLine(),
    ]);

    fn_set_notification(
        'E',
        __('error'),
        __(
            'sphinx_holidays.search_error',
            ['[default]' => 'An error occurred while searching. Please try again later.'],
        ),
    );

    /** @var \Smarty $errorView */
    $errorView = Tygh::$app['view'];
    $errorView->assign('travel_design_a_results', []);
    $errorView->assign('sphinx_design_a_live', []);
    $errorView->assign('sphinx_search_status', 'error');
}
