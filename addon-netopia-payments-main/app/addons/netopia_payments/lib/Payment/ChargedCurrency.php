<?php

declare(strict_types=1);

namespace Netopia\CsCart\Payment;

use Netopia\CsCart\Ipn\IpnHandler;
use Netopia\CsCart\Support\Arr;

/**
 * What the customer's card sees of an amount, when NETOPIA charged it in
 * another currency than the store sent.
 *
 * The store sends a payment and its refunds in the order's currency
 * (netopia_start_amount, e.g. "228,45 USD"); NETOPIA charges the card after
 * converting it (netopia_amount, from the IPN: "1.140,19 RON") and credits a
 * refund back at that same payment's rate. On the dev store a refund of
 * 28,45 USD on that order was credited as 141,99 RON, NETOPIA's admin
 * showing 998,20 RON left: amount × 1.140,19 / 228,45, rounded to the cent.
 *
 * fromPaymentInfo() is null when there is nothing to convert: one of the two
 * amounts is missing, or both are in the same currency.
 */
final readonly class ChargedCurrency
{
    public function __construct(
        public float $sent,
        public string $sentCurrency,
        public float $charged,
        public string $chargedCurrency,
    ) {
    }

    /**
     * @param array<array-key, mixed> $paymentInfo
     */
    public static function fromPaymentInfo(array $paymentInfo): ?self
    {
        $sent = IpnHandler::parseFormattedAmount(Arr::string($paymentInfo, 'netopia_start_amount'));
        $charged = IpnHandler::parseFormattedAmount(Arr::string($paymentInfo, 'netopia_amount'));

        if (
            $sent['value'] <= 0.0 || $charged['value'] <= 0.0
            || $sent['currency'] === '' || $charged['currency'] === ''
            || $sent['currency'] === $charged['currency']
        ) {
            return null;
        }

        return new self($sent['value'], $sent['currency'], $charged['value'], $charged['currency']);
    }

    /** An amount in the sent currency, as the card is charged or credited, to the cent. */
    public function convert(float $amount): float
    {
        return round($amount * $this->charged / $this->sent, 2);
    }

    /** convert(), shown as NETOPIA's admin shows it: "141,99 RON". */
    public function format(float $amount): string
    {
        return IpnHandler::formatAmount($this->convert($amount), $this->chargedCurrency);
    }

    /** The payment's rate, 4 decimals: "4,9910" (RON per USD). */
    public function rate(): string
    {
        return number_format($this->charged / $this->sent, 4, ',', '.');
    }
}
