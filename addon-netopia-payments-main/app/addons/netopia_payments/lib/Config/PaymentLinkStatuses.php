<?php

declare(strict_types=1);

namespace Netopia\CsCart\Config;

use Netopia\CsCart\Status\StatusMapper;

/**
 * The add-on setting "Order statuses that trigger the payment link"
 * (`auto_payment_link_statuses`): which order statuses send a customer a new
 * NETOPIA payment link, and which can never do so.
 *
 * The value is stored as it always was, comma-separated status codes ("F,D"),
 * so a store set up before the checklist keeps its choice; the settings page
 * shows it as a checklist (settings/payment_link_statuses.tpl).
 *
 * Paid statuses are locked: Processed and Complete, plus every status a
 * NETOPIA payment method maps a paid or refunded payment to
 * (StatusMapper::settledStatuses). An order in one of them has been paid, so
 * a payment link is never generated for it, whatever the setting holds.
 */
final class PaymentLinkStatuses
{
    /** CS-Cart's built-in statuses of a paid order. */
    public const array ALWAYS_PAID = ['P', 'C'];

    /** The statuses the setting starts with. */
    public const array DEFAULT = ['F', 'D'];

    /** Built-in statuses with a one-line explanation on the settings page (language variable per code). */
    public const array HINTS = [
        'F' => 'netopia_pls_hint_f',
        'D' => 'netopia_pls_hint_d',
        'O' => 'netopia_pls_hint_o',
        'I' => 'netopia_pls_hint_i',
        'N' => 'netopia_pls_hint_n',
    ];

    /**
     * The status codes a saved value names, in order, each once.
     *
     * Accepts the stored string ("F,D", " f , d ") and, should the setting
     * ever be stored as a list, an array of codes or a code => 'Y' map.
     * Anything that is not a one-letter code is dropped.
     *
     * @return list<string>
     */
    public static function parse(mixed $value): array
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $key => $item) {
                $parts[] = is_string($key) && strlen($key) === 1 ? $key : (is_scalar($item) ? (string) $item : '');
            }
        } elseif (is_string($value)) {
            $parts = explode(',', $value);
        } else {
            return [];
        }

        $codes = [];
        foreach ($parts as $part) {
            $code = strtoupper(trim($part));
            if (preg_match('/^[A-Z]$/', $code) === 1 && !in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * The statuses that never send a payment link.
     *
     * @param iterable<array<string, mixed>> $processorParamsList each NETOPIA payment method's processor_params
     * @return list<string>
     */
    public static function locked(iterable $processorParamsList, StatusMapper $statusMapper = new StatusMapper()): array
    {
        $locked = self::ALWAYS_PAID;
        foreach ($processorParamsList as $params) {
            foreach ($statusMapper->settledStatuses($params) as $status) {
                if (!in_array($status, $locked, true)) {
                    $locked[] = $status;
                }
            }
        }

        return $locked;
    }

    /**
     * Whether an order moving to $statusTo gets a payment link.
     *
     * @param mixed        $configured the setting's saved value
     * @param list<string> $locked     self::locked() for the order's payment method
     */
    public static function triggers(string $statusTo, mixed $configured, array $locked): bool
    {
        $status = strtoupper(trim($statusTo));

        return $status !== ''
            && !in_array($status, $locked, true)
            && in_array($status, self::parse($configured), true);
    }

    /**
     * The settings page's checklist: the store's order statuses, those that
     * can send a link first, the locked ones apart.
     *
     * @param array<array-key, mixed> $statuses code => name, as fn_get_simple_statuses() gives them
     * @param list<string>            $locked
     * @return array{open: list<array{code: string, name: string, hint: string}>, locked: list<array{code: string, name: string}>}
     */
    public static function checklist(array $statuses, array $locked): array
    {
        $open = [];
        $closed = [];
        foreach ($statuses as $code => $name) {
            $code = strtoupper(trim((string) $code));
            if (preg_match('/^[A-Z]$/', $code) !== 1) {
                continue;
            }
            $label = is_scalar($name) && trim((string) $name) !== '' ? trim((string) $name) : $code;
            if (in_array($code, $locked, true)) {
                $closed[] = ['code' => $code, 'name' => $label];
            } else {
                $open[] = ['code' => $code, 'name' => $label, 'hint' => self::HINTS[$code] ?? ''];
            }
        }

        // The usual choices first (Failed, Declined, …), then the store's
        // own statuses in the order CS-Cart lists them.
        $rank = array_flip(array_keys(self::HINTS));
        usort($open, static fn (array $a, array $b): int => ($rank[$a['code']] ?? 99) <=> ($rank[$b['code']] ?? 99));

        return ['open' => $open, 'locked' => $closed];
    }
}
