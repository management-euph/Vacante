<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Status;

use Netopia\CsCart\Status\StatusMessage;
use Netopia\Payment2\Enum\PaymentStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StatusMessage::class)]
final class StatusMessageTest extends TestCase
{
    /**
     * @param array{0: PaymentStatus|null, 1: string, 2: string} $args
     */
    #[DataProvider('customerCases')]
    public function testCustomerCopyMapsStatusToFriendlyLangKey(array $args, string $expectedKey): void
    {
        [$status, $netopiaMessage] = $args;
        $message = new StatusMessage(
            translator: static fn (string $key): string => $key,
        );

        self::assertSame($expectedKey, $message->forCustomer($status, $netopiaMessage));
    }

    /**
     * @return iterable<string, array{array{0: PaymentStatus|null, 1: string}, string}>
     */
    public static function customerCases(): iterable
    {
        yield 'paid' => [[PaymentStatus::Paid, ''], 'netopia_customer_msg_approved'];
        yield 'confirmed' => [[PaymentStatus::Confirmed, ''], 'netopia_customer_msg_approved'];
        yield 'canceled' => [[PaymentStatus::Canceled, ''], 'netopia_customer_msg_canceled'];
        yield 'reversed (cancel group)' => [[PaymentStatus::Reversed, ''], 'netopia_customer_msg_canceled'];
        yield 'credit (refund group)' => [[PaymentStatus::Credit, ''], 'netopia_customer_msg_refunded'];
        yield 'declined - generic' => [[PaymentStatus::Declined, ''], 'netopia_customer_msg_declined'];
        yield 'declined - a message naming no reason' => [[PaymentStatus::Declined, 'Transaction declined'], 'netopia_customer_msg_declined'];
        yield 'declined - card expired (en)' => [[PaymentStatus::Declined, 'Card expired'], 'netopia_customer_msg_declined_expired_card'];
        yield 'declined - expired card, as NETOPIA\'s page says it' => [[PaymentStatus::Declined, 'Expired card'], 'netopia_customer_msg_declined_expired_card'];
        yield 'declined - card expirat (ro)' => [[PaymentStatus::Declined, 'Card expirat'], 'netopia_customer_msg_declined_expired_card'];
        yield 'declined - invalid card number' => [[PaymentStatus::Declined, 'Număr card invalid'], 'netopia_customer_msg_declined_invalid_card'];
        yield 'declined - wrong CVV' => [[PaymentStatus::Declined, 'CVV2 code incorrect'], 'netopia_customer_msg_declined_cvv'];
        yield 'declined - 3-D Secure failed' => [[PaymentStatus::Declined, 'Autentificare 3-D Secure eșuată'], 'netopia_customer_msg_declined_3ds'];
        yield 'declined - insufficient funds (en)' => [
            [PaymentStatus::Declined, 'Insufficient funds'],
            'netopia_customer_msg_declined_insufficient_funds',
        ];
        yield 'declined - insufficient funds case-insensitive' => [
            [PaymentStatus::Declined, 'INSUFFICIENT FUNDS'],
            'netopia_customer_msg_declined_insufficient_funds',
        ];
        yield 'declined - fonduri insuficiente (ro)' => [
            [PaymentStatus::Declined, 'Fonduri insuficiente'],
            'netopia_customer_msg_declined_insufficient_funds',
        ];
        yield 'error' => [[PaymentStatus::Error, ''], 'netopia_customer_msg_declined'];
        yield 'fraud is in fail group' => [[PaymentStatus::Fraud, ''], 'netopia_customer_msg_declined'];
        yield 'pending' => [[PaymentStatus::Pending, ''], 'netopia_customer_msg_pending'];
        yield 'opened' => [[PaymentStatus::Opened, ''], 'netopia_customer_msg_pending'];
        yield 'unknown enum (null)' => [[null, ''], 'netopia_customer_msg_error'];
    }

    /**
     * NETOPIA's codes from its integration guide, section 8.2.
     */
    #[DataProvider('codeCases')]
    public function testNetopiasCodeNamesTheReason(PaymentStatus $status, string $code, string $netopiaMessage, string $expectedKey): void
    {
        $message = new StatusMessage(
            translator: static fn (string $key): string => $key,
        );

        self::assertSame($expectedKey, $message->forCustomer($status, $netopiaMessage, $code));
    }

