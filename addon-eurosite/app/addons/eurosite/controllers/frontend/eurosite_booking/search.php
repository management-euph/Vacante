<?php

declare(strict_types=1);
/**
 * eurosite_booking.search — a hotel's live prices, for its page (Travel Core ·
 * Design A).
 *
 * The hotels themselves are static data in the store (synced within the
 * destination whitelist; only store products are shown to guests); this
 * only adds live prices and availability. The hotel page's booking engine
 * asks with the hotel's code (hotel_id), the page's product_id and
 * design=a, and shows the room cards under its search bar (DesignARates):
 * several rooms, one offer books them all, a card per combination of rooms.
 * There is no results page of its own and no destination search: without
 * design=a, or a hotel that is a store product, the page does not exist.
 */

use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Exception\EurositeApiException;
use Tygh\Addons\Eurosite\Services\BookingCartProduct;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\DesignARates;
use Tygh\Addons\Eurosite\Services\EurositeAvailabilityRecorder;
use Tygh\Addons\Eurosite\Services\OfferContextStore;
use Tygh\Addons\Eurosite\Services\RoomOccupancy;
use Tygh\Addons\Eurosite\Services\SellingPrice;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;
use Tygh\Addons\TravelCore\Services\ProviderRoomLimit;
use Tygh\Tygh;

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

// A hotel's results show on its page only.
if (!DesignA::requested($_REQUEST)) {
    return [CONTROLLER_STATUS_NO_PAGE];
}

/** @var \Smarty $view */
$view = Tygh::$app['view'];

// ── The hotel: a synced hotel that is a store product ──
$onlyHotel = strtoupper((string) preg_replace('/[^A-Za-z0-9_]/', '', RequestCoerce::string($_REQUEST, 'hotel_id')));
$hotelRow = $onlyHotel !== '' ? Container::hotels()->findByProductCode($onlyHotel) : null;
if ($hotelRow === null) {
    return [CONTROLLER_STATUS_NO_PAGE];
}
// The product page's own id (travel_core sends it with hotel_id): a booking
// made here goes into the cart on that product (BookingCartProduct). Kept
// only when it is this hotel's product, so the URL cannot point it elsewhere.
$pageProductId = RequestCoerce::int($_REQUEST, 'product_id');
$pageHotel = $pageProductId > 0 ? Container::hotels()->findByProductId($pageProductId) : null;
if ($pageHotel === null || strtoupper(TypeCoerce::toString($pageHotel['product_code'] ?? '')) !== $onlyHotel) {
    $pageProductId = 0;
}
$cartProductId = BookingCartProduct::forHotel($pageProductId, $hotelRow)['product_id'];
if ($cartProductId <= 0) {
    return [CONTROLLER_STATUS_NO_PAGE];
}
$cartProductIds = [$onlyHotel => $cartProductId];

$country = strtoupper(TypeCoerce::toString($hotelRow['country_code'] ?? ''));
$city = strtoupper(TypeCoerce::toString($hotelRow['city_code'] ?? ''));
$checkIn = RequestCoerce::string($_REQUEST, 'check_in');
$checkOut = RequestCoerce::string($_REQUEST, 'check_out');
$adults = max(1, TypeCoerce::toInt($_REQUEST['adults'] ?? 2));
$childrenAges = [];
foreach (explode(',', RequestCoerce::string($_REQUEST, 'children_ages')) as $age) {
    if ($age !== '' && is_numeric($age)) {
        $childrenAges[] = (int) $age;
    }
}
// One occupancy per room (the engine's rooms_data), each sent to Eurosite as
// its own <Room>; links without rooms_data are one room with the totals.
$occupancy = RoomOccupancy::fromRequest(RequestCoerce::string($_REQUEST, 'rooms_data'), $adults, $childrenAges);
$roomCount = count($occupancy);
['adults' => $adults, 'children_ages' => $childrenAges] = RoomOccupancy::totals($occupancy);

