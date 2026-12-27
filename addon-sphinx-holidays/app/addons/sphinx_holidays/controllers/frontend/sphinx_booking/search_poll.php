<?php

declare(strict_types=1);

/**
 * Sphinx Booking Controller — Search Poll Mode
 *
 * The hotel page's live room cards (Travel Core · Design A,
 * pdp-design-a.js) while a search opened by sphinx_booking.search runs:
 * each poll reads the next part of the stream from the API
 * (SharedHotelSearch), after starting the search when Sphinx's limit on
 * searches held it back.
 *
 * Request: GET sphinx_booking.search_poll?search_id=X&cursor=Y&design=a
 * Response: JSON {status, done, html, cursor, alternatives} — html is the
 * whole travel_core results component for every offer so far, rendered
 * again when new offers came ('' when none did); done once the stream ends,
 * with the nearby dates that have rooms when it found none. While the limit
 * holds the search back: {status: waiting, wait, message}, the seconds until
 * the next poll and what the page says meanwhile.
 *
 * @package SphinxHolidays
 * @since   1.3.0
 */

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

use Tygh\Addons\SphinxHolidays\Helpers\OfferAvailability;
use Tygh\Addons\SphinxHolidays\Helpers\SearchMetrics;
use Tygh\Addons\SphinxHolidays\Helpers\SearchOfferNormalizer;
use Tygh\Addons\SphinxHolidays\Services\AlternativeDateProber;
use Tygh\Addons\SphinxHolidays\Services\ConfigProvider;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Services\DesignARates;
use Tygh\Addons\SphinxHolidays\Services\LiveHotelPrices;
use Tygh\Addons\SphinxHolidays\Services\LiveSearchLimit;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\SphinxHolidays\Services\SharedHotelSearch;
use Tygh\Addons\SphinxHolidays\Services\SphinxAvailabilityRecorder;
use Tygh\Addons\SphinxHolidays\Services\StayFromPrice;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;
use Tygh\Tygh;

header('Content-Type: application/json; charset=utf-8');

