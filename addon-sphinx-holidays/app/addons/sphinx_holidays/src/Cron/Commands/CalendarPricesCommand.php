<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Cron\Commands;

use Tygh\Addons\SphinxHolidays\Providers\SphinxIndicativePrice;
use Tygh\Addons\SphinxHolidays\Repository\HotelRepository;
use Tygh\Addons\SphinxHolidays\Services\CalendarPriceBuilder;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\CatalogPrice;

/**
 * Cron command: build per-date calendar from-prices for sphinx hotels.
 *
 * Reads the offers Sphinx saves, one check-in date at a time for all the
 * destinations with products (CalendarPriceBuilder), and keeps the ones it
 * updated in the last two days. Prices are stored raw on
 * sphinx_hotels.calendar_prices_raw; the storefront applies commission when
 * rendering the booking-engine calendar. A hotel without a fresh price loses
 * the stored ones, unless Sphinx did not answer for every date; then the run
 * fails, saying why, and the stored prices go away as they get old.
 *
 * What live searches found (LiveHotelPrices) goes before these where the
 * prices are shown, so every sold hotel's catalog price is written again.
 *
 * Usage:
 *   mode=calendar_prices
 *   mode=calendar_prices&days_ahead=90&nights=7
 */
class CalendarPricesCommand extends AbstractSyncCommand
{
    private readonly CalendarPriceBuilder $builder;

    private readonly HotelRepository $hotels;

    /** @var \Closure(string): ?float hotel id => the catalog price written to its product, null without one */
    private readonly \Closure $reprice;

    /**
     * Tests inject these; the defaults ask Sphinx and use the store.
     *
     * @param CalendarPriceBuilder|null $builder finds the prices
     * @param HotelRepository|null $hotels where they are stored
     * @param (\Closure(string): ?float)|null $reprice hotel id => the catalog price written to its product, null without one
     */
    public function __construct(?CalendarPriceBuilder $builder = null, ?HotelRepository $hotels = null, ?\Closure $reprice = null)
    {
        parent::__construct();
        $catalog = new CatalogPrice();
        $this->builder = $builder ?? new CalendarPriceBuilder(new SavedHotelOffers(Container::getApi()));
        $this->hotels = $hotels ?? Container::getHotelRepository();
        $this->reprice = $reprice ?? static fn (string $hotelId): ?float => $catalog->syncHotel('sphinx', $hotelId);
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public static function getModes(): array
    {
        return ['calendar_prices'];
    }

    #[\Override]
    public static function getDescription(): string
    {
        return 'Build per-date calendar from-prices for the booking engine';
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    #[\Override]
    public function execute(array $params = []): array
    {
        $daysAhead = max(1, TypeCoerce::toInt($params['days_ahead'] ?? CalendarPriceBuilder::DEFAULT_DAYS_AHEAD));
        $nights = max(1, TypeCoerce::toInt($params['nights'] ?? CalendarPriceBuilder::DEFAULT_NIGHTS));

        $sold = $this->hotels->getSoldHotelDestinations();
        $this->output(sprintf(
            'Calendar prices: %d hotel(s) with a product in %d destination(s), horizon %d day(s) x %d night(s)',
            count($sold),
            count(array_unique($sold)),
            $daysAhead,
            $nights,
        ));

        $built = $this->builder->build($sold, $daysAhead, $nights);

        foreach ($built['prices'] as $hotelId => $datePrices) {
            $this->hotels->saveCalendarPrices((string) $hotelId, $datePrices);
        }

        // The prices are stay totals: remember how many nights they cover, so
        // the hotel page's per-night "from" price divides by the right number
        // (SphinxIndicativePrice).
        if ($built['prices'] !== [] && function_exists('fn_set_storage_data')) {
            fn_set_storage_data(SphinxIndicativePrice::NIGHTS_STORAGE_KEY, (string) $nights);
        }

        // The hotels Sphinx has no fresh price for any more. Only when it
        // answered for every date: a hotel may have its price on the others.
        $cleared = [];
        if ($built['failed'] === []) {
            foreach ($this->hotels->getHotelIdsWithCalendarPrices() as $hotelId) {
                if (!isset($built['prices'][$hotelId])) {
                    $this->hotels->clearCalendarPrices($hotelId);
                    $cleared[] = $hotelId;
                }
            }
        }

        // The catalog price of every sold hotel's product: its indicative
        // nightly price (Travel Core's CatalogPrice, the same basis at every
        // supplier, so CS-Cart's sort by price compares like with like;
        // board 15) — after the nights above, which it divides by. All of
        // them: a live search's price may have come or got old meanwhile.
        $catalogPriced = 0;
        foreach (array_unique([...array_map(strval(...), array_keys($sold)), ...$cleared]) as $hotelId) {
            $catalogPriced += (($this->reprice)($hotelId) ?? 0.0) > 0 ? 1 : 0;
        }

        $priced = count($built['prices']);
        $this->output(sprintf(
            'Done: %d hotel(s) priced, %d without a price updated in the last %d hours; %d older price(s) left out, %d hotel(s) cleared, %d product(s) priced',
            $priced,
            count($sold) - $priced,
            SavedHotelOffers::MAX_AGE_HOURS,
            $built['outdated'],
            count($cleared),
            $catalogPriced,
        ));

        $result = [
            'success' => $built['failed'] === [],
            'stats' => [
                'synced' => $priced,
                'total' => count($sold),
                'outdated' => $built['outdated'],
                'cleared' => count($cleared),
                'failed' => count($built['failed']),
            ],
        ];
        if ($built['failed'] !== []) {
            $result['error'] = sprintf(
                'Sphinx did not give its saved prices for %d date(s), first %s: %s',
                count($built['failed']),
                $built['failed'][0],
                mb_substr($built['error'], 0, 200),
            );
        }

        return $result;
    }
}
