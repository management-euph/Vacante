<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Support;

/**
 * What the store's own cart functions do in a test (tests/Support/cart.php
 * defines them): every call is kept, in order, with the cart lines it saw, so
 * a test can tell a cart saved with the old booking still in it from one
 * saved without. The product names are what fn_get_product_name() answers.
 *
 * Call reset() in setUp() and tearDown().
 */
final class CartStub
{
    /** @var list<array{0: string, 1: string, 2: string}> what the visitor is told: type, title, message */
    public static array $notices = [];

    /**
     * The store's calls that work on the cart: the function's short name, the
     * cart ids in the cart once it was done, and the user it was made for (0
     * when it names none).
     *
     * @var list<array{call: string, lines: list<string>, user_id: int}>
     */
    public static array $calls = [];

    /** @var array<int, string> product names, by product id */
    public static array $names = [];

    public static function reset(): void
    {
        self::$notices = [];
        self::$calls = [];
        self::$names = [];
    }

    /**
     * fn_delete_cart_product(): the line leaves the cart, and the groups the
     * store has put its lines in to deliver them.
     *
     * @param array<array-key, mixed> $cart
     */
    public static function delete(array &$cart, int|string $cartId): void
    {
        unset($cart['products'][$cartId]);
        foreach (array_keys(is_array($cart['product_groups'] ?? null) ? $cart['product_groups'] : []) as $group) {
            unset($cart['product_groups'][$group]['products'][$cartId]);
        }
        self::record('delete', $cart, 0);
    }

    /**
     * fn_calculate_cart_content(): the totals of the lines that are there now.
     *
     * @param array<array-key, mixed> $cart
     * @param array<array-key, mixed> $auth
     */
    public static function calculate(array &$cart, array $auth): void
    {
        $total = 0.0;
        $amount = 0;
        foreach (self::lines($cart) as $line) {
            $pieces = is_array($line) && is_int($line['amount'] ?? null) ? $line['amount'] : 1;
            $price = is_array($line) && is_numeric($line['price'] ?? null) ? (float) $line['price'] : 0.0;
            $total += $price * $pieces;
            $amount += $pieces;
        }
        $cart['total'] = $total;
        $cart['amount'] = $amount;
        self::record('calculate', $cart, is_int($auth['user_id'] ?? null) ? $auth['user_id'] : 0);
    }

    /**
     * fn_save_cart_content().
     *
     * @param array<array-key, mixed> $cart
     */
    public static function save(array $cart, int $userId): void
    {
        self::record('save', $cart, $userId);
    }

    /** @param array<array-key, mixed> $cart */
    private static function record(string $call, array $cart, int $userId): void
    {
        self::$calls[] = [
            'call' => $call,
            'lines' => array_map(strval(...), array_keys(self::lines($cart))),
            'user_id' => $userId,
        ];
    }

    /**
     * @param array<array-key, mixed> $cart
     * @return array<array-key, mixed>
     */
    private static function lines(array $cart): array
    {
        return is_array($cart['products'] ?? null) ? $cart['products'] : [];
    }
}
