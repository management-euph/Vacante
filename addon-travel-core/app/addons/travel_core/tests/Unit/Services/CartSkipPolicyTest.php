<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\CartSkipPolicy;

/**
 * Settings -> Travel Core -> "Skip the cart page for": the ticked add-ons'
 * booking buttons say "Continue to payment" and go straight to checkout.checkout
 * (the one checkout page for every add-on); the others keep the cart step.
 */
final class CartSkipPolicyTest extends TestCase
{
    private static function repo(): string
    {
        return dirname(__DIR__, 7);
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::repo() . '/' . $rel);
    }

    public function testTheMultipleCheckboxesValueNamesTheTickedAddons(): void
    {
        $policy = CartSkipPolicy::fromSetting(['novoton_holidays' => 'Y', 'sphinx_holidays' => 'N', 'eurosite' => 'Y']);

        self::assertTrue($policy->skipsCart('novoton_holidays'));
        self::assertFalse($policy->skipsCart('sphinx_holidays'));
        self::assertTrue($policy->skipsCart('eurosite'));
    }

    public function testACommaListIsReadToo(): void
    {
        self::assertTrue(CartSkipPolicy::fromSetting(' sphinx_holidays , eurosite')->skipsCart('sphinx_holidays'));
    }

    public function testNothingTickedKeepsTheCartForEveryone(): void
    {
        foreach ([null, '', [], ['novoton_holidays' => 'N']] as $value) {
            $policy = CartSkipPolicy::fromSetting($value);
            foreach (['novoton_holidays', 'sphinx_holidays', 'eurosite'] as $addon) {
                self::assertSame('checkout.cart', $policy->afterAddToCart($addon));
                self::assertSame('travel_core.continue_to_payment', $policy->ctaLabelKey($addon));
            }
        }
    }

    public function testATickedAddonGoesToCheckoutAndSaysContinueToPayment(): void
    {
        $policy = CartSkipPolicy::fromSetting(['novoton_holidays' => 'Y']);

        self::assertSame('checkout.checkout', $policy->afterAddToCart('novoton_holidays'));
        self::assertSame('travel_core.continue_to_payment', $policy->ctaLabelKey('novoton_holidays'));
        self::assertSame('checkout.cart', $policy->afterAddToCart('sphinx_holidays'));
    }

    /** Circuit and package forms keep their "Add to Cart" label when the cart stays. */
    public function testAFormKeepsItsOwnLabelWhenTheCartStays(): void
    {
        $policy = CartSkipPolicy::fromSetting(['sphinx_holidays' => 'Y']);

        self::assertSame('sphinx_holidays.add_to_cart_btn', CartSkipPolicy::fromSetting([])->ctaLabelKey('sphinx_holidays', 'sphinx_holidays.add_to_cart_btn'));
        self::assertSame('travel_core.continue_to_payment', $policy->ctaLabelKey('sphinx_holidays', 'sphinx_holidays.add_to_cart_btn'));
    }

    public function testTheSettingIsDeclaredForTheThreeAddonsAndOffByDefault(): void
    {
        $xml = simplexml_load_file(self::repo() . '/addon-travel-core/app/addons/travel_core/addon.xml');
        self::assertNotFalse($xml);
        $item = $xml->xpath('//item[@id="skip_cart_for"]');
        self::assertIsArray($item);
        self::assertCount(1, $item);
        self::assertSame('multiple checkboxes', (string) $item[0]->type);
        self::assertSame('', trim((string) $item[0]->default_value));
        $variants = [];
        foreach ($item[0]->variants->item as $v) {
            $variants[] = (string) $v['id'];
        }
        self::assertSame(['novoton_holidays', 'sphinx_holidays', 'eurosite'], $variants);

        foreach (['en', 'ro'] as $lang) {
            $po = self::src("addon-travel-core/var/langs/{$lang}/addons/travel_core.po");
            foreach ($variants as $v) {
                self::assertStringContainsString("SettingsVariants::travel_core::skip_cart_for::{$v}\"", $po, $lang);
            }
            self::assertStringContainsString('Languages::travel_core.continue_booking"', $po, $lang);
        }
        self::assertStringContainsString('msgstr "Continuă rezervarea"', self::src('addon-travel-core/var/langs/ro/addons/travel_core.po'));
    }

    /**
     * A store that got the setting from the self-heal has no variant labels in
     * the database, and CS-Cart then shows "No items defined". The func.php
     * callback supplies the options on every store, with the addon.xml ids.
     */
    public function testTheOptionsComeFromTheVariantsCallback(): void
    {
        $fixture = dirname(__DIR__, 2) . '/Fixtures/install_environment_sim.php';
        $funcPhp = dirname(__DIR__, 3) . '/func.php';
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' ' . escapeshellarg($funcPhp) . ' 2>&1', $out, $code);

        self::assertSame(0, $code, implode("\n", $out));
        self::assertStringContainsString('skip_cart_for=novoton_holidays,sphinx_holidays,eurosite', implode("\n", $out));
    }

    /** @return iterable<string, array{string, string}> */
    public static function redirects(): iterable
    {
        yield 'novoton add to cart' => ['addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/add_to_cart.php', "fn_travel_core_after_add_to_cart_url('novoton_holidays')"];
        yield 'novoton booking edited' => ['addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/update_booking.php', "fn_travel_core_after_add_to_cart_url('novoton_holidays')"];
        yield 'sphinx hotels, circuits, packages' => ['addon-sphinx-holidays/app/addons/sphinx_holidays/src/Services/CartService.php', "CartSkipPolicy::current()->afterAddToCart('sphinx_holidays')"];
        yield 'sphinx booking edited' => ['addon-sphinx-holidays/app/addons/sphinx_holidays/controllers/frontend/sphinx_booking/update_booking.php', "fn_travel_core_after_add_to_cart_url('sphinx_holidays')"];
        yield 'eurosite add to cart' => ['addon-eurosite/app/addons/eurosite/controllers/frontend/eurosite_booking/add_to_cart.php', "fn_travel_core_after_add_to_cart_url('eurosite')"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('redirects')]
    public function testEveryBookingPathAsksThePolicyWhereToGo(string $file, string $needle): void
    {
        self::assertStringContainsString($needle, self::src($file));
    }

    /**
     * The hotel forms' button lives in the shared actions row
     * (booking_form_actions.tpl, which the form hands its add-on): there
     * the form itself keeps one call, its mobile bar's.
     *
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function buttons(): iterable
    {
        yield 'novoton responsive' => ['addon-novoton-holidays/design/themes/responsive/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl', 'fn_travel_core_booking_cta_label("novoton_holidays")', 1, 'novoton_holidays'];
        yield 'novoton nova_theme' => ['addon-novoton-holidays/design/themes/nova_theme/templates/addons/novoton_holidays/views/novoton_booking/booking_form.tpl', 'fn_travel_core_booking_cta_label("novoton_holidays")', 1, 'novoton_holidays'];
        yield 'sphinx hotel' => ['addon-sphinx-holidays/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/booking_form.tpl', 'fn_travel_core_booking_cta_label("sphinx_holidays")', 1, 'sphinx_holidays'];
        yield 'sphinx circuit' => ['addon-sphinx-holidays/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/circuit_booking_form.tpl', 'fn_travel_core_booking_cta_label("sphinx_holidays", "sphinx_holidays.add_to_cart_btn")', 1, 'sphinx_holidays'];
        yield 'sphinx package' => ['addon-sphinx-holidays/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/package_booking_form.tpl', 'fn_travel_core_booking_cta_label("sphinx_holidays", "sphinx_holidays.add_to_cart_btn")', 1, 'sphinx_holidays'];
        yield 'eurosite' => ['addon-eurosite/design/themes/responsive/templates/addons/eurosite/views/eurosite_booking/booking_form.tpl', 'fn_travel_core_booking_cta_label("eurosite")', 1, 'eurosite'];
    }

    /** The button and the mobile bar both follow the setting (edit mode keeps its own label). */
    #[\PHPUnit\Framework\Attributes\DataProvider('buttons')]
    public function testEveryBookingButtonTakesItsLabelFromThePolicy(string $file, string $needle, int $times, string $actionsAddon): void
    {
        $tpl = self::src($file);

        self::assertSame($times, substr_count($tpl, $needle), $file);
        self::assertStringNotContainsString('__("travel_core.continue_to_checkout")', $tpl);
        if ($actionsAddon !== '') {
            self::assertStringContainsString('{include file="addons/travel_core/components/booking_form_actions.tpl"', $tpl, $file);
            self::assertStringContainsString('fa_addon="' . $actionsAddon . '"', $tpl, $file);
        }
    }

    /**
     * The shared actions row asks the policy too: the new booking's button
     * label, and where an edit's "Cancel" returns, the very place a saved
     * edit lands. It is the edit's one way back.
     */
    public function testTheSharedActionsRowAsksThePolicy(): void
    {
        $tpl = self::src('addon-travel-core/design/themes/responsive/templates/addons/travel_core/components/booking_form_actions.tpl');

        self::assertSame(1, substr_count($tpl, '{fn_travel_core_booking_cta_label($fa_addon)}'));
        self::assertStringContainsString('{__("travel_core.save_changes")}', $tpl);

        $start = strpos($tpl, '{if $fa_edit_mode|default:false}');
        self::assertIsInt($start);
        $edit = substr($tpl, $start, (int) strpos($tpl, '{else}', $start) - $start);
        self::assertSame(1, substr_count($tpl, 'fn_travel_core_after_add_to_cart_url('));
        self::assertSame(1, substr_count($edit, '<a '), 'one way back');
        self::assertStringContainsString('<a href="{fn_travel_core_after_add_to_cart_url($fa_addon)|fn_url}" class="travel-btn--quiet">{__("travel_core.edit_cancel")}</a>', $edit);
        self::assertStringNotContainsString('edit_back_to_booking', $tpl);
    }

    /** Error redirects stay on the cart: that is where the customer sees what went wrong. */
    public function testErrorsStillLandOnTheCart(): void
    {
        $src = self::src('addon-novoton-holidays/app/addons/novoton_holidays/controllers/frontend/novoton_booking/update_booking.php');

        self::assertStringContainsString("fn_set_notification('E', __('error'), __('novoton_holidays.invalid_booking_data'));\n        return [CONTROLLER_STATUS_REDIRECT, 'checkout.cart'];", $src);
    }
}
