<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * Pins the shared cart/checkout booking card — ONE component for every
 * provider's cart line (ported from novoton's per-provider hooks, which are
 * deleted). Every value comes prepared from fn_travel_core_cart_booking_card()
 * (ViewModels\CartBookingCardFactory, unit-tested on its own), so the markup
 * carries no provider branch, no decoding and no inline JS or styles; a
 * detail a provider does not supply arrives empty and its block is skipped.
 */
final class CartBookingDetailsTest extends TestCase
{
    private static function tpl(string $rel): string
    {
        $path = dirname(__DIR__, 6) . '/design/themes/responsive/templates/addons/travel_core/' . $rel;
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private static function code(string $tpl): string
    {
        return (string) preg_replace('/\{\*.*?\*\}/s', '', $tpl);
    }

    private static function css(): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/responsive/css/addons/travel_core/booking-pages.css'));
    }

    public function testCardRendersThePreparedViewArrayOnly(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        self::assertStringContainsString("{\$tcc = fn_travel_core_cart_booking_card(\$product|default:[], \$key|default:'')}", $card);
        self::assertStringContainsString('{if $tcc}', $card);
        // No provider branch, labels from travel_core keys only.
        self::assertStringNotContainsString('travel_provider', $card);
        self::assertStringNotContainsString('novoton_holidays.', $card);
        self::assertStringNotContainsString('sphinx_holidays.', $card);
        // Nothing derived in the markup any more.
        self::assertStringNotContainsString('json_decode', $card);
        self::assertStringNotContainsString('date_format', $card);
        // Collapsibles are native <details>: no JS, no onclick handlers.
        self::assertStringContainsString('<details class="travel-ccard-disclosure"', $card);
        self::assertStringNotContainsString('<script', $card);
        self::assertStringNotContainsString('{script', $card);
        self::assertStringNotContainsString('onclick', $card);
        // The edit link comes built from the view model.
        self::assertStringContainsString('{$tcc.edit_url|fn_url}', $card);
        // The full terms reuse the booking page's one timeline partial.
        self::assertStringContainsString('components/booking_terms_timeline.tpl" tt=$tcc.terms', $card);
    }

    public function testGuestListEscapesNamesAndMarksTheLeadGuest(): void
    {
        $body = self::code(self::tpl('components/cart_booking_room_body.tpl'));

        self::assertStringContainsString('{$cbr_guest.name|escape:html}', $body);
        self::assertStringContainsString('travel_core.lead_guest', $body);
        self::assertStringContainsString('travel_core.years_old', $body);
        self::assertStringContainsString('{$smarty.foreach.cbr_guests.iteration}', $body);
    }

