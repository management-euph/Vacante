<?php
declare(strict_types=1);
/**
 * Travel Core - Unified Booking Management Controller
 *
 * Provides a unified admin view of all travel bookings across providers.
 * Reads from the shared `travel_bookings` table and enriches each booking
 * with provider-specific display data and actions via BookingAdminProviderInterface.
 *
 * Modes:
 *   - manage (default): List all bookings with filters
 *   - view: View a single booking's details
 *   - bulk_check_status (POST): Trigger status sync for a provider
 *   - check_status (POST): Check status of a single booking
 *   - provider_action (POST): Delegate provider-specific action via handleAction()
 *
 * @package TravelCore
 * @since 1.0.0
 */

use Tygh\Tygh;
use Tygh\Addons\TravelCore\TravelConstants;
use Tygh\Addons\TravelCore\Contracts\BookingPageDetailsProviderInterface;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
use Tygh\Addons\TravelCore\Repository\OrderLinkCandidateRepository;
use Tygh\Addons\TravelCore\Repository\TravelBookingRepository;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Services\DateHelper;
use Tygh\Addons\TravelCore\Services\MoneyFormatter;
use Tygh\Addons\TravelCore\Services\TravelCoreConfig;
use Tygh\Addons\TravelCore\ViewModels\BookingPageFactory;
use Tygh\Addons\TravelCore\ViewModels\OrderMargin;
use Tygh\Addons\TravelCore\Repository\BalanceRepository;
use Tygh\Addons\TravelCore\Services\BnrRates;

if (!defined('BOOTSTRAP')) { exit('Access denied'); }

/** @var \Tygh\Addons\TravelCore\Repository\TravelBookingRepository $bookingRepo */
$bookingRepo = new TravelBookingRepository();

if (fn_allowed_for('MULTIVENDOR') || (defined('RESTRICTED_ADMIN') && RESTRICTED_ADMIN)) {
    return [CONTROLLER_STATUS_DENIED];
}

// CS-Cart auto-sets $mode from dispatch URL (e.g., dispatch=travel_bookings.manage → $mode = 'manage')
// Do NOT overwrite $mode from $_REQUEST — that causes 404 errors.

/**
 * Replay the providers' order-link reconcilers when the listing contains
 * unlinked bookings, so any booking whose order EXISTS gets its Order ID
 * before the grid renders (same travel_link_order_bookings hook as the
 * Travel Tools "Reconcile booking–order links" button). Candidate orders
 * come pre-filtered from OrderLinkCandidateRepository — only orders inside
 * the unlinked-booking time window whose items actually reference a
 * provider booking — because each replay costs a full fn_get_order_info()
 * per provider. Throttled to once per 5 minutes via ?:storage_data.
 * Returns true when a replay pass ran (caller re-fetches the listing).
 *
 * @param list<array<string, mixed>> $bookings The current page's rows
 */
function _travel_bookings_autolink_if_needed(array $bookings): bool
{
    $hasUnlinked = false;
    foreach ($bookings as $b) {
        if (TypeCoerce::toInt($b['order_id'] ?? 0) <= 0) {
            $hasUnlinked = true;
            break;
        }
    }
    if (!$hasUnlinked || !function_exists('fn_set_hook')) {
        return false;
    }

    $lastRun = function_exists('fn_get_storage_data')
        ? TypeCoerce::toInt(fn_get_storage_data('travel_bookings_autolink_ts'))
        : 0;
    if (time() - $lastRun < 300) {
        return false;
    }
    if (function_exists('fn_set_storage_data')) {
        fn_set_storage_data('travel_bookings_autolink_ts', (string) time());
    }

    $orderIds = (new OrderLinkCandidateRepository())->findAutoCandidates(100);
    if ($orderIds === []) {
        // Nothing the hook could possibly link — skip the replay AND the
        // listing re-fetch (bookings whose checkout never completed
        // legitimately stay unlinked and must not re-trigger work).
        return false;
    }

    $linked = 0;
    foreach ($orderIds as $autolink_order_id) {
        fn_set_hook('travel_link_order_bookings', $autolink_order_id, $linked);
    }

    // fn_set_hook mutates $linked by reference (invisible to static
    // analysis); the pass ran at most once per throttle window, so always
    // report it — one extra listing re-fetch is cheap.
    return true;
}

