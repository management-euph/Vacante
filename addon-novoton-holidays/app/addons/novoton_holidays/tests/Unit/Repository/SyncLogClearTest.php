<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Repository\SyncLogRepository;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

/**
 * The dashboard's "Delete logs…": rows older than 7, 14 or 30 days, or all of
 * them. Whatever is chosen, each sync's last finished run and its last full
 * run stay (the batched syncs resume from them: without them they start
 * again from the first hotel), and so does a run that may still be going;
 * the failed runs stay while "keep the failed runs" is ticked.
 *
 * The count the dialog shows comes from the delete's own condition, so the
 * number before the delete is the number deleted.
 */
#[CoversClass(SyncLogRepository::class)]
final class SyncLogClearTest extends TestCase
{
    private const string KEEP_QUERY_MARK = "status = 'completed' GROUP BY sync_type";

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /**
     * @param list<int> $lastRuns
     *
     * @return array{keepQueries: int, query: string}
     */
    private function clear(array $lastRuns, ?int $days, bool $keepFailed): array
    {
        $seen = ['keepQueries' => 0, 'query' => ''];
        DbStub::$getFields = static function (string $query) use ($lastRuns, &$seen): array {
            if (str_contains($query, self::KEEP_QUERY_MARK)) {
                $seen['keepQueries']++;
            }

            return $lastRuns;
        };
        DbStub::$query = static function (string $query, mixed ...$params) use (&$seen): int {
            $seen['query'] = db_quote($query, ...$params);

            return 12;
        };

        self::assertSame(12, (new SyncLogRepository())->clear($days, $keepFailed));

        return $seen;
    }

    public function testOlderThanKeepsTheLastRunsWhatMayBeRunningAndTheFailures(): void
    {
        $run = $this->clear([41, 97], 7, true);

        self::assertSame(1, $run['keepQueries'], 'the same rows prune() keeps');
        self::assertStringStartsWith('DELETE FROM ?:novoton_sync_log WHERE ', $run['query']);
        self::assertStringContainsString("NOT (status = 'running' AND sync_date >= DATE_SUB(NOW(), INTERVAL 6 HOUR))", $run['query']);
        self::assertStringContainsString('log_id NOT IN (41,97)', $run['query']);
        self::assertStringContainsString('sync_date < DATE_SUB(NOW(), INTERVAL 7 DAY)', $run['query']);
        self::assertStringContainsString("status <> 'failed'", $run['query']);
    }

    public function testAllStillKeepsTheLastRunsAndOnlyThoseWhenFailuresMayGo(): void
    {
        $run = $this->clear([5], null, false);

        self::assertStringNotContainsString('INTERVAL 7 DAY', $run['query']);
        self::assertStringNotContainsString(' DAY)', $run['query'], 'no age limit');
        self::assertStringNotContainsString("'failed'", $run['query']);
        self::assertStringContainsString('log_id NOT IN (5)', $run['query']);
        self::assertStringContainsString("NOT (status = 'running'", $run['query'], 'a run still going is never deleted');
    }

    public function testWithNoFinishedRunYetThereIsNothingToSpare(): void
    {
        self::assertStringNotContainsString('NOT IN', $this->clear([], 30, true)['query']);
    }

    /** Every choice the dialog offers is counted with the condition clear() deletes by. */
    public function testTheCountsUseTheDeletesOwnCondition(): void
    {
        $keepQueries = 0;
        $counted = [];
        DbStub::$getFields = static function (string $query) use (&$keepQueries): array {
            $keepQueries++;

            return [41, 97];
        };
        DbStub::$getField = static function (string $query, mixed ...$params) use (&$counted): int {
            $counted[] = db_quote($query, ...$params);

            return count($counted);
        };

        $counts = (new SyncLogRepository())->clearCounts();

        self::assertSame(1, $keepQueries, 'the rows to spare are read once');
        self::assertSame(['older_7', 'older_14', 'older_30', 'all'], array_keys($counts));
        self::assertSame(['keep_failed' => 1, 'with_failed' => 2], $counts['older_7']);
        self::assertSame(['keep_failed' => 7, 'with_failed' => 8], $counts['all']);

        $deletes = [];
        foreach ([[7, true], [7, false], [14, true], [14, false], [30, true], [30, false], [null, true], [null, false]] as [$days, $keepFailed]) {
            $deletes[] = str_replace('DELETE FROM', 'SELECT COUNT(*) FROM', $this->clear([41, 97], $days, $keepFailed)['query']);
        }
        self::assertSame($deletes, $counted);
    }

    public function testTheDialogOffersAWeekTwoWeeksAndAMonth(): void
    {
        self::assertSame([7, 14, 30], SyncLogRepository::CLEAR_AGES);
    }
}
