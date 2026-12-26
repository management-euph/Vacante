<?php
declare(strict_types=1);
/**
 * Novoton Booking Controller — Search Mode
 *
 * A hotel's results, for its page (Travel Core · Design A): the page's
 * booking engine asks with design=a and shows them under its search bar.
 * There is no results page of its own: a hotel search without design=a has
 * no page. A search without a hotel (the landing pages' search bar) goes on
 * to the product search.
 *
 * Thin orchestration layer that delegates to:
 *   - SearchParameterNormalizer  (input parsing & validation)
 *   - HotelAvailabilitySearcher  (API calls & result processing)
 *   - AlternativeDateSearcher    (fallback when primary search is empty)
 *   - SearchResultFormatter      (template variable assignment)
 *
 * @package NovotonHolidays
 * @since   3.6.0
 */
if (!defined('BOOTSTRAP')) { exit('Access denied'); }

use Tygh\Addons\NovotonHolidays\Services\HotelAvailabilitySearcher;
use Tygh\Addons\NovotonHolidays\Services\AlternativeDateSearcher;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\Container;
use Tygh\Addons\NovotonHolidays\Services\DesignARates;
use Tygh\Addons\NovotonHolidays\Services\HotelPageUrl;
use Tygh\Addons\NovotonHolidays\Services\NovotonAvailabilityRecorder;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;
use Tygh\Registry;

