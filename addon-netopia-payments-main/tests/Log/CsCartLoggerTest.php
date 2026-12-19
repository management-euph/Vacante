<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Log;

use Netopia\CsCart\Log\CsCartLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * CS-Cart keeps only the message of a general log event, so for warnings and
 * worse the context goes into the message: the admin's Logs page then says
 * why a NETOPIA notification was refused.
 */
#[CoversClass(CsCartLogger::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CsCartLoggerTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/log_event_stub.php';
        $GLOBALS['netopia_log_events'] = [];
    }

    public function testAWarningCarriesItsReasonInTheMessage(): void
    {
        (new CsCartLogger())->warning('NETOPIA IPN verification failed', ['order_id' => 98, 'error' => 'JWT signature verification failed']);

        $event = $GLOBALS['netopia_log_events'][0];
        self::assertSame('general', $event['type']);
        self::assertSame(
            '[NETOPIA][warning] NETOPIA IPN verification failed — {"order_id":98,"error":"JWT signature verification failed"}',
            $event['data']['message'],
        );
    }

    public function testInfoLinesStayShort(): void
    {
        (new CsCartLogger())->info('NETOPIA API request', ['url' => 'https://secure-sandbox.netopia-payments.com/payment/card/start', 'body' => '{...}']);

        self::assertSame('[NETOPIA][info] NETOPIA API request', $GLOBALS['netopia_log_events'][0]['data']['message']);
    }

    public function testALongContextIsCut(): void
    {
        (new CsCartLogger())->error('NETOPIA API error response', ['response' => str_repeat('x', 5000)]);

        $message = $GLOBALS['netopia_log_events'][0]['data']['message'];
        self::assertStringEndsWith('…', $message);
        self::assertLessThan(CsCartLogger::CONTEXT_CHARS + 100, mb_strlen($message));
    }
}
