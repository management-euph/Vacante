<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Services\CalendarPriceBuilder;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;

final class CalendarPriceBuilderTest extends TestCase
{
    /** @var list<array{0: array<string, list<int>>, 1: string, 2: int}> destinations, check-in, nights asked about */
    private array $asked = [];

    public function testCheckInDatesRunFromTomorrowToTheHorizon(): void
    {
        self::assertSame(['2026-07-31', '2026-08-01'], CalendarPriceBuilder::checkInDates(2, '2026-07-30'));
        self::assertSame(
            ['2026-10-25', '2026-10-26', '2026-10-27'],
            CalendarPriceBuilder::checkInDates(3, '2026-10-24'),
            'the day the clocks change comes once',
        );
        self::assertSame([], CalendarPriceBuilder::checkInDates(0));
        self::assertSame([], CalendarPriceBuilder::checkInDates(5, 'not-a-date'));
    }

    public function testOneRequestPerDateForAllDestinationsTogether(): void
    {
        $built = $this->builder(static fn (string $checkIn): array => [
            'offers' => [11 => self::offer(500), 12 => self::offer($checkIn === '2026-07-02' ? 300 : 250, 'RON'), 99 => self::offer(80)],
            'outdated' => 2,
        ])->build([11 => 5, 12 => 5, 13 => 6], 2, 7, '2026-07-01');

        self::assertSame([
            [['destination_ids' => [5, 6]], '2026-07-02', 7],
            [['destination_ids' => [5, 6]], '2026-07-03', 7],
        ], $this->asked);
        self::assertSame([11, 12], array_keys($built['prices']), 'only the hotels sold');
        self::assertSame(['2026-07-02' => self::offer(300, 'RON'), '2026-07-03' => self::offer(250, 'RON')], $built['prices'][12]);
        self::assertSame([4, [], ''], [$built['outdated'], $built['failed'], $built['error']]);
    }

    public function testNoHotelsSoldAskNothing(): void
    {
        $built = $this->builder(static fn (): array => ['offers' => [], 'outdated' => 0])->build([], 3);

        self::assertSame([], $this->asked);
        self::assertSame(['prices' => [], 'outdated' => 0, 'failed' => [], 'error' => ''], $built);
    }

    public function testARefusedRequestEndsTheRun(): void
    {
        $built = $this->builder(static fn (): array => throw new \RuntimeException('Client error HTTP 422', 422))
            ->build([11 => 5], 60, 7, '2026-07-01');

        self::assertCount(1, $this->asked, 'the same request would be refused for every date');
        self::assertSame(['2026-07-02'], $built['failed']);
        self::assertSame('Client error HTTP 422', $built['error']);
    }

    public function testADateWithoutAnswerDoesNotStopTheOthers(): void
    {
        $built = $this->builder(static fn (string $checkIn): array => $checkIn === '2026-07-02'
            ? throw new \RuntimeException('Server error HTTP 500', 500)
            : ['offers' => [11 => self::offer(500)], 'outdated' => 0])->build([11 => 5], 3, 7, '2026-07-01');

        self::assertSame(['2026-07-02'], $built['failed']);
        self::assertSame(['2026-07-03', '2026-07-04'], array_keys($built['prices'][11]));
    }

    /** @return array{price: float, currency: string, updated_at: string} */
    private static function offer(float $price, string $currency = 'EUR'): array
    {
        return ['price' => $price, 'currency' => $currency, 'updated_at' => '2026-06-30 10:00:00'];
    }

    /** @param \Closure(string): array{offers: array<array-key, array{price: float, currency: string, updated_at: string}>, outdated: int} $answer by check-in date */
    private function builder(\Closure $answer): CalendarPriceBuilder
    {
        $saved = $this->createStub(SavedHotelOffers::class);
        $saved->method('forStay')->willReturnCallback(function (array $where, string $checkIn, int $nights) use ($answer): array {
            /** @var array<string, list<int>> $where */
            $this->asked[] = [$where, $checkIn, $nights];

            return $answer($checkIn);
        });

        return new CalendarPriceBuilder($saved);
    }
}
