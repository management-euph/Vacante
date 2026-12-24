<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Api;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Http\ResiliencePolicy;

/**
 * HTTP client for the Sphinx REST API.
 *
 * Handles Bearer token authentication, rate limiting, retry logic with
 * exponential backoff, and circuit breaker pattern.
 *
 * A booking must never be sent twice: postOnce() resends it only when it
 * surely never left (no connection, a rate-limit refusal). After an HTTP
 * 5xx or a timeout the booking may exist at Sphinx — maybeProcessed() says
 * so, and the caller checks before booking again.
 *
 * Live searches (hotels and packages) share one limit of 10 a minute, for
 * the whole store. A shopper's search is sent with postNow(), which never
 * waits: refused, it says how long to wait and the page asks again. A job's
 * is sent with post(), which waits, and leaves the last ones of the minute
 * to the shoppers. Every other endpoint has a limit of its own (2,000 a
 * minute), so what is left is counted per limit.
 */
class SphinxHttpClient
{
    private const int CURL_TIMEOUT = 30;
    private const int CURL_CONNECT_TIMEOUT = 10;
    private const int RATE_LIMIT_PAUSE_DEFAULT = 5;
    private const int RATE_LIMIT_MAX_WAIT = 120;
    private const int RATE_LIMIT_FALLBACK_WAIT = 60;

    /** The endpoints that share the live-search limit, counted under SEARCHES. */
    private const array SEARCH_ENDPOINTS = ['/api/v1/hotels/search', '/api/v1/packages/search'];
    private const string SEARCHES = 'searches';

    /** Live searches of a minute a job leaves to the shoppers, and requests of any other limit it leaves unused. */
    private const int SEARCHES_LEFT_TO_SHOPPERS = 4;
    private const int REQUESTS_LEFT = 2;

    /** The limit counts per minute. */
    private const int LIMIT_WINDOW = 60;

    /** cURL errors that prove the request never reached the server: no proxy, no host, no connection, no TLS. */
    private const array NOT_SENT_ERRNOS = [5, 6, 7, 35];

    private string $baseUrl;
    private string $apiKey;
    private int $maxRetries;
    private int $cbTimeout;
    private bool $debugLogging;

    // Shared retry-backoff + circuit-breaker state machine (travel_core).
    // Half-open RESETS the failure count (this client's historical behavior:
    // after cooldown it takes a full new threshold of failures to re-open).
    private ResiliencePolicy $resilience;

    private int $lastHttpCode = 0;
    private string $lastError = '';
    private ?string $lastResponseRaw = null;
    private ?int $rateLimitLimit = null;
    private ?int $rateLimitRemaining = null;
    private ?int $rateLimitReset = null;
    private ?int $retryAfter = null;
    private int $rateLimitHitCount = 0;

    /** @var array<string, array{remaining: int, reset: int|null, at: int}> what each limit had left at its last answer */
    private array $limits = [];

    /** How long Sphinx asked to wait, when the last request was refused for the limit and not repeated. */
    private int $waitSeconds = 0;

    /** The last request got no answer, but may have been processed (an HTTP 5xx, a timeout). */
    private bool $maybeProcessed = false;

    /** @var (\Closure(string, string, list<string>, ?string): array{body: string|false, code: int, errno?: int, error?: string, headers?: list<string>})|null */
    private ?\Closure $exec;

    /** @var \Closure(int): void */
    private \Closure $sleep;

    /**
     * @param string $baseUrl the API's base URL
     * @param string $apiKey the Bearer token
     * @param int $maxRetries retries of a repeatable request
     * @param int $retryDelayMs the first retry's delay
     * @param float $retryMultiplier each next delay's factor
     * @param int $cbThreshold failures that open the circuit
     * @param int $cbTimeout seconds the circuit stays open
     * @param bool $debugLogging log rate limits and pauses
     * @param ResiliencePolicy|null $resilience the backoff and circuit state (built from the above when null)
     * @param (\Closure(string, string, list<string>, ?string): array{body: string|false, code: int, errno?: int, error?: string, headers?: list<string>})|null $exec test seam: one HTTP exchange (method, url, headers, body) instead of cURL
     * @param (\Closure(int): void)|null $sleep test seam: the pause of a rate limit, in seconds
     */
    public function __construct(
        string $baseUrl,
        string $apiKey,
        int $maxRetries = 3,
        int $retryDelayMs = 500,
        float $retryMultiplier = 2.0,
        int $cbThreshold = 5,
        int $cbTimeout = 60,
        bool $debugLogging = false,
        ?ResiliencePolicy $resilience = null,
        ?\Closure $exec = null,
        ?\Closure $sleep = null,
    ) {
        $this->exec = $exec;
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->maxRetries = $maxRetries;
        $this->cbTimeout = $cbTimeout;
        $this->debugLogging = $debugLogging;
        $this->resilience = $resilience ?? new ResiliencePolicy(
            failureThreshold: $cbThreshold,
            cooldownSeconds: $cbTimeout,
            initialDelayMs: $retryDelayMs,
            delayMultiplier: $retryMultiplier,
            resetCountAtHalfOpen: true,
        );
    }

