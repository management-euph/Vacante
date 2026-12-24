<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Install\SchemaMigrator;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/** sphinx_live_prices: a new store gets it from addon.xml, one installed before it from SchemaMigrator, the same table. */
final class LivePricesTableTest extends TestCase
{
    /** @var list<string> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        DbStub::$query = function (string $query): int {
            $this->queries[] = $query;

            return 1;
        };
        (new \ReflectionProperty(SchemaMigrator::class, 'done'))->setValue(null, false);
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        (new \ReflectionProperty(SchemaMigrator::class, 'done'))->setValue(null, false);
    }

    /**
     * @param list<string> $tables the tables the catalog reports
     * @return list<string> the CREATE TABLE queries run
     */
    private function created(array $tables): array
    {
        DbStub::$getArray = static fn (string $query): array => str_contains($query, 'DATA_TYPE')
            ? array_map(static fn (string $table): array => ['TABLE_NAME' => 'cscart_' . $table, 'COLUMN_NAME' => 'hotel_id', 'DATA_TYPE' => 'varchar'], $tables)
            : [];
        SchemaMigrator::ensure('cscart_');

        return array_values(array_filter($this->queries, static fn (string $query): bool => str_starts_with($query, 'CREATE TABLE')));
    }

    public function testAnOlderStoreGetsTheTableOfAddonXml(): void
    {
        $created = $this->created(['sphinx_hotels']);
        self::assertCount(1, $created);

        $xml = (string) file_get_contents(dirname(__DIR__, 3) . '/addon.xml');
        self::assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS `\?:sphinx_live_prices`.*?;/s', $xml, $install));
        self::assertSame(self::flat(rtrim($install[0], ';')), self::flat($created[0]));
    }

    public function testNothingIsCreatedWhereItIsOrBeforeTheInstall(): void
    {
        self::assertSame([], $this->created(['sphinx_hotels', 'sphinx_live_prices']));
        (new \ReflectionProperty(SchemaMigrator::class, 'done'))->setValue(null, false);
        self::assertSame([], $this->created([]));
    }

    private static function flat(string $sql): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($sql));
    }
}
