<?php

declare(strict_types=1);
/**
 * eurosite_booking.offer_terms — AJAX JSON for the hotel page's room card
 * (Travel Core · Design A, design=a): its terms link, opened by
 * pdp-design-a.js.
 *
 * Eurosite search responses carry NO terms (unlike novoton, whose quote
 * includes them), so the card fetches them on open:
 *   - cancellation rules: live getItemFeesRequest for the snapshotted offer
 *     (placeholder pax names pre-booking — the client fills them);
 *   - payment terms: the admin-authored addon setting (the API exposes no
 *     payment schedule pre-booking).
 *
 * GET params: offer_key (from the search snapshot), design=a. Answers
 * {sections: [{title, lines}]} (DesignARates::termsSections), worded as the
 * booking sidebar words them; [] for an expired offer.
 */

use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\DesignARates;
use Tygh\Addons\Eurosite\Services\OfferContextStore;
use Tygh\Addons\Eurosite\Services\RoomOccupancy;
use Tygh\Addons\Eurosite\Services\SellingPrice;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;
use Tygh\Addons\TravelCore\Services\TravelCoreConfig;

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

header('Content-Type: application/json; charset=utf-8');

$offerKey = (string) preg_replace('/[^a-f0-9]/', '', strtolower(RequestCoerce::string($_REQUEST, 'offer_key')));
$snapshot = $offerKey !== '' && DesignA::requested($_REQUEST) ? OfferContextStore::get($offerKey) : null;

if ($snapshot === null) {
    echo json_encode(['sections' => [], 'error' => 'offer_expired']);
    exit;
}

$paymentLines = array_values(array_filter(array_map(
    'trim',
    explode("\n", ConfigProvider::getPaymentTermsText()),
), static fn (string $line): bool => $line !== ''));

// The card's words for its terms.
$texts = [
    'cancel' => TypeCoerce::toString(__('eurosite.cancellation_terms')),
    'payment' => TypeCoerce::toString(__('eurosite.payment_terms')),
    'fee_line' => TypeCoerce::toString(__('eurosite.cancel_fee_line')),
    'unavailable' => TypeCoerce::toString(__('eurosite.fees_confirmed_at_booking')),
];
$currency = TypeCoerce::toString($snapshot['currency']);

try {
    $hotelRow = Container::hotels()->findByProductCode(TypeCoerce::toString($snapshot['product_code']));
    $tourop = $hotelRow !== null ? TypeCoerce::toString($hotelRow['tourop_code'] ?? '') : '';

    $fees = SellingPrice::forStore()->fees(Container::getApi()->getItemFees([
        'currency'     => $currency,
        'country_code' => TypeCoerce::toString($snapshot['country_code']),
        'city_code'    => TypeCoerce::toString($snapshot['city_code']),
        'product_code' => TypeCoerce::toString($snapshot['product_code']),
        'variant_id'   => TypeCoerce::toString($snapshot['variant_id']),
        'check_in'     => TypeCoerce::toString($snapshot['check_in']),
        'check_out'    => TypeCoerce::toString($snapshot['check_out']),
        'tourop_code'  => $tourop,
        'rooms'        => RoomOccupancy::itemRooms($snapshot),
    ]));
} catch (\Throwable $e) {
    fn_log_event('general', 'runtime', ['message' => 'Eurosite offer_terms failed: ' . $e->getMessage()]);
    // The fees are confirmed at booking; the payment terms still show.
    $fees = [];
}

echo json_encode(['sections' => DesignARates::termsSections($fees, $paymentLines, $currency, $texts, TravelCoreConfig::getDateFormat())], JSON_UNESCAPED_UNICODE);
exit;
