<?php

declare(strict_types=1);

namespace Netopia\CsCart\Status;

use Closure;
use Netopia\Payment2\Enum\PaymentStatus;

/**
 * Builds human-readable, localised messages for a NETOPIA payment status.
 *
 * Two flavours are produced:
 *   - customer text: friendly storefront banner copy ("The transaction was
 *     declined: the card has expired."). Never repeats NETOPIA's wording,
 *     ntpIDs or status codes.
 *   - admin text: same friendly text suffixed with the raw status number and
 *     NETOPIA's own code and text, so reconciliation against the NETOPIA
 *     dashboard stays trivial.
 *
 * A failed payment names its reason when NETOPIA's code (or, without one, its
 * text) is one the customer can act on: the reasons in DECLINE_REASONS, the
 * codes NETOPIA's integration guide lists (section 8.2). Any other failure,
 * an anti-fraud refusal (36) included, gets the generic copy for the status
 * group, so a suspected fraudster is not told why.
 */
final class StatusMessage
{
    /**
     * The refusals a customer can act on: the language key, NETOPIA's code,
     * and words of its text (lower case, English and Romanian) that name the
     * reason when the code is not one of these.
     *
     * @var array<string, array{code: string, words: list<string>}>
     */
    private const array DECLINE_REASONS = [
        'netopia_customer_msg_declined_insufficient_funds' => [
            'code' => '20',
            'words' => ['insufficient funds', 'fonduri insuficiente'],
        ],
        'netopia_customer_msg_declined_expired_card' => [
            'code' => '19',
            'words' => ['expired card', 'card expired', 'card has expired', 'card expirat', 'cardul este expirat', 'cardul a expirat'],
        ],
        'netopia_customer_msg_declined_invalid_card' => [
            'code' => '17',
            'words' => ['invalid card number', 'card number is invalid', 'card number is incorrect', 'incorrect card number', 'număr card invalid', 'numar card invalid'],
        ],
        'netopia_customer_msg_declined_cvv' => [
            'code' => '21',
            'words' => ['cvv'],
        ],
        'netopia_customer_msg_declined_3ds' => [
            'code' => '39',
            'words' => ['3-d secure', '3d secure', '3ds'],
        ],
    ];

    /** NETOPIA's code for a payment its anti-fraud check refused. */
    private const string ANTI_FRAUD_CODE = '36';

    /**
     * @param Closure(string $key): string $translator
     */
    public function __construct(
        private readonly Closure $translator,
    ) {
    }

    /**
     * Customer-facing storefront text.
     *
     * @param string $netopiaMessage NETOPIA's text (payment.message / error.message)
     * @param string $netopiaCode    NETOPIA's code (payment.code / error.code)
     */
    public function forCustomer(?PaymentStatus $status, string $netopiaMessage = '', string $netopiaCode = ''): string
    {
        return $this->translate(self::customerLangKey($status, new ProcessorResponse($netopiaCode, $netopiaMessage)));
    }

    /**
     * Admin-facing text. Same friendly copy as forCustomer with the raw
     * status number and NETOPIA's code and text appended, so reconciliation
     * against the NETOPIA dashboard stays a one-grep job. The number is
     * preserved even when the enum is unknown — gives merchants something
     * to investigate.
     */
    public function forAdmin(?PaymentStatus $status, int $rawStatus, string $netopiaMessage = '', string $netopiaCode = ''): string
    {
        $response = new ProcessorResponse($netopiaCode, $netopiaMessage);
        $suffix = 'status: ' . $rawStatus;
        if ($response->text() !== '') {
            $suffix .= ', NETOPIA: ' . $response->text();
        }

        return $this->translate(self::customerLangKey($status, $response)) . ' (' . $suffix . ')';
    }

    /**
     * The language key of the text a customer sees for a status (the
     * generic one; a named reason depends on NETOPIA's code or text).
     */
    public static function customerKeyFor(PaymentStatus $status): string
    {
        return self::customerLangKey($status, new ProcessorResponse('', ''));
    }

    private static function customerLangKey(?PaymentStatus $status, ProcessorResponse $response): string
    {
        if ($status === null) {
            return 'netopia_customer_msg_error';
        }

        // Only a declined or failed card payment names its reason: Fraud is
        // NETOPIA's anti-fraud refusal, and Expired the payment link running
        // out, not the card.
        if ($status === PaymentStatus::Declined || $status === PaymentStatus::Error) {
            $reason = self::declineReason($response);
            if ($reason !== null) {
                return $reason;
            }
        }

        return match ($status->group()) {
            'success' => 'netopia_customer_msg_approved',
            'refund' => 'netopia_customer_msg_refunded',
            'cancel' => 'netopia_customer_msg_canceled',
            'fail' => 'netopia_customer_msg_declined',
            default => 'netopia_customer_msg_pending',
        };
    }

    /**
     * The named reason for a failed payment, or null for the generic copy.
     * NETOPIA's code decides when it is one of DECLINE_REASONS; an anti-fraud
     * refusal (36) is never explained, whatever its text says. Otherwise its
     * text is matched leniently — case insensitive, English and Romanian —
     * so the reason shows whenever NETOPIA gives it.
     */
    private static function declineReason(ProcessorResponse $response): ?string
    {
        $code = $response->normalizedCode();
        if ($code === self::ANTI_FRAUD_CODE) {
            return null;
        }
        foreach (self::DECLINE_REASONS as $key => $reason) {
            if ($code !== '' && $reason['code'] === $code) {
                return $key;
            }
        }

        $message = mb_strtolower($response->message);
        if ($message === '') {
            return null;
        }
        foreach (self::DECLINE_REASONS as $key => $reason) {
            foreach ($reason['words'] as $words) {
                if (str_contains($message, $words)) {
                    return $key;
                }
            }
        }

        return null;
    }

    private function translate(string $key): string
    {
        return ($this->translator)($key);
    }
}
