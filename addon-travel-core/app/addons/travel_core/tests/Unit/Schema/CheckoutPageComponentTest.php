<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\BookingChange;
use Tygh\Addons\TravelCore\Tests\Support\TemplateSource;

/**
 * Pins what a travel booking brings to the checkout page around the store's
 * own form (components/checkout_page.tpl): one block, hidden where it is
 * printed, with the step bar and the words js/addons/travel_core/
 * checkout-page.js puts in their places. The order summary's hook includes
 * it for every line; fn_travel_core_checkout_page() answers the first time
 * only, and the template prints nothing the next.
 */
final class CheckoutPageComponentTest extends TestCase
{
    private static function addonRoot(): string
    {
        return dirname(__DIR__, 6);
    }

    private static function template(string $file): string
    {
        return TemplateSource::code(self::addonRoot() . '/design/themes/responsive/templates/addons/travel_core/' . $file);
    }

    /** What the component prints when the page has an answer. */
    private static function page(): string
    {
        $parts = TemplateSource::parts(self::template('components/checkout_page.tpl'));
        self::assertCount(2, $parts, 'the question and the check, nothing else');
        self::assertSame('{$tcp = fn_travel_core_checkout_page()}', $parts[0], 'an assignment prints nothing');
        $branches = TemplateSource::branches($parts[1]);
        self::assertSame(['if $tcp'], array_keys($branches), 'and nothing without an answer: another line of the summary, a cart without a booking');

        return $branches['if $tcp'];
    }

    // ── Where it is printed ────────────────────────────────────────────

    /** The summary's own card first, then the page's data; once in the whole add-on, or the bar would be there twice. */
    public function testTheOrderSummaryPrintsItAfterTheCard(): void
    {
        $hook = self::template('hooks/block_checkout/product_extra.post.tpl');
        $card = strpos($hook, '{include file="addons/travel_core/components/cart_booking_details.tpl" product=$product key=$key tcc_context="sidebar"}');
        $page = strpos($hook, '{include file="addons/travel_core/components/checkout_page.tpl"}');

        self::assertNotFalse($card);
        self::assertNotFalse($page);
        self::assertGreaterThan($card, $page);

        $parts = TemplateSource::parts($hook);
        self::assertStringContainsString('checkout_page.tpl', (string) end($parts), 'whatever the first line of the summary is, a booking or not');
        self::assertStringStartsNotWith('{if ', (string) end($parts));

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::addonRoot() . '/design/themes/responsive/templates', \FilesystemIterator::SKIP_DOTS));
        $including = [];
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && str_contains(TemplateSource::code($file->getPathname()), 'components/checkout_page.tpl"')) {
                $including[] = $file->getFilename();
            }
        }
        self::assertSame(['product_extra.post.tpl'], $including);
    }

    // ── What it prints ─────────────────────────────────────────────────

    /** Hidden until the script has put the bar above the form: the summary is no place for it. */
    public function testItIsHiddenWhereItIsPrinted(): void
    {
        $page = self::page();

        self::assertMatchesRegularExpression('/<div class="travel-checkout" data-travel-checkout hidden\s/', $page);
        self::assertStringContainsString(
            '{include file="addons/travel_core/components/booking_steps_nav.tpl" bsn_current=3 bsn_offer_url=$tcp.offer_url bsn_details_url=$tcp.details_url}',
            $page,
        );
        self::assertStringEndsWith('{script src="js/addons/travel_core/checkout-page.js"}', $page);
    }

    /** Guests' names and the store's labels go into attributes: each is escaped there. */
    public function testEveryAttributeIsEscaped(): void
    {
        preg_match_all('/\sdata-[a-z-]+="([^"]*(?:"travel_core\.[a-z_]+"[^"]*)?)"/', self::page(), $attributes);

        self::assertCount(5, $attributes[1]);
        foreach ($attributes[1] as $value) {
            self::assertStringEndsWith('|escape:html}', $value);
        }
        self::assertStringNotContainsString('nofilter', self::page());
    }

    /** The script reads its data by these names: one renamed on one side alone would silently leave the page as it was. */
    public function testTheScriptReadsWhatIsPrinted(): void
    {
        $js = (string) file_get_contents(self::addonRoot() . '/js/addons/travel_core/checkout-page.js');

        preg_match_all('/\s(data-[a-z-]+)="/', self::page(), $printed);
        preg_match_all("/getAttribute\('(data-[a-z-]+)'\)/", $js, $read);
        self::assertSame(['data-items', 'data-stay', 'data-first', 'data-last', 'data-contact-note'], $printed[1]);
        self::assertEqualsCanonicalizing($printed[1], array_values(array_unique($read[1])));
        self::assertStringContainsString("'[data-travel-checkout]'", $js);
    }

    /**
     * "1 Product(s)" as the theme's summary prints it (cart.amount and the
     * store's own label), or the script would not find it; and nothing to
     * put in its place without a stay (several lines, nights unknown).
     */
    public function testTheStaysWordsAreThereOnlyForAStay(): void
    {
        $stay = [];
        foreach (TemplateSource::parts(self::page()) as $part) {
            if (str_starts_with($part, '{if ')) {
                $stay += TemplateSource::branches($part);
            }
        }

        self::assertSame(['if $tcp.stay'], array_keys($stay));
        $words = $stay['if $tcp.stay'];
        self::assertStringContainsString('{capture assign="tcp_items"}{$cart.amount|default:1} {__("items")}{/capture}', $words);
        self::assertStringContainsString('{__("travel_core.checkout_sum_`$tcp.stay.kind`", ["[nights]" => $tcp_nights])}', $words);
        self::assertStringContainsString('{if $tcp.stay.deposit}{__("travel_core.split_deposit")} · {/if}', $words, 'a deposit says so before the stay');
        foreach (['tcp_items', 'tcp_stay'] as $name) {
            self::assertStringContainsString('{$' . $name . ' = ""}', self::page(), 'empty, not left from the line before');
        }
    }

    // ── The words ──────────────────────────────────────────────────────

    /**
     * Their key is put together in the template, so the test of the seeded
     * labels, which reads whole keys, does not see them.
     */
    public function testEveryKindOfBookingHasItsWords(): void
    {
        $labels = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($labels);

        $kinds = [BookingChange::KIND_HOTEL, BookingChange::KIND_PACKAGE, BookingChange::KIND_CIRCUIT];
        foreach ($kinds as $kind) {
            $label = $labels['travel_core.checkout_sum_' . $kind] ?? null;
            self::assertIsArray($label, $kind);
            foreach (['en', 'ro'] as $lang) {
                self::assertMatchesRegularExpression('/^\p{Lu}\p{L}+, \[nights\]$/u', $label[$lang] ?? '', "{$kind} ({$lang})");
            }
        }
        self::assertCount(
            count($kinds),
            array_filter(array_keys($labels), static fn (mixed $key): bool => str_starts_with((string) $key, 'travel_core.checkout_sum_')),
            'and no other',
        );
    }
}
