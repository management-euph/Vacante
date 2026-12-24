<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Providers;

use Tygh\Addons\SphinxHolidays\Services\CalendarPriceBuilder;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Services\LiveHotelPrices;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\TravelCore\Contracts\IndicativePriceSourceInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\CurrencyService;

/**
 * Sphinx's indicative prices for the hotel page: per check-in date, the price
 * of N nights for two adults, with commission, in the store's primary
 * currency, divided by N. The title row's "from" price is the lowest.
 *
 * A date's price is the cheapest a live search found lately
 * (LiveHotelPrices); a date none asked about has the offer Sphinx saved, as
 * the calendar_prices cron stored it. Both in the offer's own currency.
 *
 * A price Sphinx updated too long ago (SavedHotelOffers::MAX_AGE_HOURS) is not
 * shown, so prices go away by themselves should the cron stop or fail; nor is
 * one in a currency the store does not have, which it could not convert.
 */
final class SphinxIndicativePrice implements IndicativePriceSourceInterface
{
    /** Where the calendar_prices cron records the nights its stays cover. */
    public const string NIGHTS_STORAGE_KEY = 'sphinx_calendar_prices_nights';

    /** @var \Closure(string): string hotel id => calendar_prices_raw JSON ('' when none) */
    private readonly \Closure $rawCalendar;

    /** @var \Closure(float, string): float raw stay total + its currency => the stay's store price (commission, primary currency); 0 when unknown */
    private readonly \Closure $toStorePrice;

    /** @var \Closure(): int */
    private readonly \Closure $nights;

    /** @var \Closure(string, int): array<string, array{price: float, currency: string}> hotel id + nights => what live searches found, by check-in date (0: no room) */
    private readonly \Closure $live;

    /**
     * Tests inject the readers; the defaults read the store.
     *
     * @param (\Closure(string): string)|null $rawCalendar
     * @param (\Closure(float, string): float)|null $toStorePrice
     * @param (\Closure(): int)|null $nights
     * @param (\Closure(string, int): array<string, array{price: float, currency: string}>)|null $live
     */
    public function __construct(?\Closure $rawCalendar = null, ?\Closure $toStorePrice = null, ?\Closure $nights = null, ?\Closure $live = null)
    {
        $this->rawCalendar = $rawCalendar
            ?? static fn (string $hotelId): string => Container::getHotelRepository()->getCalendarPricesRaw($hotelId);
        $this->toStorePrice = $toStorePrice ?? static fn (float $stay, string $currency): float => CurrencyService::isInStore($currency)
            ? SphinxCircuitProductProvider::storePrice($stay, $currency)
            : 0.0;
        $this->nights = $nights ?? static fn (): int => self::storedNights();
        $this->live = $live ?? static fn (string $hotelId, int $nights): array => (new LiveHotelPrices())->forHotel($hotelId, $nights);
    }

    #[\Override]
    public function provider(): string
    {
        return 'sphinx';
    }

    #[\Override]
    public function nightlyFromPrice(string $hotelId): ?float
    {
        /** @var array<string, float> $cheapest currency => its lowest stay */
        $cheapest = [];
        foreach ($this->stays($hotelId) as $stay) {
            $cheapest[$stay['currency']] = min($cheapest[$stay['currency']] ?? $stay['price'], $stay['price']);
        }
        $prices = [];
        foreach ($cheapest as $currency => $stay) {
            $prices[] = ($this->toStorePrice)($stay, $currency);
        }
        $prices = array_filter($prices, static fn (float $price): bool => $price > 0);

        return $prices === [] ? null : min($prices) / $this->nightCount();
    }

    #[\Override]
    public function nightlyCalendar(string $hotelId): array
    {
        $nights = $this->nightCount();
        $calendar = [];
        foreach ($this->stays($hotelId) as $date => $stay) {
            $price = ($this->toStorePrice)($stay['price'], $stay['currency']);
            if ($price > 0) {
                $calendar[$date] = $price / $nights;
            }
        }

        return $calendar;
    }

    /**
     * The hotel's prices still fresh, from today on, by date.
     *
     * @return array<string, array{price: float, currency: string}> check-in date => raw stay total and its currency
     */
    private function stays(string $hotelId): array
    {
        if ($hotelId === '') {
            return [];
        }
        $today = date('Y-m-d');
        $now = time();
        $stays = [];
        foreach (TypeCoerce::toStringMap(json_decode(($this->rawCalendar)($hotelId), true)) as $date => $stored) {
            $offer = TypeCoerce::toStringMap($stored);
            $price = TypeCoerce::toFloat($offer['price'] ?? 0);
            if ($date >= $today && $price > 0 && SavedHotelOffers::isFresh(TypeCoerce::toString($offer['updated_at'] ?? ''), $now)) {
                $stays[$date] = ['price' => $price, 'currency' => TypeCoerce::toString($offer['currency'] ?? '')];
            }
        }

        // A live search's price goes before the saved one; one that found no
        // room leaves the date without a price.
        $stays = array_filter(($this->live)($hotelId, $this->nightCount()) + $stays, static fn (array $stay): bool => $stay['price'] > 0);
        ksort($stays);

        return $stays;
    }

    private function nightCount(): int
    {
        return max(1, ($this->nights)());
    }

    /** The nights the last calendar_prices run priced; the cron's default when unknown. */
    public static function storedNights(): int
    {
        $stored = function_exists('fn_get_storage_data')
            ? TypeCoerce::toInt(fn_get_storage_data(self::NIGHTS_STORAGE_KEY))
            : 0;

        return $stored > 0 ? $stored : CalendarPriceBuilder::DEFAULT_NIGHTS;
    }
}