    /**
     * @return iterable<string, array{PaymentStatus, string, string, string}>
     */
    public static function codeCases(): iterable
    {
        yield '19 expired card' => [PaymentStatus::Declined, '19', '', 'netopia_customer_msg_declined_expired_card'];
        yield '17 invalid card number' => [PaymentStatus::Declined, '17', '', 'netopia_customer_msg_declined_invalid_card'];
        yield '20 insufficient funds' => [PaymentStatus::Declined, '20', '', 'netopia_customer_msg_declined_insufficient_funds'];
        yield '21 wrong CVV' => [PaymentStatus::Declined, '21', '', 'netopia_customer_msg_declined_cvv'];
        yield '39 3-D Secure failed' => [PaymentStatus::Declined, '39', '', 'netopia_customer_msg_declined_3ds'];
        yield 'leading zero' => [PaymentStatus::Declined, '019', '', 'netopia_customer_msg_declined_expired_card'];
        yield 'an error status names it too' => [PaymentStatus::Error, '19', 'Expired card', 'netopia_customer_msg_declined_expired_card'];
        yield 'the code wins over the text' => [PaymentStatus::Declined, '21', 'Expired card', 'netopia_customer_msg_declined_cvv'];
        yield 'a code not listed: the text decides' => [PaymentStatus::Declined, '99', 'Expired card', 'netopia_customer_msg_declined_expired_card'];
        yield 'a code not listed and no reason in the text' => [PaymentStatus::Declined, '99', 'Error', 'netopia_customer_msg_declined'];
        yield '36 anti-fraud is never explained' => [PaymentStatus::Declined, '36', 'Refuzat de antifraudă', 'netopia_customer_msg_declined'];
        yield '36 anti-fraud, whatever the text says' => [PaymentStatus::Declined, '36', 'Expired card', 'netopia_customer_msg_declined'];
        yield 'fraud status, even with a card code' => [PaymentStatus::Fraud, '19', 'Expired card', 'netopia_customer_msg_declined'];
        yield 'expired payment link is not an expired card' => [PaymentStatus::Expired, '', 'Expired card', 'netopia_customer_msg_declined'];
        yield 'an approved payment with a decline code' => [PaymentStatus::Paid, '19', '', 'netopia_customer_msg_approved'];
        yield 'approved code 00 on a decline: the text decides' => [PaymentStatus::Declined, '00', 'Card expirat', 'netopia_customer_msg_declined_expired_card'];
    }

    public function testInsufficientFundsOnlyTriggersForDeclinedStatus(): void
    {
        // Guards against a NETOPIA payload that pairs an inconsistent message
        // with a non-declined status code from leaking the declined copy.
        $message = new StatusMessage(
            translator: static fn (string $key): string => $key,
        );

        self::assertSame(
            'netopia_customer_msg_approved',
            $message->forCustomer(PaymentStatus::Paid, 'Insufficient funds'),
        );
    }

    public function testAdminCopySuffixesStatusCodeForReconciliation(): void
    {
        $message = new StatusMessage(
            translator: static fn (string $key): string => $key,
        );

        self::assertSame(
            'netopia_customer_msg_declined_insufficient_funds (status: 12, NETOPIA: Insufficient funds)',
            $message->forAdmin(PaymentStatus::Declined, 12, 'Insufficient funds'),
        );
        self::assertSame(
            'netopia_customer_msg_declined_expired_card (status: 12, NETOPIA: Expired card (19))',
            $message->forAdmin(PaymentStatus::Declined, 12, 'Expired card', '19'),
        );
        self::assertSame(
            'netopia_customer_msg_declined (status: 12, NETOPIA: Refuzat de antifraudă (36))',
            $message->forAdmin(PaymentStatus::Declined, 12, 'Refuzat de antifraudă', '36'),
            'the admin sees NETOPIA\'s reason, the customer only the generic text',
        );
        self::assertSame(
            'netopia_customer_msg_approved (status: 3)',
            $message->forAdmin(PaymentStatus::Paid, 3, ''),
        );
    }

    public function testAdminCopyForUnknownEnumStillCarriesRawCode(): void
    {
        $message = new StatusMessage(
            translator: static fn (string $key): string => $key,
        );

        self::assertSame(
            'netopia_customer_msg_error (status: 9999)',
            $message->forAdmin(null, 9999, ''),
        );
    }
}
