<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Cron;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\DestinationPicker;

/**
 * Needs attention's one line for a cron that seems to have stopped, on the
 * providers' dashboards (components/cron_stopped.tpl): "The cron seems to
 * have stopped: 8 jobs are late, and Price information has never run.", the
 * cron's commands as the fix, and the jobs folded under it, each with its
 * own Run.
 *
 * A stopped cron makes job after job late, and a line for each, every one
 * with its own Run, buries the one fix that serves them all. The rule:
 * FROM_LATE or more jobs are late, and no scheduled run (server crontab or
 * cron URL) has started since the first of them fell behind. A Run pressed
 * in the admin does not count, as for CronHealth's "quiet": it must not make
 * a stopped cron look alive. While scheduled runs go on, the late jobs are
 * more likely missing from the crontab, and keep a line each.
 *
 * The jobs it holds are JobHealth::problems()'s late ones and the
 * recommended ones that never ran, in that list's order. The dashboards
 * leave them out of their own lines (`folded`: mode => kind) and print this
 * one where the first of them was.
 *
 * The rule is pure: the jobs' rows in, an array out; the words come from the
 * translator handed in, __() by default.
 */
final class CronStoppedAlert
{
    /** From this many late jobs. */
    public const int FROM_LATE = 3;

    /**
     * @param list<array{jobs: list<array<string, mixed>>}> $stages CronJobPlan::stages()
     * @param null|callable(string, array<string, int|string>): string $t a label with its placeholders filled and its
     *                                                                    plural forms chosen; __() by default
     *
     * @return null|array{title: string, sentence: string, show: string, last_run: int, folded: array<string, string>, jobs: list<array{mode: string, kind: string, at: int, name: string}>}
     */
    public static function build(array $stages, ?callable $t = null): ?array
    {
        $t ??= static fn (string $key, array $params): string => DestinationPicker::plurals(TypeCoerce::toString(__($key, $params)));

        $late = 0;
        $fellBehind = 0;
        $lastScheduled = 0;
        $lastFinished = 0;
        $names = [];
        foreach ($stages as $stage) {
            foreach ($stage['jobs'] as $job) {
                $mode = TypeCoerce::toString($job['mode'] ?? '');
                $state = TypeCoerce::toString($job['state'] ?? '');
                $at = TypeCoerce::toInt($job['at'] ?? 0);
                // As the jobs card names them: a job the plan has no label for yet by its code.
                $names[$mode] = ($job['labelled'] ?? false) === true ? TypeCoerce::toString($job['name_key'] ?? '') : '';
                if ($state === 'late') {
                    $late++;
                    $since = TypeCoerce::toInt($job['late_since'] ?? 0);
                    $fellBehind = $fellBehind === 0 ? $since : min($fellBehind, $since);
                }
                if ($at > 0 && in_array($job['via'] ?? '', ['cli', 'http'], true)) {
                    $lastScheduled = max($lastScheduled, $at);
                    if (in_array($state, ['ok', 'late', 'failed'], true)) {
                        $lastFinished = max($lastFinished, $at);
                    }
                }
            }
        }
        if ($late < self::FROM_LATE || $lastScheduled >= $fellBehind) {
            return null;
        }

        $jobs = [];
        $folded = [];
        $never = [];
        foreach (JobHealth::problems($stages) as $problem) {
            if (!in_array($problem['kind'], ['late', 'never'], true)) {
                continue;
            }
            $key = $names[$problem['mode']] ?? '';
            $name = $key === '' ? $problem['mode'] : $t($key, []);
            $jobs[] = ['mode' => $problem['mode'], 'kind' => $problem['kind'], 'at' => $problem['at'], 'name' => $name];
            $folded[$problem['mode']] = $problem['kind'];
            if ($problem['kind'] === 'never') {
                $never[] = $name;
            }
        }

        $params = ['[late]' => $late];
        $sentence = match (count($never)) {
            0 => $t('travel_core.jobs_stopped_late', $params),
            1 => $t('travel_core.jobs_stopped_late_never_one', $params + ['[job]' => $never[0]]),
            default => $t('travel_core.jobs_stopped_late_never_many', $params + ['[never]' => count($never)]),
        };

        return [
            'title' => $t('travel_core.jobs_stopped_title', []),
            'sentence' => $sentence,
            'show' => $t('travel_core.jobs_stopped_show', ['[n]' => count($jobs)]),
            // When the cron itself last finished a job; 0 when it never did, and the line says nothing.
            'last_run' => $lastFinished,
            'folded' => $folded,
            'jobs' => $jobs,
        ];
    }
}
