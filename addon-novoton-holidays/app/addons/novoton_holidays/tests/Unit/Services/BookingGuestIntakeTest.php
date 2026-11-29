<?php

declare(strict_types=1);

namespace {
    if (!function_exists('fn_set_notification')) {
        /** Records CS-Cart notifications (same recorder as CalculateCartItemsTest). */
        function fn_set_notification(string $type, string $title, string $message = ''): void
        {
            $GLOBALS['__nvt_test_notifications'][] = [$type, $title, $message];
        }
    }
}

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services {

    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\NovotonHolidays\Services\BookingGuestIntake;
    use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
    use Tygh\Addons\NovotonHolidays\Services\SecurityService;
    use Tygh\Registry;

    /**
     * The guests a Novoton booking takes: the fields its form asked for (the
     * title and the dates of birth, each behind its switch) checked on the
     * server too, and every guest with a date of birth aged on the check-in
     * date — the age the price check and the reservation send Novoton.
     */
    final class BookingGuestIntakeTest extends TestCase
    {
        private const string CHECK_IN = '2027-07-10';

        protected function setUp(): void
        {
            $GLOBALS['__nvt_test_notifications'] = [];
            Registry::set('addons.novoton_holidays', []);
            ConfigProvider::reset();
        }

        protected function tearDown(): void
        {
            Registry::set('addons.novoton_holidays', []);
            ConfigProvider::reset();
            unset($GLOBALS['__nvt_test_notifications']);
        }

        /** A birthday between today and check-in counts: Novoton is sent the age the guest will be. */
        public function testAGuestWithADateOfBirthIsAgedOnTheCheckInDate(): void
        {
            $guests = BookingGuestIntake::agedAtCheckIn([
                'room1_adult_1' => ['birthday' => '1990-07-10', 'age' => 30],
                'room1_adult_2' => ['birthday' => '1990-07-11', 'age' => 30],
                'room1_child_1' => ['birthday' => '2020-07-09', 'age' => 6],
                'room1_child_2' => ['birthday' => '', 'age' => 5],
            ], self::CHECK_IN);

            self::assertSame(37, $guests['room1_adult_1']['age'] ?? null, 'a birthday on the check-in day counts');
            self::assertSame(36, $guests['room1_adult_2']['age'] ?? null, 'one day short');
            self::assertSame(7, $guests['room1_child_1']['age'] ?? null, 'a birthday the day before check-in counts');
            self::assertSame(5, $guests['room1_child_2']['age'] ?? null, 'no date of birth: the age the form sent');
        }

        public function testNothingThatIsNotADateChangesAnAge(): void
        {
            $guests = [
                'room1_adult_1' => ['birthday' => '1990-02-30', 'age' => 30],
                'room1_child_1' => ['birthday' => '2028-01-01', 'age' => 4],
                'room1_child_2' => 'not a guest',
            ];

            self::assertSame($guests, BookingGuestIntake::agedAtCheckIn($guests, self::CHECK_IN), 'an impossible date, one after check-in, a stray value');

            $born = ['room1_adult_1' => ['birthday' => '1990-07-10', 'age' => 30]];
            self::assertSame($born, BookingGuestIntake::agedAtCheckIn($born, '10/07/2027'), 'a check-in that is not Y-m-d');
            self::assertSame($born, BookingGuestIntake::agedAtCheckIn($born, ''), 'no check-in: the ages stay as the form sent them');
        }

        public function testTheFormsGuestsComeBackParsedTitledAndAgedAtCheckIn(): void
        {
            $parsed = BookingGuestIntake::parse(self::form(), new SecurityService());

            self::assertIsArray($parsed);
            $guests = $parsed['guests_data'] ?? null;
            self::assertIsArray($guests);
            self::assertSame(['mrs', 'f', 37], [$guests['room1_adult_1']['title'] ?? null, $guests['room1_adult_1']['gender'] ?? null, $guests['room1_adult_1']['age'] ?? null]);
            self::assertSame(['boy', 'm', 7], [$guests['room1_child_1']['title'] ?? null, $guests['room1_child_1']['gender'] ?? null, $guests['room1_child_1']['age'] ?? null]);
            self::assertSame([], $GLOBALS['__nvt_test_notifications']);
        }

        /** A post that skipped the browser's "required" (a page cached before a switch was on). */
        public function testAFieldTheFormAskedForAndLeftOutSendsTheGuestBack(): void
        {
            $noTitle = self::form();
            $noTitle['guests']['room1_child_1']['title'] = '';
            self::assertNull(BookingGuestIntake::parse($noTitle, new SecurityService()));

            $noDob = self::form();
            $noDob['guests']['room1_adult_1']['dob'] = '';
            self::assertNull(BookingGuestIntake::parse($noDob, new SecurityService()));

            self::assertSame([
                ['E', 'error', 'travel_core.guest_title_missing'],
                ['E', 'error', 'travel_core.guest_birth_date_missing'],
            ], $GLOBALS['__nvt_test_notifications']);
        }

        public function testWithItsSwitchOffAFieldIsNotAskedFor(): void
        {
            Registry::set('addons.novoton_holidays', ['guest_title' => 'N', 'guest_birth_date' => 'N']);
            ConfigProvider::reset();
            $form = self::form();
            foreach ($form['guests'] as $key => $guest) {
                unset($guest['title'], $guest['dob']);
                $form['guests'][$key] = $guest;
            }

            $parsed = BookingGuestIntake::parse($form, new SecurityService());

            self::assertIsArray($parsed);
            $guests = $parsed['guests_data'] ?? null;
            self::assertIsArray($guests);
            self::assertSame(30, $guests['room1_adult_1']['age'] ?? null, "an adult's age with no date of birth: the form's 30");
            self::assertSame(6, $guests['room1_child_1']['age'] ?? null, 'a child: the age searched');
            self::assertArrayNotHasKey('title', $guests['room1_adult_1'] ?? []);
        }

        /** The shared parser's rule, now at add_to_cart too: it gets the check-in. */
        public function testAChildEighteenOrOlderAtCheckInIsRefused(): void
        {
            $form = self::form();
            $form['guests']['room1_child_1']['dob'] = '05/07/2009';

            self::assertNull(BookingGuestIntake::parse($form, new SecurityService()));
            $notices = $GLOBALS['__nvt_test_notifications'];
            self::assertIsArray($notices);
            self::assertSame('novoton_holidays.child_must_be_under_18', $notices[0][2] ?? null);
        }

        /** An adult must be 18 or older at check-in: a younger traveller is booked as a child. */
        public function testAnAdultUnder18AtCheckInIsRefused(): void
        {
            $form = self::form();
            $form['guests']['room1_adult_1']['dob'] = '11/07/2009';

            self::assertNull(BookingGuestIntake::parse($form, new SecurityService()), '17 until the day after check-in');
            self::assertSame([['E', 'error', 'travel_core.adult_must_be_18']], $GLOBALS['__nvt_test_notifications']);

            $GLOBALS['__nvt_test_notifications'] = [];
            $form['guests']['room1_adult_1']['dob'] = '10/07/2009';
            self::assertIsArray(BookingGuestIntake::parse($form, new SecurityService()), '18 on the check-in day');
            self::assertSame([], $GLOBALS['__nvt_test_notifications']);
        }

        public function testTheWayBackIsTheBookingFormOfTheSameOffer(): void
        {
            $link = BookingGuestIntake::formLink(self::form() + [
                'room_id' => 'DBL 2+1', 'board_id' => 'BB', 'package_name' => 'P1',
                'check_out' => '2027-07-17', 'children_ages' => '6', 'total_price' => '812.5',
                'rooms_data' => json_encode([['adults' => 1, 'children' => 1, 'childrenAges' => [6]]]),
            ], 77);

            self::assertStringStartsWith('novoton_booking.booking_form?', $link);
            parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
            self::assertSame(['77', 'DBL 2+1', '2027-07-10', '6', '812.5'], [$query['product_id'] ?? null, $query['room_id'] ?? null, $query['check_in'] ?? null, $query['children_ages'] ?? null, $query['total_price'] ?? null]);
            self::assertArrayHasKey('rooms_data', $query, 'the rooms it posted come back');
        }

        /**
         * The booking form's post as the shared guest row sends it: a title and
         * a date of birth (DD/MM/YYYY) per guest, the adult's age 30, the
         * child's the age searched.
         *
         * @return array{hotel_id: string, check_in: string, guests: array<string, array<string, string>>}
         */
        private static function form(): array
        {
            return [
                'hotel_id' => '476',
                'check_in' => self::CHECK_IN,
                'guests' => [
                    'room1_adult_1' => ['title' => 'mrs', 'last_name' => 'Pop', 'first_name' => 'Ana', 'type' => 'adult', 'age' => '30', 'room' => '1', 'is_holder' => '1', 'dob' => '14/03/1990'],
                    'room1_child_1' => ['title' => 'boy', 'last_name' => 'Pop', 'first_name' => 'Ion', 'type' => 'child', 'age' => '6', 'room' => '1', 'dob' => '09/07/2020'],
                ],
            ];
        }
    }
}
