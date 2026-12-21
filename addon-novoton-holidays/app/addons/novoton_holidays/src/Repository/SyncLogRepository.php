<?php

declare(strict_types=1);

/**
 * Novoton Holidays - Sync Log Repository
 *
 * Centralized database access for sync logs.
 *
 * @package NovotonHolidays
 * @since 2.8.0
 */

namespace Tygh\Addons\NovotonHolidays\Repository;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\RowNarrowingTrait;

class SyncLogRepository implements SyncLogRepositoryInterface
{
    use RowNarrowingTrait;

    /** The ages a delete by hand offers (days): rows older than one of these, or all of them. */
    public const array CLEAR_AGES = [7, 14, 30];

    /**
     * A 'running' row younger than this may be a run still going (PriceInfoSync
     * writes its row when it starts): a delete by hand leaves it. Older, it is
     * a run that died (CronJobPlan::STALL_AFTER calls a job stalled then).
     */
    private const int RUNNING_GRACE_HOURS = 6;

    /**
     * Find log by ID
     * @return array<string, mixed>|null
     */
    public function findById(int $log_id): ?array
    {
        $log = self::asRow(db_get_row('SELECT * FROM ?:novoton_sync_log WHERE log_id = ?i', $log_id));
        return $log === [] ? null : $log;
    }

    /**
     * Find recent logs
     * @return list<array<string, mixed>>
     */
    public function findRecent(int $limit = 20, string $type = ''): array
    {
        $where = '';
        if (!empty($type)) {
            $where = db_quote('WHERE sync_type = ?s', $type);
        }

        return self::asRowList(db_get_array(
            "SELECT * FROM ?:novoton_sync_log {$where} ORDER BY sync_date DESC LIMIT ?i",
            $limit,
        ));
    }

    /**
     * Find logs by type
     * @return list<array<string, mixed>>
     */
    public function findByType(string $type, int $limit = 0): array
    {
        $limit_clause = $limit > 0 ? db_quote(' LIMIT ?i', $limit) : '';
        return self::asRowList(db_get_array(
            "SELECT * FROM ?:novoton_sync_log WHERE sync_type = ?s ORDER BY sync_date DESC {$limit_clause}",
            $type,
        ));
    }

    /**
     * Get last sync for a type
     * @return array<string, mixed>|null
     */
    public function getLastSync(string $type): ?array
    {
        $log = self::asRow(db_get_row(
            'SELECT * FROM ?:novoton_sync_log WHERE sync_type = ?s ORDER BY sync_date DESC LIMIT 1',
            $type,
        ));
        return $log === [] ? null : $log;
    }

    /**
     * Get last sync date for a type
     */
    public function getLastSyncDate(string $type): ?string
    {
        $result = TypeCoerce::toString(db_get_field(
            'SELECT sync_date FROM ?:novoton_sync_log WHERE sync_type = ?s ORDER BY sync_date DESC LIMIT 1',
            $type,
        ));
        return $result === '' ? null : $result;
    }

    /**
     * Create log entry
     * @param array<string, mixed> $data
     */
    public function create(string $type, array $data): int
    {
        $log_data = [
            'sync_type' => $type,
            'sync_date' => date('Y-m-d H:i:s'),
            'products_total' => $data['total'] ?? $data['products_total'] ?? 0,
            'products_updated' => $data['updated'] ?? $data['products_updated'] ?? 0,
            'products_failed' => $data['failed'] ?? $data['errors'] ?? $data['products_failed'] ?? 0,
            'duration_seconds' => $data['duration'] ?? $data['duration_seconds'] ?? 0,
            'status' => $data['status'] ?? 'completed',
            'notes' => isset($data['details']) ? (is_array($data['details']) ? json_encode($data['details']) : $data['details']) : '',
        ];

        $log_data = array_filter($log_data, static fn ($v): bool => $v !== null);
        return TypeCoerce::toInt(db_query('INSERT INTO ?:novoton_sync_log ?e', $log_data));
    }

    /**
     * Log sync result (convenience method)
     * @param array<string, mixed> $details
     */
    public function logSync(string $type, int $total, int $updated, int $failed = 0, int $duration = 0, string $status = 'completed', array $details = []): int
    {
        return $this->create($type, [
            'total' => $total,
            'updated' => $updated,
            'failed' => $failed,
            'duration' => $duration,
            'status' => $status,
            'details' => $details,
        ]);
    }

