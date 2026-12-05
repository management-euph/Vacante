<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Repository\CategoryPageRepository;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

/**
 * What the Categories page reads: where the Novoton products are, and the
 * hotels "Test a hotel" finds by code or by a part of the name.
 */
final class CategoryPageRepositoryTest extends TestCase
{
    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    protected function setUp(): void
    {
        DbStub::reset();
        DbStub::$getArray = function (string $query, mixed ...$params): array {
            $this->queries[] = [$query, $params];

            return $this->rows;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testACodeFindsThatHotelOnly(): void
    {
        $repo = new CategoryPageRepository();

        foreach (['NVT10482', 'nvt 10482', '10482', ' 10482 '] as $code) {
            $repo->findHotels($code);
        }

        self::assertCount(4, $this->queries);
        foreach ($this->queries as [$query, $params]) {
            self::assertStringContainsString('WHERE h.hotel_id = ?s LIMIT 1', $query);
            self::assertSame(['M', '10482'], $params);
        }
    }

    public function testAnyOtherTextSearchesTheNames(): void
    {
        $this->rows = [[
            'hotel_id' => '10482', 'hotel_name' => 'Sea View', 'country' => ' bulgaria ', 'city' => 'SUNNY BEACH ',
            'product_id' => null, 'category_id' => null,
        ]];

        $hotels = (new CategoryPageRepository())->findHotels('sea view');

        [$query, $params] = $this->queries[0];
        self::assertStringContainsString('WHERE h.hotel_name LIKE ?l ORDER BY h.hotel_name LIMIT ?i', $query);
        self::assertSame(['M', '%sea view%', 5], $params);
        self::assertSame([[
            'hotel_id' => '10482', 'hotel_name' => 'Sea View', 'country' => 'BULGARIA', 'resort' => 'SUNNY BEACH',
            'product_id' => 0, 'category_id' => 0,
        ]], $hotels, 'a product that is gone reads as none');
    }

    public function testNothingIsAskedForAnEmptySearch(): void
    {
        self::assertSame([], (new CategoryPageRepository())->findHotels('  '));
        self::assertSame([], $this->queries);
    }

    public function testProductPlacesAreTheLinkedProductsWithTheirMainCategory(): void
    {
        $this->rows = [
            ['product_id' => '7', 'country' => 'bulgaria', 'city' => ' Sunny Beach', 'category_id' => '90'],
            ['product_id' => '8', 'country' => 'EGYPT', 'city' => 'HURGHADA', 'category_id' => null],
        ];

        $places = (new CategoryPageRepository())->productPlaces();

        self::assertStringContainsString('INNER JOIN ?:products p ON p.product_id = h.product_id', $this->queries[0][0]);
        self::assertStringContainsString("pc.link_type = 'M'", $this->queries[0][0]);
        self::assertSame([
            ['product_id' => 7, 'country' => 'BULGARIA', 'resort' => 'Sunny Beach', 'category_id' => 90],
            ['product_id' => 8, 'country' => 'EGYPT', 'resort' => 'HURGHADA', 'category_id' => 0],
        ], $places);
    }
}
