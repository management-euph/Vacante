<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\SphinxHolidays\Helpers\OfferAvailability;
use Tygh\Addons\SphinxHolidays\Repository\LiveHotelPriceRepository;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The prices live searches bring anyway, kept for the prices shown without
 * a search: the calendar, "from" and the nearby dates.
 *
 * Every live search brings all the hotels of its destination, whether a
 * shopper asked about one of them or a night job looked for rooms or meal
 * plans. The cheapest offer of each is its exact price, where the offer
 * Sphinx saves (SavedHotelOffers) is often a dearer room's. So a price kept
 * here goes before the saved one, for as long (MAX_AGE_HOURS); and a hotel
 * a finished search did not name has no room, whatever offer was saved.
 *
 * No search is made for this: Sphinx's documentation asks not to build price
 * lists by searching; keeping what our searches found is up to us (their
 * answer of 24 December 2026).
 *
 * Only searches for two adults in one room count, as the prices shown are
 * for them. Prices are the supplier's, in the offer's currency, no
 * commission. Keeping them must never break the search they ride on.
 *
 * @phpstan-type LivePrice array{price: float, currency: string}
 */
class LiveHotelPrices
{
    public const int MAX_AGE_HOURS = SavedHotelOffers::MAX_AGE_HOURS;

    private const string TIME = 'Y-m-d H:i:s';

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /** @var \Closure(): bool */
    private readonly \Closure $immediateOnly;

    /**
     * @param LiveHotelPriceRepository $prices where they are kept
     * @param (\Closure(): bool)|null $immediateOnly whether the store shows only offers confirmed at once (null: its setting)
     * @param (\Closure(): int)|null $clock the time now; tests pin it
     */
    public function __construct(
        private readonly LiveHotelPriceRepository $prices = new LiveHotelPriceRepository(),
        ?\Closure $immediateOnly = null,
        ?\Closure $clock = null,
    ) {
        $this->immediateOnly = $immediateOnly ?? static fn (): bool => ConfigProvider::shouldRequireImmediateAvailability();
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Whether a search's rooms are the ones the prices shown are for.
     *
     * @param array<array-key, mixed> $rooms adults, children_ages (a search's occupancy)
     */
    public static function isForTwo(array $rooms): bool
    {
        $room = TypeCoerce::toStringMap(count($rooms) === 1 ? reset($rooms) : null);

        return TypeCoerce::toInt($room['adults'] ?? 0) === 2 && TypeCoerce::toList($room['children_ages'] ?? null) === [];
    }

    /**
     * Keep the cheapest offer of each hotel in a part of a search for two.
     *
     * @param list<array<string, mixed>> $offers as hotels/results gives them
     * @param int $startedAt when the search started
     */
    public function found(array $offers, string $checkIn, int $nights, int $startedAt): void
    {
        $cheapest = $this->cheapest($offers, $checkIn);
        if ($cheapest !== []) {
            $this->quietly(fn () => $this->prices->save($cheapest, $checkIn, $nights, date(self::TIME, $startedAt)));
        }
    }

    /** A search for two in this destination was read to its end: the hotels it did not name have no room. */
    public function ended(int $destinationId, string $checkIn, int $nights, int $startedAt): void
    {
        if ($destinationId > 0) {
            $this->quietly(fn () => $this->prices->markWithoutRooms($destinationId, $checkIn, $nights, date(self::TIME, $startedAt)));
        }
    }

    /**
     * What live searches found for a hotel from today on, by check-in date;
     * a price of 0: no room.
     *
     * @return array<string, LivePrice>
     */
    public function forHotel(string $hotelId, int $nights): array
    {
        $now = ($this->clock)();
        $prices = [];
        $this->quietly(function () use ($hotelId, $nights, $now, &$prices): void {
            $prices = $this->prices->forHotel($hotelId, $nights, $this->oldest($now), date('Y-m-d', $now));
        });

        return $prices;
    }

    /** @return int the prices removed: too old to show */
    public function forgetOld(): int
    {
        return $this->prices->deleteBefore($this->oldest(($this->clock)()));
    }

    /**
     * @param list<array<string, mixed>> $offers
     * @return array<array-key, LivePrice> hotel id => its cheapest offer
     */
    private function cheapest(array $offers, string $checkIn): array
    {
        $immediateOnly = ($this->immediateOnly)();
        $cheapest = [];
        foreach ($offers as $offer) {
            $hotelId = TypeCoerce::toString($offer['hotel_id'] ?? $offer['id'] ?? '');
            $price = OfferAvailability::extractPrice($offer);
            $pricing = TypeCoerce::toStringMap($offer['pricing'] ?? null);
            $currency = strtoupper(TypeCoerce::toString($offer['currency'] ?? $pricing['currency'] ?? ''));
            if ($hotelId === '' || $price <= 0 || $currency === ''
                || TypeCoerce::toString($offer['check_in'] ?? $checkIn) !== $checkIn
                || ($immediateOnly && !OfferAvailability::isImmediate($offer))) {
                continue;
            }
            $known = $cheapest[$hotelId] ?? null;
            // Two currencies are not compared: the first stays.
            if ($known === null || ($known['currency'] === $currency && $price < $known['price'])) {
                $cheapest[$hotelId] = ['price' => $price, 'currency' => $currency];
            }
        }

        return $cheapest;
    }

    private function oldest(int $now): string
    {
        return date(self::TIME, $now - self::MAX_AGE_HOURS * 3600);
    }

    /** @param \Closure(): void $work */
    private function quietly(\Closure $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            fn_log_event('general', 'runtime', ['message' => 'Sphinx live prices: ' . $e->getMessage()]);
        }
    }
}
