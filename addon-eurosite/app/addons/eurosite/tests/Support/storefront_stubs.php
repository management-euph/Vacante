<?php

declare(strict_types=1);

/**
 * What the store itself gives the booking pages, as CS-Cart 4.x declares it:
 * Tygh::$app and the Registry, its constants, its cart and notice functions.
 * They keep what they were called with in Support\Storefront.
 *
 * Global classes, functions and constants cannot be unloaded, and other tests
 * stand some of them in for themselves: loaded by Storefront::open() only, in
 * a test that runs in its own process.
 */

namespace Tygh {

    final class Tygh
    {
        /** @var array<string, mixed> */
        public static $app = [];
    }

    final class Registry
    {
        /** @var array<string, mixed> each value by its whole path ("addons.eurosite") */
        public static array $values = [];

        public static function get(string $key): mixed
        {
            return self::$values[$key] ?? null;
        }

        public static function set(string $key, mixed $value): void
        {
            self::$values[$key] = $value;
        }
    }
}

namespace {

    use Tygh\Addons\Eurosite\Tests\Support\Storefront;

    define('BOOTSTRAP', true);
    define('AREA', 'C');
    define('CART_LANGUAGE', 'ro');
    define('CART_PRIMARY_CURRENCY', 'RON');
    define('CONTROLLER_STATUS_REDIRECT', 'redirect');
    define('CONTROLLER_STATUS_NO_PAGE', 'no_page');

    function fn_set_notification(string $type, string $title, string $message, string $message_state = '', string $extra = '', bool $init_message = false): void
    {
        Storefront::current()->notices[] = [$type, $message];
    }

    /**
     * @param array<array-key, mixed> $cart
     * @param array<array-key, mixed> $auth
     */
    function fn_calculate_cart_content(array &$cart, array $auth, string $calculate_shipping = 'A', bool $calculate_taxes = true, string $options_style = 'F', bool $apply_cart_promotions = true): void
    {
        Storefront::current()->calculate($cart, $auth);
    }

    /**
     * CS-Cart's own "remove from the cart".
     *
     * @param array<array-key, mixed> $cart
     */
    function fn_delete_cart_product(array &$cart, int|string $cart_id, bool $full_erase = true): bool
    {
        unset($cart['products'][$cart_id]);

        return true;
    }

    /** @param array<array-key, mixed> $cart */
    function fn_save_cart_content(array &$cart, int $user_id, string $type = 'C', string $user_type = 'R'): void
    {
        Storefront::current()->saved[] = is_array($cart['products'] ?? null) ? $cart['products'] : [];
    }

    /** The name, or false for a product the store does not have. */
    function fn_get_product_name(int $product_id): string|false
    {
        return Storefront::PRODUCTS[$product_id] ?? false;
    }

    function fn_url(string $url): string
    {
        return '/index.php?dispatch=' . implode('&', explode('?', $url, 2));
    }
}
