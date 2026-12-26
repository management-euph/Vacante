<?php

declare(strict_types=1);

use Tygh\Addons\TravelCore\Tests\Support\CartStub;

/**
 * The store's own cart functions, as CS-Cart 4.x declares them, for a test
 * that runs one of Travel Core's function files or controllers: they keep
 * what they were called with in Support\CartStub.
 *
 * fn_url() is not here on purpose: functions/seo.php writes a link another
 * way where the store has none, and its tests read that one.
 */
if (!function_exists('fn_set_notification')) {
    function fn_set_notification(string $type, string $title, string $message, string $message_state = '', string $extra = '', bool $init_message = false): void
    {
        CartStub::$notices[] = [$type, $title, $message];
    }
}

if (!function_exists('fn_delete_cart_product')) {
    /** @param array<array-key, mixed> $cart */
    function fn_delete_cart_product(array &$cart, int|string $cart_id, bool $full_erase = true): bool
    {
        CartStub::delete($cart, $cart_id);

        return true;
    }
}

if (!function_exists('fn_calculate_cart_content')) {
    /**
     * @param array<array-key, mixed> $cart
     * @param array<array-key, mixed> $auth
     */
    function fn_calculate_cart_content(array &$cart, array $auth, string $calculate_shipping = 'A', bool $calculate_taxes = true, string $options_style = 'F', bool $apply_cart_promotions = true): void
    {
        CartStub::calculate($cart, $auth);
    }
}

if (!function_exists('fn_save_cart_content')) {
    /** @param array<array-key, mixed> $cart */
    function fn_save_cart_content(array &$cart, int $user_id, string $type = 'C', string $user_type = 'R'): void
    {
        CartStub::save($cart, $user_id);
    }
}

if (!function_exists('fn_get_product_name')) {
    /** The name, or false for a product the store does not have. */
    function fn_get_product_name(int $product_id): string|false
    {
        return CartStub::$names[$product_id] ?? false;
    }
}
