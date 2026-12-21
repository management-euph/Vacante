<?php
declare(strict_types=1);

// Capturing stub for the procedural email builder (functions/email.php is not
// loaded in unit tests), as CronReportEmailTest declares it: whichever file
// loads first declares it, both record into the same list.
namespace {
    if (!function_exists('fn_novoton_holidays_send_import_report_email')) {
        /**
         * @param array<int, array<string, mixed>> $results
         * @param array<string, mixed> $summary
         */
        function fn_novoton_holidays_send_import_report_email($results, $import_type, $summary, $country = '', $detail_log = ''): bool
        {
            $GLOBALS['__nvt_report_email_calls'][] = [
                'results' => $results,
                'import_type' => $import_type,
                'summary' => $summary,
                'country' => $country,
                'detail_log' => $detail_log,
            ];
            return true;
        }
    }
}

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Cron {
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\NovotonHolidays\Api\Contracts\NovotonApiKitInterface;
    use Tygh\Addons\NovotonHolidays\Cron\AbstractCronCommand;
    use Tygh\Addons\NovotonHolidays\Helpers\SyncLogger;
    use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

    /**
     * One sync-log row per run. A job started from the cron URL or the
     * admin's Run wrote its counts in one row, then the runner wrote its
     * duration in another (resort_list: "79, 0 s" and "0, 1 s"); offers_update
     * wrote two rows per country. Now the job hands its counts to the run's
     * logger and the runner writes the one row (SyncLogger::finish()); from
     * the server crontab, with no logger, the job writes it.
     */
    final class SyncLogRowPerRunTest extends TestCase
    {
        /** @var list<array{query: string, params: list<mixed>}> */
        private array $queries = [];

        protected function setUp(): void
        {
            $GLOBALS['__nvt_report_email_calls'] = [];
            $this->queries = [];
            DbStub::$query = function (string $query, mixed ...$params): int {
                $this->queries[] = ['query' => $query, 'params' => array_values($params)];

                return 41 + count($this->queries);
            };
        }

        protected function tearDown(): void
        {
            DbStub::reset();
        }

        /** @return list<array{query: string, params: list<mixed>}> the sync-log writes so far */
        private function rows(): array
        {
            return array_values(array_filter($this->queries, static fn (array $q): bool => str_contains($q['query'], 'novoton_sync_log')));
        }

        /**
         * The row SyncLogger::logToDatabase() writes, by column.
         *
         * @param array{query: string, params: list<mixed>} $row
         *
         * @return array<string, mixed>
         */
        private static function columns(array $row): array
        {
            preg_match_all('/(\w+) = (\?\w|NOW\(\))/', $row['query'], $m);
            $values = [];
            $i = 0;
            foreach ($m[1] as $n => $column) {
                $values[$column] = $m[2][$n] === 'NOW()' ? 'NOW()' : $row['params'][$i++];
            }

            return $values;
        }

        private static function logger(string $mode): SyncLogger
        {
            $logger = new SyncLogger($mode);
            $logger->setOutputCallback(static function (string $msg): void {});

            return $logger;
        }

        /** A job's own counts, as each job hands them over at its end, run with $logger (null: the server crontab). */
        private function jobLogs(?SyncLogger $logger, string $type, int $updated, int $failed): void
        {
            $command = new RowProbeCommand($this->createStub(NovotonApiKitInterface::class), $logger);
            (new \ReflectionMethod(AbstractCronCommand::class, 'logToSyncTable'))->invoke($command, $type, $updated, $failed);
        }

        public function testARunFromTheCronUrlIsOneRowWithTheJobsCountsAndTheRunsDuration(): void
        {
            $logger = self::logger('resort_list');
            $this->jobLogs($logger, 'resort_list', 79, 2);

            self::assertSame([], $this->rows(), 'the job writes no row of its own');

            $logger->finish(['success' => true, 'stats' => ['added' => 1, 'updated' => 78]]);

            $rows = $this->rows();
            self::assertCount(1, $rows);
            $row = self::columns($rows[0]);
            self::assertSame('resort_list', $row['sync_type']);
            self::assertSame(79, $row['products_updated']);
            self::assertSame(2, $row['products_failed']);
            self::assertSame('completed', $row['status']);
            self::assertSame('', $row['error_message']);
            self::assertIsInt($row['duration_seconds'], 'whole seconds');
            self::assertCount(1, $GLOBALS['__nvt_report_email_calls'], 'its report, once');
        }

        /** A failed run: one row, failed, with why (the activity card prints it under the pill). */
        public function testAFailedRunIsOneFailedRowThatSaysWhy(): void
        {
            $logger = self::logger('offers_update');
            $this->jobLogs($logger, 'offers_update', 3, 1);
            $logger->finish(['success' => false, 'error' => 'Novoton did not answer offers_update for GREECE']);

            $rows = $this->rows();
            self::assertCount(1, $rows);
            $row = self::columns($rows[0]);
            self::assertSame(['offers_update', 3, 1, 'failed', 'Novoton did not answer offers_update for GREECE'], [$row['sync_type'], $row['products_updated'], $row['products_failed'], $row['status'], $row['error_message']]);
            self::assertSame([], $GLOBALS['__nvt_report_email_calls'], 'a failed run sends no report, as before');
        }

        /** The job already running, or only its status asked: no run, so no row and no email (CronRunLog does not count them either). */
        public function testARequestThatWasNoRunLeavesNoRow(): void
        {
            self::logger('hotel_info_batched')->finish(['success' => false, 'busy' => true, 'run' => false, 'error' => 'already running']);
            self::logger('hotel_info_batched')->finish(['success' => true, 'run' => false, 'status' => 'in_progress']);

            self::assertSame([], $this->rows());
            self::assertSame([], $GLOBALS['__nvt_report_email_calls']);
        }

        /**
         * The dashboard shows a run's log from the job's row ("View log"): a
         * failed run, or a request that ran nothing because the job was
         * already running, says why on the log's last line. A run that went
         * well, or only asked for the job's status, prints no such line.
         */
        public function testTheLogOfARunThatDidNotSucceedEndsWithWhy(): void
        {
            $failed = self::logger('offers_update');
            $failed->finish(['success' => false, 'error' => 'Novoton did not answer offers_update for GREECE']);
            self::assertSame(['ERROR: Novoton did not answer offers_update for GREECE'], $failed->getMessages());

            $busy = self::logger('hotel_info_batched');
            $busy->finish(['success' => false, 'busy' => true, 'run' => false, 'error' => "Mode 'hotel_info_batched' is already running."]);
            self::assertSame(["ERROR: Mode 'hotel_info_batched' is already running."], $busy->getMessages());

            $ok = self::logger('resort_list');
            $ok->finish(['success' => true]);
            $status = self::logger('hotel_info_batched');
            $status->finish(['success' => true, 'run' => false, 'status' => 'in_progress']);
            self::assertSame([[], []], [$ok->getMessages(), $status->getMessages()]);

            $failed->finish(['success' => false, 'error' => 'again']);
            self::assertCount(1, $failed->getMessages(), 'a run closed twice says it once');
        }

        /** Closed twice (the runner's catch after a failed write, say): still one row. */
        public function testARunIsClosedOnce(): void
        {
            $logger = self::logger('cleanup');
            $logger->finish(['success' => true]);
            $logger->finish(['success' => false, 'error' => 'again']);

            self::assertCount(1, $this->rows());
            self::assertSame('completed', self::columns($this->rows()[0])['status']);
        }

        /** Errors counted are failed items in a run that completed: the table has no 'completed_with_errors'. */
        public function testARunThatCountedErrorsStillCompleted(): void
        {
            $logger = self::logger('hotelinfo');
            $logger->increment('errors', 3);
            $logger->complete(false);

            $row = self::columns($this->rows()[0]);
            self::assertSame(['completed', 3], [$row['status'], $row['products_failed']]);
        }

        /** From the server crontab there is no runner's logger: the job writes its row, as before. */
        public function testFromTheServerCrontabTheJobWritesItsRow(): void
        {
            $this->jobLogs(null, 'facilities', 5, 1);

            $rows = $this->rows();
            self::assertCount(1, $rows);
            self::assertStringContainsString('INSERT INTO ?:novoton_sync_log ?e', $rows[0]['query']);
            $data = $rows[0]['params'][0];
            self::assertIsArray($data);
            self::assertSame(['facilities', 5, 1, 'completed'], [$data['sync_type'], $data['products_updated'], $data['products_failed'], $data['status']]);
        }

        /** Both runners close the run with finish(), a crash included; the dispatcher marks what was no run. */
        public function testTheRunnersCloseEveryRunWithFinish(): void
        {
            $root = dirname(__DIR__, 3);
            $cron = (string) file_get_contents($root . '/controllers/frontend/novoton_cron.php');
            self::assertStringContainsString('$logger->finish($dispatcher->dispatch($mode, TypeCoerce::toStringMap($_REQUEST)));', $cron);
            self::assertStringContainsString("\$logger->finish(['success' => false, 'error' => \$e->getMessage()]);", $cron);

            $admin = (string) file_get_contents($root . '/controllers/backend/novoton_holidays.php');
            $runJob = substr($admin, (int) strpos($admin, "if (\$mode === 'run_job') {"), 3000);
            self::assertStringContainsString('$logger->finish($dispatcher->dispatch($job, $params));', $runJob);
            self::assertStringContainsString("\$logger->finish(['success' => false, 'error' => \$e->getMessage()]);", $runJob);

            foreach ([$cron, $runJob] as $runner) {
                self::assertStringNotContainsString('->complete(', $runner);
            }

            $dispatcher = (string) file_get_contents($root . '/src/Cron/CronDispatcher.php');
            self::assertMatchesRegularExpression("/'busy' => true,\\s*(\\/\\/[^\\n]*\\n\\s*)*'run' => false,/", $dispatcher);
            self::assertStringContainsString("? ['run' => false] + \$command->execute()", $dispatcher, 'status, reset and debug requests');
        }

        /** offers_update: one row per run, every country in it, and no 'product_import' row beside it. */
        public function testOffersUpdateLogsOnceAPerRun(): void
        {
            $src = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Cron/Commands/OffersUpdateCommand.php');

            self::assertSame(1, substr_count($src, '$this->logToSyncTable('));
            self::assertStringContainsString("\$this->logToSyncTable('offers_update', \$totals['added_to_cart'], count(\$failed));", $src);
            self::assertStringNotContainsString("create('product_import'", $src);
            self::assertStringContainsString("getLastSyncDate('product_import')", $src, 'an old row is still the baseline\'s fallback');

            $execute = substr($src, (int) strpos($src, 'public function execute(): array'));
            $execute = substr($execute, 0, (int) strpos($execute, 'private function checkCountry('));
            self::assertLessThan(strpos($execute, '$this->logToSyncTable('), (int) strpos($execute, 'foreach ($countries as $country) {'), 'after every country');
        }
    }

    /** Minimal concrete command for the protected logToSyncTable seam. */
    final class RowProbeCommand extends AbstractCronCommand
    {
        public static function getModes(): array
        {
            return [];
        }

        public static function getDescription(): string
        {
            return 'test probe';
        }

        public function execute(): array
        {
            return ['success' => true];
        }
    }
}