    public function testCheckoutSummaryUsesTheSidebarFormAndCartPagesTheDefault(): void
    {
        self::assertStringContainsString('tcc_context="sidebar"', self::tpl('hooks/block_checkout/product_extra.post.tpl'));
        self::assertStringNotContainsString('tcc_context', self::tpl('hooks/checkout/product_info.post.tpl'));
        self::assertStringNotContainsString('tcc_context', self::tpl('hooks/cart_content/product_info.post.tpl'));

        // The sidebar form hides the core product line above it — by the
        // card's own position, never by a theme's class names.
        $css = (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/responsive/css/addons/travel_core/booking-pages.css');
        $hide = ':where(li, div) > :not(li, .travel-ccard, a[href*="checkout.delete"], :has(a[href*="checkout.delete"])):has(~ .travel-ccard--sidebar) { display: none; }';
        self::assertStringContainsString($hide, $css);
        self::assertStringNotContainsString(':where(li, div) > :not(li, .travel-ccard):has(~ .travel-ccard--sidebar)', $css);
    }

    /**
     * REGRESSION: hiding every element before the sidebar card also hid the
     * core's remove button, so a travel line could not be removed at
     * checkout; and on phones, where the stay-summary block hides the card,
     * the line showed nothing at all. The card opens with the hotel's photo,
     * so the button sits on a white disc: a cross drawn straight on a photo
     * is lost on half of them.
     */
    public function testCheckoutSummaryKeepsTheRemoveButton(): void
    {
        $css = self::css();
        $hide = ':not(li, .travel-ccard, a[href*="checkout.delete"], :has(a[href*="checkout.delete"])):has(~ .travel-ccard--sidebar) { display: none; }';

        // Every rule hiding the line spares the remove link (and a wrapper of it).
        self::assertSame(2, substr_count($css, $hide));
        self::assertSame(2, substr_count($css, ':has(~ .travel-ccard--sidebar)'));
        // ... and it is placed in the photo's corner, on its white disc.
        $place = ':where(li, div):has(> .travel-ccard--sidebar) > :is(a[href*="checkout.delete"], :has(a[href*="checkout.delete"])) {';
        self::assertSame(2, substr_count($css, $place));
        $at = 0;
        foreach (['wide', 'phone'] as $screen) {
            $at = (int) strpos($css, $place, $at);
            $rule = substr($css, $at, (int) strpos($css, '}', $at) - $at);
            $at += strlen($place);
            foreach (['position: absolute;', 'z-index: 1;', 'min-width: 32px;', 'min-height: 32px;', 'border-radius: 999px;', 'background: rgba(255, 255, 255, 0.94);'] as $declaration) {
                self::assertStringContainsString($declaration, $rule, "{$screen}: {$declaration}");
            }
        }
        // A hotel without a photo opens with its name: that keeps clear of the button.
        self::assertStringContainsString('.travel-ccard--sidebar .travel-ccard-hotel__text:first-child { padding-right: 56px; }', $css);

        // On phones the line is hidden only while the card shows, i.e. when
        // the stay-summary block (which hides the card there) is absent.
        $phones = substr($css, (int) strpos($css, "@media (max-width: 767px) {\n    body:not(:has(.travel-stay-summary))"));
        self::assertStringStartsWith('@media (max-width: 767px)', $phones);
        self::assertStringContainsString('body:not(:has(.travel-stay-summary)) :where(li, div) > ' . $hide, $phones);
        self::assertStringContainsString('body:has(.travel-stay-summary) .travel-ccard--sidebar { display: none; }', $css);
    }

    /** Found on a real store: the theme's own font for links drew the hotel's name thin and small. */
    public function testTheHotelsNameKeepsTheCardsFontInALink(): void
    {
        self::assertStringContainsString('.travel-ccard-hotel__name { font-size: 20px; font-weight: 700;', self::css());
        self::assertStringContainsString('.travel-ccard-hotel__name a { font-size: inherit; font-weight: inherit;', self::css());
    }

    /**
     * Found on a real store: asked for 400 x 264 of a 4:3 photo, CS-Cart put
     * white beside it, and the checkout card showed a narrower photo with
     * square corners. A thumbnail is asked by width alone, at most the
     * photo's own, and the box crops it.
     */
    public function testAPhotoIsNeverAskedInAnotherShapeOrWiderThanItIs(): void
    {
        $photo = self::code(self::tpl('components/hotel_photo.tpl'));

        self::assertStringContainsString('{$travel_photo_x = $pair.detailed.image_x|default:$pair.icon.image_x|default:0}', $photo);
        self::assertStringContainsString('{if $travel_photo_x > 0 && $travel_photo_x < $width}{$width = $travel_photo_x}{/if}', $photo);
        self::assertStringContainsString('{include file="common/image.tpl" images=$pair image_width=$width no_ids=true}', $photo);
        foreach (['components/cart_booking_details.tpl', 'components/booking_sidebar.tpl', 'blocks/stay_summary.tpl'] as $page) {
            $code = self::code(self::tpl($page));
            self::assertStringContainsString('components/hotel_photo.tpl" pair=', $code, $page);
            self::assertStringNotContainsString('common/image.tpl', $code, $page);
        }
        $css = self::css();
        foreach (['.travel-ccard-hotel__photo img {', '.travel-booking-page .travel-bsidebar-hero img {', '.travel-stay-summary__photo img {'] as $rule) {
            $start = strpos($css, $rule);
            self::assertIsInt($start, $rule);
            self::assertStringContainsString('object-fit: cover', substr($css, $start, (int) strpos($css, '}', $start) - $start), $rule);
        }
    }

    /**
     * The checkout card opens with the hotel's photo, as wide as the card:
     * the booking page's own thumbnail, so CS-Cart makes one file for both,
     * cropped to its box and never stretched. A hotel without a photo gets no
     * empty box.
     */
    public function testTheCheckoutCardOpensWithTheHotelsPhoto(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        self::assertMatchesRegularExpression(
            '~\{if \$tcc\.hotel\.image_pair\}\s*<div class="travel-ccard-hotel__photo">\s*\{include file="addons/travel_core/components/hotel_photo\.tpl" pair=\$tcc\.hotel\.image_pair width=800\}\s*</div>\s*\{/if\}~',
            $card,
        );
        self::assertSame(1, substr_count($card, 'components/hotel_photo.tpl'));
        $photo = strpos($card, 'travel-ccard-hotel__photo');
        $name = strpos($card, '<span class="travel-ccard-hotel__name">');
        $dates = strpos($card, '<div class="travel-ccard-dates">');
        self::assertIsInt($photo);
        self::assertIsInt($name);
        self::assertIsInt($dates);
        self::assertLessThan($name, $photo, 'the photo opens the card');
        self::assertLessThan($dates, $name);

        $css = self::css();
        self::assertMatchesRegularExpression('/\n\.travel-ccard-hotel__photo \{ height: 224px;/', $css);
        self::assertMatchesRegularExpression('/\n\.travel-ccard-hotel__photo img \{ display: block; width: 100%;[^}]*height: 100%; object-fit: cover; \}/', $css);
        self::assertDoesNotMatchRegularExpression('/\n\.travel-ccard-hotel__photo \{[^}]*width: \d+px/', $css, 'as wide as the card, no small square');
    }

    /**
     * "Your booking details" over a photo would only push it down: at the
     * checkout the title is heard, not seen (clipped, never display: none).
     * The cart page's card has no photo and keeps it on screen.
     */
    public function testTheCheckoutCardsTitleIsForScreenReadersOnly(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        self::assertStringContainsString('<div class="travel-ccard-title{if $tcc_sidebar} travel-ccard-title--unseen{/if}">{__("travel_core.your_booking_details")}</div>', $card);
        self::assertStringContainsString('{$tcc_sidebar = $tcc_context == "sidebar"}', $card);

        self::assertSame(1, preg_match('/\n\.travel-ccard-title--unseen \{([^}]*)\}/', self::css(), $unseen));
        self::assertStringContainsString('clip: rect(0, 0, 0, 0)', $unseen[1]);
        self::assertStringNotContainsString('display: none', $unseen[1]);
        self::assertStringNotContainsString('visibility', $unseen[1]);
    }

    /**
     * The address under the hotel's name copies by a click (the shared
     * component, the name in front of what is copied), and the map is a link
     * beside it, no longer the address itself.
     */
    public function testTheCheckoutCardsAddressCopiesAndTheMapIsBesideIt(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        $location = strpos($card, '{if $tcc.hotel.location}');
        self::assertIsInt($location);
        $block = substr($card, $location, (int) strpos($card, '</span>', $location) - $location);
        self::assertStringContainsString('{include file="addons/travel_core/components/copy_address.tpl" ca_shown=$tcc.hotel.location ca_text=$tcc.hotel.copy_text}', $block);
        self::assertStringContainsString('{if $tcc.hotel.map_url}<a class="travel-ccard-hotel__map" href="{$tcc.hotel.map_url|escape:html}" target="_blank" rel="noopener">{__("travel_core.pdpa_show_map")}</a>{/if}', $block);
        self::assertLessThan(strpos($block, 'travel-ccard-hotel__map'), strpos($block, 'copy_address.tpl'));
        self::assertGreaterThan(strpos($card, '<span class="travel-ccard-hotel__name">'), $location, 'under the name');
    }

    /**
     * "Change your selection" is the checkout's: on the summary card and in
     * the phone's stay-summary block, under what was chosen. The cart page
     * and the order page get no such link, nor does a line whose booking is
     * not in this visitor's cart (change_url empty).
     */
    public function testTheChangeLinkShowsAtTheCheckoutOnly(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        self::assertSame(1, substr_count($card, '$tcc.change_url|fn_url'));
        self::assertMatchesRegularExpression(
            '~\{if \(\$tcc_sidebar \|\| \$tcc_context == "summary"\) && \$tcc\.change_url\|default:""\}\s*<a class="travel-ccard-edit travel-ccard-change" href="\{\$tcc\.change_url\|fn_url\}" rel="nofollow">.*?\{__\("travel_core\.change_selection"\)\}\s*</a>\s*\{/if\}~s',
            $card,
        );
        $link = (int) strpos($card, 'travel-ccard-change');
        self::assertGreaterThan(strpos($card, '<ul class="travel-ccard-facts">'), $link, 'under the room, the meals and the guests');
        self::assertLessThan(strpos($card, 'travel-ccard-guests'), $link);
        // The stay-summary block draws the card in its "summary" form.
        self::assertStringContainsString('tcc_context="summary"', self::tpl('blocks/stay_summary.tpl'));
    }

    /**
     * The balance of a deposit booking is a line of its own, on the booked
     * product: it says the product's name, as the hotel page does, and the
     * supplier's only when the product has none.
     */
    public function testTheBalanceLineIsCalledByTheProductsName(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        self::assertStringContainsString('{$tcc_balance_name = fn_travel_core_product_display_name($product.product_id|default:0)|default:$product.extra.hotel_name|default:""}', $card);
        self::assertStringContainsString('{$tcc_balance_name|escape:html}', $card);
        self::assertStringNotContainsString('{$product.extra.hotel_name|escape:html}', $card);
    }

    public function testTravelCoreOwnsTheCheckoutHooksAndNovotonCopiesAreGone(): void
    {
        foreach ([
            'hooks/checkout/product_info.post.tpl',
            'hooks/block_checkout/product_extra.post.tpl',
            'hooks/cart_content/product_info.post.tpl',
        ] as $hook) {
            self::assertStringContainsString(
                'addons/travel_core/components/cart_booking_details.tpl',
                self::tpl($hook),
                $hook,
            );
        }

        $repoRoot = dirname(__DIR__, 7);
        foreach ([
            'addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/hooks/checkout/product_info.post.tpl',
            'addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/hooks/block_checkout/product_extra.post.tpl',
            // With this twin present alongside travel_core's cart_content
            // hook, every novoton cart line rendered TWO stacked cards.
            'addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/hooks/cart_content/product_info.post.tpl',
        ] as $gone) {
            self::assertFileDoesNotExist($repoRoot . '/' . $gone, 'the per-provider hook copy must stay deleted');
        }
    }

    public function testPriceCorrectionDisplayIsSharedAndProviderNeutral(): void
    {
        $card = self::code(self::tpl('components/cart_booking_details.tpl'));

        // Both providers' pre-order verifiers write price_before_correction;
        // the view model turns it into price_change, the card strikes the
        // old price through and says which way it moved.
        self::assertStringContainsString('{if $tcc.price_change}', $card);
        self::assertStringContainsString('travel-ccard-pricechange__old', $card);
        self::assertStringContainsString('travel_core.price_updated_badge', $card);
        self::assertStringContainsString('travel_core.price_dropped_badge', $card);
    }

    public function testGuestCardsSupportOptionalPrefillWithoutChangingDefaults(): void
    {
        // The outer component owns the prefill parameter and delegates each
        // room to the shared room body (which novoton also includes directly
        // around its own per-room banners).
        $cards = self::tpl('components/booking_guest_cards.tpl');
        self::assertStringContainsString('{$_prefill = $guest_prefill|default:[]}', $cards);
        self::assertStringContainsString('components/booking_guest_room_body.tpl', $cards);
        self::assertStringContainsString('gb_prefill=$_prefill', $cards);

        // Edit mode passes guest_prefill keyed like the input names; absent,
        // the value attributes resolve to '' (non-edit renders unchanged).
        $body = self::tpl('components/booking_guest_room_body.tpl');
        self::assertStringContainsString("value=\"{\$_prefill.\$_pf_key.last_name|default:''|escape:html}\"", $body);
        self::assertStringContainsString("value=\"{\$_prefill.\$_pf_key.first_name|default:''|escape:html}\"", $body);
        self::assertStringContainsString("value=\"{\$_prefill.\$_pf_key.dob|default:''|escape:html}\"", $body);
    }

    /**
     * One guest row on every provider: the REQUIRED title select first (an
     * adult's Apelativ, a child's Sex copil), nothing preselected but the
     * prefilled code, its own required message; the old gender radios and
     * their parameters are gone. Off (the default), the row is as before.
     */
    public function testTheTitleSelectOpensEachGuestRow(): void
    {
        $body = self::tpl('components/booking_guest_room_body.tpl');

        self::assertStringContainsString('{$_show_title = $gb_show_title|default:false}', $body);
        self::assertStringContainsString('{$_show_child_dob = $gb_show_child_dob|default:true}', $body);
        foreach (['adult' => 'a', 'child' => 'c'] as $type => $short) {
            $select = strpos($body, 'name="guests[{$_npfx}' . $type . '_{$_i}][title]"');
            $last = strpos($body, 'name="guests[{$_npfx}' . $type . '_{$_i}][last_name]"');
            self::assertNotFalse($select, $type);
            self::assertNotFalse($last, $type);
            self::assertLessThan($last, $select, $type . ': the title comes before Nume');
            self::assertStringContainsString('<label for="guest_r{$_room_num}_' . $short . '{$_i}_title">', $body);
            self::assertStringContainsString("fn_travel_core_guest_title_options('" . $type . "', \$_t_cur)", $body);
        }
        self::assertSame(2, substr_count($body, 'class="ty-input-text travel-guest-title" required aria-required="true"'));
        self::assertStringContainsString('data-required-msg="{__("travel_core.guest_title_required")|escape:html}"', $body);
        self::assertStringContainsString('data-required-msg="{__("travel_core.guest_title_child_required")|escape:html}"', $body);
        self::assertSame(2, substr_count($body, '<option value="">{__("travel_core.guest_title_choose")}</option>'), 'nothing preselected');
        self::assertSame(2, substr_count($body, '{if $_t_val == $_t_cur} selected{/if}'), 'the prefilled code is');
        self::assertStringContainsString('travel-guest-grid{if $_show_title} travel-guest-grid--titled{/if}', $body);
        foreach (['gb_gender_options', 'gb_child_gender', '[gender]', 'travel-guest-radio'] as $gone) {
            self::assertStringNotContainsString($gone, $body, $gone);
        }

        $cards = self::tpl('components/booking_guest_cards.tpl');
        self::assertStringContainsString('gb_show_title=$show_title|default:false', $cards);
        self::assertStringContainsString('gb_show_child_dob=$show_child_dob|default:true', $cards);
        self::assertStringNotContainsString('gender_options', $cards);

        $hint = self::tpl('components/booking_guest_hint.tpl');
        self::assertStringNotContainsString('same_surname', $hint, 'the same-surname shortcut is gone');
    }

    /**
     * On a desktop a titled row keeps its four fields on one line (title,
     * Nume, Prenume, date of birth), as the approved mockup has it: the 200px
     * floor of the other rows' fields pushed the date of birth alone onto a
     * second line in the usual 724px grid beside the summary.
     */
    public function testATitledRowFitsOnOneLineOnADesktop(): void
    {
        // LF either way: a Windows checkout may store the file with CRLF.
        $css = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/responsive/css/addons/travel_core/booking-pages.css'));
        $start = strpos($css, '@media (min-width: 768px) {' . "\n" . '    .travel-booking-page .travel-guest-grid--titled .travel-guest-field {');
        self::assertNotFalse($start, 'the desktop block for titled rows');
        $block = substr($css, $start, (int) strpos($css, "\n}", $start) - $start);

        self::assertMatchesRegularExpression('/\.travel-guest-grid--titled \.travel-guest-field \{\s*min-width: 150px;/', $block);
        self::assertMatchesRegularExpression('/\.travel-guest-grid--titled \.travel-guest-field--title \{\s*min-width: 0;/', $block);
        self::assertMatchesRegularExpression('/\.travel-guest-grid--titled \.travel-guest-field--dob \{\s*flex: 0 0 164px;\s*min-width: 0;/', $block);
        // 112 + 150 + 150 + 164 and three 10px gaps: 606px, under the 724px grid.
    }

    /**
     * Beside a child, "(13 ani la check-in)": the age the offer was priced
     * for, said as the age at check-in so it is not read as today's age (user
     * ruling: "Copil 1 (13 ani la check-in)"). The hint under the date says
     * what another age would mean, without repeating the age; once a date
     * gives another age, the notice under the row says it instead.
     */
    public function testAChildRowExplainsTheAgeItWasPricedFor(): void
    {
        $body = self::code(self::tpl('components/booking_guest_room_body.tpl'));

        self::assertStringContainsString('<span class="travel-guest-age-note" id="child_age_display_r{$_room_num}_c{$_i}"> ({__("travel_core.child_age_at_check_in", ["[age]" => $_age_text])})</span>', $body);
        self::assertStringContainsString('aria-describedby="dob_hint_r{$_room_num}_c{$_i}"', $body);
        self::assertStringContainsString('{if $_show_child_dob && $child_age > 0}', $body);
        self::assertStringContainsString('<p class="travel-guest-dob-hint" id="dob_hint_r{$_room_num}_c{$_i}">', $body);
        self::assertStringContainsString('{if $_dob_onblur}{__("travel_core.child_dob_age_hint_reprice")}{else}{__("travel_core.child_dob_age_hint")}{/if}', $body);

        $vars = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($vars);
        self::assertSame('[age] la check-in', $vars['travel_core.child_age_at_check_in']['ro']);
        self::assertSame('[age] at check-in', $vars['travel_core.child_age_at_check_in']['en']);
        foreach (['travel_core.child_dob_age_hint', 'travel_core.child_dob_age_hint_reprice'] as $key) {
            self::assertArrayHasKey($key, $vars, $key);
            foreach (['en', 'ro'] as $lang) {
                self::assertNotSame('', $vars[$key][$lang], "{$key} {$lang}");
                self::assertStringNotContainsString('[age]', $vars[$key][$lang], "{$key} {$lang}: the header gives the age");
            }
        }

        foreach (['responsive', 'nova_theme'] as $theme) {
            $css = (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/' . $theme . '/css/addons/travel_core/booking-pages.css');
            self::assertStringContainsString('.travel-booking-page .travel-guest-dob-hint {', $css, $theme);
        }
    }

    /**
     * A date of birth giving another age at check-in is said under the row,
     * not by the header changing on its own nor by a red error (user ruling:
     * "Conform datei nașterii, copilul va avea 14 ani la check-in. Tariful va
     * fi actualizat."): re-priced where the price follows the age (Novoton's
     * on-blur re-price), "search again" where the offer's price is fixed
     * (Sphinx, Eurosite: data-expected-age). No date asked, no notice.
     */
    public function testAChildRowSaysWhatAnotherAgeAtCheckInMeans(): void
    {
        $body = self::code(self::tpl('components/booking_guest_room_body.tpl'));

        self::assertStringContainsString("{if !\$_show_child_dob}{\$_age_change = ''}{elseif \$_dob_onblur}{\$_age_change = 'reprice'}{elseif \$gb_guard_expected_ages|default:false}{\$_age_change = 'search'}{else}{\$_age_change = ''}{/if}", $body);
        self::assertStringContainsString('<div class="guest-entry guest-entry-child" data-original-age="{$child_age}"{if $_age_change} data-age-change="{$_age_change}"{/if}>', $body);
        self::assertStringContainsString("{if \$_age_change}\n            <div class=\"travel-child-age-notice js-child-age-notice\" id=\"child_age_notice_r{\$_room_num}_c{\$_i}\" role=\"status\"></div>", str_replace("\r\n", "\n", $body));
        // The red and blue message boxes it replaces
        self::assertStringNotContainsString('dob_info_', $body);
        self::assertStringNotContainsString('dob_error_', $body);

        $vars = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($vars);
        self::assertSame('Conform datei nașterii, copilul va avea [age] la check-in. Tariful va fi actualizat.', $vars['travel_core.child_age_notice_reprice']['ro']);
        foreach (['en', 'ro'] as $lang) {
            self::assertStringContainsString('[age]', $vars['travel_core.child_age_notice_reprice'][$lang], $lang);
            self::assertStringContainsString('[age]', $vars['travel_core.child_age_notice_search'][$lang], $lang);
            self::assertStringContainsString('[searched]', $vars['travel_core.child_age_notice_search'][$lang], $lang);
            self::assertNotSame('', $vars['travel_core.child_age_search_again'][$lang], $lang);
        }

        // Every booking form hands the script these words
        foreach (['responsive', 'nova_theme'] as $theme) {
            $i18n = (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/' . $theme . '/templates/addons/travel_core/components/travel_i18n.tpl');
            foreach ([
                'childAgeAtCheckIn' => 'travel_core.child_age_at_check_in',
                'childAgeNoticeReprice' => 'travel_core.child_age_notice_reprice',
                'childAgeNoticeSearch' => 'travel_core.child_age_notice_search',
                'childAgeSearchAgain' => 'travel_core.child_age_search_again',
            ] as $jsKey => $langKey) {
                self::assertStringContainsString($jsKey . ": '{__(\"" . $langKey . "\")|escape:\"javascript\"}',", $i18n, "{$theme}: {$jsKey}");
            }
            self::assertSame(1, substr_count($i18n, "\n    yearsOld: "), "{$theme}: one yearsOld");
            self::assertSame(1, substr_count($i18n, "\n    yearOld: "), "{$theme}: one yearOld");
        }

        $js = (string) file_get_contents(dirname(__DIR__, 6) . '/js/addons/travel_core/booking-form-validation.js');
        self::assertStringContainsString('function updateChildAgeNotice(input)', $js);
        self::assertStringContainsString("card.classList.toggle('is-age-changed', state.changed);", $js);
        self::assertStringContainsString('window.TravelBooking.updateChildAgeNotice = updateChildAgeNotice;', $js);
    }

    /**
     * A child's card is white like the adults' until its date of birth
     * changes the age: amber means something follows (user ruling: "Keep the
     * card white (matching Adult 1 and Adult 2) by default, and only shift to
     * an amber highlight/banner if the entered Date of Birth triggers a price
     * recalculation or new search").
     */
    public function testAChildCardIsWhiteUntilItsAgeChanges(): void
    {
        foreach (['responsive', 'nova_theme'] as $theme) {
            $css = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/' . $theme . '/css/addons/travel_core/booking-pages.css'));

            self::assertStringNotContainsString('.travel-booking-page .guest-entry-child {', $css, $theme);
            self::assertStringNotContainsString('.travel-guest-label--child {', $css, "{$theme}: the label is the adults' blue");
            self::assertMatchesRegularExpression('/\.travel-booking-page \.guest-entry \{[^}]*background: var\(--nvt-bg, #fff\);/', $css, $theme);
            self::assertMatchesRegularExpression('/\.travel-booking-page \.guest-entry-child\.is-age-changed \{\s*background: var\(--nvt-surface-child, #fffbf0\);\s*border-color: var\(--nvt-border-child, #f0e0c0\);\s*\}/', $css, $theme);
            self::assertMatchesRegularExpression('/\.travel-booking-page \.travel-child-age-notice \{[^}]*background: var\(--nvt-warning-light, #fff8e6\);/', $css, $theme);
            self::assertMatchesRegularExpression('/\.travel-booking-page \.travel-child-age-notice:empty \{\s*display: none;\s*\}/', $css, $theme);
        }
    }

    public function testCardLangKeysAreSeeded(): void
    {
        $vars = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($vars);
        foreach ([
            'travel_core.your_booking_details',
            'travel_core.total_stay',
            'travel_core.occupancy',
            'travel_core.guest_names',
            'travel_core.holder',
            'travel_core.meal_plan',
            'travel_core.save_changes',
            'travel_core.price_per_night',
            'travel_core.edit_guests',
            'travel_core.lead_guest',
            'travel_core.guest_n',
            'travel_core.how_you_pay',
            'travel_core.split_today',
            'travel_core.cancel_then_pay',
            'travel_core.cancel_now_costs',
            'travel_core.cancel_now_full',
            'travel_core.change_selection',
            'travel_core.pdpa_show_map',
        ] as $key) {
            self::assertArrayHasKey($key, $vars, $key);
        }
    }
}
