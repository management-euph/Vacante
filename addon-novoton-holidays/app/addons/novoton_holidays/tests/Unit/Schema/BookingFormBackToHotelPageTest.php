<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The booking form's ways back to the offers ("Back to the offer" under the
 * guests, the steps bar's Offer step, the summary's "Change your selection")
 * all lead to the hotel page with the same stay: the results shown there,
 * the one results page. Several rooms come back with each room's guests.
 */
final class BookingFormBackToHotelPageTest extends TestCase
{
    private static function addonRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return iterable<string, array{string}> */
    public static function themes(): iterable
    {
        yield 'responsive' => ['responsive'];
        yield 'nova_theme' => ['nova_theme'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('themes')]
    public function testBothLinksLeadToTheHotelPage(string $theme): void
    {
        $tpl = (string) file_get_contents(dirname(self::addonRoot(), 3)
            . "/design/themes/{$theme}/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl");

        // The steps bar's Offer step takes the sidebar's change_url (its default)
        self::assertStringContainsString('{include file="addons/travel_core/components/booking_steps.tpl" bs_edit_mode=$is_edit_mode|default:false bs_booking_ref=$booking_id|default:""}', $tpl);
        self::assertStringContainsString('fa_back_url=$travel_booking_sidebar.change_url|default:""', $tpl);
        self::assertStringNotContainsString('novoton_booking.search', $tpl);
    }

    public function testTheSummaryLinkCarriesEachRoomsGuests(): void
    {
        $builder = (string) file_get_contents(self::addonRoot() . '/src/ViewModels/NovotonBookingSidebarBuilder.php');

        self::assertStringContainsString("'rooms_data' => BookingSidebarFactory::engineRoomsData(\$roomsData),", $builder);
    }
}
