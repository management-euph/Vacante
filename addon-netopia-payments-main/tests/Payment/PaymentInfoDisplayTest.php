<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Payment;

use Netopia\CsCart\Payment\PaymentInfoDisplay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentInfoDisplay::class)]
final class PaymentInfoDisplayTest extends TestCase
{
    /** Order #100 on the dev store, in the order its keys were saved. */
    private const array SAVED = [
        'transaction_id' => '3218525',
        'netopia_order_id' => '100-1797698711303940',
        'netopia_start_amount' => '228,45 USD',
        'netopia_payment_link' => 'https://secure-sandbox.netopia-payments.com/ui/card?p=Bxex86a2-8ojw74-1ZQCL14',
        'netopia_payment_link_at' => '19.12.2026 08:45:12',
        'netopia_amount' => '1.140,19 RON',
        'order_status' => 'P',
        'reason_text' => 'Your payment was approved. Thank you!',
    ];

    public function testAmountChargedComesRightAfterAmountAndTheResponseIsNetopias(): void
    {
        $shown = PaymentInfoDisplay::arrange(self::SAVED);

        self::assertSame([
            'transaction_id',
            'netopia_order_id',
            'netopia_start_amount',
            'netopia_amount',
            'netopia_payment_link',
            'netopia_payment_link_at',
            'order_status',
            'netopia_reason_text',
        ], array_keys($shown));
        self::assertSame('1.140,19 RON', $shown['netopia_amount']);
        self::assertSame('Your payment was approved. Thank you!', $shown['netopia_reason_text']);
    }

    public function testAnOrderNotPaidYetKeepsWhatItHas(): void
    {
        // No IPN yet: no "Amount charged".
        $saved = self::SAVED;
        unset($saved['netopia_amount'], $saved['order_status'], $saved['reason_text']);

        self::assertSame(array_keys($saved), array_keys(PaymentInfoDisplay::arrange($saved)));
    }

    public function testAnOlderOrderWithoutAmountKeepsAmountChargedWhereItIs(): void
    {
        $saved = ['transaction_id' => '1', 'netopia_amount' => '10,00 RON', 'reason_text' => 'ok'];

        self::assertSame(['transaction_id', 'netopia_amount', 'netopia_reason_text'], array_keys(PaymentInfoDisplay::arrange($saved)));
    }

    public function testNetopiasProcessorMessageTakesThePlaceOfTheResponse(): void
    {
        // The notification saves NETOPIA's code and text before CS-Cart
        // saves the order status and the customer's text (reason_text),
        // which says the same in other words.
        $saved = [
            'transaction_id' => '3218600',
            'netopia_start_amount' => '228,45 USD',
            'netopia_processor_message' => 'Expired card (19)',
            'netopia_amount' => '1.140,19 RON',
            'order_status' => 'F',
            'reason_text' => 'The transaction was declined: the card has expired.',
        ];

        $shown = PaymentInfoDisplay::arrange($saved);

        self::assertSame([
            'transaction_id',
            'netopia_start_amount',
            'netopia_amount',
            'order_status',
            'netopia_processor_message',
        ], array_keys($shown));
        self::assertSame('Expired card (19)', $shown['netopia_processor_message']);
    }

    public function testWithoutNetopiasMessageTheResponseShows(): void
    {
        // Cleared by a new attempt, or never saved (an order paid before the
        // add-on kept it): the customer's text is all there is.
        $saved = ['transaction_id' => '1', 'netopia_processor_message' => '', 'order_status' => 'O', 'reason_text' => 'Your payment is being processed.'];

        $shown = PaymentInfoDisplay::arrange($saved);

        self::assertSame(['transaction_id', 'order_status', 'netopia_reason_text'], array_keys($shown));
        self::assertSame('Your payment is being processed.', $shown['netopia_reason_text']);
    }

    public function testAProcessorMessageWithoutAResponseIsStillShown(): void
    {
        $saved = ['transaction_id' => '1', 'netopia_processor_message' => 'Approved (00)', 'order_status' => 'P'];

        self::assertSame(['transaction_id', 'order_status', 'netopia_processor_message'], array_keys(PaymentInfoDisplay::arrange($saved)));
    }

    public function testTheLinkIsShownWithoutItsScheme(): void
    {
        $link = PaymentInfoDisplay::link(' https://secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48 ');

        self::assertTrue($link['safe']);
        self::assertSame('https://secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48', $link['url']);
        self::assertSame('secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48', $link['text']);
    }

    public function testOnlyAnHttpsAddressBecomesALink(): void
    {
        foreach (['', 'http://example.com/pay', 'javascript:alert(1)', 'not a url', null, 42] as $value) {
            self::assertFalse(PaymentInfoDisplay::link($value)['safe'], var_export($value, true));
        }
    }
}
