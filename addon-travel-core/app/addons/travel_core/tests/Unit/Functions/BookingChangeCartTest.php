<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }

    require_once dirname(__DIR__, 2) . '/Support/cart.php';
    require_once dirname(__DIR__, 3) . '/functions/booking_change.php';
}

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions {

    use PHPUnit\Framework\Attributes\CoversNothing;
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\TravelCore\Results\RateOffer;
    use Tygh\Addons\TravelCore\Results\RoomResultsBuilder;
    use Tygh\Addons\TravelCore\Services\BookingChange;
    use Tygh\Addons\TravelCore\Services\MoneyFormatter;
    use Tygh\Addons\TravelCore\Tests\Support\BookingLines;
    use Tygh\Addons\TravelCore\Tests\Support\CartStub;

    /**
     * Changing a booking, on the session's own cart (functions/booking_change.php):
     * the guest opens a change, chooses on the hotel page, the provider puts
     * the new line in the cart, and fn_travel_core_booking_added() lets it
     * take the old one's place. What may never happen: a booking lost
     * without another in its place, or one replaced the guest did not ask
     * to change.
     */
    #[CoversNothing]
    final class BookingChangeCartTest extends TestCase
    {
        /** The line being changed: Novoton's, under its numeric cart id. */
        private const int OLD = 3044526915;

        /** Where the next booking lands when its cart id is another. */
        private const int NEW = 1187203345;

        private const int PRODUCT = 11;

        private const string ADDED = 'Your booking was added to the cart.';

        /** @var array<array-key, mixed> */
        private array $session = [];

        protected function setUp(): void
        {
            $this->session = $_SESSION ?? [];
            CartStub::reset();
            $_SESSION = [
                'auth' => ['user_id' => 7],
                'cart' => ['products' => [self::OLD => BookingLines::novoton(), self::PRODUCT => BookingLines::product()], 'total' => 917.0],
            ];
        }

        protected function tearDown(): void
        {
            $_SESSION = $this->session;
            CartStub::reset();
        }

        /** "Change your selection" on the old line. */
        private static function openChange(): void
        {
            self::assertNotSame('', \fn_travel_core_booking_change_start((string) self::OLD));
        }

        /**
         * What every provider's add-to-cart does before it reports: the line
         * in the live cart, the cart worked out and saved. Only what happens
         * after that is looked at.
         *
         * @param array<string, mixed> $line
         */
        private static function addLine(int $cartId, array $line): void
        {
            $_SESSION['cart']['products'][$cartId] = $line;
            \fn_calculate_cart_content($_SESSION['cart'], $_SESSION['auth'], 'S', true, 'F', true);
            \fn_save_cart_content($_SESSION['cart'], 7);
            CartStub::reset();
        }

        /** @return list<int|string> the cart ids in the session's cart */
        private static function cartIds(): array
        {
            return array_keys($_SESSION['cart']['products']);
        }

        private static function changeIsOpen(): bool
        {
            return isset($_SESSION[BookingChange::SESSION_KEY]);
        }

        // ── The new booking takes the old one's place ──────────────────

        public function testABookingAtAnotherHotelTakesTheOldOnesPlace(): void
        {
            self::openChange();
            self::assertSame([self::OLD, self::PRODUCT], self::cartIds(), 'the booking stays in the cart while the guest looks');
            self::assertSame([[], []], [CartStub::$calls, CartStub::$notices], 'and nothing is worked out, saved or said');

            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::PRODUCT, self::NEW], self::cartIds(), 'the old line is gone, the rest of the cart is not');
            self::assertSame(
                [
                    ['call' => 'delete', 'lines' => [(string) self::PRODUCT, (string) self::NEW], 'user_id' => 0],
                    ['call' => 'calculate', 'lines' => [(string) self::PRODUCT, (string) self::NEW], 'user_id' => 7],
                    ['call' => 'save', 'lines' => [(string) self::PRODUCT, (string) self::NEW], 'user_id' => 7],
                ],
                CartStub::$calls,
                'taken out the store\'s way, then worked out and saved once more without it',
            );
            self::assertSame(652.0, $_SESSION['cart']['total'], 'the session has the cart as it was worked out: 640 + 12');
            self::assertSame([['N', 'notice', 'travel_core.booking_changed']], CartStub::$notices, 'one notice: changed, not added');
            self::assertFalse(self::changeIsOpen());
        }

        /**
         * The store holds each line a second time, in the group it delivers
         * it with: the old booking must not stay behind in one.
         */
        public function testTheOldLineLeavesTheStoresDeliveryGroupsToo(): void
        {
            self::openChange();
            self::addLine(self::NEW, BookingLines::sphinx());
            $lines = $_SESSION['cart']['products'];
            $_SESSION['cart']['product_groups'] = [
                ['company_id' => 1, 'products' => array_intersect_key($lines, [self::OLD => 0, self::NEW => 0])],
                ['company_id' => 2, 'products' => array_intersect_key($lines, [self::PRODUCT => 0])],
            ];

            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::PRODUCT, self::NEW], self::cartIds());
            self::assertSame(
                [[self::NEW], [self::PRODUCT]],
                array_map(static fn (array $group): array => array_keys($group['products']), $_SESSION['cart']['product_groups']),
            );
        }

        /** Eurosite's lines have a number each, so another room of the same hotel is another line too. */
        public function testAnotherRoomOfAEurositeHotelTakesTheOldOnesPlace(): void
        {
            $_SESSION['cart']['products'] = [44021 => BookingLines::eurosite()];
            self::assertNotSame('', \fn_travel_core_booking_change_start('44021'));

            self::addLine(44022, BookingLines::eurosite(['eurosite_booking_id' => 32, 'booking_id' => 32, 'room_name' => 'Suite'], ['price' => 990.0]));
            \fn_travel_core_booking_added('44022', self::ADDED);

            self::assertSame([44022], self::cartIds());
            self::assertSame(['delete', 'calculate', 'save'], array_column(CartStub::$calls, 'call'));
            self::assertSame([['N', 'notice', 'travel_core.booking_changed']], CartStub::$notices);
        }

        /** Another room of the same hotel, at Novoton and Sphinx, has the same cart id: it is in the old one's place already. */
        public function testOnTheSameLineNothingIsRemovedAndTheNoticeIsTheSame(): void
        {
            self::openChange();

            self::addLine(self::OLD, BookingLines::novoton(['novoton_booking_id' => 58, 'room_name' => 'DBL 2+1 DELUXE SEA SIDE'], ['price' => 965.0]));
            \fn_travel_core_booking_added((string) self::OLD, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT], self::cartIds());
            self::assertSame(58, $_SESSION['cart']['products'][self::OLD]['extra']['novoton_booking_id']);
            self::assertSame([], CartStub::$calls, 'the provider has worked it out and saved it');
            self::assertSame([['N', 'notice', 'travel_core.booking_changed']], CartStub::$notices);
            self::assertFalse(self::changeIsOpen());
        }

        /** Once changed, the next booking is one more: the change was answered, and is not open any longer. */
        public function testTheBookingAfterTheChangeIsAdded(): void
        {
            self::openChange();
            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);
            CartStub::reset();

            self::addLine(44021, BookingLines::eurosite());
            \fn_travel_core_booking_added('44021', self::ADDED);

            self::assertSame([self::PRODUCT, self::NEW, 44021], self::cartIds());
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
        }

        // ── Two browser tabs, each changing a booking ──────────────────

        /** Novoton's booking changed in one tab and Eurosite's in another; the last one opened is Eurosite's. */
        private static function openTwoChanges(): void
        {
            $_SESSION['cart']['products'][44021] = BookingLines::eurosite();
            self::openChange();
            self::assertNotSame('', \fn_travel_core_booking_change_start('44021'));
        }

        /** Chosen anew at the first hotel, on the line it had: the other tab's booking is not the one given up. */
        public function testOfTwoChangesTheOneOnTheNewLineIsAnswered(): void
        {
            self::openTwoChanges();

            self::addLine(self::OLD, BookingLines::novoton(['novoton_booking_id' => 58], ['price' => 965.0]));
            \fn_travel_core_booking_added((string) self::OLD, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT, 44021], self::cartIds());
            self::assertSame(BookingLines::eurosite(), $_SESSION['cart']['products'][44021]);
            self::assertSame([], CartStub::$calls);
            self::assertSame([['N', 'notice', 'travel_core.booking_changed']], CartStub::$notices);
        }

        /** Chosen anew at the hotel whose lines have a number each: that hotel's booking leaves, whichever tab was opened last. */
        public function testOfTwoChangesTheOneAtTheSameHotelIsAnswered(): void
        {
            foreach ([['44021', (string) self::OLD], [(string) self::OLD, '44021']] as $order) {
                $_SESSION['cart']['products'] = [self::OLD => BookingLines::novoton(), 44021 => BookingLines::eurosite()];
                foreach ($order as $cartId) {
                    self::assertNotSame('', \fn_travel_core_booking_change_start($cartId));
                }

                self::addLine(44022, BookingLines::eurosite(['eurosite_booking_id' => 33, 'room_name' => 'Suite'], ['price' => 990.0]));
                \fn_travel_core_booking_added('44022', self::ADDED);

                self::assertSame([self::OLD, 44022], self::cartIds());
                self::assertSame([['N', 'notice', 'travel_core.booking_changed']], CartStub::$notices);
            }
        }

        /** A third hotel: nothing says which of the two it is for, so both stay and the guest takes one out. */
        public function testOfTwoChangesAThirdHotelAnswersNone(): void
        {
            self::openTwoChanges();

            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT, 44021, self::NEW], self::cartIds());
            self::assertSame([], CartStub::$calls);
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
        }

        /**
         * One change open, and the guest books anew at the hotel of another
         * booking in the cart: the store has put it in that one's place, and
         * one choice gives up one booking.
         */
        public function testAChoiceThatTookAnotherBookingsPlaceLeavesTheOneBeingChanged(): void
        {
            $_SESSION['cart']['products'][self::NEW] = BookingLines::sphinx();
            self::openChange();

            self::addLine(self::NEW, BookingLines::sphinx(['travel_booking_id' => 920, 'room_name' => 'Family Room'], ['price' => 880.0]));
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT, self::NEW], self::cartIds());
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
        }

        /** A visitor without an account, or a session that lost its login: the cart is saved for nobody in particular. */
        public function testAVisitorsCartIsSavedWithoutAnAccount(): void
        {
            foreach ([['user_id' => 0], null] as $auth) {
                $_SESSION['auth'] = $auth;
                $_SESSION['cart']['products'] = [self::OLD => BookingLines::novoton()];
                self::openChange();
                $_SESSION['cart']['products'][self::NEW] = BookingLines::sphinx();
                CartStub::reset();

                \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

                self::assertSame([self::NEW], self::cartIds());
                self::assertSame(
                    [['delete', 0], ['calculate', 0], ['save', 0]],
                    array_map(static fn (array $call): array => [$call['call'], $call['user_id']], CartStub::$calls),
                );
            }
        }

        // ── Nothing is replaced ────────────────────────────────────────

        public function testWithoutAChangeTheProvidersOwnNoticeIsShown(): void
        {
            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT, self::NEW], self::cartIds(), 'a second booking joins the first');
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
            self::assertSame([], CartStub::$calls);
        }

        /**
         * The store would not sell the new one (its product is disabled, say)
         * and dropped the line: the guest keeps the booking they had, and the
         * change stays open for another choice.
         */
        public function testALineTheStoreDroppedReplacesNothing(): void
        {
            self::openChange();

            self::assertFalse(\fn_travel_core_booking_change_finish((string) self::NEW));
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT], self::cartIds());
            self::assertSame([], CartStub::$calls);
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
            self::assertTrue(self::changeIsOpen());
            self::assertSame(BookingLines::novoton(), \fn_travel_core_booking_change_line());
        }

        /** The guest who comes back after two hours adds a booking. */
        public function testAnOldChangeReplacesNothing(): void
        {
            self::openChange();
            $_SESSION[BookingChange::SESSION_KEY][0]['started_at'] = time() - BookingChange::MAX_AGE - 1;

            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT, self::NEW], self::cartIds());
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
        }

        /** The old booking left the cart in another tab: there is nothing to replace, so the new one is added. */
        public function testABookingAlreadyRemovedIsNotReplaced(): void
        {
            self::openChange();
            unset($_SESSION['cart']['products'][self::OLD]);

            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::PRODUCT, self::NEW], self::cartIds());
            self::assertSame([], CartStub::$calls);
            self::assertSame([['N', 'notice', self::ADDED]], CartStub::$notices);
        }

        /** "Back to payment", or the cart opened without choosing: the next booking is added. */
        public function testAChangeThatEndedReplacesNothing(): void
        {
            self::openChange();
            \fn_travel_core_booking_change_end();
            self::assertFalse(self::changeIsOpen());

            self::addLine(self::NEW, BookingLines::sphinx());
            \fn_travel_core_booking_added((string) self::NEW, self::ADDED);

            self::assertSame([self::OLD, self::PRODUCT, self::NEW], self::cartIds());
        }

        // ── Opening a change ───────────────────────────────────────────

        public function testAChangeOpensTheHotelPageOfTheLine(): void
        {
            $url = \fn_travel_core_booking_change_start((string) self::OLD);

            self::assertSame(BookingChange::returnUrl(BookingLines::novoton()), $url);
            self::assertStringStartsWith('products.view?product_id=1201&check_in=2027-07-10&check_out=2027-07-17&', $url);
            self::assertCount(1, $_SESSION[BookingChange::SESSION_KEY]);
            $marker = $_SESSION[BookingChange::SESSION_KEY][0];
            self::assertEqualsWithDelta(time(), $marker['started_at'], 5);
            unset($marker['started_at']);
            self::assertSame(['cart_id' => (string) self::OLD, 'booking' => 'novoton:57', 'others' => [(string) self::PRODUCT]], $marker);
            self::assertSame(BookingLines::novoton(), \fn_travel_core_booking_change_line());
        }

        /** An old link, another product's line, a booking without a page: nowhere to go, nothing remembered. */
        public function testALineWithoutABookingOpensNoChange(): void
        {
            $_SESSION['cart']['products'][12] = BookingLines::balance();
            $_SESSION['cart']['products'][13] = BookingLines::novoton([], ['product_id' => 0]);

            foreach (['999', '', (string) self::PRODUCT, '12', '13'] as $cartId) {
                self::assertSame('', \fn_travel_core_booking_change_start($cartId), "cart id '{$cartId}'");
                self::assertSame('', \fn_travel_core_booking_change_url($cartId));
                self::assertFalse(self::changeIsOpen());
            }
        }

        /** The link is only printed: following it is what opens the change. */
        public function testTheLinkOfALineOpensNothingByItself(): void
        {
            self::assertSame('travel_change.start?cart_id=' . self::OLD, \fn_travel_core_booking_change_url((string) self::OLD));
            self::assertFalse(self::changeIsOpen());
        }

        /** Every session a storefront page can have: no cart yet, or one that is broken. */
        public function testACartThatIsNotThereHasNoLines(): void
        {
            foreach ([[], ['cart' => null], ['cart' => 'broken'], ['cart' => []], ['cart' => ['products' => null]]] as $session) {
                $_SESSION = $session;

                self::assertSame([], \fn_travel_core_cart_lines());
                self::assertSame([], \fn_travel_core_booking_change_line());
                self::assertSame('', \fn_travel_core_booking_change_url((string) self::OLD));
                self::assertFalse(\fn_travel_core_booking_change_finish((string) self::OLD));
            }
        }

        // ── What the pages ask while a change is open ──────────────────

        /** The new form starts with the tourists already typed, under the names of its own inputs. */
        public function testTheGuestsOfTheBookingBeingChangedFillTheNewForm(): void
        {
            $rooms = [['adults' => 2, 'childrenAges' => [7]]];
            self::assertSame([], \fn_travel_core_booking_change_guests($rooms, '2027-07-10'), 'a booking that is not being changed fills nothing');

            self::openChange();

            self::assertSame([
                'room1_adult_1' => ['last_name' => 'Popescu', 'first_name' => 'Ion', 'dob' => '', 'title' => 'mr'],
                'room1_adult_2' => ['last_name' => 'Popescu', 'first_name' => 'Ana', 'dob' => '', 'title' => 'mrs'],
                'room1_child_1' => ['last_name' => 'Popescu', 'first_name' => 'Mia', 'dob' => '14/03/2020', 'title' => 'girl'],
            ], \fn_travel_core_booking_change_guests($rooms, '2027-07-10'));
        }

        /** The new search says who travels and when: a child is filled in where one of that age, on that day, was searched. */
        public function testTheNewSearchSaysWhichChildrenAreFilledIn(): void
        {
            self::openChange();
            $fields = static fn (array $rooms, string $checkIn): array => array_keys(\fn_travel_core_booking_change_guests($rooms, $checkIn));

            self::assertSame(['room1_adult_1', 'room1_adult_2'], $fields([['adults' => 2, 'childrenAges' => []]], '2027-07-10'));
            self::assertSame(['room1_adult_1', 'room1_adult_2'], $fields([['adults' => 2, 'childrenAges' => [7]]], '2031-07-10'), 'eleven by then');
            self::assertSame(['room1_adult_1', 'room1_adult_2', 'room2_child_1'], $fields([['adults' => 1], ['adults' => 1, 'children_ages' => '7']], '2027-07-10'));
        }

        /**
         * A list of guests, as Eurosite saves them, as JSON or as an array,
         * gets the same input names, and the birth dates as the form takes them.
         */
        public function testAListOfGuestsFillsTheNewFormToo(): void
        {
            $line = BookingLines::eurosite();
            $guests = json_decode((string) $line['extra']['guests_data'], true);
            foreach ([$line, BookingLines::eurosite(['guests_data' => $guests])] as $saved) {
                $_SESSION['cart']['products'] = [44021 => $saved];
                self::assertNotSame('', \fn_travel_core_booking_change_start('44021'));

                $prefill = \fn_travel_core_booking_change_guests([['adults' => 2, 'childrenAges' => [4]]], '2027-08-01');

                self::assertSame(['room1_adult_1', 'room1_adult_2', 'room1_child_1'], array_keys($prefill));
                self::assertSame(['Elena', 'Vlad', 'Teo'], array_column($prefill, 'first_name'));
                self::assertSame(['mrs', 'mr', 'boy'], array_column($prefill, 'title'));
                self::assertSame(['14/03/1985', '02/11/1983', '20/01/2023'], array_column($prefill, 'dob'));
            }
        }

        /** With a change open in two tabs, each hotel's page and form speak of the booking at that hotel. */
        public function testOfTwoChangesEachPageShowsItsOwnHotels(): void
        {
            self::openTwoChanges();
            $names = static fn (int $productId): array => array_column(
                \fn_travel_core_booking_change_guests([['adults' => 2, 'childrenAges' => []]], '2027-08-01', $productId),
                'first_name',
            );

            self::assertSame(BookingLines::novoton(), \fn_travel_core_booking_change_line(1201));
            self::assertSame(['Ion', 'Ana'], $names(1201));
            self::assertSame(BookingLines::eurosite(), \fn_travel_core_booking_change_line(7105));
            self::assertSame(['Elena', 'Vlad'], $names(7105));
            self::assertSame(['Elena', 'Vlad'], $names(3310), 'at a third hotel, the booking opened last');
            self::assertSame(['Elena', 'Vlad'], $names(0));
        }

        public function testABookingWithoutGuestsFillsNothing(): void
        {
            foreach (['', '{}', [], null] as $guests) {
                $_SESSION['cart']['products'][self::OLD] = BookingLines::novoton(['guests_data' => $guests]);
                self::openChange();

                self::assertSame([], \fn_travel_core_booking_change_guests([['adults' => 2, 'childrenAges' => [7]]], '2027-07-10'));
            }
        }

        /** The hotel page's results are marked only while a change is open. */
        public function testTheHotelPagesResultsAreMarkedOnlyDuringAChange(): void
        {
            $view = (new RoomResultsBuilder(
                new MoneyFormatter(['symbol' => '€', 'after' => 'Y', 'decimals' => 0, 'decimals_separator' => ',', 'thousands_separator' => '.']),
                static fn (string $iso): string => $iso,
            ))->build([new RateOffer(
                roomKey: 'DBL 2+1 DELUXE',
                roomName: 'Cameră Dublă',
                mealPlan: 'Ultra All Inclusive',
                price: 905.0,
                bookUrl: 'novoton_booking.booking_form',
                roomCode: 'DBL 2+1 DELUXE',
            )], 7, 2, 1);
            $search = ['product_id' => 1201, 'check_in' => '2027-07-10', 'check_out' => '2027-07-17', 'adults' => 2, 'children_ages' => [7], 'rooms' => 1];

            self::assertSame($view, \fn_travel_core_mark_current_choice($view, $search));

            self::openChange();
            $marked = \fn_travel_core_mark_current_choice($view, $search);
            self::assertTrue($marked['rooms'][0]['options'][0]['current_same']);
            self::assertSame($view, \fn_travel_core_mark_current_choice($view, ['check_in' => '2027-07-11'] + $search));

            $_SESSION['cart']['products'][44021] = BookingLines::eurosite();
            self::assertNotSame('', \fn_travel_core_booking_change_start('44021'));
            self::assertSame($marked, \fn_travel_core_mark_current_choice($view, $search), 'a change opened since at another hotel');

            \fn_travel_core_booking_change_end();
            self::assertSame($view, \fn_travel_core_mark_current_choice($view, $search));
        }
    }
}
