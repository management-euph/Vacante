<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }

    require_once dirname(__DIR__, 2) . '/Support/cart.php';
    require_once dirname(__DIR__, 3) . '/functions/booking_change.php';
    require_once dirname(__DIR__, 3) . '/functions/booking_sidebar.php';
    require_once dirname(__DIR__, 3) . '/functions/cart_card.php';
}

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions {

    use PHPUnit\Framework\Attributes\CoversNothing;
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\TravelCore\Contracts\HotelProductProviderInterface;
    use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
    use Tygh\Addons\TravelCore\Dto\Hotel\HotelSeoData;
    use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
    use Tygh\Addons\TravelCore\Tests\Support\BookingLines;
    use Tygh\Addons\TravelCore\Tests\Support\CartStub;

    /**
     * The booking card of a cart line as the templates ask for it
     * (functions/cart_card.php): what the store knows and the pure factory
     * cannot, the product's name, the hotel's record and the link that
     * changes the booking.
     */
    #[CoversNothing]
    final class CartBookingCardTest extends TestCase
    {
        private const int LINE = 3044526915;

        /** A picture already on the row, so that no product image is looked up. */
        private const array PICTURE = ['pair_id' => 5];

        /** @var array<array-key, mixed> */
        private array $session = [];

        protected function setUp(): void
        {
            $this->session = $_SESSION ?? [];
            CartStub::reset();
            CartStub::$names = [1201 => 'Admiral Hotel'];
            TravelProviderRegistry::reset();
            $_SESSION = ['cart' => ['products' => [
                self::LINE => BookingLines::novoton(),
                11 => BookingLines::product(),
                12 => BookingLines::balance(),
            ]]];
        }

        protected function tearDown(): void
        {
            $_SESSION = $this->session;
            CartStub::reset();
            TravelProviderRegistry::reset();
        }

        /**
         * A row of the checkout's order summary: CS-Cart leaves the line's
         * own extra (the booking) out of it.
         *
         * @param array<string, mixed> $more
         * @return array<string, mixed>
         */
        private static function row(array $more = []): array
        {
            return $more + ['product_id' => 1201, 'product' => 'Admiral Hotel', 'price' => 905.0, 'amount' => 1, 'main_pair' => self::PICTURE];
        }

        public function testTheCardOfACheckoutRowIsItsCartLinesBooking(): void
        {
            $card = \fn_travel_core_cart_booking_card(self::row(), self::LINE);

            self::assertIsArray($card['hotel']);
            self::assertSame('Admiral Hotel', $card['hotel']['name']);
            self::assertSame(self::PICTURE, $card['hotel']['image_pair']);
            self::assertSame([7, 2, 1], [$card['nights'], $card['adults'], $card['children']]);
            self::assertSame('Popescu Ion', $card['lead_guest'] ?? null);
        }

        /** The hotel page's name, whatever the row of this page carries; the supplier's "ADMIRAL" only when the product is gone. */
        public function testARowWithoutItsNameAsksTheProduct(): void
        {
            foreach (['', null, '<b></b>'] as $name) {
                $card = \fn_travel_core_cart_booking_card(self::row(['product' => $name]), self::LINE);
                self::assertSame('Admiral Hotel', $card['hotel']['name'] ?? null);
            }

            CartStub::$names = [];
            self::assertSame('ADMIRAL', \fn_travel_core_cart_booking_card(self::row(['product' => '']), self::LINE)['hotel']['name'] ?? null);
        }

        /** The owning provider's record gives the stars and the address; the name on it is the supplier's and is not shown. */
        public function testTheHotelsRecordGivesTheAddressUnderTheProductsName(): void
        {
            TravelProviderRegistry::register('novoton', 'Novoton', $this->createStub(ProviderNormalizerInterface::class));
            $provider = $this->createMock(HotelProductProviderInterface::class);
            $provider->expects(self::once())->method('resolveProduct')->with(1201, 'NOV-ADM')->willReturn(new HotelSeoData(
                hotelId: 'novoton_ADM',
                providerName: 'novoton',
                name: 'ADMIRAL',
                classification: 5,
                city: 'Golden Sands',
                region: 'Varna',
                country: 'Bulgaria',
                address: 'Str. Plajei 1',
            ));
            TravelProviderRegistry::setHotelProductProvider('novoton', $provider);

            $hotel = \fn_travel_core_cart_booking_card(self::row(['product_code' => 'NOV-ADM']), self::LINE)['hotel'] ?? null;

            self::assertIsArray($hotel);
            self::assertSame(['Admiral Hotel', 5, 'Golden Sands, Varna, Bulgaria'], [$hotel['name'], $hotel['stars'], $hotel['location']]);
            self::assertStringStartsWith('Admiral Hotel, Str. Plajei 1, ', $hotel['copy_text']);
            self::assertStringNotContainsString('ADMIRAL', $hotel['copy_text'] . $hotel['map_url']);
        }

        /** The link names the line, and only a booking in this visitor's cart has one. */
        public function testTheChangeLinkIsThereForABookingInTheCart(): void
        {
            self::assertSame('travel_change.start?cart_id=' . self::LINE, \fn_travel_core_cart_booking_card(self::row(), self::LINE)['change_url'] ?? null);
            self::assertSame('travel_change.start?cart_id=' . self::LINE, \fn_travel_core_cart_booking_card(self::row(), (string) self::LINE)['change_url'] ?? null);

            $saved = self::row(['extra' => BookingLines::novoton()['extra']]);
            foreach (['999', ''] as $cartId) {
                self::assertSame('', \fn_travel_core_cart_booking_card($saved, $cartId)['change_url'] ?? null, 'a booking read from somewhere else');
            }
        }

        public function testOtherLinesHaveNoCard(): void
        {
            foreach ([11 => ['product_id' => 55], 12 => ['product_id' => 1201], 999 => ['product_id' => 1201]] as $cartId => $row) {
                self::assertSame([], \fn_travel_core_cart_booking_card($row, $cartId));
            }
            self::assertSame([], \fn_travel_core_cart_booking_card(null));
        }
    }
}
