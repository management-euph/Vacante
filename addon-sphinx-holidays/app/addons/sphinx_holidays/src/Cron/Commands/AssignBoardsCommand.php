<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Cron\Commands;

use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Helpers\ValidationHelpers;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Services\TravelCoreConfig;

/**
 * Cron command: assign discovered board/meal types as CS-Cart product features.
 *
 * Reads boards_json from sphinx_hotels (populated by discover_boards mode),
 * resolves canonical codes to CS-Cart feature variants via travel_core FeatureMapper,
 * and assigns them as M-type (multiple checkboxes) product features.
 *
 * Supports batch processing with resume capability:
 * - Processes a configurable number of hotels per cron run
 * - Saves state to a JSON file after each batch
 * - Automatically resumes from where it left off on next run
 * - Respects time limits to avoid PHP timeout
 *
 * Diff-based: adds new board variants, removes stale ones.
 *
 * Each hotel's other details are written with its boards. With a feature
 * that cannot hold the meal plan the job still writes those, then fails
 * with the reason, so that the dashboard shows it.
 *
 * Usage:
 *   php cron.php access_key=KEY mode=assign_boards
 *   php cron.php access_key=KEY mode=assign_boards country=GR
 *   php cron.php access_key=KEY mode=assign_boards max_time=300
 *   php cron.php access_key=KEY mode=assign_boards unlimited=1
 *   php cron.php access_key=KEY mode=assign_boards status=1
 *   php cron.php access_key=KEY mode=assign_boards reset=1
 */
class AssignBoardsCommand extends AbstractSyncCommand
{
    use StatefulCommandTrait;

    /**
     * @return list<string>
     */
    #[\Override]
    public static function getModes(): array
    {
        return ['assign_boards'];
    }

    /** State file name stored in DIR_CACHE */
    private const string STATE_FILE_NAME = 'sphinx_assign_boards_state.json';

    /** Batch configuration */
    private const int DEFAULT_BATCH_SIZE = 100;         // hotels per DB query batch
    private const int DEFAULT_MAX_TIME = 300;            // 5 minutes
    private const int STALE_HOURS = 6;                   // clear abandoned state after 6h

    /** Default state structure */
    private const array DEFAULT_STATE = [
        'status' => 'idle',
        'started_at' => null,
        'last_run_at' => null,
        'total' => 0,
        'processed' => 0,
        'assigned' => 0,
        'errors' => 0,
        'country_code' => '',
        'feature_id' => 0,
    ];

