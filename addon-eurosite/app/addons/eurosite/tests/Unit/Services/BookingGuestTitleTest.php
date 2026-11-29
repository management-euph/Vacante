<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Services\BookingGuests;

/**
 * The guest row's title on a Eurosite booking: it gives each adult's
 * AddBookingRequest TGender (Mr is B; Mrs, Ms, Miss are F; a child is always
 * C) and is kept as its code, so the admin reads it in its own language.
 * Both forms ask it behind the add-on's switch, and a stay's adults' dates
 * of birth behind the other; what Eurosite needs is asked either way.
 */
final class BookingGuestTitleTest extends TestCase
{
    private const string ADDON = __DIR__ . '/../../..';

    public function testTheTitleGivesTheTGenderAndIsKept(): void
    {
        $parsed = BookingGuests::parse([
            'room1_adult_1' => ['title' => 'mr', 'first_name' => 'Ion', 'last_name' => 'Pop', 'type' => 'adult', 'dob' => '02/11/1985', 'room' => '1'],
            'room1_adult_2' => ['title' => 'mrs', 'first_name' => 'Ana', 'last_name' => 'Pop', 'type' => 'adult', 'dob' => '14/03/1988', 'room' => '1'],
            'room1_adult_3' => ['title' => 'miss', 'first_name' => 'Eva', 'last_name' => 'Pop', 'type' => 'adult', 'room' => '1', 'gender' => 'B'],
            'room1_child_1' => ['title' => 'girl', 'first_name' => 'Ioana', 'last_name' => 'Pop', 'type' => 'child', 'age' => '7', 'dob' => '05/05/2020', 'room' => '1'],
        ]);

        self::assertFalse($parsed['invalid']);
        self::assertSame(['B', 'F', 'F', 'C'], array_column($parsed['guests'], 'gender'), 'the title wins over a posted gender');
        self::assertSame(['mr', 'mrs', 'miss', 'girl'], array_column($parsed['guests'], 'title'));
    }

    /**
     * No title (the switch off, or a page from before the select): a posted
     * B/F counts; else no sex is stored, so the admin does not read every
     * adult, women included, as "Mr". Eurosite still gets its default, B
     * (BookingSubmissionTGenderTest).
     */
    public function testWithoutATitleOnlyAPostedGenderIsStored(): void
    {
        $parsed = BookingGuests::parse([
            'room1_adult_1' => ['first_name' => 'Ana', 'last_name' => 'Pop', 'type' => 'adult', 'gender' => 'f', 'room' => '1'],
            'room1_adult_2' => ['first_name' => 'Ion', 'last_name' => 'Pop', 'type' => 'adult', 'room' => '1'],
            'room1_adult_3' => ['title' => 'boy', 'first_name' => 'Dan', 'last_name' => 'Pop', 'type' => 'adult', 'room' => '1'],
        ]);

        self::assertSame(['F', '', ''], array_column($parsed['guests'], 'gender'));
        self::assertSame([], array_column($parsed['guests'], 'title'), "none posted, and a child's code on an adult is none");
    }

    public function testEachStoredGuestIsSentWithItsOwnTGenderElseEurositesDefault(): void
    {
        self::assertSame('F', BookingGuests::tGenderToSend('adult', 'F'));
        self::assertSame('B', BookingGuests::tGenderToSend('adult', ''), 'no title asked: B, as Eurosite has always been sent');
        self::assertSame('C', BookingGuests::tGenderToSend('child', 'C'));
        self::assertSame('C', BookingGuests::tGenderToSend('child', ''));
    }

    public function testBothFormsAskTheTitleBehindTheSwitch(): void
    {
        $views = self::ADDON . '/../../../design/themes/responsive/templates/addons/eurosite/views/eurosite_booking/';
        $stay = (string) file_get_contents($views . 'booking_form.tpl');
        $package = (string) file_get_contents($views . 'package_booking_form.tpl');

        foreach (['gb_show_title=$eurosite_show_guest_title|default:true', 'gb_show_adult_dob=$eurosite_show_guest_dob|default:true', 'gb_adult_dob_required=$eurosite_show_guest_dob|default:true', 'gb_child_dob_required=true'] as $param) {
            self::assertStringContainsString($param, $stay);
        }
        // The package's passenger list needs every adult's date of birth.
        foreach (['gb_show_title=$eurosite_show_guest_title|default:true', 'gb_show_adult_dob=true', 'gb_adult_dob_required=true', 'gb_child_dob_required=true'] as $param) {
            self::assertStringContainsString($param, $package);
        }
        foreach ([$stay, $package] as $tpl) {
            self::assertStringNotContainsString('gb_gender_options', $tpl, 'the B/F radios gave way to the title select');
            self::assertStringNotContainsString('gb_child_gender', $tpl);
        }

        $controllers = self::ADDON . '/controllers/frontend/eurosite_booking/';
        self::assertStringContainsString("assign('eurosite_show_guest_title', ConfigProvider::isGuestTitleShown())", (string) file_get_contents($controllers . 'booking_form.php'));
        self::assertStringContainsString("assign('eurosite_show_guest_dob', ConfigProvider::isGuestBirthDateShown())", (string) file_get_contents($controllers . 'booking_form.php'));
        self::assertStringContainsString("assign('eurosite_show_guest_title', ConfigProvider::isGuestTitleShown())", (string) file_get_contents($controllers . 'package_booking_form.php'));
    }

    /** A post that skipped the browser's "required" is sent back with the reason. */
    public function testAddToCartRefusesWhatTheFormAskedForAndLeftOut(): void
    {
        $controllers = self::ADDON . '/controllers/frontend/eurosite_booking/';

        self::assertStringContainsString(
            'GuestFieldGaps::messageKey($guests, ConfigProvider::isGuestTitleShown(), ConfigProvider::isGuestBirthDateShown(), true)',
            (string) file_get_contents($controllers . 'add_to_cart.php'),
        );
        self::assertStringContainsString(
            'GuestFieldGaps::messageKey($guests, ConfigProvider::isGuestTitleShown(), false, false)',
            (string) file_get_contents($controllers . 'package_add_to_cart.php'),
        );
        // An adult must be 18 or older at check-in, a stay's and a package's alike.
        foreach (['add_to_cart.php', 'package_add_to_cart.php'] as $controller) {
            $src = (string) file_get_contents($controllers . $controller);
            self::assertStringContainsString("AdultAge::firstUnderage(\$guests, TypeCoerce::toString(\$snapshot['check_in'])) !== null", $src, $controller);
            self::assertStringContainsString("__('travel_core.adult_must_be_18')", $src, $controller);
        }
    }

    public function testTheSwitchesExistOnByDefaultWithTheirLabels(): void
    {
        $xml = simplexml_load_file(self::ADDON . '/addon.xml');
        self::assertNotFalse($xml);
        foreach (['guest_title', 'guest_birth_date'] as $id) {
            $item = $xml->xpath("//section[@id='general']//item[@id='{$id}']");
            self::assertNotEmpty($item, $id);
            self::assertSame('checkbox', (string) $item[0]->type);
            self::assertSame('Y', (string) $item[0]->default_value, "{$id} is on by default");
        }
        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents(self::ADDON . "/../../../var/langs/{$lang}/addons/eurosite.po");
            foreach (['guest_form_header', 'guest_title', 'guest_birth_date'] as $id) {
                self::assertStringContainsString("msgctxt \"SettingsOptions::eurosite::{$id}\"", $po, "{$lang}: {$id}");
            }
        }
    }
}
