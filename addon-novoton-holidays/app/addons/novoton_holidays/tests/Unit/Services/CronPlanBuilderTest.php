<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Cron\CronDispatcher;
use Tygh\Addons\NovotonHolidays\Services\CronPlanBuilder;
use Tygh\Addons\TravelCore\Cron\CronJobPlan;

/**
 * The dashboard's scheduled-jobs table: one row per job, in the order the
 * jobs depend on each other, each with a schedule, its last run and its
 * URL / CLI commands.
 */
final class CronPlanBuilderTest extends TestCase
{
    private const string KEY = 'k3y-for-tests';

    private const int NOW = 1_790_000_000;

    private static function builder(string $dirRoot = '/var/www/html'): CronPlanBuilder
    {
        return new CronPlanBuilder('http://shop.example/', self::KEY, $dirRoot);
    }

    /** @return array<string, string> every staged and on-demand mode, as the dispatcher lists them */
    private static function allModes(): array
    {
        $modes = [];
        foreach ([...array_merge(...array_values(CronPlanBuilder::STAGES)), ...CronPlanBuilder::ON_DEMAND, ...CronPlanBuilder::DIAGNOSTIC] as $mode) {
            $modes[$mode] = 'desc ' . $mode;
        }

        return $modes;
    }

    /** @return list<string> */
    private static function flatten(array $stages): array
    {
        $out = [];
        foreach ($stages as $stage) {
            foreach ($stage['jobs'] as $job) {
                $out[] = $job['mode'];
            }
        }

        return $out;
    }

    public function testJobsComeInTheOrderTheyRun(): void
    {
        $stages = self::builder()->stages(self::allModes(), [], [], self::NOW);

        self::assertSame(['reference', 'hotels', 'prices', 'products', 'upkeep'], array_column($stages, 'stage'));
        self::assertSame([1, 2, 3, 4, 5], array_column($stages, 'number'));
        self::assertSame([
            'resort_list', 'list_facilities',
            'hotel_list', 'hotel_info_batched', 'hotel_facilities_batched', 'refresh_images', 'geocode_addresses',
            'sync_priceinfo_batched', 'compute_prices', 'recompute_calendar_prices', 'room_price',
            'add_hotels_as_products', 'complete_products', 'reassign_features', 'backfill_images', 'offers_update',
            'resinfo', 'cleanup',
        ], self::flatten($stages));
    }

    /** The prerequisites the order stands on, stated in the commands themselves. */
    public function testEachJobComesAfterWhatItNeeds(): void
    {
        $order = array_flip(self::flatten(self::builder()->stages(self::allModes(), [], [], self::NOW)));

        foreach ([
            ['hotel_list', 'hotel_info_batched'],
            ['hotel_list', 'sync_priceinfo_batched'],
            ['list_facilities', 'hotel_facilities_batched'],
            ['sync_priceinfo_batched', 'compute_prices'],
            ['room_price', 'add_hotels_as_products'],
            ['add_hotels_as_products', 'offers_update'],
            ['add_hotels_as_products', 'complete_products'],
            ['add_hotels_as_products', 'reassign_features'],
            ['add_hotels_as_products', 'backfill_images'],
        ] as [$first, $then]) {
            self::assertLessThan($order[$then], $order[$first], "{$first} must come before {$then}");
        }
    }

    /** Daily and weekly slots follow the list order, so the times read in the order the jobs run. */
    public function testDailyTimesFollowTheListOrder(): void
    {
        $last = -1;
        foreach (self::flatten(self::builder()->stages(self::allModes(), [], [], self::NOW)) as $mode) {
            [$minute, $hour, $dom] = explode(' ', CronPlanBuilder::cron($mode));
            if (!ctype_digit($minute) || !ctype_digit($hour)) {
                continue; // repeats through the day
            }
            $at = (int) $hour * 60 + (int) $minute;
            self::assertGreaterThan($last, $at, "{$mode} ({$dom}) runs before the job listed above it");
            $last = $at;
        }
    }

