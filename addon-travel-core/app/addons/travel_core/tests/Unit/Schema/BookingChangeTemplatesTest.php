<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\BookingChange;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;
use Tygh\Addons\TravelCore\Tests\Support\TemplateSource;

/**
 * Pins what the hotel page shows while a booking in the cart is being
 * changed (functions/booking_change.php): the note with the way back
 * (components/booking_change_banner.tpl), above the search bar and on top
 * of the rooms found, and "Chosen now" on the option the booking has
 * (components/design_a_till.tpl, Results\CurrentChoice). A visitor who is
 * changing nothing sees neither.
 */
final class BookingChangeTemplatesTest extends TestCase
{
    private static function addonRoot(): string
    {
        return dirname(__DIR__, 6);
    }

    private static function component(string $file): string
    {
        return TemplateSource::code(self::addonRoot() . '/design/themes/responsive/templates/addons/travel_core/components/' . $file);
    }

    // ── The note ───────────────────────────────────────────────────────

    public function testTheNotePrintsNothingWithoutAnOpenChange(): void
    {
        $parts = TemplateSource::parts(self::component('booking_change_banner.tpl'));

        self::assertCount(1, $parts, 'nothing stands outside the check');
        self::assertSame(['if fn_travel_core_booking_change_line()'], array_keys(TemplateSource::branches($parts[0])));
    }

    /** It says the booking is safe until another is chosen, and its link leads back to the payment. */
    public function testTheNoteSaysWhatHappensAndHasTheWayBack(): void
    {
        $note = self::component('booking_change_banner.tpl');

        self::assertStringContainsString('<div class="travel-change travel-change--{$bcb_place|default:"page"}" role="note">', $note);
        self::assertStringContainsString('<strong>{__("travel_core.change_open_lead")}</strong> {__("travel_core.change_open_text")}', $note);
        self::assertStringContainsString('<a class="travel-change__keep" href="{"' . BookingChange::KEEP . '"|fn_url}" rel="nofollow">{__("travel_core.change_keep")}</a>', $note);
    }

    /** Above the search bar, outside what the search replaces, so that it is there before and while the rooms load. */
    public function testTheNoteIsAboveTheSearchBar(): void
    {
        $mount = self::component('booking_form_mount.tpl');
        $include = '{include file="addons/travel_core/components/booking_change_banner.tpl" bcb_place="page"}';

        self::assertSame(1, substr_count($mount, 'booking_change_banner.tpl'));
        self::assertLessThan(strpos($mount, 'travel-search-results-page'), strpos($mount, $include));
        self::assertNotFalse(strpos($mount, $include));
        $outside = array_filter(TemplateSource::parts($mount), static fn (string $part): bool => !str_starts_with($part, '{if '));
        self::assertStringContainsString($include, implode("\n", $outside), 'under no condition of the page\'s own');
    }

    /**
     * Once on top of the rooms found: for one room above its list, for
     * several rooms above the groups, whose lists (design_a_results.tpl, one
     * per group) leave it out.
     */
    public function testTheNoteIsOnceOnTopOfTheRoomsFound(): void
    {
        $include = '{include file="addons/travel_core/components/booking_change_banner.tpl" bcb_place="results"}';

        $results = self::component('design_a_results.tpl');
        self::assertSame(1, substr_count($results, 'booking_change_banner.tpl'));
        self::assertStringContainsString('{if !$travel_pdpa_group}' . $include . '{/if}', $results);
        self::assertLessThan(strpos($results, '<section class="travel-pdpa-results'), strpos($results, $include));

        $groups = self::component('design_a_groups.tpl');
        self::assertSame(1, substr_count($groups, 'booking_change_banner.tpl'));
        self::assertLessThan(strpos($groups, '<section class="travel-pdpa-multi"'), strpos($groups, $include));
        self::assertNotFalse(strpos($groups, $include));
    }

    /** The page scrolls to the rooms: there the note is read, and the first one would be the same words twice. */
    public function testTheNoteAboveTheSearchBarGoesWhenTheRoomsHaveIt(): void
    {
        self::assertStringContainsString(
            'body:has(.travel-change--results) .travel-change--page { display: none; }',
            (string) file_get_contents(self::addonRoot() . '/design/themes/responsive/css/addons/travel_core/booking-pages.css'),
        );
    }

