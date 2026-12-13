<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services\Categories;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Repository\HotelSearchRepository;
use Tygh\Addons\NovotonHolidays\Services\Categories\WaitingHotels;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

/**
 * The "no root category" warning counts the priced hotels without a product
 * that a product run would add: the destinations sold only, each country once.
 */
final class WaitingHotelsTest extends TestCase
{
    /** @var list<string> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        DbStub::$getField = function (string $query): string {
            $this->queries[] = $query;

            return str_contains($query, "'BULGARIA'") ? '3' : '2';
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testOnlyTheDestinationsSoldAreCountedOnce(): void
    {
        $scope = DestinationScope::fromRows([
            ['country' => 'BULGARIA', 'resort' => '', 'selection_type' => 'all'],
            ['country' => 'GREECE', 'resort' => '', 'selection_type' => 'specific'],
            ['country' => 'GREECE', 'resort' => 'CRETE', 'selection_type' => 'specific'],
        ]);

        $waiting = WaitingHotels::count($scope, new HotelSearchRepository(), ['BULGARIA', 'GREECE', 'TURKEY', 'bulgaria']);

        self::assertSame(5, $waiting);
        self::assertCount(2, $this->queries, 'Turkey is not sold; Bulgaria is asked once');
        foreach ($this->queries as $query) {
            self::assertStringStartsWith('SELECT COUNT(*) FROM ?:novoton_hotels WHERE ', $query);
            self::assertStringContainsString("has_room_price = 'Y'", $query);
            self::assertStringContainsString('(product_id IS NULL OR product_id = 0)', $query);
        }
        self::assertStringNotContainsString('city IN', $this->queries[0], 'all of Bulgaria');
        self::assertStringContainsString("city IN ('CRETE')", $this->queries[1]);
    }

    public function testACountryWithNoResortPickedHasNothingWaiting(): void
    {
        $scope = DestinationScope::fromRows([
            ['country' => 'GREECE', 'resort' => '', 'selection_type' => 'specific'],
        ]);

        self::assertSame(0, WaitingHotels::count($scope, new HotelSearchRepository(), ['GREECE']));
        self::assertSame([], $this->queries);
    }

    public function testTheProductRunsAskForTheSameHotels(): void
    {
        $queries = [];
        DbStub::$getArray = static function (string $query) use (&$queries): array {
            $queries[] = $query;

            return [];
        };

        $repository = new HotelSearchRepository();
        $repository->findUnlinkedWithPrices('GREECE', ['GIFT VOUCHER'], 25, ['CRETE']);
        $repository->countUnlinkedWithPrices('GREECE', ['GIFT VOUCHER'], ['CRETE']);

        self::assertCount(1, $queries);
        self::assertCount(1, $this->queries);
        $where = static fn (string $query): string => (string) preg_replace('/^.*? WHERE (.*?)( ORDER BY.*)?$/s', '$1', $query);
        self::assertSame($where($this->queries[0]), $where($queries[0]));
        self::assertStringEndsWith(' ORDER BY hotel_name LIMIT 25', $queries[0]);
        self::assertStringContainsString("(city NOT IN ('GIFT VOUCHER') OR city IS NULL)", $queries[0]);
        self::assertSame([], $repository->findUnlinkedWithPrices('GREECE', [], 0, []));
    }
}