    /**
     * Novoton's answers (28 Oct 2026): nothing that calls them starts in
     * their busiest hour, 03:00–04:00; offers_update every 12 hours; resinfo
     * every 15–30 minutes; hotel_list every 3 days; resort_list and
     * list_facilities weekly.
     */
    public function testTheSchedulesFollowNovotonsAnswers(): void
    {
        $noNovotonCalls = ['recompute_calendar_prices', 'compute_prices', 'reassign_features', 'cleanup', 'geocode_addresses'];
        foreach (array_merge(...array_values(CronPlanBuilder::STAGES)) as $mode) {
            [, $hour] = explode(' ', CronPlanBuilder::cron($mode));
            if (in_array('3', explode(',', $hour), true)) {
                self::assertContains($mode, $noNovotonCalls, "{$mode} starts in Novoton's busiest hour");
            }
        }

        self::assertSame('0 5,17 * * *', CronPlanBuilder::cron('offers_update'));
        self::assertSame('*/15 * * * *', CronPlanBuilder::cron('resinfo'));
        self::assertSame('30 1 */3 * *', CronPlanBuilder::cron('hotel_list'));
        self::assertSame('0 1 * * 0', CronPlanBuilder::cron('resort_list'));
        self::assertSame('15 1 * * 0', CronPlanBuilder::cron('list_facilities'));
        self::assertSame('15 2 * * *', CronPlanBuilder::cron('refresh_images'), 'a seventh of the hotels a night: each hotel\'s photos weekly, done before 03:00');
    }

    public function testEveryScheduledJobHasASlot(): void
    {
        foreach (array_merge(...array_values(CronPlanBuilder::STAGES)) as $mode) {
            self::assertNotSame('', CronPlanBuilder::cron($mode), $mode);
            self::assertNotSame('travel_core.jobs_sched_raw', CronPlanBuilder::scheduleWords(CronPlanBuilder::cron($mode))['key'], "{$mode} has no words for its schedule");
        }
    }

    /**
     * Every mode the dispatcher has is on the page — in a stage, on demand,
     * or a diagnostic on purpose. A new command lands on demand until someone
     * schedules it.
     */
    public function testEveryDispatcherModeIsAccountedFor(): void
    {
        $modes = CronDispatcher::getAvailableModes();
        self::assertNotSame([], $modes);

        $b = self::builder();
        $shown = [...self::flatten($b->stages($modes, [], [], self::NOW)), ...array_column($b->onDemandRows($modes, [], self::NOW), 'mode')];

        foreach (array_keys($modes) as $mode) {
            if (in_array($mode, CronPlanBuilder::DIAGNOSTIC, true)) {
                self::assertNotContains($mode, $shown);
                continue;
            }
            self::assertContains($mode, $shown, "mode {$mode} is on neither list");
        }
    }

    public function testAnUnknownModeIsShownOnDemandAndAMissingOneIsSkipped(): void
    {
        $modes = self::allModes();
        unset($modes['geocode_addresses']);
        $modes['brand_new_job'] = 'A new command';

        $b = self::builder();
        self::assertNotContains('geocode_addresses', self::flatten($b->stages($modes, [], [], self::NOW)));
        $onDemand = array_column($b->onDemandRows($modes, [], self::NOW), 'mode');
        self::assertSame([...CronPlanBuilder::ON_DEMAND, 'brand_new_job'], $onDemand);
        $rows = $b->onDemandRows($modes, [], self::NOW);
        self::assertTrue($rows[0]['labelled']);
        self::assertFalse(end($rows)['labelled'], 'a new command has no labels yet: its code and description are shown');
        self::assertSame('A new command', end($rows)['description']);
        self::assertStringNotContainsString('geocode_addresses', $b->crontab($modes, 'cli'));
    }

