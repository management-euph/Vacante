<?php

declare(strict_types=1);

namespace Netopia\CsCart\Ipn;

use Closure;
use Netopia\CsCart\Key\KeyStorage;
use Netopia\CsCart\Status\ProcessorResponse;
use Netopia\CsCart\Status\StatusMapper;
use Netopia\CsCart\Status\StatusMessage;
use Netopia\CsCart\Support\Arr;
use Netopia\Payment2\Enum\PaymentMode;
use Netopia\Payment2\Enum\PaymentStatus;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Orchestrates IPN callback handling.
 *
 * Reads the raw POST body, resolves the public key, verifies the JWT, and
 * updates CS-Cart order state through closures supplied by the bootstrap layer.
 * This keeps CS-Cart globals out of the class while preserving the hook contract.
 *
 * Closures are typed to match CS-Cart signatures but the handler itself is pure:
 * all state changes flow through the injected callables.
 *
 * @phpstan-type OrderLookup          \Closure(int): (array<string, mixed>|null)
 * @phpstan-type ProcessorDataLookup  \Closure(int): (array<string, mixed>|null)
 * @phpstan-type PaymentInfoUpdater   \Closure(int, array<string, mixed>): void
 * @phpstan-type PaymentFinalizer     \Closure(int, array<string, mixed>): void
 * @phpstan-type OrderStatusChanger   \Closure(int, string, string, bool): void
 * @phpstan-type Responder            \Closure(int, int, string): void
 */
final class IpnHandler
{
    /**
     * @param IpnVerifier         $verifier            checks the IPN's JWT signature
     * @param KeyStorage          $keyStorage          loads the public key the JWT is checked against
     * @param StatusMapper        $statusMapper        NETOPIA status to CS-Cart order status
     * @param StatusMessage       $statusMessage       customer-facing text for a status
     * @param OrderLookup         $orderLookup
     * @param ProcessorDataLookup $processorDataLookup
     * @param PaymentInfoUpdater  $paymentInfoUpdater
     * @param PaymentFinalizer    $paymentFinalizer
     * @param OrderStatusChanger  $orderStatusChanger
     * @param Responder           $responder
     * @param LoggerInterface     $logger              receives the IPN audit trail
     * @param list<string>        $builtInKeys         public keys always tried first: NETOPIA's published key
     */
    public function __construct(
        private readonly IpnVerifier $verifier,
        private readonly KeyStorage $keyStorage,
        private readonly StatusMapper $statusMapper,
        private readonly StatusMessage $statusMessage,
        private readonly Closure $orderLookup,
        private readonly Closure $processorDataLookup,
        private readonly Closure $paymentInfoUpdater,
        private readonly Closure $paymentFinalizer,
        private readonly Closure $orderStatusChanger,
        private readonly Closure $responder,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly array $builtInKeys = [NetopiaKey::PUBLIC_KEY],
    ) {
    }

