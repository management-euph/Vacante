<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\TravelCore\Cron\RunDuration;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The activity card's rows and its filter by job (components/activity.tpl),
 * read the way the jobs card above it reads.
 *
 * A row used to show its sync_log type ("hotelinfo") and its seconds
 * ("905 s"). Now it shows its job's name with the type under it, as the jobs
 * card shows a job's name with its mode, and how long it ran ("15 min 5 s");
 * and the card can be narrowed to one job's rows.
 *
 * The filter is by job, not by type: a job's rows carry its mode or one of
 * the other types it logs under (CronPlanBuilder::legacyLogTypes(): the
 * batched syncs' own cycle rows, older names), so "Hotel info" lists both
 * hotel_info_batched and hotelinfo rows. A type no job writes (a diagnostic's,
 * an older version's) keeps its code, and is a choice of its own.
 *
 * Pure: the log's rows and counts and a translator in, arrays out.
 */
final class SyncActivityView
{
    /**
     * The filter value a request asked for, as the card uses it: a job's mode
     * (a type the job logs under stands for the job), a type no job writes
     * that the log has rows of, or '' for every row (also for a value the log
     * knows nothing of).
     *
     * @param array<string, int> $counts SyncLogRepository::countsByType()
     */
    public static function selected(string $asked, array $counts): string
    {
        $job = CronPlanBuilder::jobOfLogType($asked);
        if ($job !== '') {
            return $job;
        }

        return ($counts[$asked] ?? 0) > 0 ? $asked : '';
    }

    /**
     * The sync_log types a filter value lists: a job's types, the one type
     * no job writes, or [] (every type) for ''.
     *
     * @return list<string>
     */
    public static function types(string $selected): array
    {
        if ($selected === '') {
            return [];
        }

        return CronPlanBuilder::jobOfLogType($selected) === $selected ? CronPlanBuilder::legacyLogTypes($selected) : [$selected];
    }

    /**
     * The filter's choices, each with its row count: the jobs with rows in
     * the order the jobs card lists them, then the types no job writes, A to
     * Z. The selected job stays a choice after its rows are deleted, so the
     * select still says what the list shows.
     *
     * @param array<string, int> $counts SyncLogRepository::countsByType()
     * @param callable(string, array<string, int|string>): string $t a label with its placeholders filled
     *
     * @return list<array{value: string, label: string}>
     */
    public static function choices(array $counts, string $selected, callable $t): array
    {
        $perJob = [];
        $others = [];
        foreach ($counts as $key => $rows) {
            // A numeric type would come back as an int key.
            $type = TypeCoerce::toString($key);
            $owner = CronPlanBuilder::jobOfLogType($type);
            if ($owner !== '') {
                $perJob[$owner] = ($perJob[$owner] ?? 0) + $rows;
            } elseif ($type !== '') {
                // A row with no type is listed under every job only: the empty value is "All jobs".
                $others[$type] = $rows;
            }
        }
        ksort($others, SORT_STRING);

        $choices = [];
        foreach (CronPlanBuilder::jobs() as $job) {
            $n = $perJob[$job] ?? 0;
            if ($n > 0 || $job === $selected) {
                $choices[] = ['value' => $job, 'label' => $t('novoton_holidays.dash_activity_job_n', ['[job]' => $t(CronPlanBuilder::nameKey($job), []), '[n]' => $n])];
            }
        }
        foreach ($others as $other => $count) {
            if ($count > 0) {
                $value = TypeCoerce::toString($other);
                $choices[] = ['value' => $value, 'label' => $t('novoton_holidays.dash_activity_job_n', ['[job]' => $value, '[n]' => $count])];
            }
        }

        return $choices;
    }

    /**
     * Where the Toate / Eșuate buttons go: each keeps the job chosen.
     *
     * @return array{all: string, failed: string}
     */
    public static function links(string $selected): array
    {
        $job = $selected === '' ? '' : 'job=' . rawurlencode($selected);

        return [
            'all' => 'novoton_holidays.manage' . ($job === '' ? '' : '?' . $job),
            'failed' => 'novoton_holidays.manage?activity=failed' . ($job === '' ? '' : '&' . $job),
        ];
    }

    /**
     * The log's rows as the card prints them: the job's name ('' for a type
     * no job writes) and the row's type, its counts, how it ended, and how
     * long it ran ('' when the row does not say: a run still going).
     *
     * @param list<array<string, mixed>> $rows SyncLogRepository::findPaginated()['items']
     * @param callable(string, array<string, int|string>): string $t a label with its placeholders filled
     *
     * @return list<array{date: string, name: string, code: string, total: int, updated: int, failed: int, status: string, error: string, duration: string}>
     */
    public static function rows(array $rows, callable $t): array
    {
        $out = [];
        foreach ($rows as $row) {
            $code = TypeCoerce::toString($row['sync_type'] ?? '');
            $job = CronPlanBuilder::jobOfLogType($code);
            $seconds = $row['duration_seconds'] ?? null;
            $out[] = [
                'date' => TypeCoerce::toString($row['sync_date'] ?? ''),
                'name' => $job === '' ? '' : $t(CronPlanBuilder::nameKey($job), []),
                'code' => $code,
                'total' => TypeCoerce::toInt($row['products_total'] ?? 0),
                'updated' => TypeCoerce::toInt($row['products_updated'] ?? 0),
                'failed' => TypeCoerce::toInt($row['products_failed'] ?? 0),
                'status' => TypeCoerce::toString($row['status'] ?? ''),
                'error' => TypeCoerce::toString($row['error_message'] ?? ''),
                'duration' => $seconds === null || $seconds === '' ? '' : RunDuration::words(TypeCoerce::toInt($seconds), $t),
            ];
        }

        return $out;
    }
}