try {
    $searchId = RequestCoerce::string($_REQUEST, 'search_id');
    $cursor = RequestCoerce::string($_REQUEST, 'cursor');
    $finalize = RequestCoerce::bool($_REQUEST, 'finalize');

    // The hotel page's room cards are the only answer.
    if ($searchId === '' || !DesignA::requested($_REQUEST)) {
        echo json_encode(['status' => 'error', 'done' => true, 'html' => '']);
        exit;
    }

    // The search the room cards are built for (search.php), and the hotel
    // to narrow the destination's offers to. CS-Cart's session is an
    // ArrayAccess container object; a plain (non-reference) local binds the
    // same object handle, so offset reads/writes below operate on the live
    // session exactly as direct `Tygh::$app['session'][...]` access would.
    $session = Tygh::$app['session'];
    if (!is_array($session) && !$session instanceof \ArrayAccess) {
        $session = [];
    }
    $searchMeta = TypeCoerce::toStringMap($session['sphinx_search_' . $searchId] ?? null);
    $filterHotelId = TypeCoerce::toString($searchMeta['filter_hotel_id'] ?? '');
    $designASearch = TypeCoerce::toStringMap($searchMeta['design_a'] ?? null);
    // Without it (an expired search) nothing more will come: stop the page.
    if ($designASearch === []) {
        echo json_encode(['status' => 'error', 'done' => true, 'html' => '']);
        exit;
    }

    $api = Container::getApi();
    // Poll by cursor: the one the page sends on follow-up polls, else the
    // search's own token.
    $sharedSearch = SharedHotelSearch::forStore($api);
    $searchParams = TypeCoerce::toStringMap($searchMeta['params'] ?? null);
    $turn = $sharedSearch->read(
        $searchParams,
        SharedHotelSearch::state(TypeCoerce::toStringMap($searchMeta['search'] ?? null)),
        $cursor,
    );
    $searchState = $turn['state'];
    $searchMeta['search'] = $searchState;
    $pollResponse = $turn['answer'];

    // Sphinx's limit is reached: the page says so and asks again by itself,
    // a few times.
    if ($turn['wait'] > 0) {
        $searchMeta['waits'] = TypeCoerce::toInt($searchMeta['waits'] ?? 0) + 1;
        $givesUp = $searchMeta['waits'] > LiveSearchLimit::MAX_WAITS;
        $session['sphinx_search_' . $searchId] = $searchMeta;
        echo json_encode([
            'status' => $givesUp ? 'error' : 'waiting',
            'done' => $givesUp,
            'html' => '',
            'wait' => $turn['wait'],
            'message' => __('sphinx_holidays.search_waiting'),
        ]);
        exit;
    }

    if ($pollResponse === null) {
        echo json_encode(['status' => 'error', 'done' => true, 'html' => '']);
        exit;
    }

    // Canonical decoded shape: the list is always under `results`.
    $results = TypeCoerce::toRowList($pollResponse['results'] ?? []);
    $status = TypeCoerce::toString($pollResponse['status'] ?? 'completed');

    // The whole destination's offers, for Travel Core's availability records
    // and the prices shown without a search. Once: not again from a search
    // another page already read to its end.
    if ($searchState['total'] === null) {
        $searchCheckIn = TypeCoerce::toString($searchMeta['check_in'] ?? '');
        (new SphinxAvailabilityRecorder())->searchFound($results, $searchCheckIn, date('Y-m-d H:i:s'));
        if (LiveHotelPrices::isForTwo(TypeCoerce::toList($searchParams['occupancy'] ?? null))) {
            $livePrices = new LiveHotelPrices();
            $searchNights = TypeCoerce::toInt($searchMeta['nights'] ?? 0);
            $livePrices->found($results, $searchCheckIn, $searchNights, $searchState['started_at']);
            if ($searchState['seen'] > 0 && SharedHotelSearch::isEnd($pollResponse)) {
                $livePrices->ended(TypeCoerce::toInt($searchParams['destination_id'] ?? 0), $searchCheckIn, $searchNights, $searchState['started_at']);
            }
        }
    }
    // Narrow to the hotel searched: because we search by destination the API
    // can return the whole destination, so drop other hotels' offers before
    // commission/slimming. No-op when the API already filtered by hotel.
    if ($filterHotelId === '') {
        // No hotel in the meta: there is no destination browse, so never
        // hand out a whole destination's offers.
        $results = [];
    } elseif (!empty($results)) {
        $results = array_values(array_filter(
            $results,
            // Match on hotel_id, falling back to id: the results endpoint is
            // not always consistent about which key carries the hotel id, and
            // matching the wrong key drops every offer for the hotel.
            static fn (array $r): bool => TypeCoerce::toString($r['hotel_id'] ?? $r['id'] ?? '') === $filterHotelId,
        ));
    }

    // P0b metrics: time this poll against the search start stamped by search.php
    // and track the poll index across requests (both live in the session meta).
    // docs/adr/0001-availability-early-render-and-metrics.md
    $startedAtMs = TypeCoerce::toInt($searchMeta['started_at_ms'] ?? 0);
    $pollIndex = TypeCoerce::toInt($searchMeta['poll_index'] ?? 0) + 1;
    $elapsedMs = $startedAtMs > 0 ? (int) round(microtime(true) * 1000) - $startedAtMs : 0;

    // Canonical decoded shape: the continuation token is always under
    // `cursor` (ResponseDecoder folds next_cursor|cursor|search_id), null
    // when the search is exhausted.
    $rawCursor = $pollResponse['cursor'] ?? null;
    $nextCursor = $rawCursor === null ? null : TypeCoerce::toString($rawCursor);

    // Diagnostic: log when the poll completes with zero results, so the
    // CS-Cart event log shows whether the API genuinely has no availability
    // or returned an unexpected shape we failed to parse.
    if ($status === 'completed' && empty($results) && $cursor === '') {
        fn_log_event('general', 'runtime', [
            'message' => 'Sphinx search_poll completed with zero results',
            'search_id' => $searchId,
            'api_response' => json_encode($pollResponse),
        ]);
    }

    // Show only offers with immediate availability (confirmation=immediate).
    // Filter the raw offers before flatten/commission/slim/cache so downstream
    // consumers (and the cached set) contain only immediately-bookable offers.
    if (ConfigProvider::shouldRequireImmediateAvailability() && !empty($results)) {
        $beforeCount = count($results);
        $droppedConfirmations = [];
        $results = OfferAvailability::filterImmediate($results);
        $droppedCount = $beforeCount - count($results);
        if ($droppedCount > 0 && count($results) === 0) {
            // The filter emptied a non-empty batch — the ONE case where the
            // customer sees "no availability" although the API returned
            // offers. Log UNCONDITIONALLY (the zero-results diagnostic above
            // runs pre-filter and stays silent here), naming the confirmation
            // values dropped so Administration → Logs states the cause
            // outright. require_immediate_availability is the relaxing lever.
            foreach (TypeCoerce::toRowList($pollResponse['results'] ?? []) as $droppedOffer) {
                $droppedConfirmations[TypeCoerce::toString($droppedOffer['confirmation'] ?? '(missing)')] = true;
            }
            fn_log_event('general', 'runtime', [
                'message' => 'Sphinx search_poll: immediate-availability filter dropped ALL offers in this batch',
                'search_id' => $searchId,
                'dropped' => $droppedCount,
                'confirmation_values' => implode(', ', array_keys($droppedConfirmations)),
            ]);
        } elseif ($droppedCount > 0 && ConfigProvider::isDebugLogging()) {
            fn_log_event('general', 'runtime', [
                'message' => 'Sphinx search_poll filtered non-immediate offers',
                'search_id' => $searchId,
                'kept' => count($results),
                'dropped' => $droppedCount,
            ]);
        }
    }

    // The Sphinx search results endpoint returns a nested offer shape
    // (pricing.selling_price, meal_type_name, rooms[]). Flatten each offer to
    // the keys the commission step, slimming list and room cards expect
    // (price, currency, board_name, room_name) — otherwise every offer
    // renders with a 0,00 price and blank room/board.
    $results = SearchOfferNormalizer::flattenAll($results);

    // Apply commission to each result
    $cartService = Container::getCartService();
    foreach ($results as &$result) {
        if (isset($result['price'])) {
            $result['original_price'] = $result['price'];
            $result['price'] = $cartService->applyCommission(TypeCoerce::toFloat($result['price']));
        }
        // The price before the discount, on the same scale (the struck price).
        if (TypeCoerce::toFloat($result['marketing_price'] ?? 0) > 0) {
            $result['marketing_price'] = $cartService->applyCommission(TypeCoerce::toFloat($result['marketing_price']));
        }
        if (!empty($result['offers'])) {
            $offers = TypeCoerce::toRowList($result['offers']);
            foreach ($offers as &$offer) {
                if (isset($offer['price'])) {
                    $offer['original_price'] = $offer['price'];
                    $offer['price'] = $cartService->applyCommission(TypeCoerce::toFloat($offer['price']));
                }
            }
            unset($offer);
            $result['offers'] = $offers;
        }
    }
    unset($result);

    // Strip to the fields the room cards (DesignARates) and the offer
    // snapshots read: API payloads can be multi-MB. The snapshot's own list
    // rides along whole: without must_verify, the booking form would verify
    // every offer this poll found.
    $templateFields = array_values(array_unique(array_merge([
        'offer_id', 'hotel_id', 'product_id', 'hotel_name',
        'room_name', 'room_type', 'room_lines', 'board_name', 'board_type',
        'price', 'original_price', 'currency', 'confirmation',
        'room_code', 'marketing_price', 'deal_label', 'free_cancellation',
    ], \Tygh\Addons\SphinxHolidays\Services\OfferSnapshotStore::SOURCE_FIELDS)));
    $slimResults = [];
    foreach ($results as $result) {
        $slim = [];
        foreach ($templateFields as $f) {
            if (isset($result[$f])) {
                $slim[$f] = $result[$f];
            }
        }
        $slimResults[] = $slim;
    }

    // Accumulate this hotel's offers across polls in the session (a per-user,
    // in-flight buffer). The cross-user cache is written ONLY when the stream
    // completes (cursor exhausted) or the client finalizes — never mid-stream —
    // so a concurrent visitor can never read a half-filled set as authoritative.
    // The client renders offers as they arrive but keeps polling to the end to
    // drive this completion. docs/adr/0001-availability-early-render-and-metrics.md
    $accumulated = TypeCoerce::toRowList($session['sphinx_results_' . $searchId] ?? null);
    $priorCount = count($accumulated);
    $accumulated = array_merge($accumulated, $slimResults);
    $offerCount = count($accumulated);
    $endOfStream = $nextCursor === null || $nextCursor === '';
    $terminal = $endOfStream || $finalize;

    // P0b: first poll that produced this hotel's offers, and stream completion.
    if ($priorCount === 0 && $offerCount > 0) {
        SearchMetrics::record(SearchMetrics::EVENT_FIRST_OFFER, [
            'search_id' => $searchId,
            'hotel_id' => $filterHotelId,
            'elapsed_ms' => $elapsedMs,
            'poll' => $pollIndex,
            'offers' => $offerCount,
        ]);
    }
    if ($terminal) {
        SearchMetrics::record(SearchMetrics::EVENT_COMPLETE, [
            'search_id' => $searchId,
            'hotel_id' => $filterHotelId,
            'elapsed_ms' => $elapsedMs,
            'polls' => $pollIndex,
            'offers' => $offerCount,
        ]);
    }

    // Terminal poll with zero offers for a specific hotel: probe nearby date
    // windows so the no-results panel can offer "try these dates instead"
    // links. Cached briefly per hotel+dates so page refreshes don't re-probe
    // the API.
    $alternatives = [];
    if ($terminal && $offerCount === 0 && $filterHotelId !== '') {
        $altCheckIn = TypeCoerce::toString($searchMeta['check_in'] ?? '');
        $altNights = TypeCoerce::toInt($searchMeta['nights'] ?? 0);
        $altRooms = TypeCoerce::toList($searchParams['occupancy'] ?? null);

        if ($altCheckIn !== '' && $altNights > 0) {
            $altCacheKey = 'alt:v2:' . md5((string) json_encode([
                $filterHotelId, $altCheckIn, $altNights, $altRooms,
            ]));
            $cachedAlts = Container::getCacheService()->get($altCacheKey);
            if (is_array($cachedAlts)) {
                $alternatives = TypeCoerce::toRowList($cachedAlts['alternatives'] ?? []);
            } else {
                try {
                    $prober = new AlternativeDateProber(new StayFromPrice(new SavedHotelOffers($api)));
                    foreach ($prober->probe($filterHotelId, $altCheckIn, $altNights, $altRooms) as $alt) {
                        $alternatives[] = [
                            'check_in' => $alt['check_in'],
                            'check_out' => $alt['check_out'],
                            'price' => round($cartService->applyCommission($alt['price']), 2),
                            'currency' => $alt['currency'],
                        ];
                    }
                } catch (\Throwable $altError) {
                    fn_log_event('general', 'runtime', [
                        'message' => 'Sphinx alternative-date probe failed: ' . $altError->getMessage(),
                    ]);
                }
                Container::getCacheService()->set($altCacheKey, ['alternatives' => $alternatives], 600);
            }
        }
    }

    // Never cache an empty set, so a hotel with no availability is not cached as
    // "no offers". `complete` marks the entry as the full, authoritative set.
    if ($terminal && !empty($accumulated) && !empty($searchMeta['cache_key']) && !empty($searchMeta['cache_ttl'])) {
        $keepFor = $sharedSearch->keepFor($searchState['started_at']);
        Container::getCacheService()->set(TypeCoerce::toString($searchMeta['cache_key']), [
            'results' => $accumulated,
            'search_id' => $searchId,
            'complete' => true,
        ], $keepFor);
        // Same per-offer snapshots as the synchronous path in search.php — the
        // polled path is the one most searches actually take, so omitting it
        // here would leave the booking form with nothing to trust.
        \Tygh\Addons\SphinxHolidays\Services\OfferSnapshotStore::remember($accumulated, $keepFor);
    }

    if ($terminal) {
        unset($session['sphinx_results_' . $searchId]);
        unset($session['sphinx_search_' . $searchId]);
    } else {
        $session['sphinx_results_' . $searchId] = $accumulated;
        // Persist the search's state and the incremented poll index for the
        // next poll. Write the whole meta back — the Session container returns
        // values by copy, so a nested write would not stick.
        $searchMeta['poll_index'] = $pollIndex;
        $session['sphinx_search_' . $searchId] = $searchMeta;
    }

    // Every offer so far as the room cards, rendered again only when new
    // offers came; the page swaps them in keeping what the guest chose.
    $html = '';
    if ($slimResults !== [] || $terminal) {
        // The room of a booking this guest is changing is marked on this
        // answer only: the cache and the session keep the offers without it.
        $cards = fn_travel_core_mark_current_choice(DesignARates::view($accumulated, $designASearch), $designASearch);
        if ($cards !== []) {
            /** @var \Smarty $view */
            $view = Tygh::$app['view'];
            $view->assign('results', $cards);
            $html = $view->fetch('addons/travel_core/components/design_a_results.tpl');
        }
    }
    echo json_encode([
        'status' => $status,
        'done' => $terminal,
        'html' => $html,
        'cursor' => $nextCursor,
        'alternatives' => $alternatives,
    ]);
    exit;
} catch (\Throwable $e) {
    fn_log_event('general', 'runtime', [
        'message' => 'Sphinx search_poll error: ' . $e->getMessage(),
        'file' => $e->getFile() . ':' . $e->getLine(),
    ]);
    echo json_encode(['status' => 'error', 'done' => true, 'html' => '']);
    exit;
}
