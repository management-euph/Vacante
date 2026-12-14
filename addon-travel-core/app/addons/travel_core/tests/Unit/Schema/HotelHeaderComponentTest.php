<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The hotel's identity (name, stars, location, map link) shows on the guest
 * booking forms in the shared booking sidebar only. The old stand-alone
 * header component (components/hotel_header.tpl) was included by no page,
 * so it is gone, with the `travel_hotel_header` view variable the
 * controllers assigned for it. HotelHeaderViewModel stays: the sidebar
 * builders take it.
 */
final class HotelHeaderComponentTest extends TestCase
{
    private static function repoRoot(): string
    {
        return dirname(__DIR__, 7);
    }

    public function testTheUnusedHeaderComponentIsGone(): void
    {
        foreach (['responsive', 'nova_theme'] as $theme) {
            self::assertFileDoesNotExist(
                self::repoRoot() . "/addon-travel-core/design/themes/{$theme}/templates/addons/travel_core/components/hotel_header.tpl",
            );
        }
    }

    public function testNoControllerAssignsTheHeaderVariable(): void
    {
        foreach ([
            'addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/booking_form.php',
            'addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/edit_booking.php',
            'addon-sphinx-holidays/app/addons/sphinx_holidays/controllers/frontend/sphinx_booking/booking_form.php',
            'addon-sphinx-holidays/app/addons/sphinx_holidays/controllers/frontend/sphinx_booking/edit_booking.php',
        ] as $rel) {
            $src = (string) file_get_contents(self::repoRoot() . '/' . $rel);
            self::assertNotSame('', $src, $rel);
            self::assertStringNotContainsString("'travel_hotel_header'", $src, $rel);
            self::assertStringNotContainsString("assign('hotel_location_line'", $src, $rel);
            self::assertStringNotContainsString("assign('hotel_map_url'", $src, $rel);
        }
    }

    public function testHotelIdentityIsAlwaysRenderedByTheSharedSidebarNeverInline(): void
    {
        // The two guest forms render the hotel identity through
        // components/booking_sidebar.tpl; no page hand-rolls the header markup.
        $bookingForms = [
            'addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl',
            'addon-sphinx-holidays/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/booking_form.tpl',
        ];
        foreach ($bookingForms as $surface) {
            $page = (string) file_get_contents(self::repoRoot() . '/' . $surface);
            self::assertStringContainsString(
                'addons/travel_core/components/booking_sidebar.tpl',
                $page,
                "booking form must render the shared sidebar: {$surface}",
            );
            self::assertStringNotContainsString(
                'ty-product-list__item-name',
                $page,
                "surface must not duplicate the header markup locally: {$surface}",
            );
        }
    }

    public function testHeaderLangKeysAreSeeded(): void
    {
        $vars = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($vars);
        self::assertArrayHasKey('travel_core.location_show_map', $vars);
        self::assertArrayHasKey('travel_core.stars_rating', $vars);
        self::assertSame('Locație - arată pe hartă', $vars['travel_core.location_show_map']['ro']);
        self::assertStringContainsString('[rating]', $vars['travel_core.stars_rating']['ro']);
    }
}