    #[\Override]
    public static function getDescription(): string
    {
        return 'Assign discovered board/meal types as CS-Cart product features (batched with resume)';
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    #[\Override]
    public function execute(array $params = []): array
    {
        // Handle reset
        if (!empty($params['reset'])) {
            $this->clearState();
            $this->output('State cleared. Ready for fresh assignment run.');
            return ['success' => true, 'action' => 'reset'];
        }

        // Handle status check
        if (!empty($params['status'])) {
            return $this->showStatus();
        }

        // The feature chosen for the meal plan on Feature Mappings › Hotels
        $featureId = TravelCoreConfig::getFeatureId('meals');
        if ($featureId <= 0) {
            $problem = 'Meal plan has no CS-Cart feature. Choose it on Feature Mappings › Hotels.';
            $this->output('ERROR: ' . $problem);
            return ['success' => false, 'error' => $problem];
        }

        $problem = '';
        $misfit = HotelFeatureSettings::misfit($featureId);
        if ($misfit === '') {
            $this->output("Using CS-Cart feature ID: {$featureId} for board/meals");
        } else {
            $problem = "Meal plan: feature #{$featureId} {$misfit}. Choose another on Feature Mappings › Hotels.";
            $this->output('ERROR: ' . $problem);
            $this->output("The hotels' other details are still written.");
        }

        // Load existing state
        $state = $this->loadState();

        // Check for in-progress state
        if (ValidationHelpers::toString($state['status'] ?? 'idle') === 'in_progress') {
            $lastFeatureId = ValidationHelpers::toInt($state['feature_id'] ?? 0);
            if ($this->isStale($state)) {
                $this->output('Stale state detected (no activity since ' . ValidationHelpers::toString($state['last_run_at'] ?? '') . '). Clearing and starting fresh.');
                $this->clearState();
            } elseif ($lastFeatureId > 0 && $lastFeatureId !== $featureId) {
                // The hotels already done have no meal plan in this one
                $this->output("The meal plan went to feature #{$lastFeatureId} before. Starting again from the first hotel.");
                $this->clearState();
            } else {
                // Resume
                $sTotal = ValidationHelpers::toInt($state['total'] ?? 0);
                $sProcessed = ValidationHelpers::toInt($state['processed'] ?? 0);
                $pct = $sTotal > 0 ? round($sProcessed / $sTotal * 100, 1) : 0;
                $this->output("Resuming board assignment: {$sProcessed}/{$sTotal} ({$pct}%) done");
                return self::reported($this->processBatch($state, $params, $problem), $problem);
            }
        }

        // Fresh start
        $countryCode = ValidationHelpers::toString($params['country'] ?? '');
        $hotelRepo = Container::getHotelRepository();
        $total = $hotelRepo->countWithBoardsAndProduct($countryCode);

        $this->output('Hotels with boards + products: ' . $total);

        if ($total === 0) {
            $this->output('No hotels to process. Run discover_boards first, then add_products.');
            return self::reported(['success' => true, 'stats' => ['processed' => 0]], $problem);
        }

        // Create initial state
        $state = [
            'status' => 'in_progress',
            'started_at' => date('Y-m-d H:i:s'),
            'last_run_at' => date('Y-m-d H:i:s'),
            'total' => $total,
            'processed' => 0,
            'assigned' => 0,
            'errors' => 0,
            'country_code' => $countryCode,
            'feature_id' => $featureId,
        ];

        $this->saveState($state);
        $this->output("Starting board assignment: {$total} hotels");

        return self::reported($this->processBatch($state, $params, $problem), $problem);
    }

    /**
     * The run's result: a failed one when no meal plan could be written.
     *
     * @param array<string, mixed> $result
     * @param string $problem why none could be, '' when they were
     * @return array<string, mixed>
     */
    private static function reported(array $result, string $problem): array
    {
        return $problem === '' ? $result : ['success' => false, 'error' => $problem] + $result;
    }

    /**
     * Process hotels in batches, respecting time limits.
     * @param array<string, mixed> $state
     * @param array<string, mixed> $params
     * @param string $problem why no meal plan can be written, '' when they are
     * @return array<string, mixed>
     */
    private function processBatch(array $state, array $params, string $problem): array
    {
        $maxTime = max(60, ValidationHelpers::toInt($params['max_time'] ?? self::DEFAULT_MAX_TIME));
        $unlimited = !empty($params['unlimited']);
        $startTime = time();

        $hotelRepo = Container::getHotelRepository();
        $featureAssigner = Container::getFeatureAssigner();

        $offset = ValidationHelpers::toInt($state['processed'] ?? 0);
        $total = ValidationHelpers::toInt($state['total'] ?? 0);
        $processedThisRun = 0;

        while ($offset < $total) {
            // Check time limit
            if (!$unlimited && (time() - $startTime) > $maxTime) {
                $this->output('');
                $this->output("Time limit ({$maxTime}s) reached. Saving state for resume.");
                break;
            }

            // Fetch next batch from DB
            $hotels = $hotelRepo->findWithBoardsAndProduct(
                ValidationHelpers::toString($state['country_code'] ?? ''),
                self::DEFAULT_BATCH_SIZE,
                $offset,
            );

            if (empty($hotels)) {
                // No more hotels — we've reached the end
                $offset = $total;
                break;
            }

            foreach ($hotels as $hotel) {
                // Check time limit within batch
                if (!$unlimited && (time() - $startTime) > $maxTime) {
                    break 2;
                }

                $productId = ValidationHelpers::toInt($hotel['product_id'] ?? 0);

                try {
                    $featureAssigner->assignAll($productId, $hotel);
                    $state['assigned'] = ValidationHelpers::toInt($state['assigned'] ?? 0) + 1;
                } catch (\Throwable $e) {
                    $state['errors'] = ValidationHelpers::toInt($state['errors'] ?? 0) + 1;
                    $sErrors = $state['errors'];
                    if ($sErrors <= 10) {
                        $hotelIdStr = ValidationHelpers::toString($hotel['hotel_id'] ?? '');
                        $this->output("  [ERROR] Hotel {$hotelIdStr}: " . $e->getMessage());
                    }
                }

                $offset++;
                $processedThisRun++;
            }

            // Save state after each batch
            $state['processed'] = $offset;
            $state['last_run_at'] = date('Y-m-d H:i:s');
            $this->saveState($state);

            // Progress output
            if ($offset % 200 === 0) {
                $pct = round($offset / $total * 100, 1);
                $assignedCount = ValidationHelpers::toInt($state['assigned'] ?? 0);
                $this->output("  {$offset}/{$total} ({$pct}%) — {$assignedCount} assigned");
            }
        }

        // Update final state
        $state['processed'] = $offset;
        $state['last_run_at'] = date('Y-m-d H:i:s');
        $this->saveState($state);

        // Check if complete
        if ($offset >= $total) {
            return $this->completeSync($state, $problem);
        }

        // Still in progress
        $remaining = $total - $offset;
        $elapsed = time() - $startTime;
        $this->output("Processed {$processedThisRun} hotels this run ({$elapsed}s).");
        $this->output("Run again to continue ({$remaining} hotels remaining).");

        return [
            'success' => true,
            'status' => 'in_progress',
            'total' => $total,
            'processed' => $offset,
            'remaining' => $remaining,
            'processed_this_run' => $processedThisRun,
            'assigned' => $state['assigned'],
            'errors' => $state['errors'],
        ];
    }

    /**
     * Mark sync as completed, log, and clear state.
     * @param array<string, mixed> $state
     * @param string $problem why no meal plan was written, '' when they were
     * @return array<string, mixed>
     */
    private function completeSync(array $state, string $problem): array
    {
        $durationSeconds = !empty($state['started_at'])
            ? time() - ValidationHelpers::toInt(strtotime(ValidationHelpers::toString($state['started_at'])))
            : 0;

        // Clear FeatureMapper cache
        FeatureMapper::clearCache();

        // Log to sphinx_sync_log
        db_query(
            "INSERT INTO ?:sphinx_sync_log (sync_type, status, items_total, items_synced, items_failed, error_message, sync_mode, duration_ms, started_at, completed_at)
             VALUES ('assign_boards', ?s, ?i, ?i, ?i, ?s, 'full', ?i, ?s, NOW())",
            $problem === '' ? 'completed' : 'failed',
            $state['total'],
            $state['assigned'],
            $state['errors'],
            $problem,
            $durationSeconds * 1000,
            $state['started_at'],
        );

        $processedCount = ValidationHelpers::toInt($state['processed'] ?? 0);
        $assignedCount = ValidationHelpers::toInt($state['assigned'] ?? 0);
        $errorsCount = ValidationHelpers::toInt($state['errors'] ?? 0);

        $this->output('');
        $this->output('Board Assignment Complete:');
        $this->output("  Hotels processed: {$processedCount}");
        $this->output("  Features assigned: {$assignedCount}");
        $this->output("  Errors: {$errorsCount}");
        $this->output('  Duration: ' . $this->formatDuration($durationSeconds));

        $this->clearState();

        return [
            'success' => true,
            'status' => 'completed',
            'stats' => [
                'processed' => $state['processed'],
                'assigned' => $state['assigned'],
                'errors' => $state['errors'],
                'duration_seconds' => $durationSeconds,
            ],
        ];
    }

    /**
     * Show current assignment progress.
     * @return array<string, mixed>
     */
    private function showStatus(): array
    {
        $state = $this->loadState();

        if ($state['status'] === 'idle') {
            $this->output('Board Assignment Status: idle (no assignment in progress)');

            $lastRunRow = TypeCoerce::toStringMap(db_get_row(
                "SELECT * FROM ?:sphinx_sync_log WHERE sync_type = 'assign_boards' ORDER BY started_at DESC LIMIT 1",
            ));
            if (!empty($lastRunRow)) {
                $lastStartedAt = ValidationHelpers::toString($lastRunRow['started_at'] ?? '');
                $lastItemsSynced = ValidationHelpers::toInt($lastRunRow['items_synced'] ?? 0);
                $this->output("  Last run: {$lastStartedAt} — {$lastItemsSynced} features assigned");
            }

            return ['success' => true, 'status' => 'idle'];
        }

        $total = ValidationHelpers::toInt($state['total'] ?? 0);
        $processed = ValidationHelpers::toInt($state['processed'] ?? 0);
        $assigned = ValidationHelpers::toInt($state['assigned'] ?? 0);
        $errors = ValidationHelpers::toInt($state['errors'] ?? 0);
        $status = ValidationHelpers::toString($state['status'] ?? '');
        $startedAt = ValidationHelpers::toString($state['started_at'] ?? '');
        $lastRunAt = ValidationHelpers::toString($state['last_run_at'] ?? '');

        $pct = $total > 0 ? round($processed / $total * 100, 1) : 0;
        $remaining = $total - $processed;

        $this->output('Board Assignment Status:');
        $this->output("  Status: {$status}");
        $this->output("  Progress: {$processed}/{$total} ({$pct}%)");
        $this->output("  Remaining: {$remaining} hotels");
        $this->output("  Assigned: {$assigned}");
        $this->output("  Errors: {$errors}");
        $this->output("  Started: {$startedAt}");
        $this->output("  Last activity: {$lastRunAt}");

        if ($this->isStale($state)) {
            $this->output('  WARNING: State appears stale (no activity for 6+ hours). Run with reset=1 to clear.');
        }

        return ['success' => true, 'status' => $state['status'], 'processed' => $state['processed'], 'total' => $state['total']];
    }
}
