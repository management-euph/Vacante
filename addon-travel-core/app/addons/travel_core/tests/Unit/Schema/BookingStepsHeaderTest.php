<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * Pins the booking page header (components/booking_steps.tpl): a three-step
 * progress bar, full width, with the page title kept for screen readers. The
 * bar itself is components/booking_steps_nav.tpl, which the checkout shows
 * too, at step 3 (components/checkout_page.tpl).
 *
 * The stepper rule a later edit could quietly break: only a PAST step is a
 * link (Offer, back to the offer the guest picked; at the checkout the
 * booking details as well); the current step is marked; the future step is
 * never a link, because clicking ahead to payment before the guest details
 * are in only produces validation errors.
 */
final class BookingStepsHeaderTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 7);
    }

    /** The header's markup, its template comments left out (they name the bar's file and steps). */
    private static function tpl(): string
    {
        return self::component('booking_steps.tpl');
    }

    private static function component(string $file): string
    {
        $source = (string) file_get_contents(
            self::root() . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/' . $file,
        );

        return str_replace("\r\n", "\n", (string) preg_replace('/\{\*.*?\*\}/s', '', $source));
    }

    /**
     * The bar as one step prints it: 2, above the booking form, or 3, above
     * the checkout. What the template prints for the other one is left out.
     */
    private static function bar(int $step): string
    {
        $nav = self::component('booking_steps_nav.tpl');
        $if = strpos($nav, "\n        {if \$bsn_at == 3}\n");
        self::assertIsInt($if, 'the bar tells step 3 from step 2');
        $else = strpos($nav, "\n        {else}\n", $if);
        self::assertIsInt($else);
        $end = strpos($nav, "\n        {/if}\n", $else);
        self::assertIsInt($end);

        return substr($nav, 0, $if)
            . ($step === 3 ? substr($nav, $if, $else - $if) : substr($nav, $else, $end - $else))
            . substr($nav, $end);
    }

    public function testNewBookingTitleIsForScreenReadersOnly(): void
    {
        $tpl = self::tpl();

        self::assertStringContainsString('<div class="travel-booking-head', $tpl);
        // A new booking: the H1 stays for screen readers and search engines; the bar says where the guest is.
        self::assertStringContainsString('<h1 class="travel-booking-head__title{if !$bs_edit_mode|default:false} travel-sr-only{/if}">', $tpl);
        self::assertStringContainsString('__("travel_core.complete_booking_title")', $tpl);
        // Edit mode keeps its own, visible title.
        self::assertStringContainsString('{$bs_default_title = $page_title', $tpl);
        self::assertStringContainsString('$bs_title|default:$bs_default_title', $tpl);
        $bar = strpos($tpl, '{include file="addons/travel_core/components/booking_steps_nav.tpl" bsn_current=2 bsn_offer_url=$bs_back}');
        self::assertIsInt($bar, 'the bar, at its second step');
        self::assertLessThan($bar, strpos($tpl, '<h1'), 'title first, then the steps');
        // Editing a cart line is no step of a new booking: no bar there.
        self::assertStringEndsWith('{if !$bs_edit_mode|default:false}', rtrim(substr($tpl, 0, $bar)));
    }

    /**
     * Offer → Booking details → Payment, on the booking form and above the
     * checkout: no Confirmation step (CS-Cart's page after payment is that).
     */
    public function testThreeStepsAndNoConfirmation(): void
    {
        foreach ([2, 3] as $step) {
            $bar = self::bar($step);

            self::assertSame(3, substr_count($bar, '<li class="travel-steps__item'), "step {$step}");
            $offer = strpos($bar, '__("travel_core.step_offer")');
            $details = strpos($bar, '__("travel_core.step_details")');
            $payment = strpos($bar, '__("travel_core.step_payment")');
            self::assertNotFalse($offer);
            self::assertNotFalse($details);
            self::assertNotFalse($payment);
            self::assertLessThan($details, $offer, "step {$step}");
            self::assertLessThan($payment, $details, "step {$step}");
            self::assertStringNotContainsString('step_confirmation', $bar);
            self::assertStringNotContainsString('step_search', $bar);
            self::assertStringNotContainsString('step_guests', $bar);
        }
    }

    /** On the booking form only the Offer is behind the guest. */
    public function testOnlyTheOfferStepIsALink(): void
    {
        $bar = self::bar(2);

        self::assertSame(1, substr_count($bar, '<a '), 'exactly one link: Offer');
        $link = strpos($bar, '<a class="travel-steps__link"');
        $done = strpos($bar, 'travel-steps__item--done');
        $active = strpos($bar, 'travel-steps__item--active');
        self::assertNotFalse($link);
        self::assertGreaterThan($done, $link);
        self::assertLessThan($active, $link, 'the link lives in the done step');
        self::assertStringContainsString('href="{$bsn_offer_url|fn_url}"', $bar);
        self::assertStringContainsString('{if $bsn_offer_url|default:""}', $bar, 'without a way back the step is done, not linked');
        self::assertStringContainsString('$bs_search_url|default:$travel_booking_sidebar.change_url', self::tpl());

        // The upcoming step is plain text.
        $upcoming = substr($bar, (int) strpos($bar, 'travel-steps__item--upcoming'));
        self::assertStringNotContainsString('<a ', $upcoming);
        self::assertSame(1, substr_count($bar, 'travel-steps__item--upcoming'));
    }

    /**
     * Above the checkout the first two steps are done, each a way back when
     * the page knows to which booking (ViewModels\CheckoutPageFactory), and
     * Payment is the current one: nothing is left ahead.
     */
    public function testAtTheCheckoutTheTwoPastStepsAreTheLinks(): void
    {
        $bar = self::bar(3);

        self::assertSame(2, substr_count($bar, 'travel-steps__item--done'));
        self::assertSame(2, substr_count($bar, '<a class="travel-steps__link"'));
        self::assertSame(2, substr_count($bar, '<a '));
        self::assertStringNotContainsString('travel-steps__item--upcoming', $bar);
        self::assertStringNotContainsString('step_locked_hint', $bar);
        self::assertStringContainsString('{if $bsn_details_url|default:""}', $bar, 'without a way back the step is done, not linked');
        self::assertStringContainsString('href="{$bsn_details_url|fn_url}"', $bar);
        self::assertStringContainsString('__("travel_core.edit_back_to_booking")', $bar, 'the link says where it leads');

        $offer = strpos($bar, 'href="{$bsn_offer_url|fn_url}"');
        $details = strpos($bar, 'href="{$bsn_details_url|fn_url}"');
        $active = strpos($bar, 'travel-steps__item--active');
        self::assertIsInt($offer);
        self::assertIsInt($details);
        self::assertIsInt($active);
        self::assertLessThan($details, $offer);
        self::assertLessThan($active, $details);
        $payment = substr($bar, $active);
        self::assertStringContainsString('__("travel_core.step_payment")', $payment);
        self::assertStringNotContainsString('<a ', $payment, 'the step the guest is on is no link');

        // The checkout asks for this form and hands it both ways back.
        self::assertStringContainsString(
            '{include file="addons/travel_core/components/booking_steps_nav.tpl" bsn_current=3 bsn_offer_url=$tcp.offer_url bsn_details_url=$tcp.details_url}',
            self::component('checkout_page.tpl'),
        );
    }

    /**
     * Three equal, underlined segments. On a phone only the current step
     * keeps its words on screen; the others' words stay for screen readers
     * (clipped, never display:none, so the Offer link keeps its name).
     */
    public function testBarIsThreeSegmentsAndPhonesKeepTheWordsForScreenReaders(): void
    {
        $css = (string) file_get_contents(
            self::root() . '/addon-travel-core/design/themes/responsive/css/addons/travel_core/booking-pages.css',
        );

        // The checkout's bar is drawn by the same rules as the booking page's.
        self::assertMatchesRegularExpression('/:is\(\.travel-booking-page, \.travel-checkout\) \.travel-steps \{\s*display: grid; grid-template-columns: repeat\(3, minmax\(0, 1fr\)\);/', $css);
        self::assertMatchesRegularExpression('/:is\(\.travel-booking-page, \.travel-checkout\) \.travel-steps__item \{[^}]*border-bottom: 4px solid/', $css);
        self::assertDoesNotMatchRegularExpression('/\.travel-booking-page \.(travel-steps|travel-sr-only)/', $css, 'no rule of the bar is left to the booking page alone');
        $phone = substr($css, (int) strpos($css, '@media (max-width: 640px) {'));
        $phone = substr($phone, 0, (int) strpos($phone, "\n}\n"));
        self::assertStringContainsString('.travel-steps__item--upcoming .travel-steps__label {', $phone);
        self::assertStringContainsString('clip: rect(0, 0, 0, 0)', $phone);
        self::assertStringNotContainsString('display: none', $phone);
        // The room goes to the step that keeps its words: the second, or at the checkout the third.
        self::assertStringContainsString('.travel-steps { grid-template-columns: auto minmax(0, 1fr) auto; }', $phone);
        self::assertStringContainsString('.travel-steps--at-3 { grid-template-columns: auto auto minmax(0, 1fr); }', $phone);
        self::assertStringContainsString('<ol class="travel-steps travel-steps--at-{$bsn_at}">', self::component('booking_steps_nav.tpl'));
    }

    /** The back link under the form names the same place as the Offer step. */
    public function testBackLinksSayBackToTheOffer(): void
    {
        $root = self::root();
        foreach ([
            'addon-eurosite/design/themes/responsive/templates/addons/eurosite/views/eurosite_booking/booking_form.tpl',
            'addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl',
            'addon-novoton-holidays/design/themes/nova_theme/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl',
        ] as $form) {
            $src = (string) file_get_contents($root . '/' . $form);
            self::assertStringContainsString('fa_back_label=__("travel_core.back_to_offer")', $src, $form);
            self::assertStringNotContainsString('back_to_results', $src, $form);
        }
    }

    public function testCurrentStepIsMarkedForAssistiveTech(): void
    {
        foreach ([2, 3] as $step) {
            $bar = self::bar($step);

            self::assertSame(1, substr_count($bar, 'aria-current="step"'), "step {$step}: one current step");
            self::assertStringContainsString('travel-steps__item--active" aria-current="step"', $bar);
            self::assertSame(1, substr_count($bar, 'travel_core.step_current'), "step {$step}");
            self::assertStringContainsString('<nav class="travel-steps-nav" aria-label="{__("travel_core.booking_progress")|escape:html}">', $bar);
            // The number in the current step's circle is the step's own.
            $active = substr($bar, (int) strpos($bar, 'travel-steps__item--active'));
            self::assertStringContainsString('<span class="travel-steps__badge" aria-hidden="true">' . $step . '</span>', substr($active, 0, (int) strpos($active, '</li>')));
        }
        self::assertStringContainsString('travel_core.step_locked_hint', self::bar(2));
    }

    public function testShortLabelsHaveBothLanguages(): void
    {
        $keys = require self::root() . '/addon-travel-core/app/addons/travel_core/lang_keys.php';
        self::assertIsArray($keys);
        $markup = self::tpl() . self::component('booking_steps_nav.tpl');
        foreach (['complete_booking_title' => 'Complete Booking', 'step_offer' => 'Offer', 'step_details' => 'Booking details', 'step_payment' => 'Payment', 'step_offer_back' => null, 'step_locked_hint' => null, 'step_current' => null, 'edit_back_to_booking' => null, 'booking_progress' => null] as $key => $en) {
            $row = $keys['travel_core.' . $key] ?? null;
            self::assertIsArray($row, $key);
            self::assertNotSame('', $row['ro'] ?? '', $key . ' ro');
            if ($en !== null) {
                self::assertSame($en, $row['en'] ?? null);
            }
            self::assertStringContainsString('__("travel_core.' . $key . '")', $markup);
        }
        self::assertStringContainsString('__("travel_core.step_counter", ["[current]" => $bsn_at, "[total]" => 3])', $markup);
        foreach (['en', 'ro'] as $language) {
            self::assertStringContainsString('[current]', $keys['travel_core.step_counter'][$language] ?? '', $language);
            self::assertStringContainsString('[total]', $keys['travel_core.step_counter'][$language] ?? '', $language);
        }
    }

    /** The breadcrumb is gone from the three booking pages (the title row replaces it). */
    public function testBookingPagesAddNoBreadcrumb(): void
    {
        foreach ([
            'addon-sphinx-holidays/app/addons/sphinx_holidays/controllers/frontend/sphinx_booking/booking_form.php',
            'addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/booking_form.php',
            'addon-eurosite/app/addons/eurosite/controllers/frontend/eurosite_booking/booking_form.php',
        ] as $controller) {
            $src = (string) file_get_contents(self::root() . '/' . $controller);
            self::assertStringNotContainsString('fn_add_breadcrumb(', $src, $controller);
            self::assertStringContainsString("'page_title'", $src, $controller . ' keeps the <title>');
        }
    }

    /**
     * The summary is an ordinary column that grows with its cards and scrolls
     * with the page: no stickiness, no height cap, no scroll area of its own.
     * The capped, sticky column gave laptops a second scrollbar, let the wheel
     * scroll the card instead of the page and cut the photo's top off. The
     * price and cancellation cards stay in their wrapper, which keeps no box.
     */
    public function testTheSummaryScrollsWithThePageWithoutAScrollbarOfItsOwn(): void
    {
        $sidebar = (string) file_get_contents(
            self::root() . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_sidebar.tpl',
        );
        $wrapper = strpos($sidebar, '<div class="travel-bsidebar__sticky">');
        self::assertNotFalse($wrapper);
        self::assertLessThan(strpos($sidebar, 'travel-bcard--price'), $wrapper, 'the price card is inside the wrapper');
        self::assertLessThan(strpos($sidebar, '</aside>'), (int) strpos($sidebar, 'id="travel-cancel-card"'));

        foreach (['responsive', 'nova_theme'] as $theme) {
            $css = (string) file_get_contents(
                self::root() . '/addon-travel-core/design/themes/' . $theme . '/css/addons/travel_core/booking-pages.css',
            );
            self::assertDoesNotMatchRegularExpression('/\.travel-bsidebar \{[^}]*(position: sticky|max-height|overflow-y)/', $css, $theme);
            self::assertDoesNotMatchRegularExpression('/\.travel-bcard--price \{[^}]*position: sticky/', $css, $theme);
            self::assertMatchesRegularExpression('/\.travel-bsidebar__sticky \{\s*display: contents;/', $css, $theme);
        }
    }

    /**
     * Deposit / balance under the total: rendered by the page (sphinx) and
     * refilled by novoton's re-price, from one partial.
     */
    public function testPaymentSplitIsWiredForEveryPath(): void
    {
        $root = self::root();
        $sidebar = (string) file_get_contents($root . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_sidebar.tpl');
        // Information under the total where no choice is offered; the choice lives in the form.
        self::assertStringContainsString('{if !$tbs_ps_form}<div id="travel-price-split">{include file="addons/travel_core/components/booking_payment_split.tpl" ps=$tbs.payment_split|default:[] ps_form=""}</div>{/if}', $sidebar);
        $choice = (string) file_get_contents($root . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_pay_choice.tpl');
        self::assertStringContainsString('id="travel-price-split" data-deposit-form="{$pc_form|escape:html}">{include file="addons/travel_core/components/booking_payment_split.tpl" ps=$pc_tbs.payment_split|default:[] ps_form=$pc_form}', $choice);
        self::assertStringContainsString('!$is_edit_mode|default:false && fn_travel_core_deposit_offered($pc_addon)', $choice);

        $partial = (string) file_get_contents($root . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_payment_split.tpl');
        foreach (['split_deposit', 'split_balance', 'due_by'] as $key) {
            self::assertStringContainsString('__("travel_core.' . $key . '"', $partial);
        }

        self::assertStringContainsString('$factory->split($installments, $primaryTotal)', (string) file_get_contents($root . '/addon-sphinx-holidays/app/addons/sphinx_holidays/src/ViewModels/SphinxBookingSidebarBuilder.php'));
        self::assertStringContainsString('\'split_html\' => $split_html', (string) file_get_contents($root . '/addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/ajax_recalculate_price.php'));
        self::assertStringContainsString('renderPaymentSplit(data, isMultiRoom);', (string) file_get_contents($root . '/addon-novoton-holidays/js/addons/novoton_holidays/booking-form.js'));

        $keys = require $root . '/addon-travel-core/app/addons/travel_core/lang_keys.php';
        self::assertIsArray($keys);
        self::assertSame('Avans', $keys['travel_core.split_deposit']['ro'] ?? null);
        self::assertSame('Rest de plată', $keys['travel_core.split_balance']['ro'] ?? null);
    }

    /** One h1 per page: the sidebar hotel name steps down to h2. */
    public function testSidebarHotelNameIsNotASecondH1(): void
    {
        $sidebar = (string) file_get_contents(
            self::root() . '/addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_sidebar.tpl',
        );

        self::assertStringContainsString('<h2 class="travel-bsidebar-name">', $sidebar);
        self::assertStringNotContainsString('<h1', $sidebar);
    }

    /**
     * Editing a cart line: no progress bar, a header saying what is being
     * changed: "Edit booking details #22" over the sidebar's hotel, place
     * and dates. Both edit pages hand it their booking's number.
     */
    public function testEditModeSaysWhichBookingIsBeingChanged(): void
    {
        $tpl = self::tpl();

        self::assertStringContainsString('__("travel_core.edit_booking_title", ["[id]" => $bs_booking_ref])', $tpl);
        self::assertStringContainsString('<p class="travel-booking-head__context">{$bs_tbs.name|escape:html}', $tpl);
        self::assertStringContainsString('{$bs_tbs.check_in|escape:html} &ndash; {$bs_tbs.check_out|default:""|escape:html}', $tpl);

        $root = self::root();
        foreach ([
            'addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl' => 'bs_booking_ref=$booking_id|default:""',
            'addon-novoton-holidays/design/themes/nova_theme/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl' => 'bs_booking_ref=$booking_id|default:""',
            'addon-sphinx-holidays/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/booking_form.tpl' => 'bs_booking_ref=$edit_booking_id|default:""',
        ] as $form => $ref) {
            self::assertStringContainsString($ref, (string) file_get_contents($root . '/' . $form), $form);
        }
    }
}
