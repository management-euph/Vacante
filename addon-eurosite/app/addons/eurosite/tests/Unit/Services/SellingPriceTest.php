<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Dto\PackageOffer;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\SellingPrice;
use Tygh\Addons\Eurosite\Tests\Support\Prices;

/**
 * What the shop sells a Eurosite price for: the net price plus the add-on's
 * commission, in whole units with Travel Core's "Round hotel prices", as
 * Novoton's; with Eurosite's own price kept beside it.
 */
#[CoversClass(SellingPrice::class)]
#[CoversClass(HotelOffer::class)]
#[CoversClass(PackageOffer::class)]
final class SellingPriceTest extends TestCase
{
    private const string ADDON = __DIR__ . '/../../..';

    /** @param array<string, mixed> $over */
    private static function offer(array $over = []): HotelOffer
    {
        return new HotelOffer(...($over + [
            'productCode' => 'RO0142', 'productName' => 'CONDOR', 'countryCode' => 'RO', 'cityCode' => 'ROMM', 'cityName' => 'Mamaia',
            'category' => 4, 'class' => 'Standard', 'firstImage' => 'http://img/1.jpg', 'latitude' => '44.25', 'longitude' => '28.62',
            'currency' => 'EUR', 'offerType' => 'Early Booking', 'availability' => 'Immediate', 'checkIn' => '2027-08-01', 'checkOut' => '2027-08-08',
            'price' => 392.0, 'gross' => 424.7, 'net' => 390.0, 'commission' => 2.0, 'variantId' => '1|7_8_9', 'grila' => 'G1',
            'rooms' => [['code' => '12', 'price' => '392']], 'meals' => [['code' => 'BB']], 'seriesId' => 'S1',
            'availabilityCode' => 'IM', 'priceNoRedd' => 500.0, 'offerDescription' => 'EB 20%',
        ]));
    }

    public function testTheCommissionIsAddedToEurositesPrice(): void
    {
        self::assertSame(424.93, Prices::with(8.4)->of(392.0), '392 + 8.4%');
        self::assertSame(425.0, Prices::with(8.4, true)->of(392.0), 'whole units with "Round hotel prices"');
        self::assertSame(392.0, Prices::net()->of(392.0), 'no commission: Eurosite\'s price');
        self::assertSame(392.4, Prices::net()->of(392.4));
        self::assertSame(392.0, Prices::with(0.0, true)->of(392.4), 'rounded without a commission too, as Novoton\'s');
    }

    public function testNothingToSellStaysNothing(): void
    {
        self::assertSame(0.0, Prices::with(10.0, true)->of(0.0));
        self::assertSame(-5.0, Prices::with(10.0)->of(-5.0));
        self::assertSame(0.3, Prices::with(10.0, true)->of(0.3), 'whole units never make it free');
    }

    public function testAnOfferKeepsEurositesPriceBesideItsOwn(): void
    {
        $sold = Prices::with(10.0)->offer(self::offer());

        self::assertSame([431.2, 392.0], [$sold->price, $sold->supplierPrice]);
        self::assertSame(392.0, self::offer()->supplierPrice, 'as Eurosite answered it: its own price');
        // The struck-through price moves with it: 500 gross at 431.20 / 424.70.
        self::assertEqualsWithDelta(507.65, $sold->oldPrice(), 0.01);
    }

    /** The commission is on Eurosite's price each time, so an offer cannot collect it twice. */
    public function testAnOfferSoldTwiceHasTheCommissionOnce(): void
    {
        $prices = Prices::with(10.0);

        self::assertEquals($prices->offer(self::offer()), $prices->offer($prices->offer(self::offer())));
    }

    /** soldAt() copies the offer by hand: every property but the price must come along. */
    public function testNothingButThePriceChanges(): void
    {
        $before = get_object_vars(self::offer());
        $after = get_object_vars(Prices::with(10.0)->offer(self::offer()));

        self::assertSame(array_keys($before), array_keys($after));
        self::assertSame(['price'], array_keys(array_filter($after, static fn (mixed $v, string $k): bool => $v !== $before[$k], ARRAY_FILTER_USE_BOTH)));
        self::assertCount(28, $before, 'a property added to HotelOffer goes into soldAt() and this offer');
        foreach ($before as $name => $value) {
            self::assertNotEmpty($value, $name . ': give it a value here, or a lost one would not show');
        }
    }

    public function testEveryOfferOfAnAnswerIsSold(): void
    {
        $sold = Prices::with(10.0)->offers([self::offer(), self::offer(['price' => 100.0])]);

        self::assertSame([431.2, 110.0], array_column($sold, 'price'));
        self::assertSame([392.0, 100.0], array_column($sold, 'supplierPrice'));
        self::assertSame([], Prices::with(10.0)->offers([]));
    }

    public function testAPackageKeepsEverythingButItsPrice(): void
    {
        $services = [['type' => '7', 'code' => '5', 'name' => 'Transport Avion OTOPENI - ANTALYA']];
        $package = new PackageOffer(self::offer(), '4', 'EU', $services, true, false);

        [$sold] = Prices::with(10.0)->packages([$package]);

        self::assertSame([431.2, 392.0], [$sold->hotel->price, $sold->hotel->supplierPrice]);
        self::assertSame(['4', 'EU', $services, true, false], [$sold->packageId, $sold->tourOpCode, $sold->services, $sold->acceptRemarks, $sold->visible]);
    }

