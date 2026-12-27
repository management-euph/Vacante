<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;
use Tygh\Addons\TravelCore\Results\MealRank;
use Tygh\Addons\TravelCore\Results\RateOffer;
use Tygh\Addons\TravelCore\Results\RoomSet;
use Tygh\Addons\TravelCore\Services\DateHelper;

/**
 * Eurosite's offers for one hotel → the rates of the Design A room cards
 * (travel_core Results\RateOffer; docs/hotel-page-design-a-plan.md), the
 * hotel page's only results. Each offer is the rooms searched at one meal
 * plan for the whole stay, at one price for the whole party.
 *
 *  - the room as the hotel names it ("Double Room"); its code is the
 *    hotel's internal number, so none shows;
 *  - several rooms searched: the offer has a room per room searched, so
 *    each combination of rooms is a card of its own (RoomSet: "Double Room
 *    + Family Room"), its rooms listed with their guests
 *    (RoomOccupancy::displayRooms);
 *  - the meal plan(s) the hotel's text names, in the store's language,
 *    the text in brackets ("Mic dejun (BB)", MealPlanNames), ranked by the
 *    same words (MealRank);
 *  - the rate's own name (GrilaName: "Cazare cu mic dejun - flexibil"), and
 *    the "Nerambursabil" pill when that name says so;
 *    an offer without one is room only;
 *  - the price on the cart line's scale (the offer's currency through the
 *    store's coefficient, as add_to_cart charges it), the price before the
 *    reduction (PriceNoRedd, HotelOffer::oldPrice) and the offer's own text
 *    for it ("Reducere Oferta Speciala 15% …"), as the booking sidebar says;
 *  - IM = instant confirmation, OR = on request, ST (stop sale) left out:
 *    it cannot be booked;
 *  - no terms in the search: the card loads them when opened
 *    (eurosite_booking.offer_terms, design=a), and says how payment works in
 *    the store's words (the admin's payment terms, their first line);
 *  - "Rezervă" goes to the booking form with the offer's snapshot key, as
 *    today's card.
 */
final class DesignARates
{
    /**
     * @param \Closure(string): float $coefficient a currency's coefficient to the store's primary one
     * @param \Closure(string): string $url a storefront URL (fn_url)
     * @param list<array{adults: int, children_ages: list<int>}> $occupancy the rooms searched (RoomOccupancy)
     */
    public function __construct(
        private readonly \Closure $coefficient,
        private readonly \Closure $url,
        private readonly string $paymentText,
        private readonly int $returnProductId,
        private readonly string $roomOnly,
        private readonly array $occupancy = [],
    ) {
    }

    /**
     * The store's: its currencies, fn_url, the admin's payment terms.
     *
     * @param list<array{adults: int, children_ages: list<int>}> $occupancy
     */
    public static function forStore(int $returnProductId, array $occupancy = []): self
    {
        $coefficients = [];

        return new self(
            static function (string $currency) use (&$coefficients): float {
                return $coefficients[$currency] ??= TypeCoerce::toFloat(db_get_field(
                    'SELECT coefficient FROM ?:currencies WHERE currency_code = ?s',
                    $currency,
                ));
            },
            static fn (string $url): string => TypeCoerce::toString(fn_url($url)),
            self::firstLine(ConfigProvider::getPaymentTermsText()),
            $returnProductId,
            TypeCoerce::toString(__('travel_core.pdpa_r_room_only')),
            $occupancy,
        );
    }

    /**
     * The Design A results view of a search (design_a_results.tpl).
     *
     * @param list<array{offer: HotelOffer, key: string}> $offers this hotel's, each with its snapshot key
     * @param list<array{adults: int, children_ages: list<int>}> $occupancy the rooms searched (RoomOccupancy)
     * @return array<string, mixed>
     */
    public static function view(array $offers, int $returnProductId, string $checkIn, string $checkOut, array $occupancy): array
    {
        $party = RoomOccupancy::totals($occupancy);

        return DesignA::builder()->build(
            self::forStore($returnProductId, $occupancy)->rates($offers),
            max(1, DateHelper::calculateNights($checkIn, $checkOut)),
            max(1, $party['adults']),
            count($party['children_ages']),
        );
    }

    /**
     * The offers a view's cards sell. Of a room's offers with the same meal
     * and terms its card has one, the cheapest (RoomResultsBuilder): for two
     * rooms, Phoenicia Blue View has 1539 offers and its cards 324.
     *
     * @param array<string, mixed> $view view()'s
     * @param list<array{offer: HotelOffer, key: string}> $offers what it was made from
     * @return list<HotelOffer>
     */
    public static function shown(array $view, array $offers): array
    {
        $keys = [];
        foreach (TypeCoerce::toRowList($view['rooms'] ?? null) as $room) {
            foreach (TypeCoerce::toRowList($room['options'] ?? null) as $option) {
                // The key rides in the option's "Rezervă" link (rate()).
                if (preg_match('/\boffer_key=([a-f0-9]+)/', TypeCoerce::toString($option['book_url'] ?? ''), $m) === 1) {
                    $keys[$m[1]] = true;
                }
            }
        }

        $shown = [];
        foreach ($offers as ['offer' => $offer, 'key' => $key]) {
            if (isset($keys[$key])) {
                $shown[] = $offer;
            }
        }

        return $shown;
    }

