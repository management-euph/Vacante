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
 *  - NETOPIA's own code and text, "Processor message" ("Expired card (19)",
 *    netopia_processor_message), takes the place of CS-Cart's reason_text:
 *    that is the add-on's text for the customer ("The transaction was
 *    declined: the card has expired."), the same news in other words. An
 *    order without NETOPIA's message (paid before the add-on kept it, or
 *    stopped by the add-on itself) shows reason_text, labelled "Payment
 *    processor response" for every payment method, as netopia_reason_text:
 *    "Netopia response", for NETOPIA orders only;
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
        $processorMessage = $paymentInfo['netopia_processor_message'] ?? '';
        $hasProcessorMessage = is_string($processorMessage) && $processorMessage !== '';
        $hasStart = array_key_exists('netopia_start_amount', $paymentInfo);
        $arranged = [];
        foreach ($paymentInfo as $key => $value) {
            if (($key === 'netopia_amount' && $hasStart) || $key === 'netopia_processor_message') {
                continue;
            }
            if ($key === 'reason_text') {
                if ($hasProcessorMessage) {
                    $arranged['netopia_processor_message'] = $processorMessage;
                } else {
                    $arranged['netopia_reason_text'] = $value;
                }
                continue;
            }
            $arranged[$key] = $value;
            if ($key === 'netopia_start_amount' && array_key_exists('netopia_amount', $paymentInfo)) {
                $arranged['netopia_amount'] = $paymentInfo['netopia_amount'];
            }
        }
        if ($hasProcessorMessage && !array_key_exists('reason_text', $paymentInfo)) {
            $arranged['netopia_processor_message'] = $processorMessage;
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