$whitelist = Container::whitelist();

// ── Search ──
$searchError = '';
$searched = false;
// The room cards: this hotel's offers with their snapshot keys.
$designOffers = [];
$designAResults = [];

if ($country !== '' && $city !== '' && $checkIn !== '' && $checkOut !== '') {
    $searched = true;

    if ($roomCount > ProviderRoomLimit::maxRooms('eurosite')) {
        $searchError = __('eurosite.too_many_rooms', ['[count]' => ProviderRoomLimit::maxRooms('eurosite')]);
    } elseif (!$whitelist->isCityAllowed($country, $city)) {
        $searchError = __('eurosite.destination_not_available', [
            '[default]' => 'This destination is not available for booking.',
        ]);
    } else {
        // One <Room> per room: generic GCode by that room's adults (children
        // ride as ages); every offer answers with a room per requested room.
        $roomsPayload = RoomOccupancy::searchPayload($occupancy);

        $tourops = Container::hotels()->getTouropCodesForCity($city);
        if ($tourops === []) {
            $tourops = [ConfigProvider::getTourOpCode()];
        }

        $offers = [];
        try {
            foreach ($tourops as $tourop) {
                $found = Container::getApi()->searchHotels([
                    'country_code' => $country,
                    'city_code'    => $city,
                    'tourop_code'  => $tourop,
                    'check_in'     => $checkIn,
                    'check_out'    => $checkOut,
                    'currency'     => ConfigProvider::getDefaultCurrency(),
                    'language'     => ConfigProvider::getDefaultLanguage(),
                    'rooms'        => $roomsPayload,
                ]);
                foreach ($found as $offer) {
                    $offers[] = $offer;
                }
            }
        } catch (EurositeApiException $e) {
            $searchError = __('eurosite.search_failed', [
                '[default]' => 'The Eurosite search service did not answer. Please try again later.',
            ]);
            fn_log_event('general', 'runtime', ['message' => 'Eurosite search failed: ' . $e->getMessage()]);
        }

        if ($searchError === '' && $offers !== []) {
            // The whole city's offers, for Travel Core's availability records.
            (new EurositeAvailabilityRecorder())->searchFound($offers, $checkIn, date('Y-m-d H:i:s'));

            // From here on this hotel's only, at the price they sell for (the
            // add-on's commission): the cards, the booking page, the cart and
            // the order all take it from these offers.
            $hotelOffers = array_values(array_filter(
                $offers,
                static fn (HotelOffer $offer): bool => strtoupper($offer->productCode) === $onlyHotel,
            ));
            foreach (SellingPrice::forStore()->offers($hotelOffers) as $offer) {
                $designOffers[] = ['offer' => $offer, 'key' => OfferContextStore::keyFor($offer)];
            }

            // None bookable (all stop sale): no room card, the page says
            // there are no offers.
            $designA = DesignARates::view($designOffers, $cartProductId, $checkIn, $checkOut, $occupancy);
            if (($designA['rooms'] ?? []) !== []) {
                // While the guest changes a booking from the cart: the room
                // they have now says "Chosen now".
                $designAResults = fn_travel_core_mark_current_choice($designA, [
                    'product_id'    => $cartProductId,
                    'check_in'      => $checkIn,
                    'check_out'     => $checkOut,
                    'adults'        => $adults,
                    'children_ages' => $childrenAges,
                    'rooms'         => $roomCount,
                ]);
            }

            // Every offer the cards sell can be booked from them.
            OfferContextStore::remember(DesignARates::shown($designA, $designOffers), [
                'adults'          => $adults,
                'children_ages'   => $childrenAges,
                'rooms_occupancy' => $occupancy,
            ], $cartProductIds);
        }
    }
}

$view->assign('eurosite_searched', $searched);
$view->assign('eurosite_search_error', $searchError);
$view->assign('travel_design_a_results', $designAResults);
