<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Cron\Commands;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Api\Contracts\NovotonApiKitInterface;
use Tygh\Addons\NovotonHolidays\Cron\Commands\CompleteProductsCommand;
use Tygh\Addons\NovotonHolidays\Helpers\SyncLogger;
use Tygh\Addons\NovotonHolidays\Repository\HotelRepositoryInterface;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\Container;
use Tygh\Addons\NovotonHolidays\Services\ProductCompleter;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * mode=complete_products: which products it takes, how it links them, and
 * when it stops or asks again.
 */
#[CoversClass(CompleteProductsCommand::class)]
final class CompleteProductsCommandTest extends TestCase
{
    /** @var list<string> hotels linked, "476=>14" */
    private array $links = [];

    private string $output = '';

    /** @var array<array-key, string> */
    private array $tried = [];

    protected function setUp(): void
    {
        DbStub::reset();
        Registry::set('addons.novoton_holidays', []);
        ConfigProvider::reset();
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        DbStub::reset();
        ConfigProvider::reset();
    }

    /**
     * @param list<array{0: string, 1: int, 2: int, 3: int|null}> $products hotel id, product id, incomplete, the product its hotel is linked to (null: no such hotel)
     * @param array<string, array{filled: list<string>, missing: list<string>, answered: bool}> $results by hotel id
     * @param array<string, mixed> $params
     * @param array<array-key, string> $tried
     *
     * @return array<string, mixed>
     */
    private function complete(array $products, array $results = [], array $params = [], array $tried = [], ?\Closure $clock = null): array
    {
        $this->links = [];
        $this->output = '';
        DbStub::$getArray = static function (string $q, mixed ...$args) use ($products): array {
            if (str_contains($q, 'FROM ?:products p')) {
                self::assertStringContainsString('p.product_code LIKE ?l', $q);

                return array_map(static fn (array $p): array => ['product_id' => $p[1], 'product_code' => 'NVT' . $p[0], 'incomplete' => $p[2]], $products);
            }
            if (str_contains($q, 'FROM ?:novoton_hotels')) {
                self::assertStringNotContainsString('has_room_price', $q, 'with or without prices');
                $known = array_values(array_filter($products, static fn (array $p): bool => $p[3] !== null));

                return array_map(static fn (array $p): array => ['hotel_id' => $p[0], 'product_id' => $p[3], 'hotel_name' => 'HOTEL ' . $p[0]], $known);
            }

            return [];
        };
        // Product 99 is another product that exists.
        DbStub::$getField = static fn (string $q, mixed ...$args): mixed => str_contains($q, 'FROM ?:products WHERE') && $args[0] === 99 ? 99 : null;

        $repo = $this->createStub(HotelRepositoryInterface::class);
        $repo->method('linkToProduct')->willReturnCallback(function (string $hotelId, int $productId): bool {
            $this->links[] = "{$hotelId}=>{$productId}";

            return true;
        });
        $container = new Container();
        $container->override('hotelRepository', static fn (): HotelRepositoryInterface => $repo);
        Container::setInstance($container);

        $completer = $this->createStub(ProductCompleter::class);
        $completer->method('incompleteSql')->willReturn('(1)');
        $completer->method('complete')->willReturnCallback(
            static fn (array $hotel): array => $results[$hotel['hotel_id']] ?? ['filled' => ['product'], 'missing' => [], 'answered' => true],
        );

        $command = new class ($this->createStub(NovotonApiKitInterface::class), $this->createStub(SyncLogger::class), $params) extends CompleteProductsCommand {
            /** @var array<array-key, string> */
            public array $tried = [];

            #[\Override]
            protected function syncFacilities(string $hotelId): void
            {
            }

            /** @param array<string, mixed> $hotel */
            #[\Override]
            protected function applyFeatures(int $productId, string $hotelId, array $hotel): void
            {
            }

            #[\Override]
            protected function pause(): void
            {
            }

            #[\Override]
            protected function loadTried(): array
            {
                return $this->tried;
            }

            #[\Override]
            protected function saveTried(array $tried): void
            {
                $this->tried = $tried;
            }
        };
        $command->tried = $tried;
        $command->useServices($completer, $clock);
        $command->setOutputCallback(function (string $message, bool $newline = true): void {
            $this->output .= $message . ($newline ? "\n" : '');
        });
        $result = $command->execute();
        $this->tried = $command->tried;
        self::assertIsArray($result['stats']);

        return ['success' => $result['success']] + $result['stats'];
    }

    public function testShellsAreLinkedAndFilledAndCompleteProductsLeftAlone(): void
    {
        $stats = $this->complete([['476', 14, 1, 0], ['477', 15, 0, 15], ['478', 16, 0, 0], ['999', 17, 1, null]]);

        self::assertSame(['476=>14', '478=>16'], $this->links, 'an unlinked hotel is linked even when nothing is empty');
        self::assertSame(2, $stats['completed']);
        self::assertSame(1, $stats['unknown']);
        self::assertStringContainsString('NVT999', $this->output);
        self::assertStringNotContainsString('[477]', $this->output);
        self::assertStringContainsString('filled: name', $this->output);
    }

    public function testAHotelLinkedToAnotherLiveProductIsSkipped(): void
    {
        $stats = $this->complete([['476', 14, 1, 99], ['477', 15, 1, 98]]);

        self::assertSame(['477=>15'], $this->links, 'product 98 is gone, 99 is not');
        self::assertSame(1, $stats['skipped']);
    }

    public function testWhatNovotonDoesNotHaveIsAskedAgainAfterAWeek(): void
    {
        $lacks = ['476' => ['filled' => ['product'], 'missing' => ['full_description'], 'answered' => true]];
        $this->complete([['476', 14, 1, 14]], $lacks);
        self::assertSame(['476' => date('Y-m-d')], $this->tried);

        self::assertSame(0, $this->complete([['476', 14, 1, 14]], $lacks, [], ['476' => date('Y-m-d', time() - 86400)])['processed']);
        self::assertSame(1, $this->complete([['476', 14, 1, 14]], $lacks, [], ['476' => date('Y-m-d', time() - 8 * 86400)])['processed']);
        self::assertSame(1, $this->complete([['476', 14, 1, 14]], $lacks, ['hotel_id' => '476'], ['476' => date('Y-m-d')])['processed'], 'asked for by name');
    }

    public function testThreeHotelsWithoutAnAnswerEndTheRun(): void
    {
        $down = ['filled' => [], 'missing' => ['full_description', 'photos'], 'answered' => false];
        $stats = $this->complete(
            [['1', 11, 1, 11], ['2', 12, 1, 12], ['3', 13, 1, 13], ['4', 14, 1, 14]],
            ['1' => $down, '2' => $down, '3' => $down],
        );

        self::assertFalse($stats['success']);
        self::assertSame([3, 1], [$stats['processed'], $stats['left']]);
        self::assertSame([], $this->tried, 'no answer is not "nothing there"');
    }

    public function testStatusLimitAndTheTimeBudget(): void
    {
        $products = [['1', 11, 1, 11], ['2', 12, 1, 12], ['3', 13, 1, 13]];

        $status = $this->complete($products, [], ['status' => 1]);
        self::assertSame([0, 3], [$status['processed'], $status['left']]);
        self::assertSame(2, $this->complete($products, [], ['limit' => 2])['processed']);

        $now = 0.0;
        $clock = static function () use (&$now): float {
            return $now += 40.0;
        };
        self::assertSame(1, $this->complete($products, [], ['max_time' => 1], [], $clock)['processed']);
        self::assertStringContainsString('the time budget is used up', $this->output);
    }
}
