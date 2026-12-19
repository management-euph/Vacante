<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Status;

use Netopia\CsCart\Status\ProcessorResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProcessorResponse::class)]
final class ProcessorResponseTest extends TestCase
{
    public function testReadsANotificationsPaymentSection(): void
    {
        $response = ProcessorResponse::fromBlock([
            'ntpID' => '2502464',
            'status' => 12,
            'code' => '19',
            'message' => 'Expired card',
        ]);

        self::assertSame('19', $response->code);
        self::assertSame('Expired card', $response->message);
        self::assertSame('Expired card (19)', $response->text());
    }

    public function testANumericCodeIsReadAsText(): void
    {
        self::assertSame('Expired card (19)', ProcessorResponse::fromBlock(['code' => 19, 'message' => 'Expired card'])->text());
    }

    public function testTheTextAloneOrTheCodeAlone(): void
    {
        self::assertSame('Expired card', ProcessorResponse::fromBlock(['message' => 'Expired card'])->text());
        self::assertSame('19', ProcessorResponse::fromBlock(['code' => '19'])->text());
        self::assertSame('', ProcessorResponse::fromBlock([])->text());
        self::assertSame('', ProcessorResponse::fromBlock(['code' => ['19'], 'message' => null])->text());
    }

    public function testTheTextIsPlainOneLineAndShort(): void
    {
        $response = new ProcessorResponse(' 19 ', "  <b>Expired</b>\n\t card  ");

        self::assertSame('19', $response->code);
        self::assertSame('Expired card', $response->message);
        self::assertSame(200, mb_strlen((new ProcessorResponse('', str_repeat('ă', 500)))->message));
    }

    public function testTheCodeIsComparedWithoutLeadingZeros(): void
    {
        self::assertSame('19', (new ProcessorResponse('019', ''))->normalizedCode());
        self::assertSame('', (new ProcessorResponse('00', 'Approved'))->normalizedCode());
        self::assertSame('', (new ProcessorResponse('', ''))->normalizedCode());
    }
}