    /**
     * @param list<array{offer: HotelOffer, key: string}> $offers
     * @return list<RateOffer>
     */
    public function rates(array $offers): array
    {
        $rates = [];
        foreach ($offers as ['offer' => $offer, 'key' => $key]) {
            $rate = $this->rate($offer, $key);
            if ($rate !== null) {
                $rates[] = $rate;
            }
        }

        return $rates;
    }

    private function rate(HotelOffer $offer, string $key): ?RateOffer
    {
        $room = $offer->rooms[0] ?? null;
        $roomName = trim(TypeCoerce::toString($room['name'] ?? ''));
        if ($key === '' || !$offer->isBookable() || $offer->price <= 0 || $roomName === '') {
            return null;
        }

        $mealPlan = MealPlanNames::ofOffer($offer->meals);
        $ranks = [];
        foreach ($offer->meals as $meal) {
            $rank = MealRank::of(TypeCoerce::toString($meal['name'] ?? ''));
            if ($rank !== RateOffer::MEAL_OTHER) {
                $ranks[] = $rank;
            }
        }
        if ($mealPlan === '') {
            $mealPlan = $this->roomOnly;
            $ranks = [RateOffer::MEAL_ROOM_ONLY];
        }

        $coefficient = ($this->coefficient)($offer->currency);
        $price = EurositeProductFactory::toStorePrice($offer->price, $coefficient);
        $old = $offer->oldPrice();
        $onRequest = $offer->availabilityCode === 'OR';
        $lines = $this->lines($offer, $roomName);

        return new RateOffer(
            roomKey: $lines !== [] ? RoomSet::key($lines) : TypeCoerce::toString($room['code'] ?? '') . '|' . mb_strtolower($roomName),
            roomName: $lines !== [] ? RoomSet::name($lines) : $roomName,
            mealPlan: $mealPlan,
            price: $price,
            bookUrl: ($this->url)('eurosite_booking.booking_form?' . http_build_query([
                'offer_key' => $key,
                'return_product_id' => $this->returnProductId,
            ])),
            mealRank: $ranks !== [] ? max($ranks) : RateOffer::MEAL_OTHER,
            rateName: self::rateName($offer->grila),
            standardPrice: $old > 0 ? EurositeProductFactory::toStorePrice($old, $coefficient) : 0.0,
            discountLabel: $old > 0 ? $offer->offerDescription : '',
            nonRefundable: self::nonRefundable($offer->grila),
            onRequest: $onRequest,
            termsUrl: ($this->url)('eurosite_booking.offer_terms?' . http_build_query([
                'offer_key' => $key,
                DesignA::PARAM => DesignA::VALUE,
            ])),
            paymentText: $this->paymentText,
            roomLines: $lines,
        );
    }

    /**
     * The rooms of an offer for several rooms, each with its guests (the
     * offer answers a room per room searched, in the same order); a room
     * without a name of its own takes the first's. [] for one room.
     *
     * @return list<array{name: string, adults: int, children: int}>
     */
    private function lines(HotelOffer $offer, string $roomName): array
    {
        if (count($this->occupancy) < 2) {
            return [];
        }
        $lines = [];
        foreach (RoomOccupancy::displayRooms(['rooms' => $offer->rooms, 'rooms_occupancy' => $this->occupancy]) as $room) {
            $name = trim($room['room_name']);
            $lines[] = [
                'name' => $name !== '' ? $name : $roomName,
                'adults' => $room['adults'],
                'children' => $room['children'],
            ];
        }

        return count($lines) > 1 ? $lines : [];
    }

    /**
     * The rate's own name, as Eurosite sends it (GrilaName): one room is
     * often sold at two rates, "Cazare cu mic dejun - nerambursabil" (334)
     * and "Cazare cu mic dejun - flexibil" (371) at Casa Georgius Krauss on
     * 2 Nov 2026, and its card has to tell them apart. A bare "Standard"
     * names nothing.
     */
    public static function rateName(string $grila): string
    {
        $grila = trim($grila);

        return in_array(mb_strtolower($grila), ['', 'standard'], true) ? '' : $grila;
    }

    /** The rate's name says it is non-refundable: the card's "Nerambursabil" pill. */
    public static function nonRefundable(string $grila): bool
    {
        return preg_match('/nerambursabil|non[\s-]*refundable|f[aă]r[aă]\s+rambursare/iu', $grila) === 1;
    }

    /**
     * The terms a card loads when opened (eurosite_booking.offer_terms,
     * design=a): the cancellation fees (getItemFees) as the booking sidebar
     * words them — or that they are confirmed at booking, when Eurosite gave
     * none — and the admin's payment terms.
     *
     * @param list<array{type: string, from_date: string, to_date: string, value: float, is_percent: bool}> $fees
     * @param list<string> $paymentLines
     * @param array{cancel: string, payment: string, fee_line: string, unavailable: string} $texts
     * @return list<array{title: string, lines: list<string>}>
     */
    public static function termsSections(array $fees, array $paymentLines, string $currency, array $texts, string $dateFormat): array
    {
        $cancelLines = BookingSidebarBuilder::cancelLines($fees, $currency, $texts['fee_line'], $dateFormat);
        $sections = [['title' => $texts['cancel'], 'lines' => $cancelLines !== [] ? $cancelLines : [$texts['unavailable']]]];
        if ($paymentLines !== []) {
            $sections[] = ['title' => $texts['payment'], 'lines' => $paymentLines];
        }

        return $sections;
    }

    /** The admin's payment terms, their first line: the card's one line about paying. */
    public static function firstLine(string $text): string
    {
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line !== '') {
                return $line;
            }
        }

        return '';
    }
}
