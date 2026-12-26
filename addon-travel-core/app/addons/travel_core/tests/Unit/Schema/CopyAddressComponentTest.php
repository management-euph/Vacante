<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;
use Tygh\Addons\TravelCore\Tests\Support\TemplateSource;

/**
 * Pins the address a click copies (components/copy_address.tpl), the same on
 * the hotel page, the booking pages and the checkout card: plain text where
 * there is nothing to copy, a real button that says what it does otherwise,
 * and every value escaped, as a hotel's name and address are the supplier's
 * own text.
 */
final class CopyAddressComponentTest extends TestCase
{
    private static function template(string $file): string
    {
        return TemplateSource::code(dirname(__DIR__, 6) . '/design/themes/responsive/templates/addons/travel_core/' . $file);
    }

    /** @return array<string, string> what the component prints with an address: its two forms, by condition */
    private static function forms(): array
    {
        $parts = TemplateSource::parts(self::template('components/copy_address.tpl'));
        self::assertCount(1, $parts, 'nothing stands outside the check for an address');
        $address = TemplateSource::branches($parts[0]);
        self::assertSame(['if $ca_shown|default:""'], array_keys($address), 'without an address it prints nothing');

        return TemplateSource::branches($address['if $ca_shown|default:""']);
    }

    public function testWithoutATextToCopyItIsTheAddressAsPlainText(): void
    {
        self::assertSame(['if $ca_text|default:""', 'else'], array_keys(self::forms()));
        self::assertSame('{$ca_shown|escape:html}', self::forms()['else']);
    }

    public function testTheButtonCopiesTheTextAndShowsTheAddress(): void
    {
        $button = self::forms()['if $ca_text|default:""'];

        self::assertStringContainsString('<button type="button" class="travel-copy__btn" data-travel-copy="{$ca_text|escape:html}"', $button, 'never submits the form around it');
        self::assertStringContainsString('<span class="travel-copy__text">{$ca_shown|escape:html}</span>', $button);
        self::assertSame(1, substr_count($button, '$ca_text'), 'what is copied is not shown');
    }

    /** Its name says what it does and which address; what happened is said beside it, and only there. */
    public function testAScreenReaderHearsWhatItDoesAndWhatHappened(): void
    {
        $button = self::forms()['if $ca_text|default:""'];

        self::assertStringContainsString('aria-label="{__("travel_core.copy_address")|escape:html}: {$ca_shown|escape:html}"', $button);
        self::assertStringContainsString('<span class="travel-copy__said" role="status"></span>', $button);
        self::assertStringContainsString('<span class="travel-copy__tip" aria-hidden="true">{__("travel_core.copy_address")}</span>', $button, 'the tip repeats the name');
        self::assertSame(2, substr_count($button, '<svg'));
        self::assertSame(3, substr_count($button, 'aria-hidden="true"'), 'and the two icons say nothing');
    }

    public function testEveryValueIsEscaped(): void
    {
        $source = self::template('components/copy_address.tpl');

        preg_match_all('/\{\$[^}]+\}/', $source, $printed);
        self::assertCount(4, $printed[0]);
        foreach ($printed[0] as $value) {
            self::assertMatchesRegularExpression('/^\{\$ca_(shown|text)\|escape:html\}$/', $value);
        }
        self::assertStringNotContainsString('nofilter', $source);
    }

    /** @return array<string, array{string, string}> */
    public static function places(): array
    {
        return [
            'the hotel page' => ['blocks/product_templates/travelcore_design_a.tpl', 'ca_shown=$travel_hotel_location_line ca_text=$travel_hotel_copy_text|default:""'],
            'a hotel page of the theme\'s own' => ['hooks/products/main_info_title.post.tpl', 'ca_shown=$travel_hotel_location_line ca_text=$travel_hotel_copy_text|default:""'],
            'the booking pages and the checkout card' => ['components/address_line.tpl', 'ca_shown=$al_shown|default:"" ca_text=$al_text|default:""'],
        ];
    }

    /** The hotel page, the booking pages and the checkout copy an address the same way. */
    #[DataProvider('places')]
    public function testEveryPlaceWithAnAddressUsesIt(string $file, string $values): void
    {
        $source = self::template($file);

        self::assertSame(1, substr_count($source, 'copy_address.tpl'));
        self::assertStringContainsString('{include file="addons/travel_core/components/copy_address.tpl" ' . $values . '}', $source);
    }

