<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Repository;

interface SyncLogRepositoryInterface
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $log_id): ?array;
    /**
     * @return list<array<string, mixed>>
     */
    public function findRecent(int $limit = 20, string $type = ''): array;
    /**
     * @return array<string, mixed>|null
     */
    public function getLastSync(string $type): ?array;
    public function getLastSyncDate(string $type): ?string;
    /**
     * @param array<string, mixed> $data
     */
    public function create(string $type, array $data): int;
    /**
     * @param array<string, mixed> $details
     */
    public function logSync(string $type, int $total, int $updated, int $failed = 0, int $duration = 0, string $status = 'completed', array $details = []): int;
    public function deleteOld(int $days = 30): int;
    /**
     * @param string|list<string> $type one sync type, or a job's types; '' or [] for every type
     */
    public function count(string|array $type = '', string $status = ''): int;
    /**
     * Rows per sync type.
     *
     * @return array<string, int>
     */
    public function countsByType(): array;
    /**
     * @return array<string, array<string, mixed>>
     */
    public function getStats(int $days = 7): array;
    /**
     * @return list<array<string, mixed>>
     */
    public function findByType(string $type, int $limit = 0): array;
    /**
     * @param string|list<string> $type one sync type, or a job's types; '' or [] for every type
     *
     * @return array<string, mixed>
     */
    public function findPaginated(int $page = 1, int $per_page = 10, string|array $type = '', string $status = ''): array;
    /** Delete rows older than $keepDays, keeping each sync type's last completed (and last full) run. */
    public function prune(int $keepDays = 14): int;
    /**
     * How many rows clear() would delete ('older_<days>' and 'all'), keeping the failed runs or not.
     *
     * @return array<string, array{keep_failed: int, with_failed: int}>
     */
    public function clearCounts(): array;
    /** Delete rows by hand: older than $olderThanDays (null: any age), keeping what prune() keeps, runs still going, and the failed runs when asked. */
    public function clear(?int $olderThanDays, bool $keepFailed): int;
}