    // ── "Chosen now" ───────────────────────────────────────────────────

    /** @return array<string, string> the till's button and what stands with it, by condition, for one room */
    private static function callToAction(): array
    {
        $till = TemplateSource::parts(self::component('design_a_till.tpl'));
        $byRooms = TemplateSource::branches((string) end($till));
        self::assertSame(['if $travel_pdpa_group', 'else'], array_keys($byRooms), 'several rooms, one room');

        self::assertSame(1, preg_match('~<div class="travel-pdpa-cta">(.*)</div>\s*</div>$~s', $byRooms['else'], $cta));
        $blocks = [];
        foreach (TemplateSource::parts($cta[1]) as $part) {
            $blocks += TemplateSource::branches($part);
        }

        return $blocks;
    }

    /**
     * The option as it is booked: "Chosen now" and no button, as booking it
     * again would change nothing. The same option at another price: both,
     * the button books it at today's price. Any other option: the button.
     */
    public function testChosenNowStandsInPlaceOfTheButtonOnlyWhenNothingWouldChange(): void
    {
        $blocks = self::callToAction();

        self::assertSame(
            ['if $travel_pdpa_option.current|default:false', 'if !$travel_pdpa_option.current_same|default:false'],
            array_keys($blocks),
            'nothing of the call to action stands outside the two, and neither hides the other',
        );
        [$now, $button] = array_values($blocks);
        self::assertStringContainsString('<p class="travel-pdpa-now">', $now);
        self::assertStringContainsString('{__("travel_core.pdpa_r_chosen_now")}', $now);
        self::assertStringNotContainsString('href=', $now);
        self::assertStringStartsWith('<a href="{$travel_pdpa_option.book_url|escape:html}" class="travel-pdpa-btn travel-pdpa-till__btn"', $button);
        self::assertStringContainsString('{__("travel_core.pdpa_r_no_pay_yet")}', $button, 'what goes with the button goes with it');
        self::assertStringContainsString('{__("travel_core.pdpa_r_reply_48h")}', $button);
    }

    /** The page's script keeps the room they have in sight, whatever is filtered or arrives later: the card tells it which one. */
    public function testTheCardOfTheirRoomSaysSoToTheScript(): void
    {
        self::assertStringContainsString(
            ' data-travel-room{if $travel_pdpa_room.current|default:false} data-travel-current="{$travel_pdpa_room.chosen|escape:html}"{/if}',
            self::component('design_a_room.tpl'),
        );
        self::assertStringContainsString(
            "room.hasAttribute('data-travel-current')",
            (string) file_get_contents(self::addonRoot() . '/js/addons/travel_core/pdp-design-a.js'),
        );
    }

    /** Several rooms are chosen again one by one: no option of theirs is marked (Results\CurrentChoice). */
    public function testSeveralRoomsAreNotMarked(): void
    {
        $till = TemplateSource::parts(self::component('design_a_till.tpl'));
        $group = TemplateSource::branches((string) end($till))['if $travel_pdpa_group'];

        self::assertStringContainsString('data-travel-choose', $group);
        self::assertStringNotContainsString('.current', $group);
        self::assertStringNotContainsString('pdpa_r_chosen_now', $group);
    }

    // ── The notice ─────────────────────────────────────────────────────

    /** PHP says it, so the tests that look for the templates' labels do not see this one. */
    public function testTheNoticeOfAChangedBookingIsInBothLanguages(): void
    {
        self::assertStringContainsString("__('travel_core.booking_changed')", SourceCode::body(dirname(__DIR__, 3) . '/functions/booking_change.php', 'function fn_travel_core_booking_added('));

        $labels = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($labels);
        $label = $labels['travel_core.booking_changed'] ?? null;
        self::assertIsArray($label);
        self::assertNotSame('', $label['en'] ?? '');
        self::assertNotSame('', $label['ro'] ?? '');
    }
}
