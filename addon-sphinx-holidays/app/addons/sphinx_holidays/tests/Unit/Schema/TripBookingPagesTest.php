<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sphinx's package and circuit pages are on the shared booking page, as a
 * hotel's: the three-step bar, the guest form on the left with the airline
 * warning, the services as cards, the deposit choice and one button with
 * the total; the shared summary on the right with the trip's kind, flights
 * and inclusions.
 */
final class TripBookingPagesTest extends TestCase
{
    /** @return array<string, array{string, string, string}> kind => [mode, airline flag, sidebar variable] */
    public static function trips(): array
    {
        return [
            'package' => ['package_booking_form', '{$pkg_airline = $sphinx_package_booking.transport_type == "flight"}', 'pkg'],
            'circuit' => ['circuit_booking_form', '{$cir_airline = !empty($sphinx_circuit_booking.flight)}', 'cir'],
        ];
    }

    private static function template(string $mode): string
    {
        return (string) file_get_contents(dirname(__DIR__, 6)
            . "/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/{$mode}.tpl");
    }

    private static function controller(string $mode): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . "/controllers/frontend/sphinx_booking/{$mode}.php");
    }

    #[DataProvider('trips')]
    public function testThePageIsTheSharedBookingPage(string $mode, string $airline, string $var): void
    {
        $tpl = self::template($mode);
        $kind = str_replace('_booking_form', '', $mode);

        $order = [
            '{include file="addons/travel_core/components/travel_i18n.tpl"}',
            '{include file="addons/travel_core/components/booking_steps.tpl"}',
            '<div class="travel-booking-layout">',
            "{include file=\"addons/travel_core/components/booking_sidebar.tpl\" tbs_deposit_addon=\"sphinx_holidays\" tbs_deposit_form=\"sphinx-{$kind}-booking-form\"}",
            '<div class="travel-booking-col-main">',
            "id=\"sphinx-{$kind}-booking-form\"",
            '<div class="travel-form-section guest-names-section">',
            '<section class="travel-form-section travel-extras"',
            "{include file=\"addons/travel_core/components/booking_pay_choice.tpl\" pc_addon=\"sphinx_holidays\" pc_form=\"sphinx-{$kind}-booking-form\"}",
            '{include file="addons/travel_core/components/booking_form_actions.tpl"',
            '{include file="addons/travel_core/components/booking_conditions_modal.tpl"}',
            "{include file=\"addons/travel_core/components/booking_mobile_bar.tpl\" mb_form_id=\"sphinx-{$kind}-booking-form\"",
        ];
        $at = -1;
        foreach ($order as $needle) {
            $pos = strpos($tpl, $needle);
            self::assertNotFalse($pos, $needle);
            self::assertGreaterThan($at, $pos, $needle . ' comes after the one before');
            $at = $pos;
        }
        // Its own summary header, flight, transfer, included and terms cards are gone: the shared summary shows them.
        foreach (['travel-booking-summary', 'sphinx-flight-info', 'travel-included-row', 'sphinx-trip-terms', 'booking_terms_timeline.tpl', 'travel-service-row'] as $gone) {
            self::assertStringNotContainsString($gone, $tpl);
        }
    }

    #[DataProvider('trips')]
    public function testTheGuestFormWarnsAboutTheAirlineAndAsksWhatTheBookingNeeds(string $mode, string $airline, string $var): void
    {
        $tpl = self::template($mode);
        $flag = (string) preg_replace('/^\{(\$\w+) = .*$/', '$1', $airline);

        self::assertStringContainsString($airline, $tpl);
        self::assertStringContainsString('{include file="addons/travel_core/components/booking_guest_hint.tpl" gh_airline=' . $flag . '}', $tpl);
        // Every traveller's title (Sphinx needs the sex) and every child's
        // date of birth, always; an adult's date of birth when the add-on's
        // switch asks it (required when shown).
        foreach (['show_title=true', 'show_adult_dob=$sphinx_show_guest_dob|default:true', 'adult_dob_required=$sphinx_show_guest_dob|default:true', 'child_dob_required=true', 'guard_expected_ages=true'] as $param) {
            self::assertStringContainsString($param, $tpl);
        }
    }

    /** Nobody types again the guests of the booking they are changing; the rows and the prefill count the same rooms. */
    #[DataProvider('trips')]
    public function testTheGuestsOfTheBookingBeingChangedFillTheForm(string $mode, string $airline, string $var): void
    {
        self::assertStringContainsString('guest_prefill=$guest_prefill|default:[]}', self::template($mode));
        [$rooms, $day, $product] = $mode === 'package_booking_form' ? ['$pkgRoomsData', '$pkgCheckIn', '$pkgProductId'] : ['$cirRoomsData', '$departure_date', '$cirProductId'];
        self::assertStringContainsString("\$view->assign('guest_prefill', fn_travel_core_booking_change_guests({$rooms}, {$day}, {$product}));", self::controller($mode));
        self::assertStringContainsString("'rooms_data' => {$rooms},", self::controller($mode));
    }

    #[DataProvider('trips')]
    public function testServicesAreWholeRowCardsAndTheButtonKeepsItsLabel(string $mode, string $airline, string $var): void
    {
        $tpl = self::template($mode);

        self::assertStringContainsString('<label class="travel-extra{if $service.type == \'mandatory\'} travel-extra--fixed{/if}">', $tpl);
        self::assertStringContainsString('<input type="checkbox" name="services[]" value="{$service.code}" checked disabled>', $tpl);
        self::assertStringContainsString('<span class="travel-extra__sel">{__("travel_core.option_selected")}</span>', $tpl);
        self::assertStringContainsString('fa_label_key="sphinx_holidays.add_to_cart_btn"', $tpl);
        self::assertStringContainsString('fa_back_url=$travel_booking_sidebar.change_url|default:""', $tpl);
        self::assertStringContainsString('fa_back_label=__("travel_core.back_to_offer")', $tpl);
    }

    /** A ticked service moves the total: the page hands the script the total and how the store prints money. */
    #[DataProvider('trips')]
    public function testTicketServicesMoveTheTotal(string $mode, string $airline, string $var): void
    {
        $tpl = self::template($mode);
        $php = self::controller($mode);

        self::assertStringContainsString('{$trip_money = $sphinx_trip_money|default:[]}', $tpl);
        self::assertStringContainsString(' data-travel-extras data-base="{$trip_money.base}" data-money-symbol="{$trip_money.format.symbol|default:""|escape:html}"', $tpl);
        self::assertStringContainsString('{if $service.display_amount|default:0 > 0} data-amount="{$service.display_amount}"{/if}', $tpl);
        self::assertStringContainsString('{if $service.display_price|default:""}{$service.display_price|escape:html}', $tpl);
        self::assertStringContainsString('<p class="travel-sr-only" aria-live="polite" data-travel-extras-live></p>', $tpl);

        self::assertStringContainsString('ServiceRows::withDisplay(', $php);
        self::assertStringContainsString("\$view->assign('sphinx_trip_money', [", $php);
        self::assertStringContainsString('->scriptFormat(),', $php);
    }

    #[DataProvider('trips')]
    public function testTheControllerBuildsTheTripsSummary(string $mode, string $airline, string $var): void
    {
        $php = self::controller($mode);

        self::assertStringContainsString("\${$var}Sidebar = ", $php);
        self::assertStringContainsString('SphinxBookingSidebarBuilder::build(', $php);
        self::assertStringContainsString(")->withTrip(\n", $php);
        self::assertStringContainsString('SphinxBookingSidebarBuilder::tripLegs(', $php);
        self::assertStringContainsString('SphinxBookingSidebarBuilder::tripIncludes(', $php);
        self::assertStringContainsString("\$view->assign('travel_booking_sidebar', fn_travel_core_booking_sidebar_view(\${$var}Sidebar));", $php);
    }

    public function testAPackageNamesItsKindAndLeadsBackToItsDeparture(): void
    {
        $php = self::controller('package_booking_form');

        foreach (['flight', 'bus', 'hotel'] as $kind) {
            self::assertStringContainsString("__('sphinx_holidays.trip_kind_{$kind}')", $php);
        }
        // Back to the hotel page on this departure: its city and its own day,
        // the flight's and not the check-in, with each room's guests.
        self::assertStringContainsString("            'departure_id' => \$departure_id,\n            'departure_date' => \$pkgDeparture,\n", $php);
        self::assertStringContainsString("\$pkgDeparture = PackageHotelOffers::departureDate(RequestCoerce::string(\$_REQUEST, 'departure_date'), \$offer);", $php);
        self::assertStringContainsString('...BookingChange::guestParams([', $php);
    }

    /**
     * The city and the day a package leaves from: the offer names neither
     * well enough for the page's bar, so they ride the results' link, the
     * form and a refused form's way back, to the cart line.
     */
    public function testAPackagesDepartureReachesTheCartLine(): void
    {
        $form = self::template('package_booking_form');
        self::assertStringContainsString('<input type="hidden" name="departure_id" value="{$sphinx_package_booking.departure_id}">', $form);
        self::assertStringContainsString('<input type="hidden" name="departure_date" value="{$sphinx_package_booking.departure_date|escape:html}">', $form);
        self::assertStringContainsString(
            '&departure_id=`$sphinx_package_params.departure_id`&departure_date=`$sphinx_package_params.departure_date`',
            self::template('package_search'),
        );

        $cart = self::controller('package_add_to_cart');
        self::assertStringContainsString("            'departure_id' => RequestCoerce::int(\$_REQUEST, 'departure_id'),\n            'departure_date' => RequestCoerce::string(\$_REQUEST, 'departure_date'),\n        ])];", $cart, 'a refused form keeps them');
    }

    /** A circuit: "Plecare" and "Întoarcere" over its dates, its own picture when its product has none. */
    public function testACircuitNamesItsDatesAndKeepsItsPicture(): void
    {
        $php = self::controller('circuit_booking_form');

        self::assertStringContainsString("__('sphinx_holidays.trip_kind_circuit')", $php);
        self::assertStringContainsString("TypeCoerce::toString(__('sphinx_holidays.departure')),\n        TypeCoerce::toString(__('sphinx_holidays.trip_return')),\n        TypeCoerce::toString(\$quote['image'] ?? ''),", $php);
        self::assertStringContainsString("\$cirReturn = \$cirDepartTs > 0 ? date('Y-m-d', (int) strtotime('+' . \$cirNights . ' days', \$cirDepartTs)) : '';", $php);
    }
}
