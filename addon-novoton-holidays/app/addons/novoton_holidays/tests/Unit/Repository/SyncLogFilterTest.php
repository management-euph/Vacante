<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Repository\SyncLogRepository;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

/**
 * The activity card narrowed to one job: its rows are of every type the job
 * logs under (CronPlanBuilder::legacyLogTypes()), counted and paged with the
 * failed-runs filter on or off; and the rows per type, which say what the
 * job filter offers.
 */
#[CoversClass(SyncLogRepository::class)]
final class SyncLogFilterTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** The SQL count() ran, with its fragment filled in. */
    private static function countQuery(string|array $type, string $status): string
    {
        $sql = '';
        DbStub::$getField = static function (string $query, mixed ...$params) use (&$sql): string {
            $sql = db_quote($query, ...$params);

            return '4';
        };
        self::assertSame(4, (new SyncLogRepository())->count($type, $status));

        return $sql;
    }

    public function testAJobsRowsAreOfEveryTypeItLogsUnder(): void
    {
        self::assertSame(
            "SELECT COUNT(*) FROM ?:novoton_sync_log WHERE sync_type IN ('hotel_info_batched', 'hotelinfo') AND status = 'failed'",
            self::countQuery(['hotel_info_batched', 'hotelinfo'], 'failed'),
        );
        self::assertSame(
            "SELECT COUNT(*) FROM ?:novoton_sync_log WHERE sync_type IN ('room_price')",
            self::countQuery(['room_price'], ''),
        );
    }

    public function testOneTypeAndNoTypeStillWork(): void
    {
        self::assertSame("SELECT COUNT(*) FROM ?:novoton_sync_log WHERE sync_type = 'resinfo'", self::countQuery('resinfo', ''));
        self::assertSame('SELECT COUNT(*) FROM ?:novoton_sync_log ', self::countQuery('', ''));
        self::assertSame('SELECT COUNT(*) FROM ?:novoton_sync_log ', self::countQuery([], ''), 'an empty list is every type');
        self::assertSame("SELECT COUNT(*) FROM ?:novoton_sync_log WHERE status = 'failed'", self::countQuery([], 'failed'));
    }

    /** A page of one job's rows, and its total from the same condition. */
    public function testAPageOfOneJobsRows(): void
    {
        $seen = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$seen): array {
            $seen[] = [$query, $params];

            return [['log_id' => '9', 'sync_type' => 'hotelinfo']];
        };
        DbStub::$getField = static function (string $query, mixed ...$params) use (&$seen): string {
            $seen[] = [db_quote($query, ...$params), []];

            return '21';
        };

        $page = (new SyncLogRepository())->findPaginated(3, 10, ['hotel_info_batched', 'hotelinfo'], 'failed');

        self::assertSame(
            "SELECT * FROM ?:novoton_sync_log WHERE sync_type IN ('hotel_info_batched', 'hotelinfo') AND status = 'failed' ORDER BY sync_date DESC LIMIT ?i OFFSET ?i",
            $seen[0][0],
        );
        self::assertSame([10, 20], $seen[0][1]);
        self::assertSame("SELECT COUNT(*) FROM ?:novoton_sync_log WHERE sync_type IN ('hotel_info_batched', 'hotelinfo') AND status = 'failed'", $seen[1][0]);
        self::assertSame(21, $page['total']);
        self::assertSame(3, $page['pages']);
        self::assertSame([['log_id' => '9', 'sync_type' => 'hotelinfo']], $page['items']);
    }

    public function testRowsPerTypeInOneQuery(): void
    {
        $seen = [];
        DbStub::$getHashSingleArray = static function (string $query, array $keys) use (&$seen): array {
            $seen[] = [$query, $keys];

            return ['hotelinfo' => '5', 'room_price' => '2', 2019 => '1'];
        };

        self::assertSame(['hotelinfo' => 5, 'room_price' => 2, '2019' => 1], (new SyncLogRepository())->countsByType());
        self::assertSame([['SELECT sync_type, COUNT(*) AS n FROM ?:novoton_sync_log GROUP BY sync_type', ['sync_type', 'n']]], $seen);

        DbStub::$getHashSingleArray = static fn (): mixed => false;
        self::assertSame([], (new SyncLogRepository())->countsByType(), 'a failed query is an empty log');
    }
}