    /**
     * Send a GET request.
     *
     * @param string $endpoint API endpoint (e.g., '/api/v1/static/destinations')
     * @param array<string, mixed> $query Query parameters
     * @return array<string, mixed>|null Decoded JSON response or null on failure
     */
    public function get(string $endpoint, array $query = []): ?array
    {
        $url = $this->baseUrl . $endpoint;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        return $this->request('GET', $url);
    }

    /**
     * Send a POST request.
     *
     * @param string $endpoint API endpoint
     * @param array<string, mixed> $data Request body (will be JSON-encoded)
     * @return array<string, mixed>|null Decoded JSON response or null on failure
     */
    public function post(string $endpoint, array $data = []): ?array
    {
        $url = $this->baseUrl . $endpoint;
        return $this->request('POST', $url, $data);
    }

    /**
     * Send a POST that must not be sent twice (a booking): resent only when
     * it surely never reached Sphinx. On an HTTP 5xx or a timeout it is not
     * resent, and maybeProcessed() is true.
     *
     * @param string $endpoint API endpoint
     * @param array<string, mixed> $data Request body (will be JSON-encoded)
     * @return array<string, mixed>|null Decoded JSON response or null on failure
     */
    public function postOnce(string $endpoint, array $data = []): ?array
    {
        return $this->request('POST', $this->baseUrl . $endpoint, $data, false);
    }

    /**
     * Send a POST a shopper waits for: no pause near the limit, and no
     * waiting when Sphinx refuses it for too many requests. Then the answer
     * is null and waitSeconds() says when to ask again.
     *
     * @param string $endpoint API endpoint
     * @param array<string, mixed> $data Request body (will be JSON-encoded)
     * @return array<string, mixed>|null Decoded JSON response or null on failure
     */
    public function postNow(string $endpoint, array $data = []): ?array
    {
        return $this->request('POST', $this->baseUrl . $endpoint, $data, true, false);
    }

    /** The seconds to wait before asking again; 0 unless the last request, sent with postNow(), was refused for the limit. */
    public function waitSeconds(): int
    {
        return $this->waitSeconds;
    }

    /**
     * Whether the last request, which got no answer, may still have been
     * processed (an HTTP 5xx, a timeout) — false for a refusal (4xx) or a
     * request that never left (circuit open, no connection).
     */
    public function maybeProcessed(): bool
    {
        return $this->maybeProcessed;
    }

