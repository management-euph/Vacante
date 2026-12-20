<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Cron;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Cron\CronStoppedAlert;
use Tygh\Addons\TravelCore\Services\DestinationPicker;

/**
 * Needs attention's one line for a cron that seems to have stopped, on the
 * Novoton, Sphinx and Eurosite dashboards: from three late jobs with no
 * scheduled run since they fell behind.
 */
final class CronStoppedAlertTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    /** When the cron stopped: five days ago. */
    private const int STOPPED = self::NOW - 5 * 86400;

    /**
     * A job's row as CronJobPlan::stages() gives it. Late a day after its
     * last finish; that run came from the server crontab.
     *
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function job(string $mode, string $state, int $at = 0, array $extra = []): array
    {
        return [
            'mode' => $mode,
            'state' => $state,
            'at' => $at,
            'error' => '',
            'recommended' => false,
            'labelled' => true,
            'name_key' => 'x.job_' . $mode,
            'late_since' => $state === 'late' ? $at + 86400 : 0,
            'via' => $at > 0 ? 'cli' : '',
            ...$extra,
        ];
    }

    /**
     * @param list<array<string, mixed>> $jobs
     *
     * @return list<array{jobs: list<array<string, mixed>>}>
     */
    private static function stages(array $jobs): array
    {
        return [['stage' => 'one', 'number' => 1, 'title_key' => '', 'jobs' => $jobs]];
    }

    /**
     * Three jobs late and a weekly one not yet, nothing from the cron since
     * it stopped; $more after them.
     *
     * @param list<array<string, mixed>> $more
     *
     * @return list<array{jobs: list<array<string, mixed>>}>
     */
    private static function stopped(array $more = []): array
    {
        return self::stages([
            self::job('a', 'late', self::STOPPED),
            self::job('b', 'late', self::STOPPED - 3600),
            self::job('c', 'ok', self::STOPPED - 7200),
            self::job('d', 'late', self::STOPPED - 600),
            ...$more,
        ]);
    }

    /** Each label as its key and parameters, to see which was chosen, with what. */
    private static function keys(): \Closure
    {
        return static fn (string $key, array $params): string => $params === [] ? $key : $key . ' ' . json_encode($params, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Travel Core's labels in $lang, plural forms chosen as on the page, the
     * jobs' names from $names.
     *
     * @param array<string, string> $names
     */
    private static function words(string $lang, array $names = []): \Closure
    {
        /** @var array<string, array<string, string>> $labels */
        $labels = require dirname(__DIR__, 3) . '/lang_keys.php';

        return static function (string $key, array $params) use ($labels, $names, $lang): string {
            $text = $names[$key] ?? $labels[$key][$lang] ?? $key;

            return DestinationPicker::plurals(strtr($text, array_map('strval', $params)));
        };
    }

    public function testFromThreeLateJobsOneLineHoldsThem(): void
    {
        $alert = CronStoppedAlert::build(self::stopped(), self::keys());

        self::assertNotNull($alert);
        self::assertSame(3, CronStoppedAlert::FROM_LATE);
        self::assertSame('travel_core.jobs_stopped_title', $alert['title']);
        self::assertSame('travel_core.jobs_stopped_late {"[late]":3}', $alert['sentence']);
        self::assertSame('travel_core.jobs_stopped_show {"[n]":3}', $alert['show']);
        self::assertSame(['a' => 'late', 'b' => 'late', 'd' => 'late'], $alert['folded'], 'the jobs the dashboard leaves out of its own lines');
        self::assertSame(['mode' => 'a', 'kind' => 'late', 'at' => self::STOPPED, 'name' => 'x.job_a'], $alert['jobs'][0]);
        self::assertSame(['a', 'b', 'd'], array_column($alert['jobs'], 'mode'), 'in the order they run');
        self::assertSame(self::STOPPED, $alert['last_run'], "the cron's last finished run");
    }

    public function testTwoLateJobsKeepTheirOwnLines(): void
    {
        self::assertNull(CronStoppedAlert::build(self::stages([
            self::job('a', 'late', self::STOPPED),
            self::job('b', 'late', self::STOPPED),
            self::job('c', 'ok', self::STOPPED),
        ]), self::keys()));
        self::assertNull(CronStoppedAlert::build([], self::keys()));
    }

    /**
     * A run from the cron since the late jobs fell behind: the cron runs,
     * those jobs are more likely missing from the crontab, each with its own line.
     */
    public function testAScheduledRunSinceTheyFellBehindMeansTheCronRuns(): void
    {
        self::assertNull(CronStoppedAlert::build(self::stopped([self::job('e', 'ok', self::NOW - 3600)]), self::keys()));
        self::assertNull(CronStoppedAlert::build(self::stopped([self::job('e', 'ok', self::NOW - 3600, ['via' => 'http'])]), self::keys()), 'a cron URL counts as the crontab does');
        self::assertNull(CronStoppedAlert::build(self::stopped([self::job('e', 'running', self::NOW - 60)]), self::keys()), 'started from the cron a minute ago');
        self::assertNull(CronStoppedAlert::build(self::stopped([self::job('e', 'failed', self::NOW - 60)]), self::keys()), 'a failed run ran all the same');
    }

    public function testARunPressedInTheAdminDoesNotCount(): void
    {
        $alert = CronStoppedAlert::build(self::stopped([self::job('e', 'ok', self::NOW - 3600, ['via' => 'admin'])]), self::keys());

        self::assertNotNull($alert, 'a Run pressed in the admin must not make a stopped cron look alive');
        self::assertSame(self::STOPPED, $alert['last_run'], "nor be the cron's last run");
    }

    /** Late jobs read from the old sync log only: no run from the cron is known, so the line names none. */
    public function testWithNoRunFromTheCronKnownTheLastRunIsLeftOut(): void
    {
        $alert = CronStoppedAlert::build(self::stages([
            self::job('a', 'late', self::STOPPED, ['via' => '']),
            self::job('b', 'late', self::STOPPED, ['via' => '']),
            self::job('d', 'late', self::STOPPED, ['via' => 'admin']),
        ]), self::keys());

        self::assertNotNull($alert);
        self::assertSame(0, $alert['last_run']);
    }

    /** The recommended jobs that never ran join it, first, as JobHealth lists them; the others stay out, as there. */
    public function testTheRecommendedJobsThatNeverRanJoinIt(): void
    {
        $one = CronStoppedAlert::build(self::stopped([
            self::job('p', 'never', 0, ['recommended' => true]),
            self::job('q', 'never'),
        ]), self::keys());

        self::assertNotNull($one);
        self::assertSame('travel_core.jobs_stopped_late_never_one {"[late]":3,"[job]":"x.job_p"}', $one['sentence']);
        self::assertSame(['p', 'a', 'b', 'd'], array_column($one['jobs'], 'mode'));
        self::assertSame('never', $one['folded']['p']);
        self::assertArrayNotHasKey('q', $one['folded'], 'a job that is not recommended starts with "no runs yet" on a new store');
        self::assertSame('travel_core.jobs_stopped_show {"[n]":4}', $one['show']);

        $many = CronStoppedAlert::build(self::stopped([
            self::job('p', 'never', 0, ['recommended' => true]),
            self::job('r', 'never', 0, ['recommended' => true]),
        ]), self::keys());

        self::assertNotNull($many);
        self::assertSame('travel_core.jobs_stopped_late_never_many {"[late]":3,"[never]":2}', $many['sentence']);
    }

    /** A failed or stalled job has its own fix, its Run: its own line. */
    public function testFailedAndStalledJobsKeepTheirOwnLines(): void
    {
        $alert = CronStoppedAlert::build(self::stopped([
            self::job('f', 'failed', self::STOPPED - 100, ['error' => 'API down']),
            self::job('s', 'stalled', self::STOPPED - 50000),
        ]), self::keys());

        self::assertNotNull($alert);
        self::assertSame(['a', 'b', 'd'], array_keys($alert['folded']));
    }

    /** As the jobs card names them: a job the plan has no label for yet by its code. */
    public function testAJobWithoutALabelIsNamedByItsCode(): void
    {
        $alert = CronStoppedAlert::build(self::stopped([self::job('new_mode', 'late', self::STOPPED, ['labelled' => false])]), self::keys());

        self::assertNotNull($alert);
        self::assertSame('new_mode', $alert['jobs'][3]['name']);
    }

    public function testTheWordsInRomanianAndEnglish(): void
    {
        $names = ['x.job_p' => 'Informații prețuri'];
        $alert = CronStoppedAlert::build(self::stopped([self::job('p', 'never', 0, ['recommended' => true])]), self::words('ro', $names));

        self::assertNotNull($alert);
        self::assertSame('Cronul pare oprit:', $alert['title']);
        self::assertSame('3 joburi sunt întârziate, iar Informații prețuri n-a rulat niciodată.', $alert['sentence']);
        self::assertSame('Vezi cele 4 joburi', $alert['show']);
        self::assertSame('Informații prețuri', $alert['jobs'][0]['name']);

        $late = [];
        for ($i = 0; $i < 20; $i++) {
            $late[] = self::job('l' . $i, 'late', self::STOPPED - $i * 60);
        }
        $twenty = CronStoppedAlert::build(self::stages([
            ...$late,
            self::job('p', 'never', 0, ['recommended' => true]),
            self::job('r', 'never', 0, ['recommended' => true]),
        ]), self::words('ro'));

        self::assertNotNull($twenty);
        self::assertSame('20 de joburi sunt întârziate, iar 2 n-au rulat niciodată.', $twenty['sentence']);
        self::assertSame('Vezi cele 22 de joburi', $twenty['show']);

        $english = CronStoppedAlert::build(self::stopped(), self::words('en'));

        self::assertNotNull($english);
        self::assertSame('The cron seems to have stopped:', $english['title']);
        self::assertSame('3 jobs are late.', $english['sentence']);
        self::assertSame('See the 3 jobs', $english['show']);
    }
}
