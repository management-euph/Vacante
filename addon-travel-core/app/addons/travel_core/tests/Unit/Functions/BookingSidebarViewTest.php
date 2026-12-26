<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }

    require_once dirname(__DIR__, 2) . '/Support/cart.php';
    require_once dirname(__DIR__, 3) . '/functions/booking_change.php';
    require_once dirname(__DIR__, 3) . '/functions/booking_sidebar.php';
}

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions {

    use PHPUnit\Framework\Attributes\CoversNothing;
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\TravelCore\Services\BookingChange;
    use Tygh\Addons\TravelCore\Tests\Support\BookingLines;
    use Tygh\Addons\TravelCore\Tests\Support\CartStub;
    use Tygh\Addons\TravelCore\ViewModels\BookingSidebarViewModel;

    /**
     * The booking pages' sidebar as every provider hands it over
     * (functions/booking_sidebar.php): the hotel under the store's name, its
     * address ready to copy, and, on the edit page of a booking in the cart,
     * the "Change your selection" that lets the new choice replace it.
     */
    #[CoversNothing]
    final class BookingSidebarViewTest extends TestCase
    {
        private const string LINE = '3044526915';

        /** The provider's own way back to the hotel page: the next booking joins the first. */
        private const string OWN_CHANGE_URL = 'products.view?product_id=1201&check_in=2027-07-10';

        /** @var array<array-key, mixed> */
        private array $session = [];

        protected function setUp(): void
        {
            $this->session = $_SESSION ?? [];
            CartStub::reset();
            CartStub::$names = [1201 => 'Admiral Hotel', 7105 => 'Paradis Hotel &amp; Spa', 3310 => '<b>Serenis Hotel</b> '];
            $_SESSION = ['auth' => ['user_id' => 7], 'cart' => ['products' => [
                (int) self::LINE => BookingLines::novoton(),
                11 => BookingLines::product(),
            ]]];
        }

        protected function tearDown(): void
        {
            $_SESSION = $this->session;
            CartStub::reset();
        }

        /** What Novoton's controller builds: the supplier's name, its own way back. */
        private static function sidebar(int $productId = 1201, string $name = 'ADMIRAL', string $location = 'Golden Sands, Varna, Bulgaria'): BookingSidebarViewModel
        {
            return new BookingSidebarViewModel(
                name: $name,
                stars: 4,
                locationLine: $location,
                mapUrl: 'https://maps.example/?q=ADMIRAL',
                checkIn: '10.07.2027',
                checkOut: '17.07.2027',
                nights: 7,
                adults: 2,
                children: 1,
                changeUrl: self::OWN_CHANGE_URL,
                productId: $productId,
                total: '905,00 €',
            );
        }

        // ── The product's name ─────────────────────────────────────────

        public function testAProductsNameIsPlainText(): void
        {
            self::assertSame('Admiral Hotel', \fn_travel_core_product_display_name(1201));
            self::assertSame('Admiral Hotel', \fn_travel_core_product_display_name('1201'), 'an id as a template row has it');
            self::assertSame('Paradis Hotel & Spa', \fn_travel_core_product_display_name(7105), 'its entities are read, as the template escapes the name itself');
            self::assertSame('Serenis Hotel', \fn_travel_core_product_display_name(3310), 'its markup is left out');
        }

        public function testNoProductHasNoName(): void
        {
            foreach ([0, '', null, -5, 'ADMIRAL', [1201]] as $productId) {
                self::assertSame('', \fn_travel_core_product_display_name($productId));
            }
            self::assertSame('', \fn_travel_core_product_display_name(999), 'a product that was deleted');
        }

        // ── The sidebar ────────────────────────────────────────────────

        /** "Admiral Hotel", as on the hotel page and in the cart, not the supplier's "ADMIRAL". */
        public function testTheHotelIsCalledByItsProductsName(): void
        {
            $view = \fn_travel_core_booking_sidebar_view(self::sidebar());

            self::assertSame('Admiral Hotel', $view['name']);
            self::assertSame('Admiral Hotel, Golden Sands, Varna, Bulgaria', $view['copy_text'], 'and copied with its address');
            self::assertSame('Golden Sands, Varna, Bulgaria', $view['location_line'], 'the address is shown without the name');
        }

        /** Everything else on the sidebar is the provider's, as its view model prepared it. */
        public function testNothingElseOfTheSidebarChanges(): void
        {
            $sidebar = self::sidebar();

            self::assertSame(
                array_diff_key($sidebar->toViewArray(), ['name' => 0]),
                array_diff_key(\fn_travel_core_booking_sidebar_view($sidebar), ['name' => 0, 'copy_text' => 0]),
            );
        }

        /** A trip without a product, or a product that was deleted: the name the provider gave. */
        public function testWithoutAProductTheProvidersNameStays(): void
        {
            foreach ([0, 999] as $productId) {
                $view = \fn_travel_core_booking_sidebar_view(self::sidebar($productId, 'Circuit Andaluzia', 'Spania'));

                self::assertSame('Circuit Andaluzia', $view['name']);
                self::assertSame('Circuit Andaluzia, Spania', $view['copy_text']);
            }
        }

        /** The name alone is not an address: with nothing to show there is nothing to copy. */
        public function testWithoutAnAddressThereIsNothingToCopy(): void
        {
            self::assertSame('', \fn_travel_core_booking_sidebar_view(self::sidebar(location: ''))['copy_text']);
        }

        // ── "Change your selection" ────────────────────────────────────

        public function testOnTheEditPageTheNewChoiceReplacesTheBooking(): void
        {
            $view = \fn_travel_core_booking_sidebar_view(self::sidebar(), self::LINE);

            self::assertSame('travel_change.start?cart_id=' . self::LINE, $view['change_url']);
            self::assertArrayNotHasKey(BookingChange::SESSION_KEY, $_SESSION, 'showing the link opens nothing');
        }

        /** A new booking's form has no line yet, and an edited one may have left the cart: the provider's own link stays. */
        public function testWithoutItsLineInTheCartTheProvidersOwnWayBackStays(): void
        {
            foreach (['', '999', '11'] as $cartId) {
                self::assertSame(self::OWN_CHANGE_URL, \fn_travel_core_booking_sidebar_view(self::sidebar(), $cartId)['change_url'], "cart id '{$cartId}'");
            }

            $_SESSION = [];
            self::assertSame(self::OWN_CHANGE_URL, \fn_travel_core_booking_sidebar_view(self::sidebar(), self::LINE)['change_url']);
        }
    }
}