    /**
     * The booking pages and the checkout card draw the address and its map by
     * one component: the copy icon with the address, then the map as a link
     * of its own, a word and the hotel page's pin. Its name for screen
     * readers holds the word shown and says that a new tab opens.
     */
    public function testTheMapIsALinkOfItsOwnBesideTheAddress(): void
    {
        self::assertStringContainsString(
            '{include file="addons/travel_core/components/address_line.tpl" al_shown=$tbs.location_line al_text=$tbs.copy_text|default:"" al_map=$tbs.map_url}',
            self::template('components/booking_sidebar.tpl'),
        );
        self::assertStringContainsString(
            '{include file="addons/travel_core/components/address_line.tpl" al_shown=$tcc.hotel.location al_text=$tcc.hotel.copy_text al_map=$tcc.hotel.map_url}',
            self::template('components/cart_booking_details.tpl'),
        );

        $line = self::template('components/address_line.tpl');
        self::assertStringContainsString('{if $al_map|default:""}<a class="travel-place__map" href="{$al_map|escape:html}" target="_blank" rel="noopener"', $line);
        self::assertStringContainsString('aria-label="{__("travel_core.pdpa_show_map_new_tab")|escape:html}">{__("travel_core.map")}</a>{/if}', $line);
        self::assertLessThan(strpos($line, '<a class="travel-place__map"'), strpos($line, '{include file="addons/travel_core/components/copy_address.tpl"'));

        $labels = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($labels);
        self::assertSame(['en' => 'Map', 'ro' => 'Hartă'], $labels['travel_core.map'] ?? null);
        self::assertStringContainsString('hartă', $labels['travel_core.pdpa_show_map_new_tab']['ro'] ?? '');

        $css = dirname(__DIR__, 7) . '/addon-travel-core/design/themes/responsive/css/addons/travel_core/';
        $pin = '~%s::before \{[^}]*?width: 16px;[^}]*?\n    mask: (url\("[^"]+"\))~';
        self::assertSame(1, preg_match(sprintf($pin, '\.travel-place__map'), (string) file_get_contents($css . 'booking-pages.css'), $here));
        self::assertSame(1, preg_match(sprintf($pin, '\.travel-pdpa-location__map'), (string) file_get_contents($css . 'design-a.css'), $hotelPage));
        self::assertSame($hotelPage[1], $here[1], 'the same pin at the same size');
    }

    /** The hotel page's text to copy has the name the page has, the supplier's only when the product has none. */
    public function testTheHotelPageCopiesItsOwnName(): void
    {
        $hook = SourceCode::code(dirname(__DIR__, 3) . '/hooks/cart_hooks.php');

        self::assertStringContainsString('$pageName = fn_travel_core_product_display_name($productId);', $hook);
        self::assertStringContainsString(
            "assign('travel_hotel_copy_text', \\Tygh\\Addons\\TravelCore\\Services\\HotelLocationLine::withName(\$pageName !== '' ? \$pageName : \$hotel->name, \$locationLine));",
            $hook,
        );
    }

    /** The script is on every page, once, and finds the button, its words and its places by the names they have here. */
    public function testTheScriptIsLoadedAndKnowsTheButton(): void
    {
        $scripts = self::template('hooks/index/scripts.post.tpl');
        self::assertSame(1, substr_count($scripts, 'js/addons/travel_core/copy-address.js?v={$cache_ver}" defer></script>'));

        $js = (string) file_get_contents(dirname(__DIR__, 6) . '/js/addons/travel_core/copy-address.js');
        $button = self::forms()['if $ca_text|default:""'];
        foreach (['data-travel-copy', 'data-travel-copied', 'travel-copy__text', 'travel-copy__tip', 'travel-copy__said'] as $name) {
            self::assertStringContainsString($name, $button);
            self::assertStringContainsString($name, $js);
        }
    }

    /** Without the script the button would do nothing: it looks like plain text until the script marks the page. */
    public function testWithoutTheScriptItLooksLikeText(): void
    {
        $root = dirname(__DIR__, 6);
        $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($root . '/design/themes/responsive/css/addons/travel_core/booking-pages.css'));
        self::assertStringContainsString("classList.add('travel-copy-on')", (string) file_get_contents($root . '/js/addons/travel_core/copy-address.js'));

        self::assertSame(1, preg_match('/^\.travel-copy__btn \{([^}]*)\}/m', $css, $button));
        self::assertStringContainsString('cursor: text;', $button[1]);
        self::assertStringContainsString('user-select: text;', $button[1], 'the address can still be selected by hand');
        foreach (['.travel-copy__icon { display: none;', '.travel-copy__tip { display: none; }'] as $hidden) {
            self::assertStringContainsString("\n" . $hidden, $css);
        }

        // The hand, the underline and the icon belong to the marked page.
        preg_match_all('/^\s*([^{}@]*\.travel-copy[^{}]*)\{([^}]*)\}/m', $css, $rules, PREG_SET_ORDER);
        $signs = array_filter($rules, static fn (array $rule): bool => preg_match('/cursor: pointer|underline dotted|icon--copy \{ display: block/', $rule[0]) === 1);
        self::assertSame(
            ['.travel-copy-on .travel-copy__btn', '.travel-copy-on .travel-copy__text', '.travel-copy-on .travel-copy__icon--copy'],
            array_map('trim', array_column($signs, 1)),
        );
    }
}