    /**
     * Execute an HTTP request with retry and circuit breaker logic.
     * @param string $method GET or POST
     * @param string $url the full URL
     * @param array<string, mixed> $body
     * @param bool $resend false: never resend once the request may have reached the server
     * @param bool $wait false: never pause for the rate limit; a refusal is the answer
     * @return array<string, mixed>|null
     */
    private function request(string $method, string $url, ?array $body = null, bool $resend = true, bool $wait = true): ?array
    {
        $this->maybeProcessed = false;
        $this->waitSeconds = 0;
        $limit = $this->limitOf($url);

        // Circuit breaker check
        if ($this->isCircuitOpen()) {
            $this->lastError = 'Circuit breaker is open — API calls suspended for ' . $this->cbTimeout . 's';
            return null;
        }

        $attempt = 0;
        $delaysTaken = 0;

        while ($attempt <= $this->maxRetries) {
            if ($wait) {
                $this->pauseNearLimit($limit);
            }

            // Reset per-attempt header state
            $this->rateLimitLimit = null;
            $this->rateLimitRemaining = null;
            $this->rateLimitReset = null;
            $this->retryAfter = null;

            $headers = [
                'Authorization: Bearer ' . $this->apiKey,
                'Accept: application/json',
                'Content-Type: application/json',
            ];
            $payload = $method === 'POST' && $body !== null ? (string) json_encode($body) : null;

            [$response, $this->lastHttpCode, $curlErrno, $curlError] = $this->send($method, $url, $headers, $payload);

            $this->lastResponseRaw = is_string($response) ? $response : null;
            $this->countLimit($limit);

            // cURL error (network failure)
            if ($response === false) {
                $this->lastError = "cURL error: {$curlError}";
                $this->recordFailure();
                if (!in_array($curlErrno, self::NOT_SENT_ERRNOS, true)) {
                    // A timeout or a cut connection: the request may have reached Sphinx.
                    $this->maybeProcessed = true;
                    if (!$resend) {
                        $this->lastError .= ' (not resent: the request may have reached Sphinx)';

                        return null;
                    }
                }
                $attempt++;
                if ($attempt <= $this->maxRetries) {
                    usleep($this->resilience->delayMsForRetry(++$delaysTaken) * 1000);
                }
                continue;
            }

            // Rate limited — wait and retry
            if ($this->lastHttpCode === 429) {
                $this->rateLimitHitCount++;
                // Priority: Retry-After (seconds) > X-RateLimit-Reset (timestamp) > fallback 60s
                // Properties are set by curl HEADERFUNCTION callback (parseResponseHeaders)
                /** @var int|null $retryAfter */
                $retryAfter = $this->retryAfter;
                /** @var int|null $rateLimitReset */
                $rateLimitReset = $this->rateLimitReset;
                if ($retryAfter !== null && $retryAfter > 0) {
                    $waitSeconds = $retryAfter;
                } elseif ($rateLimitReset !== null) {
                    $waitSeconds = max(1, $rateLimitReset - time());
                } else {
                    $waitSeconds = self::RATE_LIMIT_FALLBACK_WAIT;
                }
                $waitSeconds = min($waitSeconds, self::RATE_LIMIT_MAX_WAIT);
                if (!$wait) {
                    $this->waitSeconds = $waitSeconds;
                    $this->lastError = "Rate limited. Ask again in {$waitSeconds}s.";
                    $this->log("Rate limited on {$method} {$url}; not waiting {$waitSeconds}s.");

                    return null;
                }
                $this->lastError = "Rate limited. Waiting {$waitSeconds}s.";
                if ($this->debugLogging) {
                    fn_log_event('general', 'runtime', ['message' => "[SphinxHttpClient] Rate limited on {$method} {$url}. Waiting {$waitSeconds}s. Remaining: {$this->rateLimitRemaining}, Limit: {$this->rateLimitLimit}"]);
                }
                ($this->sleep)($waitSeconds);
                unset($this->limits[$limit]); // waited for: a new minute
                $attempt++;
                continue;
            }

            // Server error — retry (never a request that must not be sent twice)
            if ($this->lastHttpCode >= 500) {
                $this->lastError = "Server error HTTP {$this->lastHttpCode}";
                $this->recordFailure();
                $this->maybeProcessed = true;
                if (!$resend) {
                    $this->lastError .= ' (not resent: the request may have reached Sphinx)';

                    return null;
                }
                $attempt++;
                if ($attempt <= $this->maxRetries) {
                    usleep($this->resilience->delayMsForRetry(++$delaysTaken) * 1000);
                }
                continue;
            }

            // Client error (4xx except 429) — do not retry
            if ($this->lastHttpCode >= 400) {
                $this->lastError = "Client error HTTP {$this->lastHttpCode}: {$response}";
                return null;
            }

            // Success
            $this->resetFailures();
            $decoded = json_decode((string) $response, true);
            if (!is_array($decoded)) {
                // Distinguish a genuine parse failure from a valid-but-scalar
                // body (e.g. the /ping endpoint replies with the bare string
                // "pong"). Reporting "JSON decode error: No error" on the
                // latter is misleading during diagnostics.
                $this->lastError = json_last_error() !== JSON_ERROR_NONE
                    ? 'JSON decode error: ' . json_last_error_msg()
                    : 'Unexpected response shape: expected a JSON object/array';
                return null;
            }

            // Clear any error left over from a previous request on this client
            // instance so getLastError() reflects only the call that just ran.
            $this->lastError = '';

            return TypeCoerce::toStringMap($decoded);
        }

        // All retries exhausted
        return null;
    }

    /** The limit a request counts against: the live searches' own, else its endpoint's. */
    private function limitOf(string $url): string
    {
        $endpoint = strtok(substr($url, strlen($this->baseUrl)), '?');

        return in_array($endpoint, self::SEARCH_ENDPOINTS, true) ? self::SEARCHES : (string) $endpoint;
    }

    /** Remember what the last answer said is left of its limit. */
    private function countLimit(string $limit): void
    {
        if ($this->rateLimitRemaining !== null) {
            $this->limits[$limit] = ['remaining' => $this->rateLimitRemaining, 'reset' => $this->rateLimitReset, 'at' => time()];
        }
    }