/**
 * Enrich a booking row with provider-specific display data and actions.
 *
 * Uses the BookingAdminProviderInterface registered for the booking's provider;
 * for the booking's own page ($page), also what only that page shows
 * (BookingPageDetailsProviderInterface, provider_page).
 *
 * @param array<string, mixed> $booking
 * @return array<string, mixed>
 */
function _travel_bookings_enrich(array $booking, bool $page = false): array
{
    $providerName = TypeCoerce::toString($booking['provider'] ?? '');
    if (empty($providerName)) {
        return $booking;
    }

    // Storefront product page for the booking's hotel — resolved through the
    // provider's HotelProductProvider (no provider SQL in this controller).
    // Runs before the admin-provider guards below so the link renders even
    // for bookings the admin provider cannot enrich.
    $hotelId = TypeCoerce::toString($booking['hotel_id'] ?? '');
    $productProvider = TravelProviderRegistry::getHotelProductProvider($providerName);
    if ($hotelId !== '' && $productProvider !== null) {
        $productId = $productProvider->productIdForHotelId($hotelId);
        if ($productId !== null) {
            $booking['hotel_product_id'] = $productId;
            // Area 'C' → customer storefront URL (the admin grid links out).
            $booking['hotel_product_url'] = TypeCoerce::toString(
                fn_url('products.view?product_id=' . $productId, 'C')
            );
        }
    }

    $adminProvider = TravelProviderRegistry::getBookingAdminProvider($providerName);
    if ($adminProvider === null) {
        return $booking;
    }

    $providerBookingId = TypeCoerce::toString($booking['provider_booking_id'] ?? $booking['booking_id'] ?? '');
    if (empty($providerBookingId)) {
        return $booking;
    }

    // Get provider-specific display data (status labels, refs, etc.)
    $booking['provider_display'] = $adminProvider->getDisplayData($providerBookingId);

    // Get available actions (check status, alternatives, etc.)
    $booking['provider_actions'] = $adminProvider->getAvailableActions($booking);

    // Get link to provider's own detailed view
    $booking['provider_view_url'] = $adminProvider->getProviderViewUrl($providerBookingId);

    // What only the booking's page shows (its exchange with the supplier, the
    // supplier's room names): never asked for every row of the list.
    if ($page && $adminProvider instanceof BookingPageDetailsProviderInterface) {
        $booking['provider_page'] = $adminProvider->getPageDetails($providerBookingId);
    }

    return $booking;
}

/**
 * The booking's order, as its page shows it: the booking card of the order
 * line that holds it — the very card of the order page, admin version —,
 * the order's total and time, its TS (_travel_bookings_ts()), and the line's
 * product as the order page names it ({id, name, code, deleted}).
 * [[], [], []] when no order holds it (yet).
 *
 * @param array<string, mixed> $booking
 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}
 */
