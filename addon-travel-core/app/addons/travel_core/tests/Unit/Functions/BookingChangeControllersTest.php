<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }
    if (!defined('CONTROLLER_STATUS_REDIRECT')) {
        define('CONTROLLER_STATUS_REDIRECT', 'redirect');
    }
    if (!defined('CONTROLLER_STATUS_NO_PAGE')) {
        define('CONTROLLER_STATUS_NO_PAGE', 'no_page');
    }

    require_once dirname(__DIR__, 2) . '/Support/cart.php';
    require_once dirname(__DIR__, 3) . '/functions/booking_change.php';
}

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions {

    use PHPUnit\Framework\Attributes\CoversNothing;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\TravelCore\Services\BookingChange;
    use Tygh\Addons\TravelCore\Tests\Support\BookingLines;
    use Tygh\Addons\TravelCore\Tests\Support\CartStub;

    /**
     * The controllers of a booking being changed: travel_change opens and
     * ends it, and the store's own cart and checkout pages end it when the
     * guest comes back without another choice. None of them touches the cart.
     */
    #[CoversNothing]
    final class BookingChangeControllersTest extends TestCase
    {
        private const string LINE = '3044526915';

        /** @var array{session: array<array-key, mixed>, request: array<array-key, mixed>, server: array<array-key, mixed>} */
        private array $before = ['session' => [], 'request' => [], 'server' => []];

        protected function setUp(): void
        {
            $this->before = ['session' => $_SESSION ?? [], 'request' => $_REQUEST, 'server' => $_SERVER];
            CartStub::reset();
            $_SESSION = ['auth' => ['user_id' => 7], 'cart' => self::cart()];
        }

        protected function tearDown(): void
        {
            $_SESSION = $this->before['session'];
            $_REQUEST = $this->before['request'];
            $_SERVER = $this->before['server'];
            CartStub::reset();
        }

        /** @return array<string, mixed> */
        private static function cart(): array
        {
            return ['products' => [(int) self::LINE => BookingLines::novoton(), 11 => BookingLines::product()]];
        }

        /**
         * A storefront controller as CS-Cart runs it: included, with its $mode.
         *
         * @param array<string, mixed> $request
         */
        private static function dispatch(string $controller, string $mode, string $method = 'GET', array $request = []): mixed
        {
            $_SERVER['REQUEST_METHOD'] = $method;
            $_REQUEST = $request;
            $path = dirname(__DIR__, 3) . '/controllers/frontend/' . $controller . '.php';

            $answer = (static function (string $mode) use ($path): mixed {
                return include $path;
            })($mode);

            self::assertSame(self::cart(), $_SESSION['cart'], 'the booking stays in the cart, as it was');
            self::assertSame([[], []], [CartStub::$calls, CartStub::$notices], 'nothing is worked out, saved or said');

            return $answer;
        }

        private static function openChange(): void
        {
            self::assertNotSame('', \fn_travel_core_booking_change_start(self::LINE));
        }

        private static function changeIsOpen(): bool
        {
            return isset($_SESSION[BookingChange::SESSION_KEY]);
        }

        // ── travel_change ──────────────────────────────────────────────

        /** The link of the card and the edit page, followed as it is printed. */
        public function testTheLinkOpensTheChangeAndTheHotelPage(): void
        {
            [$dispatch, $query] = explode('?', \fn_travel_core_booking_change_url(self::LINE));
            parse_str($query, $request);
            [$controller, $mode] = explode('.', $dispatch);
            self::assertFileExists(dirname(__DIR__, 3) . '/controllers/frontend/' . $controller . '.php');

            self::assertSame(
                [CONTROLLER_STATUS_REDIRECT, BookingChange::returnUrl(BookingLines::novoton())],
                self::dispatch($controller, $mode, request: $request),
            );
            self::assertTrue(self::changeIsOpen());
        }

        /** @return array<string, array{array<string, mixed>}> */
        public static function linksToNothing(): array
        {
            return [
                'the booking left the cart since' => [['cart_id' => '999']],
                'a line that is no booking' => [['cart_id' => '11']],
                'no line named' => [[]],
                'a list instead of a line' => [['cart_id' => [self::LINE]]],
            ];
        }

        /**
         * An old link shows the cart as it is now, and no error page.
         *
         * @param array<string, mixed> $request
         */
        #[DataProvider('linksToNothing')]
        public function testALinkToNoBookingGoesToTheCart(array $request): void
        {
            self::assertSame([CONTROLLER_STATUS_REDIRECT, 'checkout.cart'], self::dispatch('travel_change', 'start', request: $request));
            self::assertFalse(self::changeIsOpen());
        }

        /** "Back to payment" in the hotel page's note: where the guest came from, with the booking they had. */
        public function testKeepingTheBookingEndsTheChange(): void
        {
            self::openChange();
            [$controller, $mode] = explode('.', BookingChange::KEEP);

            self::assertSame([CONTROLLER_STATUS_REDIRECT, 'checkout.checkout'], self::dispatch($controller, $mode));
            self::assertFalse(self::changeIsOpen());

            self::assertSame([CONTROLLER_STATUS_REDIRECT, 'checkout.checkout'], self::dispatch($controller, $mode), 'pressed again');
        }

        public function testAnyOtherAddressIsNoPage(): void
        {
            self::openChange();

            foreach (['', 'manage', 'end'] as $mode) {
                self::assertSame([CONTROLLER_STATUS_NO_PAGE], self::dispatch('travel_change', $mode));
            }
            self::assertTrue(self::changeIsOpen(), 'and it ends nothing');
        }

        // ── The store's cart and checkout pages ────────────────────────

        /** The thank-you page too: the booking is an order by then, and a new one is another. */
        public function testOpeningTheCartTheCheckoutOrTheThankYouPageEndsTheChange(): void
        {
            foreach (['cart', 'checkout', 'complete'] as $page) {
                self::openChange();

                self::dispatch('checkout.pre', $page);

                self::assertFalse(self::changeIsOpen(), $page);
            }
            self::dispatch('checkout.pre', 'checkout');
            self::assertFalse(self::changeIsOpen(), 'with no change open the page is the store\'s own');
        }

        /** @return array<string, array{string, string}> */
        public static function otherRequests(): array
        {
            return [
                'the checkout posting a step' => ['POST', 'checkout'],
                'the cart posting new amounts' => ['POST', 'cart'],
                'a product added' => ['POST', 'add'],
                'a line removed by its link' => ['GET', 'delete'],
                'the mini-cart' => ['GET', 'cart_status'],
            ];
        }

        /** Only a page the guest opened says they came back: the rest of the store's checkout runs as if this were not here. */
        #[DataProvider('otherRequests')]
        public function testOtherRequestsOfTheCheckoutLeaveTheChangeOpen(string $method, string $mode): void
        {
            self::openChange();

            self::dispatch('checkout.pre', $mode, $method);

            self::assertTrue(self::changeIsOpen());
        }

        /** The checkout reloads its blocks in the background with the page's own address. */
        #[RunInSeparateProcess]
        public function testABackgroundReloadLeavesTheChangeOpen(): void
        {
            define('AJAX_REQUEST', true);
            self::openChange();

            foreach (['cart', 'checkout', 'complete'] as $page) {
                self::dispatch('checkout.pre', $page);
            }

            self::assertTrue(self::changeIsOpen());
        }
    }
}