try {

    $container  = Container::getInstance();
    $formatter  = $container->searchResultFormatter();

    // ── 1. Validate & normalize input ────────────────────────────────
    $security     = _nvt_get_security_service();
    $searchParams = $security->validateSearchParams(TypeCoerce::toStringMap($_REQUEST));

    // ── 1b. A hotel's results show on its page only ──────────────────
    if (TypeCoerce::toString($searchParams['hotel_id'] ?? '') !== '' && !DesignA::requested($_REQUEST)) {
        return [CONTROLLER_STATUS_NO_PAGE];
    }

    $normalizer = $container->searchParameterNormalizer();
    $query      = $normalizer->normalizeAsDto($searchParams);
    $novotonParams = $query->toNovotonParamsArray();

    // ── 2. Early return: no check-in date ────────────────────────────
    if ($query->checkIn === '') {
        $formatter->assignDefaults('novoton_holidays.please_fill_required_fields');
        return;
    }

    // ── 2b. Each search can make dozens of supplier calls: a limit per
    // visitor address, which a client cannot reset by dropping its cookie.
    if (!$security->checkVisitorLimit('search', ConfigProvider::getRateLimitRequestsPerMin(), 60)) {
        $security->logSecurityEvent('rate_limit_exceeded', ['mode' => 'search', 'ip' => \Tygh\Addons\NovotonHolidays\Services\SecurityService::visitorIp()]);
        $formatter->assignDefaults('novoton_holidays.too_many_searches');
        return;
    }

    // ── 3. Debug mode (server-side config only) ──────────────────────
    // The searchers' debug lines (raw requests and answers) are for admins only.
    $debug = \Tygh\Addons\NovotonHolidays\Helpers\StorefrontDebug::forThisVisitor();

    // ── 4. Hotel-specific search ─────────────────────────────────────
    if ($query->isHotelScoped()) {

        $searchSvc    = $container->searchService();
        $searcher     = new HotelAvailabilitySearcher($searchSvc, $debug);
        $searchResult = $searcher->search($novotonParams);
        $debugLog     = $searcher->getDebugLog();

        $results      = $searchResult['results'];
        $altResult    = ['results' => [], 'check_in' => '', 'check_out' => ''];

        // Offers a customer's search found are evidence for the hotel
        // availability records; an empty answer proves nothing.
        $availabilityRecorder = new NovotonAvailabilityRecorder();
        $availabilityRecorder->searchFound($query->hotelId, $query->checkIn, $results, date('Y-m-d H:i:s'));

        // ── 5. Alternative dates if no availability ──────────────────
        if ($searchResult['no_availability']) {
            $rooms      = $searcher->getRooms($query->hotelId);
            $boardTypes = $searcher->getBoardTypes($query->hotelId, $query->mealPlan);

            $altSearcher = new AlternativeDateSearcher($debug);
            $altResult   = $altSearcher->search(
                $query->hotelId,
                $query->checkIn,
                $query->nights,
                $query->totalAdults,
                $query->childrenAges,
                $query->flexDays,
                TypeCoerce::toStringMap($rooms),
                TypeCoerce::toStringMap($boardTypes)
            );
            $debugLog = array_merge($debugLog, $altSearcher->getDebugLog());
            $availabilityRecorder->searchFound($query->hotelId, $altResult['check_in'], $altResult['results'], date('Y-m-d H:i:s'));
        }

        // ── 6. Assign everything to the template ─────────────────────
        $view = fn_novoton_holidays_get_view();
        $formatter->assignToView(
            $results,
            $novotonParams,
            $searchResult,
            $altResult,
            $searchParams,
            TypeCoerce::toStringMap($debugLog)
        );

        // ── 6b. The hotel page's room-first results from the same rows.
        // Several rooms (boards 13c): grouped by their guests, when every
        // room has rates (else the page says which room has none). ──────
        if ($results !== [] && !$searchResult['is_multi_room']) {
            // A guest changing the booking in their cart sees the room and
            // meals they have now marked among the results of the same search.
            $view->assign('travel_design_a_results', fn_travel_core_mark_current_choice(DesignARates::view($results, $novotonParams), [
                'product_id' => $query->productId,
                'check_in' => $query->checkIn,
                'check_out' => $query->checkOut,
                'adults' => $query->totalAdults,
                'children_ages' => $query->childrenAges,
                'rooms' => $query->numRooms(),
            ]));
        } elseif ($searchResult['is_multi_room']
            && DesignARates::everyRoomPriced($searchResult['all_room_results'], $novotonParams)) {
            $view->assign('travel_design_a_groups', DesignARates::groupsView($searchResult['all_room_results'], $novotonParams));
            $view->assign('travel_design_a_book', DesignARates::bookForm($novotonParams, TypeCoerce::toString(Registry::get('config.current_location'))));
        }

        // ── 6c. Other dates found: the hotel page searched for them. ────
        if ($altResult['check_in'] !== '' && $altResult['results'] !== []) {
            $view->assign('novoton_alternative_url', HotelPageUrl::forStay($query->productId, [
                'check_in' => $altResult['check_in'],
                'check_out' => $altResult['check_out'],
                'adults' => $novotonParams['adults'],
                'children' => $novotonParams['children_count'],
                'children_ages' => $novotonParams['children_ages'],
                'rooms' => $novotonParams['num_rooms'],
                'rooms_data' => $novotonParams['rooms_data'],
            ]));
        }

    } else {
        // ── Homepage search → redirect to product search ─────────────
        $destination = $searchParams['destination'] ?? '';
        $searchQuery = $searchParams['q'] ?? '';

        $redirect_params = [
            'q'                 => $searchQuery ?: $destination,
            'novoton_check_in'  => $query->checkIn,
            'novoton_check_out' => $query->checkOut,
            'novoton_adults'    => $query->totalAdults,
        ];

        return [CONTROLLER_STATUS_REDIRECT, 'products.search?' . http_build_query($redirect_params)];
    }

} catch (\Throwable $e) {
    // ── Error boundary ───────────────────────────────────────────────
    fn_log_event('general', 'runtime', [
        'message' => 'Novoton Search Error: ' . $e->getMessage(),
        'file'    => $e->getFile() . ':' . $e->getLine(),
        'trace'   => $e->getTraceAsString(),
    ]);

    fn_set_notification('E', __('error'),
        __('novoton_holidays.search_error',
            ['[default]' => 'An error occurred while searching. Please try again later.']
        )
    );

    $formatter = Container::getInstance()->searchResultFormatter();
    $formatter->assignDefaults();

    if (\Tygh\Addons\NovotonHolidays\Helpers\StorefrontDebug::forThisVisitor()) {
        fn_novoton_holidays_get_view()->assign('novoton_debug', [
            '=== SEARCH ERROR ===',
            $e->getMessage(),
            $e->getFile() . ':' . $e->getLine(),
            $e->getTraceAsString(),
        ]);
    }
}
