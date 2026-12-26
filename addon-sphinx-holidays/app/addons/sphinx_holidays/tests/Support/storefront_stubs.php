<?php

declare(strict_types=1);

/**
 * What the store itself gives the booking pages, as CS-Cart 4.x declares it,
 * beyond the stubs of tests/bootstrap.php: its constants and its cart, notice
 * and link functions. They keep what they were called with in
 * Support\Storefront.
 *
 * Functions and constants cannot be unloaded, and other tests stand some of
 * them in for themselves: loaded by Storefront::open() only, in a test that
 * runs in its own process.
 */

use Tygh\Addons\SphinxHolidays\Tests\Support\Storefront;

define('AREA', 'C');
define('CART_PRIMARY_CURRENCY', 'RON');
define('CONTROLLER_STATUS_REDIRECT', 'redirect');
define('CONTROLLER_STATUS_NO_PAGE', 'no_page');

function fn_set_notification(string $type, string $title, string $message, string $message_state = '', string $extra = '', bool $init_message = false): void
{
    Storefront::current()->notices[] = [$type, $message];
}

/**
 * A line's number: from the product and its options, never from a booking's
 * dates or rooms.
 *
 * @param array<array-key, mixed> $extra
 */
function fn_generate_cart_id(int $product_id, array $extra, bool $only_selectable = false): string
{
    return sprintf('%u', crc32((string) $product_id));
}

/** @param array<array-key, mixed>|null $cart */
function fn_clear_cart(?array &$cart, bool $complete = false, bool $clear_all = false): void
{
    $cart = ['products' => [], 'recalculate' => false, 'user_data' => []];
}

/**
 * @param array<array-key, mixed> $cart
 * @param array<array-key, mixed> $auth
 */
function fn_calculate_cart_content(array &$cart, array $auth, string $calculate_shipping = 'A', bool $calculate_taxes = true, string $options_style = 'F', bool $apply_cart_promotions = true): void
{
    Storefront::current()->calculate($cart, $auth);
}

/** @param array<array-key, mixed> $cart */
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

function fn_url(string $url): string
{
    return '/index.php?dispatch=' . implode('&', explode('?', $url, 2));
}

function fn_add_breadcrumb(string $title, string $link = ''): void
{
}
