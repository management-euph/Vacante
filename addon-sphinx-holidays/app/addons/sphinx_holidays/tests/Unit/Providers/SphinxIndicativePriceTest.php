<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Providers\SphinxIndicativePrice;
use Tygh\Addons\SphinxHolidays\Services\CalendarPriceBuilder;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;

/**
 * Sphinx's "de la X / noapte" on the hotel page: the cheapest stored stay
 * (calendar_prices cron: per check-in date, N nights, two adults, the
 * offer's own currency) priced for the store, then divided by N. What a
 * live search found for a date goes before the stored price.
 */
final class SphinxIndicativePriceTest extends TestCase
{
    public function testCheapestStayPricedForTheStoreThenSplitIntoNights(): void
    {
        $calendar = json_encode([
            date('Y-m-d', strtotime('-2 days')) => self::stored(300.0),   // past: ignored
            date('Y-m-d', strtotime('+5 days')) => self::stored(840.0),
            date('Y-m-d', strtotime('+12 days')) => self::stored(700.0),
        ]);
        $priced = [];
        $source = new SphinxIndicativePrice(
            static fn (string $hotelId): string => $hotelId === '3612' ? (string) $calendar : '',
            static function (float $stay, string $currency) use (&$priced): float {
                $priced[] = [$stay, $currency];

                return $stay * 1.1; // commission + conversion stand-in
            },
            static fn (): int => 7,
        );

        self::assertSame('sphinx', $source->provider());
        self::assertEqualsWithDelta(110.0, $source->nightlyFromPrice('3612'), 0.0001);
        self::assertSame([[700.0, 'EUR']], $priced, 'only the cheapest stay is priced');
    }

    public function testStaysInTwoCurrenciesAreComparedInTheStoresOwn(): void
    {
        $source = self::source([
            date('Y-m-d', strtotime('+5 days')) => self::stored(700.0),
            date('Y-m-d', strtotime('+6 days')) => self::stored(2500.0, 'RON'),
            date('Y-m-d', strtotime('+7 days')) => self::stored(10.0, 'XXX'),
        ]);

        // 2500 RON is 500 EUR; the store does not have XXX.
        self::assertEqualsWithDelta(500 / 7, $source->nightlyFromPrice('1'), 0.0001);
        self::assertEqualsWithDelta([100.0, 500 / 7], array_values($source->nightlyCalendar('1')), 0.0001);
    }

    public function testALiveSearchsPriceGoesBeforeTheStoredOne(): void
    {
        $day = static fn (int $days): string => date('Y-m-d', strtotime("+{$days} days"));
        $asked = [];
        $source = new SphinxIndicativePrice(
            static fn (string $hotelId): string => (string) json_encode([$day(5) => self::stored(3810.0), $day(6) => self::stored(700.0), $day(8) => self::stored(1400.0)]),
            static fn (float $stay, string $currency): float => $stay,
            static fn (): int => 7,
            static function (string $hotelId, int $nights) use (&$asked, $day): array {
                $asked[] = [$hotelId, $nights];

                // Dearer rooms saved for the 5th; none left on the 6th; the 7th was never saved.
                return [$day(5) => ['price' => 1260.0, 'currency' => 'EUR'], $day(6) => ['price' => 0.0, 'currency' => ''], $day(7) => ['price' => 910.0, 'currency' => 'EUR']];
            },
        );

        self::assertSame([$day(5) => 180.0, $day(7) => 130.0, $day(8) => 200.0], $source->nightlyCalendar('3615'));
        self::assertSame(130.0, $source->nightlyFromPrice('3615'), 'not the 700 of the date without a room');
        self::assertSame(['3615', 7], $asked[0]);
    }

    public function testAPriceSphinxUpdatedTooLongAgoIsNotShown(): void
    {
        $soon = date('Y-m-d', strtotime('+5 days'));
        $later = date('Y-m-d', strtotime('+6 days'));
        $source = self::source([
            $soon => self::stored(100.0, 'EUR', '-' . (SavedHotelOffers::MAX_AGE_HOURS + 1) . ' hours'),
            $later => self::stored(700.0, 'EUR', '-' . (SavedHotelOffers::MAX_AGE_HOURS - 1) . ' hours'),
        ]);

        self::assertEqualsWithDelta(100.0, $source->nightlyFromPrice('1'), 0.0001);
        self::assertSame([$later], array_keys($source->nightlyCalendar('1')));
        self::assertNull(self::source([$soon => 840.0])->nightlyFromPrice('1'), 'a price stored without its age, as before');
    }

    public function testTheCalendarShowsEachStayAsAPricePerNight(): void
    {
        $soon = date('Y-m-d', strtotime('+5 days'));
        $later = date('Y-m-d', strtotime('+12 days'));
        $calendar = self::source([$soon => self::stored(840.0), $later => self::stored(700.0), '2000-01-01' => self::stored(10.0)])
            ->nightlyCalendar('3612');

        self::assertSame([$soon, $later], array_keys($calendar));
        self::assertEqualsWithDelta(120.0, $calendar[$soon], 0.0001);
        self::assertEqualsWithDelta(100.0, $calendar[$later], 0.0001);
    }

    public function testNoPriceWithoutAStoredCalendar(): void
    {
        $source = new SphinxIndicativePrice(
            static fn (string $hotelId): string => $hotelId === 'broken' ? '{not json' : '',
            static fn (float $stay): float => $stay,
            static fn (): int => 7,
        );

        self::assertNull($source->nightlyFromPrice('1'));
        self::assertNull($source->nightlyFromPrice('broken'));
        self::assertNull($source->nightlyFromPrice(''));
        self::assertSame([], $source->nightlyCalendar('broken'));
    }

    public function testNightsDefaultToTheCronDefaultUntilARunRecordsThem(): void
    {
        // No CS-Cart storage in unit tests: the cron's default applies.
        self::assertSame(CalendarPriceBuilder::DEFAULT_NIGHTS, SphinxIndicativePrice::storedNights());

        $cron = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Cron/Commands/CalendarPricesCommand.php');
        self::assertStringContainsString(
            'fn_set_storage_data(SphinxIndicativePrice::NIGHTS_STORAGE_KEY, (string) $nights);',
            $cron,
            'each calendar run records the nights its stays cover',
        );
    }

    /** @return array{price: float, currency: string, updated_at: string} */
    private static function stored(float $price, string $currency = 'EUR', string $updated = '-1 hour'): array
    {
        return ['price' => $price, 'currency' => $currency, 'updated_at' => date('Y-m-d H:i:s', (int) strtotime($updated))];
    }

    /**
     * A store in EUR, with RON at 5 and no commission; every hotel has $calendar.
     *
     * @param array<string, mixed> $calendar
     */
    private static function source(array $calendar): SphinxIndicativePrice
    {
        return new SphinxIndicativePrice(
            static fn (string $hotelId): string => (string) json_encode($calendar),
            static fn (float $stay, string $currency): float => match ($currency) {
                'EUR' => $stay,
                'RON' => $stay / 5,
                default => 0.0,
            },
            static fn (): int => 7,
        );
    }
}
