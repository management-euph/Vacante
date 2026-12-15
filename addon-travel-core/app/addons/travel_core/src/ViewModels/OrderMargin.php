<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\BnrRates;
use Tygh\Addons\TravelCore\Services\DateHelper;

/**
 * TS on the admin booking page (travel_bookings.view), under the order's
 * total: what the customer paid through NETOPIA for the order, less what the
 * supplier charges for its bookings, in the supplier's own (API) currency.
 *
 * - paid: the order's NETOPIA payment and those of the orders that paid its
 *   balances, each net of what was refunded (netopiaPayment());
 * - supplier: the supplier price of every booking the order holds — one,
 *   usually: the booking's "Preț furnizor";
 * - another currency converts at BNR's rate (BnrRates), through RON, and the
 *   rates used are shown with their date.
 *
 * Pure: the rates, the money formatter and the date format are passed in.
 */
final class OrderMargin
{
    public const string OK = 'ok';
    public const string UNPAID = 'unpaid';
    public const string NO_SUPPLIER_PRICE = 'no_supplier_price';
    public const string NO_RATE = 'no_rate';

    /** Order statuses whose payment was collected (as BalanceService). */
    private const array PAID_STATUSES = ['P', 'C'];

    /**
     * What one order brought in through NETOPIA: its payment_info's
     * netopia_amount ("1.153,12 RON", written by the add-on's IPN handler)
     * once the order is paid — or was refunded since — less its
     * netopia_refunded_amount.
     *
     * @param array<string, mixed> $paymentInfo the order's payment_info
     * @return array{amount: float, currency: string}|null null: nothing collected through NETOPIA
     */
    public static function netopiaPayment(array $paymentInfo, string $status, string $defaultCurrency): ?array
    {
        $paid = self::amount(TypeCoerce::toString($paymentInfo['netopia_amount'] ?? ''));
        $refunded = self::amount(TypeCoerce::toString($paymentInfo['netopia_refunded_amount'] ?? ''));
        if ($paid === null || (!in_array($status, self::PAID_STATUSES, true) && $refunded === null)) {
            return null;
        }
        $currency = $paid['currency'] !== '' ? $paid['currency'] : $defaultCurrency;

        return ['amount' => max(0.0, $paid['amount'] - ($refunded['amount'] ?? 0.0)), 'currency' => $currency];
    }

    /**
     * @param list<array{amount: float, currency: string}> $payments what was collected
     * @param list<array{amount: float, currency: string}> $supplierPrices one per booking of the order
     * @param string $currency the supplier's (API) currency: TS is in it
     * @param array{date: string, rates: array<string, float>} $bnr BNR's rates (BnrRates::latest())
     * @param bool $openBalance a balance of the order is still to be paid
     * @param \Closure(float, string): string $money an amount in a currency, formatted
     * @return array{
     *     state: string,
     *     value: string,
     *     negative: bool,
     *     paid: string,
     *     paid_converted: string,
     *     supplier: string,
     *     supplier_converted: string,
     *     bookings: int,
     *     rates: string,
     *     rates_date: string,
     *     missing: string,
     *     open_balance: bool,
     * }
     */
    public static function build(
        array $payments,
        array $supplierPrices,
        string $currency,
        array $bnr,
        bool $openBalance,
        \Closure $money,
        string $dateFormat = '%d.%m.%Y',
    ): array {
        $out = [
            'state' => self::OK,
            'value' => '',
            'negative' => false,
            'paid' => self::listed($payments, $money),
            'paid_converted' => '',
            'supplier' => self::listed($supplierPrices, $money),
            'supplier_converted' => '',
            'bookings' => count($supplierPrices),
            'rates' => '',
            'rates_date' => '',
            'missing' => '',
            'open_balance' => $openBalance,
        ];
        if ($payments === []) {
            return ['state' => self::UNPAID] + $out;
        }
        if ($supplierPrices === []) {
            return ['state' => self::NO_SUPPLIER_PRICE] + $out;
        }

        $codes = array_values(array_unique([$currency, ...array_column($payments, 'currency'), ...array_column($supplierPrices, 'currency')]));
        $missing = array_values(array_filter($codes, static fn (string $code): bool => count($codes) > 1 && BnrRates::ronPer($code, $bnr['rates']) === null));
        if ($missing !== []) {
            return ['state' => self::NO_RATE, 'missing' => implode(', ', $missing)] + $out;
        }

        $paid = self::sum($payments, $currency, $bnr['rates']);
        $supplier = self::sum($supplierPrices, $currency, $bnr['rates']);
        $margin = round($paid - $supplier, 2);
        if (self::foreign($payments, $currency)) {
            $out['paid_converted'] = $money($paid, $currency);
        }
        if (self::foreign($supplierPrices, $currency)) {
            $out['supplier_converted'] = $money($supplier, $currency);
        }
        if (count($codes) > 1) {
            $out['rates'] = implode(' · ', array_map(
                static fn (string $code): string => '1 ' . $code . ' = ' . number_format((float) BnrRates::ronPer($code, $bnr['rates']), 4, ',', '.') . ' RON',
                array_values(array_filter($codes, static fn (string $code): bool => $code !== 'RON')),
            ));
            $ts = DateHelper::toTimestamp($bnr['date']);
            $out['rates_date'] = $ts !== null ? DateHelper::formatWith($ts, $dateFormat) : $bnr['date'];
        }

        return [
            'value' => ($margin < 0 ? '−' : '') . $money(abs($margin), $currency),
            'negative' => $margin < 0,
        ] + $out;
    }

    /**
     * "1.153,12 RON" (the IPN handler's format: dot thousands, comma decimals,
     * the code last) as an amount and its currency.
     *
     * @return array{amount: float, currency: string}|null
     */
    private static function amount(string $text): ?array
    {
        if (preg_match('/^\s*([\d.,]+)\s*([A-Za-z]{3})?\s*$/', $text, $m) !== 1) {
            return null;
        }
        $number = (float) str_replace(['.', ','], ['', '.'], $m[1]);

        return $number > 0 ? ['amount' => $number, 'currency' => strtoupper($m[2] ?? '')] : null;
    }

    /**
     * @param list<array{amount: float, currency: string}> $amounts
     * @param array<string, float> $rates
     */
    private static function sum(array $amounts, string $currency, array $rates): float
    {
        $sum = 0.0;
        foreach ($amounts as $amount) {
            $sum += (float) BnrRates::convert($amount['amount'], $amount['currency'], $currency, $rates);
        }

        return $sum;
    }

    /** @param list<array{amount: float, currency: string}> $amounts */
    private static function foreign(array $amounts, string $currency): bool
    {
        return array_filter($amounts, static fn (array $amount): bool => $amount['currency'] !== $currency) !== [];
    }

    /**
     * The amounts by currency, each currency's added up: "5.432,10 RON + 120,00 EUR".
     *
     * @param list<array{amount: float, currency: string}> $amounts
     * @param \Closure(float, string): string $money
     */
    private static function listed(array $amounts, \Closure $money): string
    {
        $byCurrency = [];
        foreach ($amounts as $amount) {
            $byCurrency[$amount['currency']] = ($byCurrency[$amount['currency']] ?? 0.0) + $amount['amount'];
        }
        $parts = [];
        foreach ($byCurrency as $code => $sum) {
            $parts[] = $money($sum, (string) $code);
        }

        return implode(' + ', $parts);
    }
}