function _travel_bookings_order_view(array $booking): array
{
    $orderId = TypeCoerce::toInt($booking['order_id'] ?? 0);
    if ($orderId <= 0 || !function_exists('fn_get_order_info')) {
        return [[], [], []];
    }
    $order = TypeCoerce::toStringMap(fn_get_order_info($orderId));
    if ($order === []) {
        return [[], [], []];
    }
    $placed = TypeCoerce::toInt($order['timestamp'] ?? 0);
    $money = MoneyFormatter::forCurrency(defined('CART_PRIMARY_CURRENCY') ? TypeCoerce::toString(CART_PRIMARY_CURRENCY) : 'EUR');
    $orderView = [
        'id' => $orderId,
        'total' => $money->formatDisplay(TypeCoerce::toFloat($order['total'] ?? 0)),
        'placed' => $placed > 0 ? DateHelper::formatWith($placed, TravelCoreConfig::getDateFormat() . ' %H:%M') : '',
        'placed_ts' => $placed,
    ];

    $bookingId = TypeCoerce::toInt($booking['booking_id'] ?? 0);
    $provider = TypeCoerce::toString($booking['provider'] ?? '');
    $providerBookingId = TypeCoerce::toString($booking['provider_booking_id'] ?? '');
    $found = [[], []];
    $supplierPrices = [];
    $currency = strtoupper(TypeCoerce::toString($booking['currency'] ?? ''));
    foreach (TypeCoerce::toRowList($order['products'] ?? null) as $line) {
        $extra = TypeCoerce::toStringMap($line['extra'] ?? null);
        if (empty($extra['travel_booking']) || !empty($extra['parent'])) {
            continue;
        }
        $facts = TravelProviderRegistry::orderCardFacts($extra);
        $supplierPrice = _travel_bookings_supplier_price($extra, $facts);
        if ($supplierPrice !== null) {
            $supplierPrices[] = $supplierPrice;
        }
        // The unified id when the line carries it; else the provider's own.
        $surrogate = TypeCoerce::toInt($extra['travel_surrogate_id'] ?? 0);
        if ($surrogate > 0) {
            $mine = $surrogate === $bookingId;
        } else {
            $mine = $providerBookingId !== ''
                && TypeCoerce::toString($facts['provider'] ?? '') === $provider
                && TypeCoerce::toString($facts['provider_booking_id'] ?? '') === $providerBookingId;
        }
        if ($mine && $found[0] === []) {
            if ($supplierPrice !== null) {
                $currency = $supplierPrice['currency'];
            }
            $found = [fn_travel_core_order_booking_card($line, $order, 'admin'), [
                'id' => TypeCoerce::toInt($line['product_id'] ?? 0),
                'name' => TypeCoerce::toString($line['product'] ?? ''),
                'code' => TypeCoerce::toString($line['product_code'] ?? ''),
                'deleted' => !empty($line['deleted_product']),
            ]];
        }
    }
    $orderView['ts'] = _travel_bookings_ts($order, $supplierPrices, $currency);

    return [$found[0], $orderView, $found[1]];
}

/**
 * What the supplier charges for an order line's booking, in its own
 * currency, as the line's booking card names it "Preț furnizor": the
 * provider's own figure when it has one, else the booking's total as
 * mirrored (fn_travel_core_order_card_admin_meta()).
 *
 * @param array<string, mixed> $extra the line's extra
 * @param array<string, mixed> $facts the provider's facts of the line
 * @return array{amount: float, currency: string}|null
 */
function _travel_bookings_supplier_price(array $extra, array $facts): ?array
{
    $supplier = TypeCoerce::toStringMap($facts['supplier_price'] ?? null);
    $amount = TypeCoerce::toFloat($supplier['amount'] ?? 0);
    $currency = strtoupper(TypeCoerce::toString($supplier['currency'] ?? ''));
    if ($amount <= 0 || $currency === '') {
        $row = fn_travel_core_order_card_booking($extra, $facts);
        $amount = TypeCoerce::toFloat($row['total_price'] ?? 0);
        $currency = strtoupper(TypeCoerce::toString($row['currency'] ?? ''));
    }

    return $amount > 0 && $currency !== '' ? ['amount' => $amount, 'currency' => $currency] : null;
}

/**
 * TS (ViewModels\OrderMargin): what the customer paid through NETOPIA for
 * the order and for its paid balances (each balance order once), less the
 * supplier prices of its bookings, in $currency — BNR's rates are fetched
 * only when another currency is in play.
 *
 * @param array<string, mixed> $order fn_get_order_info()
 * @param list<array{amount: float, currency: string}> $supplierPrices
 * @return array<string, mixed>
 */