    public function testAStageWithNoJobsIsDroppedAndTheOthersRenumber(): void
    {
        $modes = self::allModes();
        unset($modes['resort_list'], $modes['list_facilities']);

        $stages = self::builder()->stages($modes, [], [], self::NOW);
        self::assertSame('hotels', $stages[0]['stage']);
        self::assertSame(1, $stages[0]['number']);
    }

    public function testCommandsCarryTheRealKeyAndAnAbsolutePath(): void
    {
        $b = self::builder('/var/www/html/');

        self::assertSame('http://shop.example/index.php?dispatch=novoton_cron.run&access_key=' . self::KEY . '&mode=hotel_list', $b->url('hotel_list'));
        self::assertSame('php /var/www/html/app/addons/novoton_holidays/cron.php access_key=' . self::KEY . ' mode=hotel_list', $b->cli('hotel_list'));
        self::assertSame('php app/addons/novoton_holidays/cron.php access_key=' . self::KEY . ' mode=cleanup', self::builder('')->cli('cleanup'));

        $row = $b->stages(self::allModes(), [], [], self::NOW)[0]['jobs'][0];
        self::assertSame('0 1 * * 0  ' . $b->cli('resort_list'), $row['crontab_line']);
    }

    public function testNoKeyMeansNoCommands(): void
    {
        self::assertFalse((new CronPlanBuilder('http://shop.example', '  '))->hasKey());
        self::assertTrue(self::builder()->hasKey());
    }

    public function testTheCrontabIsCliLinesInRunningOrder(): void
    {
        $text = self::builder()->crontab(self::allModes(), 'cli', '2026-09-24');
        $lines = explode("\n", $text);

        self::assertSame('# Novoton Holidays: scheduled jobs, in the order they run', $lines[0]);
        self::assertSame('# generated 2026-09-24', $lines[1]);
        self::assertSame('# 1. Reference data', $lines[2]);
        self::assertSame('0 1 * * 0  php /var/www/html/app/addons/novoton_holidays/cron.php access_key=' . self::KEY . ' mode=resort_list', $lines[3]);

        $commands = array_values(array_filter($lines, static fn (string $l): bool => !str_starts_with($l, '#')));
        self::assertCount(18, $commands);
        foreach ($commands as $line) {
            self::assertMatchesRegularExpression('/^\S+ \S+ \S+ \S+ \S+  php \//', $line);
        }
        self::assertStringNotContainsString('mode=full', $text, 'full repeats the staged jobs; scheduling both runs them twice');
        self::assertStringNotContainsString('diagnose_', $text);
    }

