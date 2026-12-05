<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Cron\Commands;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Api\Contracts\NovotonApiKitInterface;
use Tygh\Addons\NovotonHolidays\Cron\Commands\AddProductsCommand;
use Tygh\Addons\NovotonHolidays\Repository\HotelRepositoryInterface;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\Container;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * mode=add_hotels_as_products with no root category for hotels (none
 * chosen, or the chosen one deleted): no hotel becomes a product and no
 * category is made; the run says why and how many hotels wait
 * (docs/novoton-category-mapping-plan.md).
 */
final class AddProductsWithoutRootTest extends TestCase
{
    /** @var list<string> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        $this->queries = [];
        $record = function (string $query, mixed ...$params): mixed {
            $this->queries[] = $query;

            return null;
        };
        DbStub::$getField = $record;
        DbStub::$query = $record;
        DbStub::$getArray = function (string $query): array {
            $this->queries[] = $query;

            return [];
        };
        DestinationScope::setCurrent(DestinationScope::fromRows([]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        DbStub::reset();
        Registry::set('addons.novoton_holidays', []);
        ConfigProvider::reset();
    }

    /**
     * @param array<string, string> $settings
     *
     * @return array{output: string, result: array<string, mixed>, reports: list<array{0: string, 1: array<string, mixed>}>}
     */
    private function addProducts(array $settings): array
    {
        Registry::set('addons.novoton_holidays', $settings);
        ConfigProvider::reset();

        $hotels = $this->createMock(HotelRepositoryInterface::class);
        $hotels->method('findUnlinkedWithPrices')->willReturn([
            ['hotel_id' => '101', 'hotel_name' => 'SEA VIEW', 'city' => 'SUNNY BEACH', 'country' => 'BULGARIA'],
            ['hotel_id' => '102', 'hotel_name' => 'PALM', 'city' => 'ALBENA', 'country' => 'BULGARIA'],
        ]);
        $hotels->expects(self::never())->method('linkToProduct');
        $container = new Container();
        $container->override('hotelRepository', static fn (): HotelRepositoryInterface => $hotels);
        Container::setInstance($container);

        $command = new class ($this->createStub(NovotonApiKitInterface::class), null, ['country' => 'BULGARIA']) extends AddProductsCommand {
            /** @var list<array{0: string, 1: array<string, mixed>}> */
            public array $reports = [];

            /** @param array<string, mixed> $stats */
            #[\Override]
            protected function sendReport(string $type, array $stats, string $context = ''): void
            {
                $this->reports[] = [$type, $stats];
            }
        };
        $output = '';
        $command->setOutputCallback(static function (string $message, bool $addNewline = true) use (&$output): void {
            $output .= $message . ($addNewline ? "\n" : '');
        });

        $result = $command->execute();

        return ['output' => $output, 'result' => $result, 'reports' => $command->reports];
    }

    public function testWithNoRootChosenNoHotelBecomesAProduct(): void
    {
        $run = $this->addProducts([]);

        self::assertStringContainsString('WARNING: No root category for hotels is chosen', $run['output']);
        self::assertSame(2, substr_count($run['output'], 'WAITING (no root category)'));
        self::assertStringContainsString('BULGARIA: Added 0 of 2, 2 waiting for a root category', $run['output']);
        self::assertStringContainsString("Added: 0 of 2\nWaiting for a root category: 2", $run['output']);
        self::assertSame(['added' => 0, 'total' => 2, 'countries' => 1], $run['result']['stats'] ?? null);
        self::assertSame('add_products', $run['reports'][0][0] ?? null);
        self::assertSame(0, $run['reports'][0][1]['added'] ?? null);

        self::assertSame([], array_values(array_filter(
            $this->queries,
            static fn (string $query): bool => str_contains($query, 'categories'),
        )), 'no category is looked up or made');
    }

    public function testADeletedRootStopsTheRunToo(): void
    {
        $run = $this->addProducts(['hotels_category_id' => '777']);

        self::assertStringContainsString('WARNING: The root category for hotels (#777) no longer exists', $run['output']);
        self::assertSame(2, substr_count($run['output'], 'WAITING (no root category)'));
        self::assertStringNotContainsString('FAILED', $run['output']);
        self::assertSame(0, $run['reports'][0][1]['added'] ?? null);

        $categoryQueries = array_values(array_filter(
            $this->queries,
            static fn (string $query): bool => str_contains($query, 'categories'),
        ));
        self::assertSame(['SELECT id_path FROM ?:categories WHERE category_id = ?i'], $categoryQueries, 'only the root is looked up, once');
    }
}
