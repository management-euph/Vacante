<?php

declare(strict_types=1);

namespace Netopia\CsCart\Log;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * PSR-3 logger that delegates to CS-Cart's fn_log_event().
 *
 * Allows addon code to depend on Psr\Log\LoggerInterface instead of
 * CS-Cart's global functions — keeps business logic portable and testable.
 *
 * CS-Cart keeps only the `message` of a general log event (fn_log_event()
 * in app/functions/fn.log.php); the context passed with it is dropped, so
 * Administration → Logs showed "NETOPIA IPN verification failed" without
 * the reason. For warnings and worse, the context is written into the
 * message itself (cut to CONTEXT_CHARS); FileLogger keeps it in full.
 */
final class CsCartLogger extends AbstractLogger
{
    /** How much of the context a message carries in the admin's Logs. */
    public const int CONTEXT_CHARS = 600;

    private const array LEVELS_WITH_CONTEXT = ['warning', 'error', 'critical', 'alert', 'emergency'];

    public function __construct(
        private readonly string $eventType = 'general',
        private readonly string $eventName = 'runtime',
    ) {
    }

    /**
     * @param mixed $level
     * @param string|Stringable $message
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log($level, $message, array $context = []): void
    {
        if (!function_exists('fn_log_event')) {
            return;
        }

        $levelName = is_scalar($level) ? (string) $level : 'unknown';
        $text = '[NETOPIA][' . $levelName . '] ' . (string) $message;
        $encoded = $context !== [] ? json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : false;
        if (is_string($encoded) && in_array($levelName, self::LEVELS_WITH_CONTEXT, true)) {
            $text .= ' — ' . (mb_strlen($encoded) > self::CONTEXT_CHARS
                ? mb_substr($encoded, 0, self::CONTEXT_CHARS) . '…'
                : $encoded);
        }

        $payload = ['message' => $text];
        if (is_string($encoded)) {
            $payload['context'] = $encoded;
        }

        fn_log_event($this->eventType, $this->eventName, $payload);
    }
}