function _travel_bookings_ts(array $order, array $supplierPrices, string $currency): array
{
    $primary = defined('CART_PRIMARY_CURRENCY') ? TypeCoerce::toString(CART_PRIMARY_CURRENCY) : 'EUR';
    $payments = [];
    $own = OrderMargin::netopiaPayment(TypeCoerce::toStringMap($order['payment_info'] ?? null), TypeCoerce::toString($order['status'] ?? ''), $primary);
    if ($own !== null) {
        $payments[] = $own;
    }
    $openBalance = false;
    $counted = [];
    foreach ((new BalanceRepository())->forOrder(TypeCoerce::toInt($order['order_id'] ?? 0)) as $balance) {
        $status = TypeCoerce::toString($balance['status'] ?? '');
        $openBalance = $openBalance || $status === 'open';
        $balanceOrderId = TypeCoerce::toInt($balance['balance_order_id'] ?? 0);
        if ($status !== 'paid' || $balanceOrderId <= 0 || isset($counted[$balanceOrderId])) {
            continue;
        }
        $counted[$balanceOrderId] = true;
        $balanceOrder = TypeCoerce::toStringMap(fn_get_order_info($balanceOrderId));
        $paid = OrderMargin::netopiaPayment(TypeCoerce::toStringMap($balanceOrder['payment_info'] ?? null), TypeCoerce::toString($balanceOrder['status'] ?? ''), $primary);
        if ($paid !== null) {
            $payments[] = $paid;
        }
    }
    if ($currency === '') {
        $currency = $primary;
    }
    $codes = array_unique([$currency, ...array_column($payments, 'currency'), ...array_column($supplierPrices, 'currency')]);
    $bnr = count($codes) > 1 && $payments !== [] && $supplierPrices !== [] ? (new BnrRates())->latest() : ['date' => '', 'rates' => []];

    return OrderMargin::build(
        $payments,
        $supplierPrices,
        $currency,
        $bnr,
        $openBalance,
        static fn (float $amount, string $code): string => MoneyFormatter::forCurrency($code)->formatDisplay($amount),
        TravelCoreConfig::getDateFormat(),
    );
}

/**
 * The hotel as the order page shows it: the order line's product, its name
 * and code, its link opening the product for editing (none once deleted);
 * a booking no order holds yet takes the hotel's product, as its provider
 * resolves it. The name is plain text (the order page prints it as stored,
 * entities and all), escaped by the template.
 *
 * @param array<string, mixed> $booking
 * @param array<string, mixed> $line
 * @return array{name: string, code: string, url: string}
 */
