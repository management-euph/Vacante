<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * Pins novoton's booking form to the SHARED guest cards (travel_core
 * booking_guest_room_body.tpl) instead of its former inline copy of the
 * name/DOB card markup. Novoton keeps its per-room scaffolding (price
 * banners its re-price JS updates) and passes its provider machinery as
 * parameters; the guest-card markup itself lives in ONE place for both
 * providers.
 */
final class SharedGuestCardsTest extends TestCase
{
    private static function bookingFormTpl(): string
    {
        return (string) file_get_contents(
            dirname(__DIR__, 6)
            . '/design/themes/responsive/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl',
        );
    }

    public function testBookingFormDelegatesGuestCardsToTheSharedRoomBody(): void
    {
        $tpl = self::bookingFormTpl();

        self::assertStringContainsString('addons/travel_core/components/booking_guest_room_body.tpl', $tpl);
        // The provider machinery rides in as parameters, not forked markup:
        // fixed adult age for the pricing API, the DOB age-recheck that
        // re-prices, booking-wide sequential labels, name/DOB prefill.
        self::assertStringContainsString('gb_adult_age_value="30"', $tpl);
        self::assertStringContainsString('gb_child_dob_onblur="validateAndCheckAge"', $tpl);
        self::assertStringContainsString('gb_seq_offset=$guest_seq', $tpl);
        self::assertStringContainsString('gb_prefill=$guest_prefill|default:[]', $tpl);

        // The inline guest-card fork is gone — no raw guest inputs remain.
        self::assertStringNotContainsString('name="guests[room', $tpl, 'guest inputs must come from the shared room body');
        self::assertStringNotContainsString('booking_data.guests_data', $tpl, 'prefill flows through the guest_prefill map now');
    }

    /**
     * The title select and the dates of birth follow the add-on's two
     * switches (Booking form: guest details, both on by default) on the
     * booking form and its edit page; a date of birth shown is required.
     */
    public function testTheTitleAndTheDatesOfBirthFollowTheAddonsSwitches(): void
    {
        $tpl = self::bookingFormTpl();
        self::assertStringContainsString('gb_show_title=$novoton_show_guest_title|default:true', $tpl);
        self::assertStringContainsString('gb_show_adult_dob=$novoton_show_guest_dob|default:true', $tpl);
        self::assertStringContainsString('gb_adult_dob_required=$novoton_show_guest_dob|default:true', $tpl);
        self::assertStringContainsString('gb_show_child_dob=$novoton_show_guest_dob|default:true', $tpl);
        self::assertStringNotContainsString('gb_show_adult_dob=false', $tpl);

        $addon = dirname(__DIR__, 3);
        foreach (['booking_form.php', 'edit_booking.php'] as $controller) {
            $src = (string) file_get_contents($addon . '/controllers/frontend/novoton_booking/' . $controller);
            self::assertStringContainsString("assign('novoton_show_guest_title', ConfigProvider::isGuestTitleShown())", $src, $controller);
            self::assertStringContainsString("assign('novoton_show_guest_dob', ConfigProvider::isGuestBirthDateShown())", $src, $controller);
        }

        $xml = simplexml_load_file($addon . '/addon.xml');
        self::assertNotFalse($xml);
        foreach (['guest_title', 'guest_birth_date'] as $id) {
            $item = $xml->xpath("//section[@id='general']//item[@id='{$id}']");
            self::assertNotEmpty($item, $id);
            self::assertSame('checkbox', (string) $item[0]->type);
            self::assertSame('Y', (string) $item[0]->default_value, "{$id} is on by default");
        }
        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents(dirname(__DIR__, 6) . "/var/langs/{$lang}/addons/novoton_holidays.po");
            foreach (['guest_form_header', 'guest_title', 'guest_birth_date'] as $id) {
                self::assertStringContainsString("msgctxt \"SettingsOptions::novoton_holidays::{$id}\"", $po, "{$lang}: {$id}");
            }
        }
    }

    public function testSharedRoomBodyCarriesTheIdsNovotonJsTargets(): void
    {
        $body = (string) file_get_contents(
            dirname(__DIR__, 7)
            . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_guest_room_body.tpl',
        );

        // booking-form.js (validateAndCheckAge / collectChildrenAges) reads
        // these ids; vitest fixtures pin child_age_r{N}_c{i} too.
        self::assertStringContainsString('id="child_age_r{$_room_num}_c{$_i}"', $body);
        self::assertStringContainsString('id="child_type_r{$_room_num}_c{$_i}"', $body);
        self::assertStringContainsString('id="dob_r{$_room_num}_c{$_i}"', $body);
        self::assertStringContainsString('id="child_age_display_r{$_room_num}_c{$_i}"', $body);
        // The onblur re-price is opt-in (novoton only). What the card says
        // about the new age is booking-form-validation.js's, for every
        // supplier, in one notice: no message areas of novoton's own.
        self::assertStringContainsString('{if $_dob_onblur}', $body);
        self::assertStringContainsString("{elseif \$_dob_onblur}{\$_age_change = 'reprice'}", $body);
        self::assertStringContainsString('id="child_age_notice_r{$_room_num}_c{$_i}"', $body);
        self::assertStringNotContainsString('dob_info_', $body);
        self::assertStringNotContainsString('dob_error_', $body);

        $js = (string) file_get_contents(dirname(__DIR__, 6) . '/js/addons/novoton_holidays/booking-form.js');
        self::assertStringNotContainsString("'dob_info_'", $js);
        self::assertStringNotContainsString("'dob_error_'", $js);
        self::assertStringNotContainsString("'child_age_display_'", $js, 'the label is the shared code\'s');
    }

    public function testEditBookingBuildsThePrefillMapForTheSharedCards(): void
    {
        $src = (string) file_get_contents(
            dirname(__DIR__, 3) . '/controllers/frontend/novoton_booking/edit_booking.php',
        );

        self::assertStringContainsString("assign('guest_prefill', \$guest_prefill)", $src);
        // The map comes from the SHARED travel_core builder (normalized keys
        // + the birthday -> DD/MM/YYYY dob conversion live there now).
        self::assertStringContainsString('GuestPrefillBuilder::build(', $src);
    }

    /**
     * A new booking's cards take the guests of the booking being changed.
     * That fills the fields and nothing more: the page is an edit only where
     * edit_booking.php says so.
     */
    public function testANewBookingIsPrefilledWithoutBecomingAnEdit(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 3) . '/controllers/frontend/novoton_booking/booking_form.php');
        self::assertStringContainsString("assign('guest_prefill', fn_travel_core_booking_change_guests(", $src);
        self::assertStringNotContainsString("assign('is_edit_mode'", $src);
        self::assertSame(1, substr_count(self::bookingFormTpl(), '$guest_prefill|'), 'read by the guest cards only');
    }

    public function testBookingFormJsUsesTheSharedDobIdScheme(): void
    {
        $js = (string) file_get_contents(
            dirname(__DIR__, 6) . '/js/addons/novoton_holidays/booking-form.js',
        );

        self::assertStringContainsString("getElementById('dob_' + id)", $js);
        self::assertStringNotContainsString("getElementById('child_dob_'", $js, 'the pre-convergence id scheme must stay gone');
    }
}