    /** A percentage is a share of what the guest pays; an amount is a part of Eurosite's price. */
    public function testCancellationFeesAreWhatTheGuestOwes(): void
    {
        $fees = [
            ['type' => 'cancellation', 'from_date' => '2027-03-31', 'to_date' => '2027-05-29', 'value' => 50.0, 'is_percent' => true],
            ['type' => 'cancellation', 'from_date' => '2027-05-30', 'to_date' => '', 'value' => 392.0, 'is_percent' => false],
            ['type' => 'cancellation', 'from_date' => '', 'to_date' => '2027-03-30', 'value' => 0.0, 'is_percent' => false],
        ];

        self::assertSame([50.0, 431.2, 0.0], array_column(Prices::with(10.0)->fees($fees), 'value'));
        self::assertSame($fees, Prices::net()->fees($fees));
        self::assertSame([], Prices::with(10.0)->fees([]));
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[DataProvider('storeCommissions')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheStoresCommissionAndRoundingAreUsed(array $settings, string $round, float $commission, float $price): void
    {
        $GLOBALS['eurosite_test_registry'] = ['addons.eurosite' => $settings, 'addons.travel_core.round_prices' => $round];
        eval('namespace Tygh; class Registry { public static function get($k) { return $GLOBALS["eurosite_test_registry"][$k] ?? null; } }');
        ConfigProvider::resetSettingsCache();

        self::assertSame($commission, ConfigProvider::getCommission());
        self::assertSame($price, SellingPrice::forStore()->of(392.0));
    }

    /** @return iterable<string, array{array<string, mixed>, string, float, float}> */
    public static function storeCommissions(): iterable
    {
        yield 'a store that never set it' => [[], 'N', 0.0, 392.0];
        yield 'an emptied field' => [['commission' => ''], 'N', 0.0, 392.0];
        yield 'a number' => [['commission' => '10'], 'N', 10.0, 431.2];
        yield 'whole units' => [['commission' => '8.4'], 'Y', 8.4, 425.0];
        yield 'a decimal comma' => [['commission' => '8,4'], 'N', 8.4, 424.93];
        yield 'with its sign' => [['commission' => ' 8.4 % '], 'N', 8.4, 424.93];
        yield 'below zero is none' => [['commission' => '-5'], 'N', 0.0, 392.0];
        yield 'text is none' => [['commission' => 'zece'], 'N', 0.0, 392.0];
    }

    // ── Where the prices are made ───────────────────────────────────────

    /**
     * Every place that asks Eurosite for a price makes it the shop's before
     * a page, the cart or a token sees it.
     */
    public function testEveryPageSellsWithTheCommission(): void
    {
        $read = static fn (string $file): string => (string) file_get_contents(self::ADDON . '/controllers/frontend/eurosite_booking/' . $file);

        $search = $read('search.php');
        self::assertStringContainsString('foreach (SellingPrice::forStore()->offers($hotelOffers) as $offer) {', $search);
        self::assertGreaterThan(
            strpos($search, 'searchFound('),
            strpos($search, 'SellingPrice::forStore()'),
            'the hotel list keeps Eurosite\'s own price: it is recorded before the commission',
        );
        self::assertLessThan(strpos($search, 'OfferContextStore::remember('), strpos($search, 'SellingPrice::forStore()'), 'what is remembered is what the guest pays');
        foreach (['offer_terms.php', 'booking_form.php'] as $file) {
            self::assertStringContainsString('SellingPrice::forStore()->fees(Container::getApi()->getItemFees(', $read($file), $file);
        }
        self::assertStringContainsString('SellingPrice::forStore()', $read('package_quote.php'));
        self::assertStringContainsString('$prices->fees(Container::getApi()->getItemFees(', $read('package_booking_form.php'));

        // Nobody else asks for them: a new caller has to sell them too.
        $callers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ADDON . '/controllers/frontend', \FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            if (preg_match('/->(searchHotels|searchPackages|getItemFees|getHotelServicePrices)\(/', (string) file_get_contents($file->getPathname())) === 1) {
                $callers[] = $file->getFilename();
            }
        }
        sort($callers);
        self::assertSame(['booking_form.php', 'offer_terms.php', 'package_booking_form.php', 'search.php'], $callers);
    }

    public function testTheCartsBookingKeepsBothPrices(): void
    {
        $cart = (string) file_get_contents(self::ADDON . '/controllers/frontend/eurosite_booking/add_to_cart.php');

        self::assertMatchesRegularExpression('/\'base_price\'\s+=> TypeCoerce::toFloat\(\$snapshot\[\'supplier_price\'\] \?\? \$snapshot\[\'price\'\]\),/', $cart, 'what Eurosite charges');
        self::assertMatchesRegularExpression('/\'total_price\'\s+=> TypeCoerce::toFloat\(\$snapshot\[\'price\'\]\),/', $cart, 'what the guest pays');
    }
}
