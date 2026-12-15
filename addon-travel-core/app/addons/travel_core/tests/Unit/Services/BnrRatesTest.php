<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\BnrRates;

/**
 * BNR's own rates for the figures the admin reads in another currency: kept
 * while fresh, fetched again once a few hours old, and the last ones kept
 * when BNR cannot be reached — without asking it again on every page.
 */
#[CoversClass(BnrRates::class)]
final class BnrRatesTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    private ?string $stored = null;

    private int $fetches = 0;

    /** @param array{date: string, rates: array<string, float>} $fetched */
    private function rates(array $fetched = ['date' => '2026-12-15', 'rates' => ['EUR' => 5.0912, 'USD' => 4.3617]], int $now = self::NOW): BnrRates
    {
        return new BnrRates(
            fn (): ?string => $this->stored,
            function (string $json): void {
                $this->stored = $json;
            },
            function () use ($fetched): array {
                ++$this->fetches;

                return $fetched;
            },
            static fn (): int => $now,
        );
    }

    /** @param array<string, float> $rates */
    private function keptAt(int $fetchedAt, int $triedAt, array $rates = ['EUR' => 5.0, 'USD' => 4.5]): void
    {
        $this->stored = (string) json_encode(['date' => '2026-12-12', 'rates' => $rates, 'fetched_at' => $fetchedAt, 'tried_at' => $triedAt]);
    }

    public function testFreshRatesAreUsedWithoutAskingBnr(): void
    {
        $this->keptAt(self::NOW - 3600, self::NOW - 3600);

        self::assertSame(['date' => '2026-12-12', 'rates' => ['EUR' => 5.0, 'USD' => 4.5]], $this->rates()->latest());
        self::assertSame(0, $this->fetches);
    }

    public function testOldRatesAreFetchedAgainAndKept(): void
    {
        $this->keptAt(self::NOW - 7 * 3600, self::NOW - 7 * 3600);

        $latest = $this->rates()->latest();

        self::assertSame(['date' => '2026-12-15', 'rates' => ['EUR' => 5.0912, 'USD' => 4.3617]], $latest);
        self::assertSame(1, $this->fetches);
        self::assertSame(
            ['date' => '2026-12-15', 'rates' => ['EUR' => 5.0912, 'USD' => 4.3617], 'fetched_at' => self::NOW, 'tried_at' => self::NOW],
            json_decode((string) $this->stored, true),
        );
    }

    public function testRatesNeverKeptAreFetched(): void
    {
        self::assertSame('2026-12-15', $this->rates()->latest()['date']);
        self::assertSame(1, $this->fetches);
    }

    public function testWhenBnrCannotBeReachedTheLastRatesAreUsedAndBnrIsLeftAloneForAWhile(): void
    {
        $this->keptAt(self::NOW - 7 * 3600, self::NOW - 7 * 3600);

        $latest = $this->rates(['date' => '', 'rates' => []])->latest();

        self::assertSame(['date' => '2026-12-12', 'rates' => ['EUR' => 5.0, 'USD' => 4.5]], $latest);
        self::assertSame(self::NOW, json_decode((string) $this->stored, true)['tried_at']);

        $this->rates(['date' => '', 'rates' => []], self::NOW + 600)->latest();
        self::assertSame(1, $this->fetches, 'not asked again ten minutes later');

        $this->rates(['date' => '', 'rates' => []], self::NOW + 900)->latest();
        self::assertSame(2, $this->fetches, 'asked again after a quarter of an hour');
    }

    public function testKeptRatesAreReadSafely(): void
    {
        $this->stored = (string) json_encode(['date' => '2026-12-12', 'rates' => ['eur' => '5.1', 'XYZ' => 0, 'USD' => 'n/a'], 'fetched_at' => self::NOW, 'tried_at' => self::NOW]);

        self::assertSame(['EUR' => 5.1], $this->rates()->latest()['rates']);

        $this->stored = 'not json';
        self::assertSame('2026-12-15', $this->rates()->latest()['date'], 'unreadable: fetched again');
    }

    public function testConvertGoesThroughRon(): void
    {
        $rates = ['EUR' => 5.0, 'USD' => 4.0];

        self::assertSame(100.0, BnrRates::convert(100.0, 'EUR', 'EUR', []));
        self::assertSame(500.0, BnrRates::convert(100.0, 'EUR', 'RON', $rates));
        self::assertSame(20.0, BnrRates::convert(100.0, 'RON', 'EUR', $rates));
        self::assertSame(125.0, BnrRates::convert(100.0, 'EUR', 'USD', $rates));
        self::assertNull(BnrRates::convert(100.0, 'EUR', 'GBP', $rates));
        self::assertNull(BnrRates::convert(100.0, 'GBP', 'RON', $rates));
    }

    public function testRonPer(): void
    {
        self::assertSame(1.0, BnrRates::ronPer('RON', []));
        self::assertSame(5.0, BnrRates::ronPer('EUR', ['EUR' => 5.0]));
        self::assertNull(BnrRates::ronPer('EUR', []));
    }
}
