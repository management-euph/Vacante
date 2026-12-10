<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Repository\PackageSeoRepository;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The hotel products whose three fields the Packages templates write: held
 * with the fields as they were before (kept from the first time), released
 * when their departures end; and the three fields themselves, read and
 * written per language, never another field.
 */
#[CoversClass(PackageSeoRepository::class)]
final class PackageSeoRepositoryTest extends TestCase
{
    private const string NOW = '2026-12-10 03:40:00';

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        PackageSeoRepository::resetEnsured();
        $this->queries = [];
        DbStub::$query = function (string $query, mixed ...$params): int {
            $this->queries[] = [$query, array_values($params)];

            return 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        PackageSeoRepository::resetEnsured();
    }

    public function testAHeldProductIsOneWithARow(): void
    {
        $asked = [];
        DbStub::$getField = static function (string $query, mixed ...$params) use (&$asked): mixed {
            $asked[] = [$query, $params];

            return $params[0] === 501 ? '1' : '0';
        };
        $repository = new PackageSeoRepository();

        self::assertTrue($repository->holds(501));
        self::assertFalse($repository->holds(502));
        self::assertFalse($repository->holds(0), 'a new product is never held');
        self::assertSame([
            ['SELECT COUNT(*) FROM ?:travel_package_seo WHERE product_id = ?i', [501]],
            ['SELECT COUNT(*) FROM ?:travel_package_seo WHERE product_id = ?i', [502]],
        ], $asked);
        self::assertSame([[PackageSeoRepository::CREATE_SQL, []]], $this->queries, 'the table is made once per request');
    }

    public function testASuppliersHeldProductsWithTheirFieldsBefore(): void
    {
        $asked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$asked): array {
            $asked[] = $params;

            return [
                ['product_id' => '501', 'previous' => '{"ro":{"page_title":"Serenis 5* Side","meta_description":"Rezervă","meta_keywords":""},"en":{"page_title":"Serenis","other":"x"}}'],
                ['product_id' => '502', 'previous' => 'not json'],
            ];
        };
        $repository = new PackageSeoRepository();

        self::assertSame([
            501 => ['ro' => ['page_title' => 'Serenis 5* Side', 'meta_description' => 'Rezervă', 'meta_keywords' => ''], 'en' => ['page_title' => 'Serenis']],
            502 => [],
        ], $repository->held('sphinx'));
        $repository->held('sphinx', [501, 503]);
        self::assertSame([], $repository->held('sphinx', []), 'no product, no query');

        self::assertSame([['sphinx', ''], ['sphinx', 'AND product_id IN (501,503)']], $asked);
    }

    public function testTheLastMarkedFirst(): void
    {
        $asked = [];
        DbStub::$getFields = static function (string $query, mixed ...$params) use (&$asked): array {
            $asked = [$query, $params];

            return ['605', '601'];
        };

        self::assertSame([605, 601], (new PackageSeoRepository())->recent('eurosite', 5));
        self::assertStringContainsString('ORDER BY marked_at DESC', $asked[0]);
        self::assertSame(['eurosite', 5], $asked[1]);
    }

    public function testHeldWithTheFieldsAsTheyWereTheFirstTime(): void
    {
        $repository = new PackageSeoRepository();
        $repository->hold('sphinx', [
            501 => ['ro' => ['page_title' => 'Serenis 5* – Side', 'meta_description' => 'Rezervă „acum”', 'meta_keywords' => '']],
            502 => [],
        ], self::NOW);
        $repository->hold('sphinx', [], self::NOW);

        self::assertCount(2, $this->queries, 'the table, then one statement');
        [, [$insert, $params]] = $this->queries;
        self::assertSame('INSERT IGNORE INTO ?:travel_package_seo (product_id, provider, previous, marked_at) VALUES ?p', $insert, 'a product held already keeps what it had before');
        self::assertSame(
            ["(501, 'sphinx', '{\"ro\":{\"page_title\":\"Serenis 5* – Side\",\"meta_description\":\"Rezervă „acum”\",\"meta_keywords\":\"\"}}', '" . self::NOW . "'), (502, 'sphinx', '[]', '" . self::NOW . "')"],
            $params,
        );
    }

    public function testReleased(): void
    {
        $repository = new PackageSeoRepository();
        $repository->release([501, 502]);
        $repository->release([]);

        self::assertSame([
            [PackageSeoRepository::CREATE_SQL, []],
            ['DELETE FROM ?:travel_package_seo WHERE product_id IN (?n)', [[501, 502]]],
        ], $this->queries);
    }

    public function testTheThreeFieldsOfEachLanguage(): void
    {
        $asked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$asked): array {
            $asked = [$query, $params];

            return [
                ['product_id' => '501', 'lang_code' => 'ro', 'page_title' => 'Serenis', 'meta_description' => 'Rezervă', 'meta_keywords' => null],
                ['product_id' => '501', 'lang_code' => 'en', 'page_title' => 'Serenis EN', 'meta_description' => 'Book', 'meta_keywords' => 'side'],
            ];
        };
        $repository = new PackageSeoRepository();

        self::assertSame([
            501 => [
                'ro' => ['page_title' => 'Serenis', 'meta_description' => 'Rezervă', 'meta_keywords' => ''],
                'en' => ['page_title' => 'Serenis EN', 'meta_description' => 'Book', 'meta_keywords' => 'side'],
            ],
        ], $repository->current([501], ['ro', 'en']));
        self::assertStringContainsString('FROM ?:product_descriptions', $asked[0]);
        self::assertSame([[501], ['ro', 'en']], $asked[1]);
        self::assertSame([], $repository->current([], ['ro']));
    }

    public function testOnlyTheThreeFieldsAreWritten(): void
    {
        $repository = new PackageSeoRepository();
        $repository->write(501, 'ro', ['page_title' => 'Serenis – sejur cu avionul', 'product' => 'Not this', 'seo_name' => 'not-this']);
        $repository->write(501, 'ro', ['product' => 'Nothing to write']);
        $repository->write(0, 'ro', ['page_title' => 'No product']);

        self::assertSame([
            ['UPDATE ?:product_descriptions SET ?u WHERE product_id = ?i AND lang_code = ?s', [['page_title' => 'Serenis – sejur cu avionul'], 501, 'ro']],
        ], $this->queries);
    }
}
