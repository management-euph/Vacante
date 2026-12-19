<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Payment;

use Netopia\CsCart\Payment\ChargedCurrency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChargedCurrency::class)]
final class ChargedCurrencyTest extends TestCase
{
    public function testItGivesTheFiguresNetopiasAdminShows(): void
    {
        // Dev store order #100: 228,45 USD sent, 1.140,19 RON charged. A
        // refund of 28,45 USD showed in NETOPIA's sandbox admin as "Sumă
        // creditată 141,99 RON", "Rămas de creditat 998,20 RON".
        $charged = ChargedCurrency::fromPaymentInfo([
            'netopia_start_amount' => '228,45 USD',
            'netopia_amount' => '1.140,19 RON',
        ]);

        self::assertNotNull($charged);
        self::assertSame('RON', $charged->chargedCurrency);
        self::assertSame('USD', $charged->sentCurrency);
        self::assertSame('141,99 RON', $charged->format(28.45));
        self::assertSame('998,20 RON', $charged->format(200.00));
        self::assertSame('1.140,19 RON', $charged->format(228.45));
        self::assertSame(0.0, $charged->convert(0.0));
        self::assertSame('4,9910', $charged->rate());
    }

    public function testNothingToConvertIsNull(): void
    {
        foreach ([
            'same currency' => ['netopia_start_amount' => '100,00 RON', 'netopia_amount' => '100,00 RON'],
            'no charge recorded yet' => ['netopia_start_amount' => '228,45 USD'],
            'older order without Amount' => ['netopia_amount' => '1.140,19 RON'],
            'no currency' => ['netopia_start_amount' => '228,45', 'netopia_amount' => '1.140,19 RON'],
            'zero' => ['netopia_start_amount' => '0,00 USD', 'netopia_amount' => '1.140,19 RON'],
        ] as $case => $info) {
            self::assertNull(ChargedCurrency::fromPaymentInfo($info), $case);
        }
    }
}