    /**
     * Delete old logs
     */
    public function deleteOld(int $days = 30): int
    {
        // In CS-Cart, db_query returns affected rows count for DELETE
        $affected = db_query('DELETE FROM ?:novoton_sync_log WHERE sync_date < DATE_SUB(NOW(), INTERVAL ?i DAY)', $days);
        return TypeCoerce::toInt($affected);
    }

    /**
     * Count logs, optionally of some types and/or one status.
     *
     * @param string|list<string> $type one sync type, or a job's types
     *                                  (CronPlanBuilder::legacyLogTypes());
     *                                  '' or [] for every type
     */
    public function count(string|array $type = '', string $status = ''): int
    {
        return TypeCoerce::toInt(db_get_field('SELECT COUNT(*) FROM ?:novoton_sync_log ?p', self::where($type, $status)));
    }

    /**
     * How many rows each sync type has: which jobs the activity card's filter
     * offers, and how many rows the log holds.
     *
     * @return array<string, int>
     */
    public function countsByType(): array
    {
        $raw = db_get_hash_single_array(
            'SELECT sync_type, COUNT(*) AS n FROM ?:novoton_sync_log GROUP BY sync_type',
            ['sync_type', 'n'],
        );
        if (!is_array($raw)) {
            return [];
        }
        $counts = [];
        foreach ($raw as $type => $n) {
            $counts[(string) $type] = TypeCoerce::toInt($n);
        }

        return $counts;
    }

    /**
     * WHERE clause for the optional type / status filters ('' when neither is set).
     *
     * @param string|list<string> $type
     */
    private static function where(string|array $type, string $status): string
    {
        $conditions = [];
        if (is_array($type)) {
            if ($type !== []) {
                $conditions[] = db_quote('sync_type IN (?a)', $type);
            }
        } elseif ($type !== '') {
            $conditions[] = db_quote('sync_type = ?s', $type);
        }
        if ($status !== '') {
            $conditions[] = db_quote('status = ?s', $status);
        }

        return $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
    }

    /**
     * Find logs with pagination (for AJAX)
     *
     * @param int $page Current page (1-based)
     * @param int $per_page Items per page
     * @param string|list<string> $type Optional sync type filter: one type, or a job's types
     * @param string $status Optional status filter (completed / failed / running)
     * @return array<string, mixed> ['items' => array, 'total' => int, 'pages' => int]
     */
    public function findPaginated(int $page = 1, int $per_page = 10, string|array $type = '', string $status = ''): array
    {
        $page = max(1, $page);
        $per_page = max(1, min(100, $per_page));
        $offset = ($page - 1) * $per_page;

        $where = self::where($type, $status);

        $items = self::asRowList(db_get_array(
            "SELECT * FROM ?:novoton_sync_log {$where} ORDER BY sync_date DESC LIMIT ?i OFFSET ?i",
            $per_page,
            $offset,
        ));

        $total = $this->count($type, $status);
        $pages = (int) ceil($total / $per_page);

        return [
            'items' => $items,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'per_page' => $per_page,
        ];
    }

    /**
     * Delete log rows older than $keepDays, except the last completed run of
     * each sync type and the last completed *full* run of each.
     *
     * The batched syncs read those rows to decide between a full and an
     * incremental cycle (hotelinfo, priceinfo, hotel_facilities), and the
     * exchange rates read their last update from here. The old trim kept the
     * newest 100 rows whatever they were; cron jobs called by URL write one
     * row per run (about 900 a day), so 100 rows was the last 2-3 hours, the
     * "last full run" rows were deleted every night, and the next tick started
     * a full cycle again.
     *
     * @return int Number of rows deleted
     */
    public function prune(int $keepDays = 14): int
    {
        $keep = $this->lastRunIds();

        if ($keep === []) {
            return TypeCoerce::toInt(db_query(
                'DELETE FROM ?:novoton_sync_log WHERE sync_date < DATE_SUB(NOW(), INTERVAL ?i DAY)',
                max(1, $keepDays),
            ));
        }

        return TypeCoerce::toInt(db_query(
            'DELETE FROM ?:novoton_sync_log WHERE sync_date < DATE_SUB(NOW(), INTERVAL ?i DAY) AND log_id NOT IN (?n)',
            max(1, $keepDays),
            $keep,
        ));
    }

