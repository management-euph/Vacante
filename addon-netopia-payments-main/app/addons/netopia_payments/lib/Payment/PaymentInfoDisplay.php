<?php

declare(strict_types=1);

namespace Netopia\CsCart\Payment;

use Netopia\CsCart\Support\Sanitizer;

/**
 * How a NETOPIA order's "Payment information" reads on the admin order page.
 *
 * CS-Cart's views/orders/details.tpl lists payment_info in the order its keys
 * were saved, labelled __($key). For display only (nothing saved changes):
 *
 *  - "Amount charged" (netopia_amount, written by the IPN) sits right under
 *    "Amount" (netopia_start_amount, written at payment start), not after
 *    the payment link lines saved in between;
 *  - CS-Cart's reason_text, labelled "Payment processor response" for every
 *    payment method, is shown as netopia_reason_text: "Netopia response",
 *    for NETOPIA orders only, with "Processor message" (NETOPIA's own code
 *    and text, netopia_processor_message) right under it;
 *  - the payment link is one line, cut short, opening in a new window, with
 *    a copy button (hooks/orders/payment_info_text_item.override.tpl), from
 *    link().
 */
final class PaymentInfoDisplay
{
    /**
     * @param array<array-key, mixed> $paymentInfo
     * @return array<array-key, mixed>
     */
    public static function arrange(array $paymentInfo): array
    {
        // A line that follows another when both are there: key => the line it follows.
        $follows = array_filter(
            ['netopia_amount' => 'netopia_start_amount', 'netopia_processor_message' => 'reason_text'],
            static fn (string $after, string $key): bool => array_key_exists($key, $paymentInfo) && array_key_exists($after, $paymentInfo),
            ARRAY_FILTER_USE_BOTH,
        );
        $arranged = [];
        foreach ($paymentInfo as $key => $value) {
            if (isset($follows[$key])) {
                continue;
            }
            $arranged[$key === 'reason_text' ? 'netopia_reason_text' : $key] = $value;
            $next = array_search($key, $follows, true);
            if (is_string($next)) {
                $arranged[$next] = $paymentInfo[$next];
            }
        }

        return $arranged;
    }

    /**
     * The payment link line: the full address (opened and copied), the text
     * shown (without "https://"), and whether it may be a link at all (an
     * https address with a host). An unsafe value stays plain text.
     *
     * @return array{url: string, text: string, safe: bool}
     */
    public static function link(mixed $url): array
    {
        $url = is_string($url) ? trim($url) : '';
        $text = (string) preg_replace('#^https?://#i', '', $url);

        return ['url' => $url, 'text' => $text, 'safe' => $url !== '' && Sanitizer::isSafeHttpsUrl($url)];
    }
}
