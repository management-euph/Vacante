<?php

declare(strict_types=1);

use Tygh\Addons\NovotonHolidays\Tests\Support\Storefront;

/**
 * What the store itself gives the booking pages, as CS-Cart 4.x declares it:
 * its constants, its cart, notice and page functions (the bootstrap has the
 * Registry, Tygh::$app and the database). They keep what they were called
 * with in Support\Storefront, which says the store's currency and the
 * guest's language ($store).
 *
 * Global functions and constants cannot be unloaded, and other tests stand
 * some of them in for themselves: loaded by Storefront::open() only, in a
 * test that runs in its own process.
 *
 * @var Storefront $store
 */
define('BOOTSTRAP', true);
define('AREA', 'C');
define('CART_LANGUAGE', $store->language);
define('CART_PRIMARY_CURRENCY', $store->currency);
define('CONTROLLER_STATUS_REDIRECT', 'redirect');
define('CONTROLLER_STATUS_NO_PAGE', 'no_page');

function fn_set_notification(string $type, string $title, string $message, string $message_state = '', string $extra = '', bool $init_message = false): void
{
    Storefront::current()->notices[] = [$type, $message];
}

/** @param array<array-key, mixed> $cart */
function fn_clear_cart(array &$cart, bool $complete = false, bool $clear_all = false): void
{
    $cart = ['products' => []];
}

/**
 * The cart id of a product without options: the same for every booking of
 * one hotel.
 *
 * @param array<string, mixed> $extra
 */
function fn_generate_cart_id(int $product_id, array $extra, bool $only_selectable = false): string
{
    return (string) crc32((string) $product_id);
}

/** @param array<array-key, mixed> $cart */
function fn_delete_cart_product(array &$cart, int|string $cart_id, bool $full_erase = true): bool
{
    unset($cart['products'][$cart_id]);

    return true;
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

function fn_add_breadcrumb(string $lang_value): void
{
}
