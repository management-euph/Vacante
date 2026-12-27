<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Install\SchemaMigrator;
use Tygh\Addons\Eurosite\Repository\EurositeBookingRepository;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;

/**
 * A booking row has Eurosite's price (base_price) beside what the customer
 * pays (total_price). A store that has just been updated gets the column with
 * the schema heal, on the first admin page or cron run: until then the
 * booking is saved without it, never lost.
 */
#[CoversClass(EurositeBookingRepository::class)]
final class EurositeBookingRepositoryTest extends TestCase
{
    private const string ADDON = __DIR__ . '/../../..';

    private const array BOOKING = ['client_ref' => 'ES1', 'product_code' => 'RO0142', 'base_price' => 392.0, 'total_price' => 425.0, 'currency' => 'EUR'];

    /** @var list<array<string, mixed>> the rows written to eurosite_bookings */
    private array $rows = [];

    private int $asked = 0;

    #[\Override]
    protected function setUp(): void
    {
        DbStub::reset();
        $this->rows = [];
        $this->asked = 0;
        DbStub::$query = function (string $query, mixed ...$params): int {
            if (str_starts_with($query, 'INSERT INTO ?:eurosite_bookings')) {
                self::assertIsArray($params[0]);
                $this->rows[] = $params[0];
            }

            return 1;
        };
    }

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    private function column(bool $there): void
    {
        DbStub::$getField = function (string $query) use ($there): mixed {
            if (str_starts_with($query, 'SHOW COLUMNS FROM ?:eurosite_bookings')) {
                self::assertStringEndsWith("LIKE 'base_price'", $query);
                $this->asked++;

                return $there ? 'base_price' : null;
            }

            return str_contains($query, 'LAST_INSERT_ID') ? 41 : null;
        };
    }

    public function testBothPricesAreSaved(): void
    {
        $this->column(true);
        $repo = new EurositeBookingRepository();

        self::assertSame(41, $repo->create(self::BOOKING));
        $repo->create(self::BOOKING);

        self::assertSame([[392.0, 425.0], [392.0, 425.0]], array_map(static fn (array $row): array => [$row['base_price'], $row['total_price']], $this->rows));
        self::assertSame(1, $this->asked, 'the table is asked once');
    }

    public function testABookingBeforeTheColumnExistsIsStillSaved(): void
    {
        $this->column(false);

        self::assertSame(41, (new EurositeBookingRepository())->create(self::BOOKING));
        self::assertArrayNotHasKey('base_price', $this->rows[0]);
        self::assertSame(425.0, $this->rows[0]['total_price']);
    }

    public function testARowWithoutItAsksNothing(): void
    {
        $this->column(false);

        (new EurositeBookingRepository())->create(array_diff_key(self::BOOKING, ['base_price' => true]));

        self::assertSame(0, $this->asked);
        self::assertCount(1, $this->rows);
    }

    /** On a new install (addon.xml) and on a store that has the add-on (the heal), after a column both have. */
    public function testTheColumnIsInstalledAndHealed(): void
    {
        $xml = (string) file_get_contents(self::ADDON . '/addon.xml');
        $start = (int) strpos($xml, 'CREATE TABLE IF NOT EXISTS `?:eurosite_bookings`');
        $create = substr($xml, $start, (int) strpos($xml, 'ENGINE=InnoDB', $start) - $start);

        self::assertMatchesRegularExpression('/`currency`[^\n]+\n\s+`base_price`\s+DECIMAL\(12,2\) NOT NULL DEFAULT 0\.00/', $create);
        self::assertMatchesRegularExpression('/^ADD COLUMN `base_price` DECIMAL\(12,2\) NOT NULL DEFAULT 0\.00 .* AFTER `currency`$/', SchemaMigrator::BOOKING_COLUMNS['base_price']);
        self::assertArrayNotHasKey('currency', SchemaMigrator::BOOKING_COLUMNS, 'there from the first release');
    }
}