    /**
     * Pause before a job's request when its limit is nearly used up. Sphinx
     * names the end of the minute only when it refuses; for the live
     * searches a whole minute after the last answer is surely a new one.
     */
    private function pauseNearLimit(string $limit): void
    {
        $known = $this->limits[$limit] ?? null;
        $searches = $limit === self::SEARCHES;
        if ($known === null || $known['remaining'] > ($searches ? self::SEARCHES_LEFT_TO_SHOPPERS : self::REQUESTS_LEFT)) {
            return;
        }
        unset($this->limits[$limit]);
        $pauseSeconds = match (true) {
            $known['reset'] !== null => max(1, min($searches ? self::LIMIT_WINDOW : 30, $known['reset'] - time())),
            $searches => self::LIMIT_WINDOW - (time() - $known['at']),
            default => self::RATE_LIMIT_PAUSE_DEFAULT,
        };
        if ($pauseSeconds > 0) {
            $this->log("Approaching rate limit (remaining={$known['remaining']}). Pausing {$pauseSeconds}s.");
            ($this->sleep)($pauseSeconds);
        }
    }

    /**
     * One HTTP exchange: through the test seam when one was given, else cURL.
     *
     * @param string $method GET or POST
     * @param string $url the full URL
     * @param list<string> $headers request headers
     * @param string|null $payload the JSON body of a POST
     *
     * @return array{0: string|false, 1: int, 2: int, 3: string} the body (false on a transport error), HTTP code, cURL errno, cURL error
     */
    private function send(string $method, string $url, array $headers, ?string $payload): array
    {
        if ($this->exec !== null) {
            $result = ($this->exec)($method, $url, $headers, $payload);
            foreach ($result['headers'] ?? [] as $line) {
                $this->parseHeaderLine($line);
            }

            return [$result['body'], $result['code'], $result['errno'] ?? 0, $result['error'] ?? ''];
        }

        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => self::CURL_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::CURL_CONNECT_TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_HEADERFUNCTION => [$this, 'parseResponseHeaders'],
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            if ($payload !== null) {
                $opts[CURLOPT_POSTFIELDS] = $payload;
            }
        }
        curl_setopt_array($ch, $opts);

        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        unset($ch);

        return [is_string($response) ? $response : false, $code, $errno, $error];
    }

    /**
     * Parse rate limit headers from response.
     *
     * Note: called via `CURLOPT_HEADERFUNCTION => [$this, 'parseResponseHeaders']`,
     * which PHPMD's UnusedPrivateMethod sniff cannot detect.
     */
    private function parseResponseHeaders(\CurlHandle $ch, string $header): int
    {
        $this->parseHeaderLine($header);

        return strlen($header);
    }

    /** One response header line: the rate-limit ones are kept. */
    private function parseHeaderLine(string $header): void
    {
        $parts = explode(':', $header, 2);
        if (count($parts) === 2) {
            $name = strtolower(trim($parts[0]));
            $value = trim($parts[1]);

            if ($name === 'x-ratelimit-limit') {
                $this->rateLimitLimit = (int) $value;
            } elseif ($name === 'x-ratelimit-remaining') {
                $this->rateLimitRemaining = (int) $value;
            } elseif ($name === 'x-ratelimit-reset') {
                $this->rateLimitReset = (int) $value;
            } elseif ($name === 'retry-after') {
                $this->retryAfter = (int) $value;
            }
        }
    }

    public function isCircuitOpen(): bool
    {
        return $this->resilience->isOpen();
    }

    private function recordFailure(): void
    {
        $this->resilience->recordFailure();
    }

    private function resetFailures(): void
    {
        $this->resilience->recordSuccess();
    }

    private function log(string $message): void
    {
        if ($this->debugLogging) {
            fn_log_event('general', 'runtime', ['message' => '[SphinxHttpClient] ' . $message]);
        }
    }

    public function getCircuitBreakerTimeout(): int
    {
        return $this->cbTimeout;
    }

    public function getLastHttpCode(): int
    {
        return $this->lastHttpCode;
    }
    public function getLastError(): string
    {
        return $this->lastError;
    }
    public function getLastResponseRaw(): ?string
    {
        return $this->lastResponseRaw;
    }
    public function getRateLimitLimit(): ?int
    {
        return $this->rateLimitLimit;
    }
    public function getRateLimitRemaining(): ?int
    {
        return $this->rateLimitRemaining;
    }
    public function getRateLimitReset(): ?int
    {
        return $this->rateLimitReset;
    }
    public function getRateLimitHitCount(): int
    {
        return $this->rateLimitHitCount;
    }

    /**
     * Get full rate limit state for monitoring/logging.
     * @return array<string, mixed>
     */
    public function getRateLimitState(): array
    {
        return [
            'limit' => $this->rateLimitLimit,
            'remaining' => $this->rateLimitRemaining,
            'reset' => $this->rateLimitReset,
            'reset_in' => $this->rateLimitReset !== null ? max(0, $this->rateLimitReset - time()) : null,
        ];
    }
}