    /**
     * Entry point. Reads raw POST body, resolves the public key, verifies the
     * JWT, and updates the CS-Cart order.
     */
    public function handle(string $rawPostBody, ?string $verificationToken): void
    {
        if ($rawPostBody === '' || !json_validate($rawPostBody)) {
            $this->respond(2, 1, 'Empty or invalid IPN payload');
            return;
        }

        /** @var array<string, mixed> $ipnRaw */
        $ipnRaw = json_decode($rawPostBody, true, flags: JSON_THROW_ON_ERROR);
        $orderRaw = Arr::array($ipnRaw, 'order');
        // NETOPIA sees `<cs_cart_id>-<retry_suffix>` — see PayloadBuilder for
        // why. (int) cast in PHP truncates at the first non-digit, so
        // "42-1713600000123456" → 42. Bare-integer payloads from legacy
        // stored transactions still decode correctly.
        $orderIdRaw = $orderRaw['orderID'] ?? null;
        $orderId = is_scalar($orderIdRaw) ? (int) $orderIdRaw : 0;

        if ($orderId <= 0) {
            $this->respond(2, 2, 'Missing order ID in IPN');
            return;
        }

        $orderInfo = ($this->orderLookup)($orderId);
        if (!is_array($orderInfo) || $orderInfo === []) {
            $this->respond(2, 3, 'Order not found');
            return;
        }

        $paymentId = Arr::int($orderInfo, 'payment_id');
        $processorData = ($this->processorDataLookup)($paymentId);
        $params = is_array($processorData) ? Arr::array($processorData, 'processor_params') : [];
        if ($params === []) {
            $this->respond(2, 4, 'Processor not configured');
            return;
        }

        // NETOPIA's published key first (NetopiaKey), then a key pasted or
        // uploaded in the payment method, should NETOPIA have handed the
        // merchant another one. The notification is trusted when one of
        // them verifies its signature.
        $mode = PaymentMode::fromMixed($params['mode'] ?? null);
        $keys = array_values(array_unique(array_filter(
            [...$this->builtInKeys, $this->keyStorage->load($params, 'public_key', $paymentId, $mode)],
            static fn (string $key): bool => trim($key) !== '',
        )));

        $result = ['verified' => false, 'payload' => null, 'error' => 'No public key to verify with'];
        $errors = [];
        foreach ($keys as $publicKey) {
            $result = $this->verifier->verify(
                publicKeyPem:        $publicKey,
                posSignature:        Arr::string($params, 'pos_signature'),
                rawPostBody:         $rawPostBody,
                verificationToken:   $verificationToken,
            );
            if ($result['verified']) {
                break;
            }
            $errors[] = $result['error'];
        }

        if (!$result['verified']) {
            $error = implode('; ', array_unique($errors)) ?: $result['error'];
            $this->logger->warning('NETOPIA IPN verification failed', [
                'order_id' => $orderId,
                'mode' => $mode->value,
                'error' => $error,
            ]);
            $this->respond(2, 6, 'IPN verification failed: ' . $error);
            return;
        }

        $payload = Arr::array($result, 'payload');
        $payment = Arr::array($payload, 'payment');
        $orderSection = Arr::array($payload, 'order');
        $ntpStatus = Arr::int($payment, 'status');
        $ntpId = Arr::string($payment, 'ntpID');
        $amount = Arr::float($payment, 'amount');
        $currency = Arr::string($payment, 'currency');
        // Debug-level dump of the full verified IPN payload (with PII /
        // card-data redacted) for forensic visibility — NETOPIA's
        // documented IPN shape changes between operation types and
        // sandbox vs prod, and the only way to know what fields a
        // credit IPN actually carries (vs what we read into $amount /
        // $currency above) is to log it once and inspect. Cheap: one
        // line per IPN, gated to debug to keep info-level logs clean.
        $this->logger->debug('NETOPIA IPN payload (verified)', [
            'order_id' => $orderId,
            'payload' => self::redactPayloadForLog($payload),
        ]);
        $processorResponse = ProcessorResponse::fromBlock($payment);
        // Pulled from the JWT-verified payload (not the pre-verification
        // $orderRaw used for routing). Persisted below so the admin
        // "Payment ID" field reflects whichever attempt NETOPIA just
        // reported on — otherwise a successful retry after a failed
        // attempt would keep displaying the last-generated orderID
        // (written by PaymentLinkService at each /payment/card/start),
        // not the one that actually paid.
        $netopiaOrderId = Arr::string($orderSection, 'orderID');
        if ($currency === '') {
            $currency = Arr::string($orderSection, 'currency');
        }
        $statusEnum = PaymentStatus::tryFrom($ntpStatus);
        $isRefundIpn = $statusEnum?->group() === 'refund';
        $csStatus = $this->statusMapper->map($ntpStatus, $params);

        // Refund IPNs are acknowledged without DB writes. The synchronous
        // admin path in `controllers/backend/netopia_refund.php` records
        // refunds the moment `operation/credit` returns 200 (with the
        // admin-form amount and the credit-response ntpID); the trailing
        // IPN that arrives later carries no per-credit identifier and its
        // `payment.amount` is the original payment amount — not the credit
        // delta — so an IPN-driven `RefundFinalizer::apply` would record
        // the wrong amount. NETOPIA also reuses the original payment's
        // ntpID for every credit IPN against the same payment, so there
        // is no payload-side signal to distinguish trailing-of-refund-1
        // from trailing-of-refund-2 from delivery-retry. The branch below
        // logs an ack and falls through to the existing OK responder.
        //
        // Non-refund IPNs: a same-status IPN is always a true duplicate retry
        // for P/F/I terminal states.
        $currentStatus = Arr::string($orderInfo, 'status');
        // Every verified IPN leaves a trace. Short-circuit paths below
        // respond OK to NETOPIA without any further log entry; without
        // this info line the merchant cannot tell whether a "missing
        // transition" is caused by network loss, signature rejection,
        // or silent idempotency skip.
        $this->logger->info('NETOPIA IPN received', [
            'order_id' => $orderId,
            'ntp_id' => $ntpId,
            'ntp_status' => $ntpStatus,
            'mapped_cs_status' => $csStatus,
            'current_cs_status' => $currentStatus,
            'amount' => $amount,
        ]);

        if (!$isRefundIpn && $currentStatus === $csStatus && in_array($currentStatus, ['P', 'F', 'I'], true)) {
            $this->logger->info('NETOPIA IPN skipped: order already in matching terminal state', [
                'order_id' => $orderId,
                'current_cs_status' => $currentStatus,
            ]);
            $this->respond(1, 0, 'OK (already processed)');
            return;
        }

        if ($isRefundIpn) {
            // Synchronous admin refund path is authoritative; this IPN
            // arrives after RefundFinalizer has already run with the
            // correct credit delta. Acknowledge and respond OK.
            $this->logger->info('NETOPIA refund IPN acknowledged', [
                'order_id' => $orderId,
                'ntp_id' => $ntpId,
            ]);
            $this->respond(1, 0, 'OK');
            return;
        }

        $ignoreReason = $this->staleIpnReason($orderInfo, $params, $statusEnum, $currentStatus, $netopiaOrderId, $ntpId);
        if ($ignoreReason !== null) {
            // Acknowledged (errorType 1) so NETOPIA stops re-sending it; the
            // order is left exactly as it is. Logged at warning so the admin
            // Logs page shows every notification that was set aside.
            $this->logger->warning('NETOPIA IPN ignored: ' . $ignoreReason, [
                'order_id' => $orderId,
                'ntp_id' => $ntpId,
                'ntp_status' => $ntpStatus,
                'ipn_netopia_order_id' => $netopiaOrderId,
                'current_netopia_order_id' => Arr::string(Arr::array($orderInfo, 'payment_info'), 'netopia_order_id'),
                'order_ntp_id' => Arr::string(Arr::array($orderInfo, 'payment_info'), 'transaction_id'),
                'mapped_cs_status' => $csStatus,
                'current_cs_status' => $currentStatus,
            ]);
            $this->respond(1, 0, 'OK (ignored: ' . $ignoreReason . ')');
            return;
        }

        $customerReason = $this->statusMessage->forCustomer($statusEnum, $processorResponse->message, $processorResponse->code);
        $adminReason = $this->statusMessage->forAdmin($statusEnum, $ntpStatus, $processorResponse->message, $processorResponse->code);

        // First-time finalisation goes through fn_finish_payment so CS-Cart
        // runs its full post-checkout pipeline (profit, point credit, etc.).
        // For a retry IPN against an already-terminal order (F/I/C) we cannot
        // reuse fn_finish_payment — it short-circuits — so issue a single
        // direct status transition with an audit reason. This produces one
        // F → P row in the order log instead of a confusing F → O → P.
        if (in_array($currentStatus, ['O', 'N'], true)) {
            ($this->paymentInfoUpdater)($orderId, [
                'transaction_id' => $ntpId,
                'netopia_amount' => self::formatAmount($amount, $currency),
                'netopia_order_id' => $netopiaOrderId,
                'netopia_processor_message' => $processorResponse->text(),
            ]);
            ($this->paymentFinalizer)($orderId, [
                'order_status' => $csStatus,
                'reason_text' => $customerReason,
                'transaction_id' => $ntpId,
            ]);
        } else {
            // fn_change_order_status does NOT refresh payment_info beyond what
            // we explicitly write here — without `order_status` and
            // `reason_text` the admin Payment Information panel keeps
            // displaying the previous attempt's failure text after a
            // successful retry.
            $info = [
                'transaction_id' => $ntpId,
                'netopia_amount' => self::formatAmount($amount, $currency),
                'order_status' => $csStatus,
                'reason_text' => $customerReason,
                'netopia_order_id' => $netopiaOrderId,
                'netopia_processor_message' => $processorResponse->text(),
            ];
            if ($statusEnum?->followsPayment() === true) {
                // A chargeback / reversal / cancellation of the payment that
                // went through: `netopia_amount` stays the amount that was
                // PAID (the refund basis falls back to it), not the amount
                // this notification is about.
                unset($info['netopia_amount']);
            }
            ($this->paymentInfoUpdater)($orderId, $info);
            ($this->orderStatusChanger)($orderId, $csStatus, $adminReason, true);
        }

        $this->respond(1, 0, 'OK');
    }

