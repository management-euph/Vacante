<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The National Bank of Romania's reference rates, as BNR publishes them: RON
 * for one unit of each currency, and the day they are for.
 *
 * The store's own currency rates are not these: the exchange-rate update
 * (functions/exchange_rates.php) adds its commission before it writes them.
 * Figures the admin reads in another currency (the booking page's TS) are
 * converted at BNR's own rate, kept here: the update stores the rates it
 * fetched, and a page that needs them fetches them again once they are a few
 * hours old (BNR publishes once a working day). When BNR cannot be reached
 * the last rates kept are used, and BNR is not asked again for a while.
 *
 * Kept in CS-Cart's storage_data (STORAGE_KEY) as JSON:
 * {date, rates: {EUR: 4.975, ...}, fetched_at, tried_at}.
 */
final class BnrRates
{
    public const string STORAGE_KEY = 'travel_core_bnr_rates';

    /** The currencies kept: what a store, a customer or a supplier may use. */
    public const array CURRENCIES = [
        'EUR', 'USD', 'GBP', 'CHF', 'BGN', 'HUF', 'CZK', 'PLN', 'TRY', 'RSD',
        'MDL', 'UAH', 'DKK', 'SEK', 'NOK', 'CAD', 'AUD', 'JPY', 'AED', 'EGP',
    ];

    /** How long fetched rates are used before BNR is asked again. */
    private const int FRESH_FOR = 6 * 3600;

    /** How long to wait after BNR could not be reached. */
    private const int RETRY_AFTER = 15 * 60;

    /** @var \Closure(): mixed */
    private readonly \Closure $read;

    /** @var \Closure(string): void */
    private readonly \Closure $write;

    /** @var \Closure(): array{date: string, rates: array<string, float>} */
    private readonly \Closure $fetch;

    /** @var \Closure(): int */
    private readonly \Closure $now;

    /**
     * @param (\Closure(): mixed)|null $read the kept JSON (default: fn_get_storage_data)
     * @param (\Closure(string): void)|null $write keeps the JSON (default: fn_set_storage_data)
     * @param (\Closure(): array{date: string, rates: array<string, float>})|null $fetch BNR's rates now (default: curs.bnr.ro)
     * @param (\Closure(): int)|null $now
     */
    public function __construct(?\Closure $read = null, ?\Closure $write = null, ?\Closure $fetch = null, ?\Closure $now = null)
    {
        $this->read = $read ?? static fn (): mixed => function_exists('fn_get_storage_data') ? fn_get_storage_data(self::STORAGE_KEY) : null;
        $this->write = $write ?? static function (string $json): void {
            if (function_exists('fn_set_storage_data')) {
                fn_set_storage_data(self::STORAGE_KEY, $json);
            }
        };
        $this->fetch = $fetch ?? self::fetched(...);
        $this->now = $now ?? time(...);
    }

    /**
     * The latest rates: the kept ones while fresh, else BNR's now (kept for
     * next time), else the last ones kept, however old.
     *
     * @return array{date: string, rates: array<string, float>} rates [] when none was ever fetched
     */
    public function latest(): array
    {
        $now = ($this->now)();
        $kept = $this->kept();
        if ($kept['rates'] !== [] && $now - $kept['fetched_at'] < self::FRESH_FOR) {
            return ['date' => $kept['date'], 'rates' => $kept['rates']];
        }
        if ($now - $kept['tried_at'] >= self::RETRY_AFTER) {
            $fresh = ($this->fetch)();
            if ($fresh['rates'] !== []) {
                $this->keep($fresh['date'], $fresh['rates']);

                return $fresh;
            }
            $this->store($kept['date'], $kept['rates'], $kept['fetched_at'], $now);
        }

        return ['date' => $kept['date'], 'rates' => $kept['rates']];
    }

    /**
     * Keeps rates just fetched from BNR (the exchange-rate update does too).
     *
     * @param array<string, float> $rates RON per one unit
     */
    public function keep(string $date, array $rates): void
    {
        $now = ($this->now)();
        $this->store($date, $rates, $now, $now);
    }

    /**
     * $amount in $from as $to, through RON at BNR's rates; null when either
     * currency has no rate.
     *
     * @param array<string, float> $rates RON per one unit
     */
    public static function convert(float $amount, string $from, string $to, array $rates): ?float
    {
        if ($from === $to) {
            return $amount;
        }
        $fromRon = self::ronPer($from, $rates);
        $toRon = self::ronPer($to, $rates);

        return $fromRon === null || $toRon === null ? null : $amount * $fromRon / $toRon;
    }

    /**
     * RON for one unit of $currency (RON itself: 1); null when BNR gives none.
     *
     * @param array<string, float> $rates
     */
    public static function ronPer(string $currency, array $rates): ?float
    {
        if ($currency === 'RON') {
            return 1.0;
        }
        $rate = $rates[$currency] ?? 0.0;

        return $rate > 0 ? $rate : null;
    }

    /** @return array{date: string, rates: array<string, float>, fetched_at: int, tried_at: int} */
    private function kept(): array
    {
        $raw = ($this->read)();
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $data = TypeCoerce::toStringMap($data);

        return [
            'date' => TypeCoerce::toString($data['date'] ?? ''),
            'rates' => self::rates($data['rates'] ?? null),
            'fetched_at' => TypeCoerce::toInt($data['fetched_at'] ?? 0),
            'tried_at' => TypeCoerce::toInt($data['tried_at'] ?? 0),
        ];
    }

    /** @param array<string, float> $rates */
    private function store(string $date, array $rates, int $fetchedAt, int $triedAt): void
    {
        ($this->write)((string) json_encode(['date' => $date, 'rates' => $rates, 'fetched_at' => $fetchedAt, 'tried_at' => $triedAt]));
    }

    /**
     * The positive rates of a list, by upper-case code.
     *
     * @return array<string, float>
     */
    private static function rates(mixed $value): array
    {
        $rates = [];
        foreach (TypeCoerce::toStringMap($value) as $code => $rate) {
            $rate = TypeCoerce::toFloat($rate);
            if ($rate > 0) {
                $rates[strtoupper($code)] = $rate;
            }
        }

        return $rates;
    }

    /**
     * BNR's rates now (a short timeout: a page waits for them).
     *
     * @return array{date: string, rates: array<string, float>}
     */
    private static function fetched(): array
    {
        if (!function_exists('fn_travel_core_fetch_bnr_rates') || !function_exists('fn_travel_core_parse_bnr_xml')) {
            return ['date' => '', 'rates' => []];
        }
        $xml = fn_travel_core_fetch_bnr_rates(8);
        if ($xml === false) {
            return ['date' => '', 'rates' => []];
        }
        $parsed = fn_travel_core_parse_bnr_xml($xml, self::CURRENCIES, true);

        return ['date' => TypeCoerce::toString($parsed['publishing_date'] ?? ''), 'rates' => self::rates($parsed['rates'] ?? null)];
    }
}
