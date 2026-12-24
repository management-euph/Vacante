<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Cron\Commands;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Cron\Commands\CalendarPricesCommand;
use Tygh\Addons\SphinxHolidays\Repository\HotelRepository;
use Tygh\Addons\SphinxHolidays\Services\CalendarPriceBuilder;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * The calendar_prices job: what it stores, what it clears, and that it says
 * so when Sphinx refuses it (it used to report success with nothing priced).
 *
 * @phpstan-type Built array{prices: array<array-key, array<string, array{price: float, currency: string, updated_at: string}>>, outdated: int, failed: list<string>, error: string}
 */
#[CoversClass(CalendarPricesCommand::class)]
final class CalendarPricesCommandTest extends TestCase
{
    private const array OFFER = ['price' => 543.0, 'currency' => 'EUR', 'updated_at' => '2026-12-23 10:00:00'];

    /** @var list<string> what was written, in order */
    private array $done = [];

    private string $output = '';

    protected function setUp(): void
    {
        DbStub::reset();
        DbStub::$getHashSingleArray = static fn (): array => [11 => '5', 12 => '5', 13 => '6'];
        DbStub::$getFields = static fn (): array => ['11', '12', '40'];
        DbStub::$query = function (string $sql, mixed ...$args): int {
            $this->done[] = str_contains($sql, '= NULL') ? 'clear ' . self::text($args[0]) : 'save ' . self::text($args[1]) . ' ' . self::text($args[0]);

            return 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testStoresFreshPricesAndClearsTheHotelsWithoutOne(): void
    {
        $result = $this->runJob(['prices' => [11 => ['2027-01-13' => self::OFFER]], 'outdated' => 3, 'failed' => [], 'error' => '']);

        self::assertSame([
            'save 11 {"2027-01-13":{"price":543,"currency":"EUR","updated_at":"2026-12-23 10:00:00"}}',
            'clear 12',
            'clear 40',
            'reprice 11',
            'reprice 12',
            'reprice 13',
            'reprice 40',
        ], $this->done);
        self::assertTrue($result['success']);
        self::assertSame(['synced' => 1, 'total' => 3, 'outdated' => 3, 'cleared' => 2, 'failed' => 0], $result['stats']);
        self::assertStringContainsString('1 hotel(s) priced, 2 without a price updated in the last 48 hours; 3 older price(s) left out', $this->output);
    }

    public function testFailsWithSphinxsReasonAndClearsNothingWhenItIsRefused(): void
    {
        $result = $this->runJob(['prices' => [], 'outdated' => 0, 'failed' => ['2026-12-25'], 'error' => 'Client error HTTP 422: {"message":"Each occupancy must be a string"}']);

        self::assertFalse($result['success']);
        self::assertSame(
            'Sphinx did not give its saved prices for 1 date(s), first 2026-12-25: Client error HTTP 422: {"message":"Each occupancy must be a string"}',
            $result['error'],
        );
        self::assertSame(['reprice 11', 'reprice 12', 'reprice 13'], $this->done, 'the stored prices stay until they get old; live searches may have found others');
    }

    public function testKeepsWhatItFoundWhenSomeDatesHadNoAnswer(): void
    {
        $result = $this->runJob(['prices' => [11 => ['2027-01-13' => self::OFFER]], 'outdated' => 0, 'failed' => ['2027-01-14'], 'error' => 'Server error HTTP 500']);

        self::assertFalse($result['success']);
        self::assertStringStartsWith('save 11 ', $this->done[0]);
        self::assertSame(['reprice 11', 'reprice 12', 'reprice 13'], array_slice($this->done, 1), 'no other cleared');
    }

    /**
     * @param Built $built
     * @return array<string, mixed>
     */
    private function runJob(array $built): array
    {
        $builder = $this->createMock(CalendarPriceBuilder::class);
        $builder->expects($this->once())->method('build')->with([11 => 5, 12 => 5, 13 => 6], 60, 7)->willReturn($built);
        $command = new CalendarPricesCommand($builder, new HotelRepository(), function (string $hotelId): float {
            $this->done[] = 'reprice ' . $hotelId;

            return $hotelId === '11' ? 77.57 : 0.0;
        });
        $command->setOutputCallback(function (string $line): void {
            $this->output .= $line . "\n";
        });

        return $command->execute();
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
