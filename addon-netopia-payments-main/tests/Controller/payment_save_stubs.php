<?php

/**
 * Just enough CS-Cart to load func.php and run the payment-save hooks
 * (update_payment_pre, update_payment_post), with the payments table in
 * memory. Loaded only by PaymentSaveHooksTest, in its own PHP process:
 * cscart_stubs.php stubs some of func.php's own functions.
 */

declare(strict_types=1);

namespace Tygh {
    final class Registry
    {
        /** @var array<string, mixed> */
        public static array $values = [];

        public static function get(string $key): mixed
        {
            return self::$values[$key] ?? null;
        }
    }
}

namespace Netopia\CsCart\Tests\Controller {
    final class PaymentSaveStore
    {
        public const int PROCESSOR_ID = 5;

        /** @var array<int, string> payment_id => serialized processor_params */
        public static array $payments = [];

        /** @var list<array{type: string, message: string}> */
        public static array $notifications = [];
    }
}

namespace {
    use Netopia\CsCart\Tests\Controller\PaymentSaveStore;

    define('BOOTSTRAP', true);

    function __(string $key, array $params = []): string
    {
        return strtr($key, $params) . ($params === [] ? '' : ' ' . implode(' ', $params));
    }

    function fn_set_notification(string $type, string $title, string $message): void
    {
        PaymentSaveStore::$notifications[] = ['type' => $type, 'message' => $message];
    }

    function fn_get_files_dir_path(): string
    {
        return '';
    }

    function db_get_field(string $query, mixed ...$args): mixed
    {
        if (str_contains($query, 'FROM ?:payment_processors') && ($args[0] ?? null) === PaymentSaveStore::PROCESSOR_ID) {
            return 'netopia_payments.php';
        }

        return '';
    }

    /** @return array<string, mixed> */
    function db_get_row(string $query, mixed ...$args): array
    {
        if (str_contains($query, 'FROM ?:payment_processors')) {
            return ($args[0] ?? null) === PaymentSaveStore::PROCESSOR_ID ? ['processor_script' => 'netopia_payments.php'] : [];
        }
        if (str_contains($query, 'processor_params FROM ?:payments')) {
            $id = is_int($args[0] ?? null) ? $args[0] : 0;

            return isset(PaymentSaveStore::$payments[$id]) ? ['processor_params' => PaymentSaveStore::$payments[$id]] : [];
        }

        return [];
    }

    function db_query(string $query, mixed ...$args): bool
    {
        if (str_starts_with($query, 'UPDATE ?:payments SET processor_params') && is_string($args[0] ?? null) && is_int($args[1] ?? null)) {
            PaymentSaveStore::$payments[$args[1]] = $args[0];
        }

        return true;
    }

    require __DIR__ . '/../../app/addons/netopia_payments/func.php';
}
