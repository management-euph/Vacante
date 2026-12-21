<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Cron;

use Tygh\Addons\NovotonHolidays\Exceptions\ApiException;
use Tygh\Addons\NovotonHolidays\Exceptions\SyncException;
use Tygh\Addons\NovotonHolidays\Exceptions\XmlParsingException;
use Tygh\Addons\NovotonHolidays\Services\Container;
use Tygh\Addons\TravelCore\Cron\AbstractCronCommand as BaseCommand;

/**
 * Novoton-specific cron command base.
 *
 * Extends travel_core's shared base with Novoton API injection,
 * SyncLogger integration, granular exception handling, and
 * sync-table / email reporting.
 */
abstract class AbstractCronCommand extends BaseCommand
{
    /**
     * Narrow kit interface so subclasses can only reach the five
     * domain sub-clients (hotels, pricing, availability, reservations,
     * destinations) and can no longer call the deprecated flat
     * NovotonApi facade methods directly.
     */
    protected \Tygh\Addons\NovotonHolidays\Api\Contracts\NovotonApiKitInterface $api;
    /** The runner's (cron URL, admin Run); null from the server crontab. */
    protected ?\Tygh\Addons\NovotonHolidays\Helpers\SyncLogger $logger = null;
    /** @var array<string, mixed> */
    protected array $params = [];

    /**
     * @param array<string, mixed> $params
     */
    public function __construct(
        \Tygh\Addons\NovotonHolidays\Api\Contracts\NovotonApiKitInterface $api,
        ?\Tygh\Addons\NovotonHolidays\Helpers\SyncLogger $logger,
        array $params = [],
    ) {
        parent::__construct();
        $this->api = $api;
        $this->logger = $logger;
        $this->params = $params;

        // Wire SyncLogger as the output callback for the base class.
        // Forward the optional newline flag so prompt-style output (partial
        // line + completion marker) renders correctly in CLI/web contexts.
        if ($this->logger !== null) {
            $this->setOutputCallback(
                fn (string $msg, bool $addNewline = true) => $this->logger->output($msg, $addNewline),
            );
        }
    }

    protected function getParam(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    /**
     * @param array<string, mixed> $stats
     */
    protected function logComplete(string $mode, array $stats = []): void
    {
        fn_log_event('novoton_holidays', 'cron_complete', [
            'timestamp' => time(),
            'mode' => $mode,
            'stats' => $stats,
            'duration' => $this->getDuration(),
        ]);
    }

    /**
     * The job's counts for this run's sync-log row: one row per run. Started
     * from the cron URL or the admin's Run, the runner's SyncLogger writes
     * that row when the run ends (finish()), with these counts, the run's
     * duration and how it ended; the job only hands them over. From the
     * server crontab (no logger) the job writes the row itself, as $type.
     */
    protected function logToSyncTable(string $type, int $updated, int $failed = 0): void
    {
        $logger = $this->logger;
        if ($logger !== null) {
            $logger->increment('updated', $updated);
            $logger->increment('failed', $failed);

            return;
        }

        $syncRepo = Container::getInstance()->syncLogRepository();
        $syncRepo->create($type, [
            'updated' => $updated,
            'failed' => $failed,
            'duration' => (int) $this->getDuration(),
            'status' => 'completed',
        ]);
    }

    /**
     * Email the admin report for this run, carrying the full collected run
     * log (the same lines the cron prints) as the email's Details section.
     * Marks the logger so the controller's completion email is not sent a
     * second time for the same run.
     *
     * @param array<string, mixed> $stats
     * @param string $context Country/scope shown in the email's Country row
     *                        (empty = "ALL")
     */
    protected function sendReport(string $type, array $stats, string $context = ''): void
    {
        $detailLog = '';
        if ($this->logger !== null) {
            $detailLog = implode("\n", $this->logger->getMessages());
            $this->logger->markEmailSent();
        }

        fn_novoton_holidays_send_import_report_email([], $type, $stats, $context, $detailLog);
    }

    /**
     * Novoton-specific error handling with granular exception types.
     *
     * Overrides the base class to distinguish SyncException, ApiException,
     * and XmlParsingException for richer error messages.
     */
    #[\Override]
    protected function trySyncItem(callable $work, string $context, array &$errors): bool
    {
        try {
            $work();
            return true;
        } catch (SyncException $e) {
            $errors[] = $e->getMessage();
        } catch (ApiException $e) {
            $errors[] = "API error for {$context} (HTTP {$e->getHttpCode()}): " . $e->getMessage();
        } catch (XmlParsingException $e) {
            $errors[] = "XML parsing error for {$context}: " . $e->getMessage();
        } catch (\Throwable $e) {
            $errors[] = "Unexpected error for {$context}: " . $e->getMessage();
        }
        return false;
    }
}