function _travel_bookings_hotel_product(array $booking, array $line): array
{
    $productId = TypeCoerce::toInt($line['id'] ?? 0);
    if ($productId <= 0) {
        $productId = TypeCoerce::toInt($booking['hotel_product_id'] ?? 0);
    }
    $name = TypeCoerce::toString($line['name'] ?? '');
    if ($name === '' && $productId > 0 && function_exists('fn_get_product_name')) {
        $name = TypeCoerce::toString(fn_get_product_name($productId));
    }

    return [
        'name' => trim(strip_tags(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
        'code' => TypeCoerce::toString($line['code'] ?? ''),
        'url' => $productId > 0 && empty($line['deleted'])
            ? TypeCoerce::toString(fn_url('products.update?product_id=' . $productId))
            : '',
    ];
}

// ── POST modes ──

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($mode === 'bulk_check_status') {
        $provider = RequestCoerce::string($_REQUEST, 'provider');
        if (!empty($provider)) {
            $providerInfo = TravelProviderRegistry::get($provider);
            if ($providerInfo !== null && !empty($providerInfo['status_sync_callback'])) {
                $result = call_user_func($providerInfo['status_sync_callback']);
                if (is_array($result)) {
                    $checked = TypeCoerce::toString($result['checked'] ?? $result['processed'] ?? 0);
                    $changed = TypeCoerce::toString($result['changed'] ?? $result['updated'] ?? 0);
                    fn_set_notification('N', __('notice'),
                        "Status sync for {$provider}: {$checked} checked, {$changed} changed."
                    );
                }
            } else {
                fn_set_notification('W', __('warning'), "Provider '{$provider}' does not support status sync.");
            }
        }
        return [CONTROLLER_STATUS_REDIRECT, 'travel_bookings.manage'];
    }

    if ($mode === 'check_status') {
        $booking_id = RequestCoerce::int($_REQUEST, 'booking_id');
        if ($booking_id > 0) {
            $booking = $bookingRepo->getProviderInfo($booking_id);
            // booking_id is the unified travel_bookings id; providers check
            // their OWN booking (contract rule 2). Passing the unified id made
            // "Check Status" check whichever provider booking shared that number.
            $providerBookingId = TypeCoerce::toInt($booking['provider_booking_id'] ?? 0);
            if (!empty($booking) && $providerBookingId > 0) {
                $bookingProvider = TypeCoerce::toString($booking['provider'] ?? '');
                $providerInfo = TravelProviderRegistry::get($bookingProvider);
                try {
                    if ($providerInfo !== null && !empty($providerInfo['single_status_callback'])) {
                        $result = call_user_func($providerInfo['single_status_callback'], $providerBookingId);
                        $resultMap = is_array($result) ? $result : [];
                        if (!empty($resultMap['changed'])) {
                            $oldStatus = TypeCoerce::toString($resultMap['old_status'] ?? '');
                            $newStatus = TypeCoerce::toString($resultMap['new_status'] ?? '');
                            fn_set_notification('N', __('notice'), "Status updated: {$oldStatus} → {$newStatus}");
                        } else {
                            fn_set_notification('N', __('notice'), 'No status change detected.');
                        }
                    } else {
                        // Fallback: try BookingAdminProvider directly
                        $adminProvider = TravelProviderRegistry::getBookingAdminProvider($bookingProvider);
                        if ($adminProvider !== null) {
                            $result = $adminProvider->checkStatus((string) $providerBookingId);
                            if (!empty($result['changed'])) {
                                $oldStatus = $result['old_status'];
                                $newStatus = $result['new_status'];
                                fn_set_notification('N', __('notice'), "Status updated: {$oldStatus} → {$newStatus}");
                            } else {
                                fn_set_notification('N', __('notice'), $result['error'] ?? 'No status change detected.');
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    fn_set_notification('E', __('error'), 'Status check failed: ' . $e->getMessage());
                    fn_log_event('general', 'runtime', [
                        'message' => 'Booking status check failed',
                        'booking_id' => $booking_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
        // Back to the booking it was asked from (its page is the only caller).
        return [CONTROLLER_STATUS_REDIRECT, $booking_id > 0 ? 'travel_bookings.view?booking_id=' . $booking_id : 'travel_bookings.manage'];
    }

    // Provider-specific actions delegated via BookingAdminProviderInterface::handleAction()
    if ($mode === 'provider_action') {
        $provider = RequestCoerce::string($_REQUEST, 'provider');
        $providerAction = RequestCoerce::string($_REQUEST, 'provider_action');

        if (!empty($provider) && !empty($providerAction)) {
            $adminProvider = TravelProviderRegistry::getBookingAdminProvider($provider);
            if ($adminProvider !== null) {
                /** @var array<string, mixed> $_REQUEST */
                $result = $adminProvider->handleAction($providerAction, $_REQUEST);

                if (!empty($result['notification'])) {
                    $n = $result['notification'];
                    fn_set_notification($n['type'], $n['title'], $n['message']);
                }

                $redirect = $result['redirect'];
                return [CONTROLLER_STATUS_REDIRECT, $redirect];
            } else {
                fn_set_notification('W', __('warning'), "No admin provider registered for '{$provider}'.");
            }
        }

        return [CONTROLLER_STATUS_REDIRECT, 'travel_bookings.manage'];
    }
}

// ── GET modes ──

if ($mode === 'manage') {
    // Filters
    $params = [
        'provider'       => RequestCoerce::string($_REQUEST, 'provider'),
        'status'         => RequestCoerce::string($_REQUEST, 'status'),
        'order_id'       => RequestCoerce::int($_REQUEST, 'order_id'),
        'hotel_name'     => RequestCoerce::string($_REQUEST, 'hotel_name'),
        'date_from'      => RequestCoerce::string($_REQUEST, 'date_from'),
        'date_to'        => RequestCoerce::string($_REQUEST, 'date_to'),
        'sort_by'        => RequestCoerce::string($_REQUEST, 'sort_by', 'created_at'),
        'sort_order'     => RequestCoerce::string($_REQUEST, 'sort_order', 'desc') === 'asc' ? 'asc' : 'desc',
        'page'           => max(1, RequestCoerce::int($_REQUEST, 'page', 1)),
        'items_per_page' => max(1, RequestCoerce::int($_REQUEST, 'items_per_page', 20)),
    ];

    $condition = '';
    if (!empty($params['provider'])) {
        $condition .= db_quote(" AND tb.provider = ?s", $params['provider']);
    }
    if (!empty($params['status'])) {
        $condition .= db_quote(" AND tb.status = ?s", $params['status']);
    }
    if (!empty($params['order_id'])) {
        $condition .= db_quote(" AND tb.order_id = ?i", $params['order_id']);
    }
    if (!empty($params['hotel_name'])) {
        $condition .= db_quote(" AND tb.hotel_name LIKE ?l", '%' . $params['hotel_name'] . '%');
    }
    if (!empty($params['date_from'])) {
        $condition .= db_quote(" AND tb.check_in >= ?s", $params['date_from']);
    }
    if (!empty($params['date_to'])) {
        $condition .= db_quote(" AND tb.check_in <= ?s", $params['date_to']);
    }

    // Sorting — explicit column mapping prevents interpolation
    $sortColumnMap = [
        'created_at'  => 'tb.created_at',
        'order_id'    => 'tb.order_id',
        'check_in'    => 'tb.check_in',
        'total_price' => 'tb.total_price',
        'hotel_name'  => 'tb.hotel_name',
        'status'      => 'tb.status',
    ];
    $sortColumn = $sortColumnMap[$params['sort_by']] ?? 'tb.created_at';
    $sortOrder = $params['sort_order'] === 'asc' ? 'ASC' : 'DESC';

    $limit = $params['items_per_page'];
    $offset = ($params['page'] - 1) * $limit;

    $paginatedResult = $bookingRepo->getPaginated($condition, $sortColumn, $sortOrder, $offset, $limit);
    $total = $paginatedResult['total'];
    $bookings = $paginatedResult['items'];

    // Self-heal: when the page shows unlinked bookings, replay the
    // providers' order-link reconcilers (the same travel_link_order_bookings
    // hook the Travel Tools button fires) over the newest orders, then
    // re-fetch so healed Order IDs render on THIS page load. Throttled via
    // ?:storage_data so busy admins don't rescan orders on every refresh;
    // bookings whose checkout never completed legitimately stay at "-" and
    // never trigger a write.
    if (_travel_bookings_autolink_if_needed($bookings)) {
        $paginatedResult = $bookingRepo->getPaginated($condition, $sortColumn, $sortOrder, $offset, $limit);
        $total = $paginatedResult['total'];
        $bookings = $paginatedResult['items'];
    }
    // common/pagination.tpl reads the total from $search (fn_generate_pagination),
    // not from a separate variable: without it the page controls never render.
    $params['total_items'] = $total;

    // Enrich each booking with provider-specific display data and actions.
    // Also pre-format dates in PHP — the list template wraps its rows in
    // {capture name="mainbox"} and the Smarty |date_format modifier throws under
    // Smarty 5 / PHP 8.3, surfacing as "Not matching {capture}{/capture}".
    foreach ($bookings as &$booking) {
        $booking = _travel_bookings_enrich($booking);
        $ci = TypeCoerce::toString($booking['check_in'] ?? '');
        $co = TypeCoerce::toString($booking['check_out'] ?? '');
        $ci_ts = $ci !== '' ? strtotime($ci) : false;
        $co_ts = $co !== '' ? strtotime($co) : false;
        $booking['check_in_short']  = $ci_ts !== false ? fn_date_format($ci_ts, '%d.%m.%Y') : '';
        $booking['check_out_short'] = $co_ts !== false ? fn_date_format($co_ts, '%d.%m.%Y') : '';
    }
    unset($booking);

    // Get registered providers for filter dropdown
    $providers = TravelProviderRegistry::all();

    // Status options for filter dropdown
    $statuses = [
        TravelConstants::STATUS_PENDING,
        TravelConstants::STATUS_CONFIRMED,
        TravelConstants::STATUS_CANCELLED,
        TravelConstants::STATUS_FAILED,
    ];

    // Sort order toggle for column headers
    $sort_order_toggle = ($params['sort_order'] === 'asc') ? 'desc' : 'asc';

    /** @var \Smarty $view */
    $view = Tygh::$app['view'];
    $view->assign('bookings', $bookings);
    $view->assign('search', $params);
    $view->assign('total_items', $total);
    $view->assign('providers', $providers);
    $view->assign('statuses', $statuses);
    $view->assign('sort_order_toggle', $sort_order_toggle);

} elseif ($mode === 'view') {
    $booking_id = RequestCoerce::int($_REQUEST, 'booking_id');

    if (empty($booking_id)) {
        return [CONTROLLER_STATUS_NO_PAGE];
    }

    $booking = $bookingRepo->getById($booking_id);

    if (empty($booking)) {
        return [CONTROLLER_STATUS_NO_PAGE];
    }

    // Enrich with provider-specific data, this page's own included
    $booking = _travel_bookings_enrich($booking, true);

    // Decode guests JSON for display
    $guestsJson = TypeCoerce::toString($booking['guests_json'] ?? '');
    if (!empty($guestsJson)) {
        $decoded = json_decode($guestsJson, true);
        if (is_array($decoded)) {
            $booking['guests_decoded'] = $decoded;
        }
    }

    // Its total in its own currency ("€499.00"). Everything the page shows is
    // prepared here and in BookingPageFactory: modifiers and PHP calls inside
    // the template's {capture name="mainbox"} throw under Smarty 5 and surface
    // as the masked "Not matching {capture}{/capture}".
    $total = TypeCoerce::toFloat($booking['total_price'] ?? 0);
    $currency = strtoupper(TypeCoerce::toString($booking['currency'] ?? ''));
    $booking['total_label'] = $total > 0 ? MoneyFormatter::forCurrency($currency !== '' ? $currency : 'EUR')->formatDisplay($total) : '';

    [$card, $orderView, $line] = _travel_bookings_order_view($booking);
    $booking['hotel_product'] = _travel_bookings_hotel_product($booking, $line);

    $providerName = TypeCoerce::toString($booking['provider'] ?? '');
    $providerInfo = $providerName !== '' ? TravelProviderRegistry::get($providerName) : null;
    $page = (new BookingPageFactory(
        MoneyFormatter::forCurrency(defined('CART_PRIMARY_CURRENCY') ? TypeCoerce::toString(CART_PRIMARY_CURRENCY) : 'EUR'),
        date('Y-m-d'),
        TravelCoreConfig::getDateFormat(),
    ))->build($booking, $card, $orderView, $providerInfo !== null ? TypeCoerce::toString($providerInfo['label']) : '');

    // Get provider-specific tabs
    $providerTabs = [];
    if ($providerName !== '') {
        $adminProvider = TravelProviderRegistry::getBookingAdminProvider($providerName);
        if ($adminProvider !== null) {
            $providerTabs = $adminProvider->getProviderTabs($booking);
        }
    }

    /** @var \Smarty $view */
    $view = Tygh::$app['view'];
    $view->assign('booking', $booking);
    $view->assign('page', $page);
    $view->assign('provider_tabs', $providerTabs);
}
