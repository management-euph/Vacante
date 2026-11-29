<?php

declare(strict_types=1);

namespace {
    // The same stand-in as OrderHooksBindingTest (whichever file loads first
    // defines it): CS-Cart's notification, recorded there.
    if (!function_exists('fn_set_notification')) {
        function fn_set_notification(string $type, mixed $title, mixed $message): void
        {
            \Tygh\Addons\SphinxHolidays\Tests\Unit\Hooks\OrderHooksBindingTest::$notifications[] = [$type, (string) $message];
        }
    }
}

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services {

    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\SphinxHolidays\Services\ConfigProvider;
    use Tygh\Addons\SphinxHolidays\Services\GuestFields;
    use Tygh\Addons\SphinxHolidays\Tests\Unit\Hooks\OrderHooksBindingTest;
    use Tygh\Registry;

    /**
     * The guest fields a Sphinx form asks for, by the booking's type: what
     * Sphinx needs always (a package's or circuit's titles, every child's
     * date of birth), the rest as the add-on's switches say; and the server
     * refusing a post that left out a field its form asked for.
     */
    final class GuestFieldsTest extends TestCase
    {
        protected function setUp(): void
        {
            OrderHooksBindingTest::$notifications = [];
            self::switches([]);
        }

        protected function tearDown(): void
        {
            OrderHooksBindingTest::$notifications = [];
            Registry::set('addons.sphinx_holidays', null);
            ConfigProvider::resetSettingsCache();
        }

        public function testPackagesAndCircuitsAlwaysAskTheTitleAHotelAsItsSwitchSays(): void
        {
            self::assertTrue(GuestFields::showsTitle('hotel'), 'on by default');
            self::assertTrue(GuestFields::showsAdultDob(), 'on by default');

            self::switches(['guest_title' => 'N', 'guest_birth_date' => 'N']);

            self::assertFalse(GuestFields::showsTitle('hotel'));
            self::assertTrue(GuestFields::showsTitle('package'), 'packages/book wants each sex');
            self::assertTrue(GuestFields::showsTitle('circuit'));
            self::assertFalse(GuestFields::showsAdultDob());
        }

        public function testAPostWithEverythingItsFormAskedForGoesThrough(): void
        {
            self::assertFalse(GuestFields::missing(self::parsed(), 'package'));
            self::assertSame([], OrderHooksBindingTest::$notifications);
        }

        public function testAPostLackingAFieldItsFormAskedForIsRefusedWithTheReason(): void
        {
            $noTitle = self::parsed();
            unset($noTitle['guests_data']['room1_adult_1']['title']);
            self::assertTrue(GuestFields::missing($noTitle, 'circuit'));

            $noAdultDob = self::parsed();
            $noAdultDob['guests_data']['room1_adult_1']['birthday'] = '';
            self::assertTrue(GuestFields::missing($noAdultDob, 'hotel'));

            self::assertSame([
                ['E', 'travel_core.guest_title_missing'],
                ['E', 'travel_core.guest_birth_date_missing'],
            ], OrderHooksBindingTest::$notifications);
        }

        /** With both switches off, a hotel asks neither; a child's date of birth is still Sphinx's to check. */
        public function testWithTheSwitchesOffOnlyWhatSphinxNeedsIsAsked(): void
        {
            self::switches(['guest_title' => 'N', 'guest_birth_date' => 'N']);
            $parsed = self::parsed();
            unset($parsed['guests_data']['room1_adult_1']['title'], $parsed['guests_data']['room1_child_1']['title']);
            $parsed['guests_data']['room1_adult_1']['birthday'] = '';

            self::assertFalse(GuestFields::missing($parsed, 'hotel'));
            self::assertTrue(GuestFields::missing($parsed, 'package'), 'a package still needs each title');

            $parsed['guests_data']['room1_child_1']['birthday'] = '';
            OrderHooksBindingTest::$notifications = [];
            self::assertTrue(GuestFields::missing($parsed, 'hotel'));
            self::assertSame([['E', 'travel_core.guest_birth_date_missing']], OrderHooksBindingTest::$notifications);
        }

        /**
         * The hotel form takes both switches; the edit page (which renders the
         * hotel form for every Sphinx line) and its save ask what the
         * booking's own form asked, by the row's type. The settings exist,
         * on by default.
         */
        public function testEveryPageAsksWhatTheBookingsOwnFormAsks(): void
        {
            $addon = dirname(__DIR__, 3);
            $tpl = (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/booking_form.tpl');
            foreach (['show_title=$sphinx_show_guest_title|default:true', 'show_adult_dob=$sphinx_show_guest_dob|default:true', 'adult_dob_required=$sphinx_show_guest_dob|default:true', 'child_dob_required=true'] as $param) {
                self::assertStringContainsString($param, $tpl);
            }

            $hotel = (string) file_get_contents($addon . '/controllers/frontend/sphinx_booking/booking_form.php');
            self::assertStringContainsString("GuestFields::showsTitle('hotel')", $hotel);
            $edit = (string) file_get_contents($addon . '/controllers/frontend/sphinx_booking/edit_booking.php');
            self::assertStringContainsString('$editBookingType = \\Tygh\\Addons\\SphinxHolidays\\Services\\CheckoutBookingBinder::bookingTypeOf($booking_record);', $edit);
            self::assertStringContainsString('GuestFields::showsTitle($editBookingType)', $edit);
            $update = (string) file_get_contents($addon . '/controllers/frontend/sphinx_booking/update_booking.php');
            self::assertStringContainsString('GuestFields::missing($parsed_guests, \\Tygh\\Addons\\SphinxHolidays\\Services\\CheckoutBookingBinder::bookingTypeOf($booking_record))', $update);
            self::assertStringContainsString("GuestFields::missing(\$parsed_guests, 'hotel')", (string) file_get_contents($addon . '/controllers/frontend/sphinx_booking/add_to_cart.php'));

            $xml = simplexml_load_file($addon . '/addon.xml');
            self::assertNotFalse($xml);
            foreach (['guest_title', 'guest_birth_date'] as $id) {
                $item = $xml->xpath("//section[@id='general']//item[@id='{$id}']");
                self::assertNotEmpty($item, $id);
                self::assertSame('Y', (string) $item[0]->default_value, "{$id} is on by default");
            }
            // The settings heal labels the rows it creates on an existing
            // store from these .po entries only (SettingsMigrator::parsePoLabels).
            foreach (['en', 'ro'] as $lang) {
                $po = (string) file_get_contents(dirname(__DIR__, 6) . "/var/langs/{$lang}/addons/sphinx_holidays.po");
                foreach (['SettingsOptions::sphinx_holidays::guest_form_header', 'SettingsOptions::sphinx_holidays::guest_title', 'SettingsTooltips::sphinx_holidays::guest_title', 'SettingsOptions::sphinx_holidays::guest_birth_date', 'SettingsTooltips::sphinx_holidays::guest_birth_date'] as $ctx) {
                    self::assertStringContainsString("msgctxt \"{$ctx}\"", $po, "{$lang}: {$ctx}");
                }
            }
        }

        /**
         * A refused post goes back to its form with the party it was opened
         * with: the verify answer has no adults, children or room name at its
         * top level, so the forms read them from the request, and a link
         * without them showed 2 adults, no children and no room.
         */
        public function testARefusedPostGoesBackToItsFormWithItsParty(): void
        {
            $controllers = dirname(__DIR__, 3) . '/controllers/frontend/sphinx_booking/';
            $hotel = (string) file_get_contents($controllers . 'add_to_cart.php');
            $package = (string) file_get_contents($controllers . 'package_add_to_cart.php');

            foreach (["'check_in' => RequestCoerce::string(\$_REQUEST, 'check_in')", "'adults' => RequestCoerce::int(\$_REQUEST, 'adults', 2)", "'children_ages' => RequestCoerce::string(\$_REQUEST, 'children_ages')", "'rooms' => RequestCoerce::int(\$_REQUEST, 'num_rooms', 1)", "'room_name' => RequestCoerce::string(\$_REQUEST, 'room_name')", "'board_name' => RequestCoerce::string(\$_REQUEST, 'board_name')"] as $param) {
                self::assertStringContainsString($param, $hotel);
            }
            foreach (["'adults' => RequestCoerce::int(\$_REQUEST, 'adults', 2)", "'children' => RequestCoerce::int(\$_REQUEST, 'children')", "'children_ages' => RequestCoerce::string(\$_REQUEST, 'children_ages')", "'rooms' => RequestCoerce::int(\$_REQUEST, 'num_rooms', 1)"] as $param) {
                self::assertStringContainsString($param, $package);
            }
        }

        /**
         * The edit page of a package line: its rooms keep Sphinx's own
         * children_ages, which the guest cards read as childrenAges, so each
         * child keeps the age it was priced for (it read as 0, and the age
         * guard refused every date of birth). Its save adds no second, wrong
         * error to the parser's own (a child 18 or older at check-in).
         */
        public function testAPackageLineCanBeEditedWithItsChildrensAges(): void
        {
            $controllers = dirname(__DIR__, 3) . '/controllers/frontend/sphinx_booking/';
            $edit = (string) file_get_contents($controllers . 'edit_booking.php');
            self::assertStringContainsString("\$room + ['childrenAges' => TypeCoerce::toIntList(\$room['children_ages'])]", $edit);

            $update = (string) file_get_contents($controllers . 'update_booking.php');
            self::assertStringNotContainsString('guest_details_invalid', $update);
        }

        /**
         * The circuit form gives the browser the date the server judges ages
         * at (the departure), under the name the shared date-of-birth checks
         * read: without it an adult under 18, a child of 18 or a wrong priced
         * age went through the browser, and the server's refusal brought the
         * customer back to an empty form.
         */
        public function testTheCircuitFormGivesTheDateOfBirthChecksItsCheckIn(): void
        {
            $tpl = (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/circuit_booking_form.tpl');

            self::assertStringContainsString('<input type="hidden" name="check_in" value="{$sphinx_circuit_booking.departure_date|escape:html}">', $tpl);
            $add = (string) file_get_contents(dirname(__DIR__, 3) . '/controllers/frontend/sphinx_booking/circuit_add_to_cart.php');
            self::assertStringNotContainsString("\$_REQUEST, 'check_in'", $add, 'display-only: add-to-cart judges at the stored departure');
            self::assertStringNotContainsString("\$_REQUEST['check_in']", $add);
        }

        /** @param array<string, string> $settings */
        private static function switches(array $settings): void
        {
            Registry::set('addons.sphinx_holidays', $settings);
            ConfigProvider::resetSettingsCache();
        }

        /**
         * parseGuests()' result for an adult and a child, each with a title and
         * a date of birth.
         *
         * @return array{guests_data: array<string, array<string, string>>}
         */
        private static function parsed(): array
        {
            return ['guests_data' => [
                'room1_adult_1' => ['type' => 'adult', 'title' => 'mrs', 'birthday' => '1990-03-04'],
                'room1_child_1' => ['type' => 'child', 'title' => 'boy', 'birthday' => '2020-05-06'],
            ]];
        }
    }
}
