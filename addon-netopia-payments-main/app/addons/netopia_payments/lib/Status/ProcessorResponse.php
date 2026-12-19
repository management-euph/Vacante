<?php

declare(strict_types=1);

namespace Netopia\CsCart\Status;

use Netopia\CsCart\Support\Arr;

/**
 * NETOPIA's own code and text for a payment: what its payment page shows as
 * "Mesaj procesator" ("Expired card"). A payment notification carries them
 * as payment.code / payment.message ("00" / "Approved"); an API response
 * (payment start, 3-D Secure verification) as error.code / error.message.
 *
 * Kept on the order as "Processor message" (netopia_processor_message) for
 * the admin only: the text the customer sees is the add-on's own
 * (StatusMessage), which never repeats NETOPIA's wording, so an anti-fraud
 * refusal is not explained to the person refused.
 */
final readonly class ProcessorResponse
{
    /** Longest text kept: NETOPIA's messages are a few words. */
    private const int MAX_MESSAGE_CHARS = 200;

    public string $code;

    public string $message;

    public function __construct(string $code, string $message)
    {
        $this->code = trim($code);
        $message = (string) preg_replace('/\s+/u', ' ', strip_tags($message));
        $this->message = mb_substr(trim($message), 0, self::MAX_MESSAGE_CHARS);
    }

    /**
     * @param array<array-key, mixed> $block the notification's payment section, or a response's error section
     */
    public static function fromBlock(array $block): self
    {
        return new self(Arr::string($block, 'code'), Arr::string($block, 'message'));
    }

    /**
     * The code without leading zeros, for comparing with NETOPIA's list
     * ("019" and "19" are the same code); '' for none, or for "0" / "00".
     */
    public function normalizedCode(): string
    {
        return ltrim($this->code, '0');
    }

    /**
     * How the order shows it: "Expired card (19)"; the text alone or the code
     * alone when NETOPIA sent only one; '' when it sent neither.
     */
    public function text(): string
    {
        if ($this->message === '') {
            return $this->code;
        }

        return $this->code === '' ? $this->message : $this->message . ' (' . $this->code . ')';
    }
}
