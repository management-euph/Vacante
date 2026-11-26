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
