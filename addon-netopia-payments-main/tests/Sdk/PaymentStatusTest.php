<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Sdk;

use Netopia\Payment2\Enum\PaymentStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentStatus::class)]
final class PaymentStatusTest extends TestCase
{
    public function testFollowsPaymentIsCancellationReversalAndChargebacksOnly(): void
    {
        $following = array_values(array_filter(
            PaymentStatus::cases(),
            static fn (PaymentStatus $s): bool => $s->followsPayment(),
        ));

        self::assertSame([
            PaymentStatus::Canceled,
            PaymentStatus::ChargebackInit,
            PaymentStatus::ChargebackAccept,
            PaymentStatus::ChargebackRepresentment,
            PaymentStatus::Reversed,
        ], $following);
    }

    public function testNoSuccessFailureOrInFlightStatusFollowsAPayment(): void
    {
        foreach (PaymentStatus::cases() as $status) {
            if ($status->isSuccessful() || $status->isFailed()) {
                self::assertFalse($status->followsPayment(), $status->name);
            }
        }
        foreach ([PaymentStatus::New, PaymentStatus::Opened, PaymentStatus::Pending, PaymentStatus::ThreeDAuth, PaymentStatus::Credit] as $status) {
            self::assertFalse($status->followsPayment(), $status->name);
        }
    }
}
