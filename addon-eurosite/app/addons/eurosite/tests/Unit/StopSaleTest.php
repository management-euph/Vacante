<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Services\DesignARates;
use Tygh\Addons\Eurosite\Services\OfferContextStore;

/**
 * Stop Sale (Availability Code="ST") is shown for information only. The
 * spec: "Nu trebuie sa permiteti incercarea de rezervare pe produsele Stop
 * Sale." The search used to offer a Book button on every offer; now a
 * stop-sale offer has no room card, and the cart refuses it.
 */
final class StopSaleTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\Tygh\Tygh::class)) {
            eval('namespace Tygh; final class Tygh { /** @var array<string, mixed> */ public static $app = []; }');
        }
    }

    protected function setUp(): void
    {
        \Tygh\Tygh::$app['session'] = new \ArrayObject();
    }

    /** @param list<array<string, string>> $rooms */
    private static function offer(string $code, string $text, string $variant, array $rooms = []): HotelOffer
    {
        return new HotelOffer(
            productCode: 'RO0099', productName: 'Condor', countryCode: 'RO', cityCode: 'ROMM', cityName: 'Mamaia',
            category: 4, class: 'Hotel', firstImage: '', latitude: '0', longitude: '0', currency: 'EUR',
            offerType: 'Normal', availability: $text, checkIn: '2026-10-24', checkOut: '2026-10-31',
            price: 100.0, gross: 110.0, net: 90.0, commission: 10.0, variantId: $variant, grila: 'Standard',
            rooms: $rooms,
            availabilityCode: HotelOffer::normalizeAvailability($code, $text),
        );
    }

    public function testTheCodeAttributeWinsAndTheTextIsTheFallback(): void
    {
        self::assertSame('IM', HotelOffer::normalizeAvailability('IM', 'Immediate'));
        self::assertSame('ST', HotelOffer::normalizeAvailability('st', 'whatever'));
        self::assertSame('OR', HotelOffer::normalizeAvailability('', 'OnRequest'));
        self::assertSame('ST', HotelOffer::normalizeAvailability('', 'Stop Sale'));
        self::assertSame('IM', HotelOffer::normalizeAvailability('', 'Immediate'));
        self::assertSame('', HotelOffer::normalizeAvailability('', ''));
    }

    public function testOnlyStopSaleIsUnbookable(): void
    {
        self::assertTrue(self::offer('IM', 'Immediate', 'a')->isBookable());
        self::assertTrue(self::offer('OR', 'OnRequest', 'b')->isBookable());
        self::assertTrue(self::offer('', '', 'c')->isBookable(), 'an offer that says nothing is not blocked');
        self::assertFalse(self::offer('ST', 'StopSale', 'd')->isBookable());
    }

    /** No key means booking_form and add_to_cart have nothing to act on. */
    public function testAStopSaleOfferGetsNoBookingKey(): void
    {
        $keys = OfferContextStore::remember(
            [self::offer('IM', 'Immediate', 'a'), self::offer('ST', 'StopSale', 'b'), self::offer('OR', 'OnRequest', 'c')],
            ['adults' => 2, 'children_ages' => []],
        );

        self::assertArrayHasKey(0, $keys);
        self::assertArrayNotHasKey(1, $keys);
        self::assertArrayHasKey(2, $keys);
        self::assertNull(OfferContextStore::get(OfferContextStore::keyFor(self::offer('ST', 'StopSale', 'b'))));
        self::assertSame('IM', OfferContextStore::get($keys[0])['availability_code'] ?? null);
    }

    public function testAStopSaleOfferHasNoRoomCardAndCannotBeAdded(): void
    {
        $rates = (new DesignARates(
            static fn (string $currency): float => 1.0,
            static fn (string $url): string => $url,
            '',
            292,
            'Fără masă',
        ))->rates([
            ['offer' => self::offer('IM', 'Immediate', 'a', [['code' => '40', 'name' => 'Double Room']]), 'key' => 'aa01'],
            ['offer' => self::offer('ST', 'StopSale', 'b', [['code' => '40', 'name' => 'Double Room']]), 'key' => 'aa02'],
        ]);
        self::assertSame(['eurosite_booking.booking_form?offer_key=aa01&return_product_id=292'], array_map(static fn ($rate): string => $rate->bookUrl, $rates), 'even with a key, stop sale gets no card');

        $cart = (string) file_get_contents(dirname(__DIR__, 2) . '/controllers/frontend/eurosite_booking/add_to_cart.php');
        self::assertStringContainsString("TypeCoerce::toString(\$snapshot['availability_code'] ?? '') === 'ST'", $cart);
    }
}