    /**
     * Why a verified, non-refund IPN must not touch the order; null when it may.
     *
     * NETOPIA notifies every payment attempt separately and re-sends a
     * notification until it is acknowledged, so one can arrive after a later
     * attempt has already settled the order: a customer whose first card was
     * declined pays with a second one, and the first attempt's "declined"
     * comes in last. Applied, it would turn a paid order into a failed one
     * and e-mail the customer that the payment failed.
     *
     *  - A paid (or refunded) order moves on a status that follows a payment
     *    (cancelled, reversed, a chargeback: PaymentStatus::followsPayment)
     *    only when it is about the transaction that paid, the order's stored
     *    `transaction_id`. The merchant's status mapping then applies, as for
     *    any other notification. The same status for another transaction (an
     *    earlier attempt) is ignored.
     *  - Otherwise a paid (or refunded) order only moves on a successful
     *    payment: a failed or in-flight status (declined, 3-D Secure, pending)
     *    is never applied to it, whichever transaction it is for. For the
     *    paid transaction itself it can only be an earlier step delivered
     *    late.
     *  - A refunded order does not move on a "paid" either: it would undo
     *    the refund's status. Refunds are recorded by the admin refund flow.
     *  - A status that is not a success is applied only for the attempt the
     *    order is waiting on (`payment_info.netopia_order_id`, written at each
     *    payment start): an older attempt's failure says nothing about the
     *    newer one. A success is always applied, whichever attempt it is
     *    for: the money has moved.
     *
     * @param array<string, mixed> $orderInfo
     * @param array<string, mixed> $params
     */
    private function staleIpnReason(
        array $orderInfo,
        array $params,
        ?PaymentStatus $statusEnum,
        string $currentStatus,
        string $ipnNetopiaOrderId,
        string $ipnNtpId,
    ): ?string {
        $isSuccess = $statusEnum?->group() === 'success';
        $paymentInfo = Arr::array($orderInfo, 'payment_info');
        $isSettled = in_array($currentStatus, $this->statusMapper->settledStatuses($params), true);

        if ($isSettled && $statusEnum?->followsPayment() === true) {
            $paidNtpId = Arr::string($paymentInfo, 'transaction_id');
            if ($paidNtpId !== '' && $ipnNtpId !== '' && hash_equals($paidNtpId, $ipnNtpId)) {
                return null;
            }

            return 'the order is already paid; this status is for another transaction than the one that paid';
        }

        if ($isSettled && !$isSuccess) {
            return 'the order is already paid; a non-successful status would downgrade it';
        }

        $hasRefund = Arr::string($paymentInfo, 'netopia_refund_log') !== ''
            || self::parseAmount(Arr::string($paymentInfo, 'netopia_refunded_amount')) > 0.0;
        if ($isSettled && $hasRefund) {
            return 'the order has refunds recorded; a payment status would undo them';
        }

        $currentAttempt = Arr::string($paymentInfo, 'netopia_order_id');
        if (!$isSuccess && $currentAttempt !== '' && $ipnNetopiaOrderId !== '' && $ipnNetopiaOrderId !== $currentAttempt) {
            return 'the notification is for an earlier payment attempt, not the current one';
        }

        return null;
    }