    /** The URL form is for a cron service: nothing in it runs if pasted into a crontab. */
    public function testTheUrlFormPutsEachTimeAboveItsUrl(): void
    {
        $lines = explode("\n", self::builder()->crontab(self::allModes(), 'url'));

        self::assertContains('# URLs for a cron service: add each one at the time shown', $lines);
        $i = array_search('http://shop.example/index.php?dispatch=novoton_cron.run&access_key=' . self::KEY . '&mode=room_price', $lines, true);
        self::assertIsInt($i);
        self::assertSame('# 0 4 * * *', $lines[$i - 1]);
        foreach ($lines as $line) {
            self::assertTrue(str_starts_with($line, '#') || str_starts_with($line, 'http'), $line);
        }
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function schedules(): iterable
    {
        yield 'every 5 min' => ['*/5 * * * *', 'travel_core.jobs_sched_every_minutes', ['[n]' => '5']];
        yield 'hourly' => ['45 * * * *', 'travel_core.jobs_sched_hourly', ['[minute]' => '45']];
        yield 'every 2 hours' => ['15 */2 * * *', 'travel_core.jobs_sched_every_hours', ['[n]' => '2', '[minute]' => '15']];
        yield 'daily' => ['30 3 * * *', 'travel_core.jobs_sched_daily', ['[time]' => '03:30']];
        yield 'twice a day' => ['0 5,17 * * *', 'travel_core.jobs_sched_twice_daily', ['[time]' => '05:00', '[time2]' => '17:00']];
        yield 'sunday' => ['15 1 * * 0', 'travel_core.jobs_sched_weekly_sun', ['[time]' => '01:15']];
        yield 'every 3 days' => ['0 2 */3 * *', 'travel_core.jobs_sched_every_days', ['[n]' => '3', '[time]' => '02:00']];
        yield 'anything else' => ['0 0 1 1 *', 'travel_core.jobs_sched_raw', ['[cron]' => '0 0 1 1 *']];
        yield 'not cron' => ['nonsense', 'travel_core.jobs_sched_raw', ['[cron]' => 'nonsense']];
    }

    /** @param array<string, string> $params */
    #[DataProvider('schedules')]
    public function testSchedulesReadAsWords(string $cron, string $key, array $params): void
    {
        self::assertSame(['key' => $key, 'params' => $params], CronPlanBuilder::scheduleWords($cron));
    }

    public function testHealthFromTheRunLog(): void
    {
        $n = self::NOW;
        self::assertSame('never', CronPlanBuilder::health('room_price', [], null, $n)['state']);
        self::assertSame('ok', CronPlanBuilder::health('room_price', ['started' => $n - 3600, 'finished' => $n - 3500, 'ok' => true], null, $n)['state']);
        self::assertSame('running', CronPlanBuilder::health('room_price', ['started' => $n - 60, 'finished' => $n - 90000, 'ok' => true], null, $n)['state']);
        self::assertSame('stalled', CronPlanBuilder::health('room_price', ['started' => $n - CronPlanBuilder::STALL_AFTER - 1, 'finished' => 0], null, $n)['state']);

        $failed = CronPlanBuilder::health('room_price', ['started' => $n - 100, 'finished' => $n - 50, 'ok' => false, 'error' => 'API down'], null, $n);
        self::assertSame(['state' => 'failed', 'at' => $n - 50, 'error' => 'API down'], $failed);
    }

    /** "Late" is each job's own interval: 3 hours is late for a 5-minute job and fine for a daily one. */
    public function testLateIsMeasuredAgainstTheJobsOwnInterval(): void
    {
        $record = ['started' => self::NOW - 3 * 3600 - 10, 'finished' => self::NOW - 3 * 3600, 'ok' => true];

        self::assertSame('late', CronPlanBuilder::health('hotel_info_batched', $record, null, self::NOW)['state']);
        self::assertSame('ok', CronPlanBuilder::health('room_price', $record, null, self::NOW)['state']);
        self::assertSame('late', CronPlanBuilder::health('room_price', ['started' => self::NOW - 49 * 3600 - 5, 'finished' => self::NOW - 49 * 3600, 'ok' => true], null, self::NOW)['state']);
        // On-demand jobs have no interval, so they are never late.
        self::assertSame('ok', CronPlanBuilder::health('full', ['started' => 1, 'finished' => 2, 'ok' => true], null, self::NOW)['state']);
    }

    /** Before the run log saw a job, its last sync_log row speaks for it; after, the run log wins. */
    public function testTheSyncLogIsOnlyAFallback(): void
    {
        $legacy = ['at' => self::NOW - 600, 'ok' => false];

        self::assertSame(['state' => 'failed', 'at' => self::NOW - 600, 'error' => ''], CronPlanBuilder::health('room_price', [], $legacy, self::NOW));
        self::assertSame('ok', CronPlanBuilder::health('room_price', [], ['at' => self::NOW - 600, 'ok' => true], self::NOW)['state']);
        self::assertSame('never', CronPlanBuilder::health('room_price', [], ['at' => 0, 'ok' => true], self::NOW)['state']);
        self::assertSame('ok', CronPlanBuilder::health('room_price', ['started' => self::NOW - 20, 'finished' => self::NOW - 10, 'ok' => true], $legacy, self::NOW)['state']);

        self::assertSame(['hotel_info_batched', 'hotelinfo'], CronPlanBuilder::legacyLogTypes('hotel_info_batched'));
        self::assertSame(['room_price'], CronPlanBuilder::legacyLogTypes('room_price'));
    }

    /**
     * Every type a job's rows carry in the sync log leads back to the job, so
     * the activity card names the row and lists it under that job: the
     * batched syncs' own cycle rows, list_facilities from the command line,
     * offers_update's old product_import rows, the full price sync's row
     * (the table's default type). Each type belongs to one job only.
     */
    public function testEveryTypeAJobLogsUnderLeadsBackToIt(): void
    {
        $written = [
            // AbstractBatchedSync's completion rows (getSyncName()).
            'hotelinfo' => 'hotel_info_batched',
            'priceinfo' => 'sync_priceinfo_batched',
            'hotel_facilities' => 'hotel_facilities_batched',
            // DataSyncCommand without the runner's logger.
            'facilities' => 'list_facilities',
            'resort_list' => 'resort_list',
            // Before one row per run.
            'product_import' => 'offers_update',
            'sync_priceinfo' => 'sync_priceinfo_batched',
            // PriceInfoSync::syncAllProducts() inserts no type.
            'hotels' => 'full',
            'add_hotels_as_products' => 'add_hotels_as_products',
            'backfill_descriptions' => 'backfill_descriptions',
        ];
        foreach ($written as $type => $job) {
            self::assertSame($job, CronPlanBuilder::jobOfLogType($type), $type);
            self::assertContains($type, CronPlanBuilder::legacyLogTypes($job), $type);
        }

        // Rows no job of the plan writes keep their own code.
        foreach (['exchange_rates', 'cron_price_update', 'diagnose_features', 'hotellist'] as $type) {
            self::assertSame('', CronPlanBuilder::jobOfLogType($type), $type);
        }

        $owners = [];
        foreach (CronPlanBuilder::jobs() as $job) {
            self::assertContains($job, CronPlanBuilder::legacyLogTypes($job), "{$job}'s own rows are its own");
            foreach (CronPlanBuilder::legacyLogTypes($job) as $type) {
                self::assertArrayNotHasKey($type, $owners, "{$type} belongs to one job");
                $owners[$type] = $job;
            }
        }
    }

    public function testRowsSayWhichExtraActionsAJobHas(): void
    {
        $rows = [];
        foreach (self::builder()->stages(self::allModes(), [], [], self::NOW) as $stage) {
            foreach ($stage['jobs'] as $job) {
                $rows[$job['mode']] = $job;
            }
        }

        self::assertTrue($rows['hotel_info_batched']['recommended']);
        self::assertTrue($rows['hotel_info_batched']['batched']);
        self::assertTrue($rows['geocode_addresses']['has_status']);
        self::assertFalse($rows['geocode_addresses']['batched']);
        self::assertTrue($rows['geocode_addresses']['redo_all'], 'its menu offers "Redo all hotels" (force=1)');
        self::assertFalse($rows['hotel_info_batched']['redo_all'], 'a batched job has "Force full sync" instead');
        self::assertFalse($rows['cleanup']['has_status']);
        self::assertFalse($rows['cleanup']['recommended']);

        $onDemand = self::builder()->onDemandRows(self::allModes(), [], self::NOW);
        self::assertSame('travel_core.jobs_sched_on_demand', $onDemand[0]['schedule_key']);
        self::assertSame('', $onDemand[0]['crontab_line']);
    }

    /**
     * Novoton hands Travel Core's shared plan its job list and its own
     * names: the jobs card reads each row's labels from Novoton's packs.
     */
    public function testTheRowsNameNovotonsOwnLabels(): void
    {
        self::assertInstanceOf(CronJobPlan::class, self::builder());

        $stage = self::builder()->stages(self::allModes(), [], [], self::NOW)[0];
        self::assertSame('novoton_holidays.dash_stage_reference', $stage['title_key']);
        self::assertSame('novoton_holidays.dash_job_resort_list', $stage['jobs'][0]['name_key']);
        self::assertSame('novoton_holidays.dash_job_resort_list_desc', $stage['jobs'][0]['desc_key']);
    }
}