    /**
     * How many rows clear() would delete, for each choice the dashboard
     * offers: 'older_<days>' for each of CLEAR_AGES, and 'all', each with
     * the failed runs kept and without. Counted with clear()'s own condition,
     * so the number the admin is shown is the number deleted.
     *
     * @return array<string, array{keep_failed: int, with_failed: int}>
     */
    public function clearCounts(): array
    {
        $keep = $this->lastRunIds();
        $counts = [];
        foreach ([...self::CLEAR_AGES, null] as $days) {
            $counts[$days === null ? 'all' : 'older_' . $days] = [
                'keep_failed' => TypeCoerce::toInt(db_get_field('SELECT COUNT(*) FROM ?:novoton_sync_log ?p', self::clearWhere($keep, $days, true))),
                'with_failed' => TypeCoerce::toInt(db_get_field('SELECT COUNT(*) FROM ?:novoton_sync_log ?p', self::clearWhere($keep, $days, false))),
            ];
        }

        return $counts;
    }

    /**
     * Delete log rows by hand (the dashboard's "Delete logs…"): those older
     * than $olderThanDays, or every row when it is null. Never each sync
     * type's last finished run nor its last full run, which the batched
     * syncs resume from (prune() keeps them too: without them the syncs
     * start again from the first hotel); never a run that may still be
     * going; and the failed runs, with their error, only when $keepFailed
     * is false.
     *
     * @return int Number of rows deleted
     */
    public function clear(?int $olderThanDays, bool $keepFailed): int
    {
        return TypeCoerce::toInt(db_query(
            'DELETE FROM ?:novoton_sync_log ?p',
            self::clearWhere($this->lastRunIds(), $olderThanDays, $keepFailed),
        ));
    }

    /**
     * The rows nothing deletes: each sync type's last finished run and its
     * last finished full run.
     *
     * @return list<int>
     */
    private function lastRunIds(): array
    {
        return TypeCoerce::toIntList(db_get_fields(
            "SELECT MAX(log_id) FROM ?:novoton_sync_log WHERE status = 'completed' GROUP BY sync_type
             UNION
             SELECT MAX(log_id) FROM ?:novoton_sync_log WHERE status = 'completed'
               AND notes LIKE '%\"sync_type\":\"full\"%' GROUP BY sync_type",
        ));
    }

    /**
     * clear()'s WHERE clause, shared with clearCounts().
     *
     * @param list<int> $keep lastRunIds()
     */
    private static function clearWhere(array $keep, ?int $olderThanDays, bool $keepFailed): string
    {
        $conditions = [
            db_quote("NOT (status = 'running' AND sync_date >= DATE_SUB(NOW(), INTERVAL ?i HOUR))", self::RUNNING_GRACE_HOURS),
        ];
        if ($keep !== []) {
            $conditions[] = db_quote('log_id NOT IN (?n)', $keep);
        }
        if ($olderThanDays !== null) {
            $conditions[] = db_quote('sync_date < DATE_SUB(NOW(), INTERVAL ?i DAY)', max(1, $olderThanDays));
        }
        if ($keepFailed) {
            $conditions[] = "status <> 'failed'";
        }

        return 'WHERE ' . implode(' AND ', $conditions);
    }

    /**
     * Get sync statistics
     * @return array<string, array<string, mixed>>
     */
    public function getStats(int $days = 7): array
    {
        $stats = self::asRowList(db_get_array(
            'SELECT sync_type,
                    COUNT(*) as count,
                    SUM(products_total) as total_processed,
                    SUM(products_updated) as total_updated,
                    SUM(products_failed) as total_failed,
                    AVG(duration_seconds) as avg_duration
             FROM ?:novoton_sync_log
             WHERE sync_date > DATE_SUB(NOW(), INTERVAL ?i DAY)
             GROUP BY sync_type',
            $days,
        ));

        $result = [];
        foreach ($stats as $row) {
            $syncType = TypeCoerce::toString($row['sync_type'] ?? '');
            if ($syncType === '') {
                continue;
            }
            $result[$syncType] = $row;
        }
        return $result;
    }
}