    private function respond(int $errorType, int $errorCode, string $message): void
    {
        ($this->responder)($errorType, $errorCode, $message);
    }

    /**
     * Compact, redacted JSON of an IPN payload for debug-level logging.
     * Strips card data and customer PII while preserving the
     * amount/currency/status/ntpID fields the support flow relies on.
     * Mirrors ApiClient::redactResponseBody so prod logs don't leak
     * sensitive blobs even when a junior operator turns on debug.
     *
     * @param array<array-key, mixed> $payload
     */
    private static function redactPayloadForLog(array $payload): string
    {
        if (isset($payload['payment']) && is_array($payload['payment'])) {
            if (isset($payload['payment']['instrument'])) {
                $payload['payment']['instrument'] = '[redacted]';
            }
            if (isset($payload['payment']['data'])) {
                $payload['payment']['data'] = '[redacted]';
            }
        }
        if (isset($payload['order']) && is_array($payload['order'])) {
            foreach (['billing', 'shipping'] as $addressKey) {
                if (isset($payload['order'][$addressKey])) {
                    $payload['order'][$addressKey] = '[redacted]';
                }
            }
        }
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $encoded === false ? '[non-encodable]' : $encoded;
    }

    /**
     * Format the IPN amount using Romanian locale conventions — comma decimal,
     * dot thousands — to match NETOPIA's merchant dashboard. Leaves out the
     * currency code when NETOPIA did not send one so we never produce
     * misleading bare-number output.
     */
    public static function formatAmount(float $amount, string $currency): string
    {
        $formatted = number_format($amount, 2, ',', '.');
        return $currency === '' ? $formatted : $formatted . ' ' . $currency;
    }

