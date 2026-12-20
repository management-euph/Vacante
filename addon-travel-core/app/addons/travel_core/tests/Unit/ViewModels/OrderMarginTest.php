<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\ViewModels\OrderMargin;

/**
 * TS on the admin booking page: what the customer paid through NETOPIA, less
 * the supplier's price, in the supplier's currency — at BNR's rate when the
 * customer paid in another one.
 */
#[CoversClass(OrderMargin::class)]
final class OrderMarginTest extends TestCase
{
    private const array BNR = ['date' => '2026-12-12', 'rates' => ['EUR' => 5.0, 'USD' => 4.0]];

    private static function money(): \Closure
    {
        return static fn (float $amount, string $currency): string => number_format($amount, 2, '.', ',') . ' ' . $currency;
    }

    /**
     * @param list<array{amount: float, currency: string}> $payments
     * @param list<array{amount: float, currency: string}> $supplierPrices
     * @param array{date: string, rates: array<string, float>} $bnr
     * @return array<string, mixed>
     */
    private static function ts(array $payments, array $supplierPrices, string $currency = 'EUR', array $bnr = self::BNR, bool $openBalance = false): array
    {
        return OrderMargin::build($payments, $supplierPrices, $currency, $bnr, $openBalance, self::money(), '%d.%m.%Y');
    }

    public function testAPaidOrdersNetopiaAmountIsReadAsTheIpnWroteIt(): void
    {
        self::assertSame(
            ['amount' => 1153.12, 'currency' => 'RON'],
            OrderMargin::netopiaPayment(['netopia_amount' => '1.153,12 RON'], 'P', 'EUR'),
        );
        self::assertSame(
            ['amount' => 99.5, 'currency' => 'EUR'],
            OrderMargin::netopiaPayment(['netopia_amount' => '99,50'], 'C', 'EUR'),
            'no code: the store currency',
        );
    }

    public function testAnOrderNotPaidHasNoPayment(): void
    {
        self::assertNull(OrderMargin::netopiaPayment(['netopia_amount' => '1.153,12 RON'], 'F', 'EUR'), 'the IPN writes the amount of a failed payment too');
        self::assertNull(OrderMargin::netopiaPayment(['netopia_amount' => '1.153,12 RON'], 'O', 'EUR'));
        self::assertNull(OrderMargin::netopiaPayment([], 'P', 'EUR'), 'not paid through NETOPIA');
        self::assertNull(OrderMargin::netopiaPayment(['netopia_amount' => 'n/a'], 'P', 'EUR'));
    }

    public function testRefundsAreTakenOff(): void
    {
        self::assertSame(
            ['amount' => 1000.0, 'currency' => 'RON'],
            OrderMargin::netopiaPayment(['netopia_amount' => '1.500,00 RON', 'netopia_refunded_amount' => '500,00 RON'], 'P', 'EUR'),
        );
        self::assertSame(
            ['amount' => 0.0, 'currency' => 'RON'],
            OrderMargin::netopiaPayment(['netopia_amount' => '1.500,00 RON', 'netopia_refunded_amount' => '1.500,00 RON'], 'B', 'EUR'),
            'refunded in full: the order left the paid statuses, nothing is left',
        );
    }

    public function testInTheSupplierCurrencyNoRateIsNeeded(): void
    {
        $ts = self::ts([['amount' => 527.0, 'currency' => 'EUR']], [['amount' => 499.0, 'currency' => 'EUR']], 'EUR', ['date' => '', 'rates' => []]);

        self::assertSame(OrderMargin::OK, $ts['state']);
        self::assertSame('28.00 EUR', $ts['value']);
        self::assertFalse($ts['negative']);
        self::assertSame('527.00 EUR', $ts['paid']);
        self::assertSame('', $ts['paid_converted']);
        self::assertSame('499.00 EUR', $ts['supplier']);
        self::assertSame('', $ts['rates'], 'one currency: no rate to show');
        self::assertSame('', $ts['rates_date']);
    }

    public function testAPaymentInRonIsConvertedAtBnrsRate(): void
    {
        $ts = self::ts([['amount' => 2750.0, 'currency' => 'RON']], [['amount' => 499.0, 'currency' => 'EUR']]);

        self::assertSame('51.00 EUR', $ts['value'], '2,750 RON / 5 = 550 EUR, less 499');
        self::assertSame('2,750.00 RON', $ts['paid']);
        self::assertSame('550.00 EUR', $ts['paid_converted']);
        self::assertSame('', $ts['supplier_converted']);
        self::assertSame('1 EUR = 5,0000 RON', $ts['rates']);
        self::assertSame('12.12.2026', $ts['rates_date']);
    }

    public function testBetweenTwoForeignCurrenciesBothRatesAreShown(): void
    {
        $ts = self::ts([['amount' => 500.0, 'currency' => 'USD']], [['amount' => 380.0, 'currency' => 'EUR']]);

        self::assertSame('20.00 EUR', $ts['value'], '500 USD × 4 / 5 = 400 EUR');
        self::assertSame('1 EUR = 5,0000 RON · 1 USD = 4,0000 RON', $ts['rates']);
    }

    public function testALossIsNegative(): void
    {
        $ts = self::ts([['amount' => 450.0, 'currency' => 'EUR']], [['amount' => 499.0, 'currency' => 'EUR']]);

        self::assertSame('−49.00 EUR', $ts['value']);
        self::assertTrue($ts['negative']);
    }

    public function testEveryPaymentAndEveryBookingOfTheOrderCounts(): void
    {
        $ts = self::ts(
            [['amount' => 1000.0, 'currency' => 'RON'], ['amount' => 1500.0, 'currency' => 'RON'], ['amount' => 100.0, 'currency' => 'EUR']],
            [['amount' => 300.0, 'currency' => 'EUR'], ['amount' => 200.0, 'currency' => 'EUR']],
        );

        self::assertSame('100.00 EUR', $ts['value'], '2,500 RON = 500 EUR, + 100 EUR, less 500 EUR');
        self::assertSame('2,500.00 RON + 100.00 EUR', $ts['paid']);
        self::assertSame('600.00 EUR', $ts['paid_converted']);
        self::assertSame('500.00 EUR', $ts['supplier']);
        self::assertSame(2, $ts['bookings']);
    }

    public function testNothingPaidYet(): void
    {
        $ts = self::ts([], [['amount' => 499.0, 'currency' => 'EUR']], 'EUR', self::BNR, true);

        self::assertSame(OrderMargin::UNPAID, $ts['state']);
        self::assertSame('', $ts['value']);
        self::assertTrue($ts['open_balance']);
    }

    public function testWithoutTheSupplierPrice(): void
    {
        self::assertSame(OrderMargin::NO_SUPPLIER_PRICE, self::ts([['amount' => 527.0, 'currency' => 'EUR']], [])['state']);
    }

    public function testACurrencyBnrHasNoRateForIsNamed(): void
    {
        $ts = self::ts([['amount' => 2750.0, 'currency' => 'RON']], [['amount' => 499.0, 'currency' => 'EUR']], 'EUR', ['date' => '', 'rates' => []]);

        self::assertSame(OrderMargin::NO_RATE, $ts['state']);
        self::assertSame('EUR', $ts['missing']);
        self::assertSame('', $ts['value']);
    }

    public function testAnOpenBalanceIsFlagged(): void
    {
        $ts = self::ts([['amount' => 150.0, 'currency' => 'EUR']], [['amount' => 499.0, 'currency' => 'EUR']], 'EUR', self::BNR, true);

        self::assertSame('−349.00 EUR', $ts['value']);
        self::assertTrue($ts['open_balance']);
    }
}
