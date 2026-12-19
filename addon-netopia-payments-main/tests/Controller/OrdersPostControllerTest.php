<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Controller;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Registry;
use Tygh\Tygh;

/**
 * controllers/backend/orders.post.php: the refund panel shows paid,
 * refunded and remaining in the currency the refund controller caps and
 * sends in (the start-request charge), not the IPN's post-FX amount.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OrdersPostControllerTest extends TestCase
{
    private FakeView $view;

    protected function setUp(): void
    {
        ControllerRunner::boot();
        $this->view = new FakeView();
        Tygh::$app = ['view' => $this->view];
        Registry::$values = [];
    }

    /**
     * @param array<string, mixed> $paymentInfo
     */
    private function renderPanel(array $paymentInfo): void
    {
        $this->view->assign('order_info', [
            'order_id' => 42,
            'payment_id' => 7,
            'status' => 'P',
            'payment_info' => ['transaction_id' => 'ntp-payment-1'] + $paymentInfo,
        ]);
        ControllerRunner::run('orders.post.php', 'details', 'GET');
    }

    public function testANetopiaOrderGetsTheNetopiaTab(): void
    {
        // CS-Cart 4.21's order page has no orders:details hook: the refund
        // and payment-link panel is a tab (hooks/orders/tabs_extra.post.tpl).
        $this->renderPanel(['netopia_start_amount' => '91,00 USD']);

        self::assertSame(['title' => 'netopia_order_tab', 'js' => true], Registry::get('navigation.tabs.netopia'));
    }

    public function testPaymentInformationReadsAsOnTheMockup(): void
    {
        $this->renderPanel([
            'netopia_start_amount' => '228,45 USD',
            'netopia_payment_link' => 'https://secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48',
            'netopia_payment_link_at' => '19.12.2026 08:45:12',
            'netopia_amount' => '1.140,19 RON',
            'reason_text' => 'Your payment was approved. Thank you!',
        ]);

        $vars = $this->view->vars;
        $info = $vars['order_info']['payment_info'];
        $keys = array_keys($info);
        self::assertSame(array_search('netopia_start_amount', $keys, true) + 1, array_search('netopia_amount', $keys, true), 'Amount charged right under Amount');
        self::assertArrayNotHasKey('reason_text', $info);
        self::assertSame('Your payment was approved. Thank you!', $info['netopia_reason_text']);
        self::assertSame([
            'url' => 'https://secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48',
            'text' => 'secure-sandbox.netopia-payments.com/ui/card?p=BxeyTe0f-RNCA6a-1ZQCp48',
            'safe' => true,
        ], $vars['netopia_payment_link_view']);
    }

    public function testFxOrderPanelIsInTheStartCurrency(): void
    {
        $this->renderPanel([
            'netopia_start_amount' => '68,70 EUR',
            'netopia_amount' => '361,78 RON',
        ]);

        $vars = $this->view->vars;
        self::assertTrue($vars['netopia_refund_available']);
        self::assertTrue($vars['netopia_refund_can_submit']);
        self::assertSame('EUR', $vars['netopia_refund_currency']);
        self::assertSame(68.70, $vars['netopia_refund_paid']);
        self::assertSame('68,70 EUR', $vars['netopia_refund_paid_display']);
        // data-np-remaining and the "Refund all" value: the controller's cap.
        self::assertSame(68.70, $vars['netopia_refund_remaining']);
        self::assertSame('68,70 EUR', $vars['netopia_refund_remaining_display']);
        self::assertSame('0,00 EUR', $vars['netopia_refund_already_refunded_display']);
        self::assertSame(0.0, $vars['netopia_refund_refunded_pct']);
    }

    public function testFxOrderAfterAPartialRefundCountsRefundsInTheSameCurrency(): void
    {
        $this->renderPanel([
            'netopia_start_amount' => '68,70 EUR',
            'netopia_amount' => '361,78 RON',
            'netopia_refunded_amount' => '20,00 EUR',
        ]);

        $vars = $this->view->vars;
        self::assertSame('20,00 EUR', $vars['netopia_refund_already_refunded_display']);
        self::assertSame('48,70 EUR', $vars['netopia_refund_remaining_display']);
        self::assertEqualsWithDelta(48.70, $vars['netopia_refund_remaining'], 0.0001);
        self::assertSame(29.1, $vars['netopia_refund_refunded_pct']);
    }

    public function testLegacyOrderWithoutStartAmountUsesTheIpnAmount(): void
    {
        $this->renderPanel(['netopia_amount' => '361,78 RON']);

        $vars = $this->view->vars;
        self::assertSame('RON', $vars['netopia_refund_currency']);
        self::assertSame('361,78 RON', $vars['netopia_refund_remaining_display']);
    }

    public function testNoRecordedAmountHidesTheRefundForm(): void
    {
        $this->renderPanel([]);

        self::assertArrayNotHasKey('netopia_refund_available', $this->view->vars);
        self::assertTrue($this->view->vars['netopia_payment_link_available']);
    }
}