    /**
     * Parse a display string produced by self::formatAmount back to a float.
     * Tolerates the European convention formatAmount emits (dot thousands,
     * comma decimal, optional " CURRENCY" suffix) so the cumulative refund
     * arithmetic can round-trip through payment_info without losing precision.
     */
    public static function parseAmount(string $formatted): float
    {
        // Keep only digits, dots, and commas (drops currency + whitespace).
        $numeric = preg_replace('/[^0-9.,]/', '', $formatted) ?? '';
        // Dots are thousands separators — remove. Comma is the decimal
        // separator — normalise to dot for PHP's float cast.
        $numeric = str_replace(['.', ','], ['', '.'], $numeric);
        return (float) $numeric;
    }

    /**
     * Round-trip self::formatAmount back into its components: the float
     * value and the (optional) trailing 3-letter currency code. Used by the
     * admin refund flow to drive the UI in NETOPIA's actual processing
     * currency rather than CS-Cart's display currency, which can differ.
     *
     * @return array{value: float, currency: string}
     */
    public static function parseFormattedAmount(string $formatted): array
    {
        $trimmed = trim($formatted);
        if (preg_match('/^(.+?)\s+([A-Z]{3})$/', $trimmed, $m)) {
            return ['value' => self::parseAmount($m[1]), 'currency' => $m[2]];
        }
        return ['value' => self::parseAmount($trimmed), 'currency' => ''];
    }
}
