<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Dto\PackageOffer;
use Tygh\Addons\TravelCore\Services\CommissionCalculator;
use Tygh\Addons\TravelCore\Services\TravelCoreConfig;

/**
 * What the shop sells a Eurosite price for: Eurosite's net price
 * (ProductPrice) plus the add-on's commission, in whole units with Travel
 * Core's "Round hotel prices" — the shared CommissionCalculator, as
 * Novoton's prices are made.
 *
 * An offer gets its selling price once, as soon as Eurosite answers
 * (offers(), packages()): the room cards, the booking page, the cart and
 * the order then all read the same HotelOffer::$price. What Eurosite charges
 * stays beside it (HotelOffer::$supplierPrice), for the booking row.
 *
 * What is stored about a hotel (eurosite_hotels.min_price, the admin's hotel
 * list) stays Eurosite's price: a change of the commission then needs no new
 * availability check.
 */
final class SellingPrice
{
    public function __construct(
        private readonly CommissionCalculator $commission,
    ) {
    }

    /** The store's: the add-on's commission, Travel Core's rounding. */
    public static function forStore(): self
    {
        return new self(new CommissionCalculator(
            ConfigProvider::getCommission(),
            TravelCoreConfig::isRoundPrices() ? 'Y' : 'N',
        ));
    }

    /**
     * The price one Eurosite price sells for, in the same currency. 0 or
     * less stays as it is: there is nothing to sell.
     */
    public function of(float $net): float
    {
        if ($net <= 0) {
            return $net;
        }
        $price = round($this->commission->apply($net), 2);

        // Whole units must not give a small extra away.
        return $price > 0 ? $price : round($net, 2);
    }

    /** The offer at its selling price; one that already has it stays the same. */
    public function offer(HotelOffer $offer): HotelOffer
    {
        return $offer->soldAt($this->of($offer->supplierPrice));
    }

    /**
     * @param list<HotelOffer> $offers
     *
     * @return list<HotelOffer>
     */
    public function offers(array $offers): array
    {
        return array_map($this->offer(...), $offers);
    }

    /**
     * @param list<PackageOffer> $offers
     *
     * @return list<PackageOffer>
     */
    public function packages(array $offers): array
    {
        return array_map(
            fn (PackageOffer $offer): PackageOffer => $offer->withHotel($this->offer($offer->hotel)),
            $offers,
        );
    }

    /**
     * The cancellation fees (getItemFees) as the customer owes them. An
     * amount is a part of Eurosite's price, so it gets the commission; a
     * percentage is a share of the price, whoever pays it.
     *
     * @param list<array{type: string, from_date: string, to_date: string, value: float, is_percent: bool}> $fees
     *
     * @return list<array{type: string, from_date: string, to_date: string, value: float, is_percent: bool}>
     */
    public function fees(array $fees): array
    {
        foreach ($fees as $i => $fee) {
            if (!$fee['is_percent']) {
                $fees[$i]['value'] = $this->of($fee['value']);
            }
        }

        return $fees;
    }
}
