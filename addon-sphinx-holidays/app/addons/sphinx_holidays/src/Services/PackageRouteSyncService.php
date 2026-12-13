<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;
use Tygh\Addons\SphinxHolidays\Repository\PackageRouteRepository;
use Tygh\Addons\SphinxHolidays\SphinxApi;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\PackageFeatures;
use Tygh\Addons\TravelCore\Services\PackageSeo;

/**
 * Fetches package routes from the Sphinx static API and syncs them into the local DB.
 *
 * Package routes represent flight/bus connections between departure and arrival
 * destinations with available dates and durations.
 *
 * @since 1.3.0
 */
class PackageRouteSyncService extends AbstractSyncService
{
    private const int UPSERT_BATCH_SIZE = 100;
    private const int PER_PAGE = 1000;

    /** @var array<int, string> In-memory cache: destination_id → country_code */
    private array $countryCodeCache = [];

    /** @var array<int, bool> In-memory cache: destination_id → whether it is an area */
    private array $areaCache = [];

    public function __construct(SphinxApi $api)
    {
        parent::__construct($api);
    }

    #[\Override]
    protected function getSyncType(): string
    {
        return 'package_routes';
    }

    /**
     * Run package route sync from static API.
     *
     * @param list<int> $departureIds Optional departure ID filter
     * @param list<int> $destinationIds Optional destination ID filter
     * @return array{success: bool, total: int, synced: int, skipped: int, failed: int, sync_mode: string, duration_ms: int, error: string}
     */
    public function sync(array $departureIds = [], array $destinationIds = []): array
    {
        return $this->runSync(true, [
            'departure_ids' => $departureIds,
            'destination_ids' => $destinationIds,
        ]);
    }

    /**
     * @param array<string, mixed> $stats
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    #[\Override]
    protected function doSync(bool $fullSync, array $stats, array $context): array
    {
        // Package routes use region/resort-level arrival IDs that may not appear
        // in the city-level whitelist. Filter by country code instead.
        $allowedCountryCodes = ConfigProvider::getSelectedCountryCodes();
        if (empty($allowedCountryCodes)) {
            $stats['error'] = 'No sync targets configured. Configure destinations in Sphinx Holidays > Whitelist.';
            $this->output('ERROR: ' . $stats['error']);
            return $stats;
        }

        $this->output('Package route sync starting (filtering by countries: ' . implode(', ', $allowedCountryCodes) . ')...');

        $allRoutes = [];
        $filtered = 0;
        $fromAreas = 0;
        $page = 1;

        while (true) {
            $this->output("Fetching page {$page}...");
            $response = $this->api->getPackageRoutes($page, self::PER_PAGE);

            if ($response === null) {
                $stats['error'] = 'API request failed on page ' . $page;
                break;
            }

            $items = $this->extractItems($response);
            if (empty($items)) {
                break;
            }

            foreach ($items as $raw) {
                $normalized = $this->normalizeRoute(TypeCoerce::toStringMap($raw));
                if ($normalized === null) {
                    $stats['failed'] = TypeCoerce::toInt($stats['failed'] ?? 0) + 1;
                    continue;
                }

                // Filter by country: resolve arrival destination's country code
                $arrivalCountry = $this->resolveCountryCode(TypeCoerce::toInt($normalized['arrival_id']));
                if ($arrivalCountry === '' || !in_array($arrivalCountry, $allowedCountryCodes, true)) {
                    $filtered++;
                    continue;
                }

                // A route from a county or a country is its cities' routes
                // put together: only a city is a place to leave from.
                if ($this->isArea(TypeCoerce::toInt($normalized['departure_id']))) {
                    $fromAreas++;
                    continue;
                }

                $allRoutes[] = $normalized;
                $stats['total'] = TypeCoerce::toInt($stats['total'] ?? 0) + 1;
            }

            if (!$this->hasMorePages($response, $page, self::PER_PAGE, TypeCoerce::toInt($stats['total'] ?? 0) + TypeCoerce::toInt($stats['failed'] ?? 0) + $filtered + $fromAreas)) {
                break;
            }
            $page++;
        }

        // The routes from an area saved by earlier syncs go too.
        $removed = (new PackageRouteRepository())->deleteFromAreas();
        if ($removed > 0) {
            $this->output("Removed {$removed} saved routes that leave from a county or a country.");
        }

        $totalRoutes = TypeCoerce::toInt($stats['total'] ?? 0);
        if (!empty($allRoutes)) {
            $this->output("Upserting {$totalRoutes} routes...");
            $batches = array_chunk($allRoutes, self::UPSERT_BATCH_SIZE);
            foreach ($batches as $batch) {
                $stats['synced'] = TypeCoerce::toInt($stats['synced'] ?? 0) + $this->upsertBatch($batch);
            }
        }

        // The hotels' package features (Feature Mappings › Packages) follow
        // the saved routes and the calendar: a hotel whose last departure has
        // passed loses them, even on a night the API failed.
        $this->writePackageFeatures();
        $this->writePackageSeo();

        $stats['success'] = empty($stats['error']);
        $syncedRoutes = TypeCoerce::toInt($stats['synced'] ?? 0);
        $failedRoutes = TypeCoerce::toInt($stats['failed'] ?? 0);
        $filterMsg = $filtered > 0 ? ", {$filtered} filtered (outside sync targets)" : '';
        $areaMsg = $fromAreas > 0 ? ", {$fromAreas} left out (from a county or a country)" : '';
        $this->output("Package route sync complete: {$syncedRoutes}/{$totalRoutes} synced, {$failedRoutes} failed{$filterMsg}{$areaMsg}.");

        return $stats;
    }

    /**
     * Every Sphinx hotel product's package features, from the saved routes
     * (Travel Core's PackageFeatures). A failure is reported, never the
     * sync's undoing.
     */
    private function writePackageFeatures(): void
    {
        try {
            $result = (new PackageFeatures())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'));
        } catch (\Throwable $e) {
            $this->output('Package features not written: ' . $e->getMessage());
            fn_log_event('general', 'runtime', ['message' => 'Sphinx: package features failed: ' . $e->getMessage()]);

            return;
        }
        if ($result['written'] > 0 || $result['cleared'] > 0) {
            $this->output("Package features written for {$result['written']} hotel products, cleared for {$result['cleared']}.");
        }
        foreach ($result['notes'] as $line) {
            $this->output('Package features not written: ' . $line);
        }
    }

    /**
     * Every Sphinx hotel product's page title, meta description and keywords
     * from the Packages templates while it has a departure ahead, its Hotels
     * texts back once it has none (Travel Core's PackageSeo). A failure is
     * reported, never the sync's undoing.
     */
    private function writePackageSeo(): void
    {
        try {
            $result = (new PackageSeo())->applyProvider(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'));
        } catch (\Throwable $e) {
            $this->output('Package SEO texts not written: ' . $e->getMessage());
            fn_log_event('general', 'runtime', ['message' => 'Sphinx: package SEO texts failed: ' . $e->getMessage()]);

            return;
        }
        if ($result['written'] > 0 || $result['reverted'] > 0) {
            $this->output("Package SEO texts written for {$result['written']} hotel products, given back to {$result['reverted']}.");
        }
    }

    /**
     * Normalize a raw API route into DB columns.
     * @param array<string, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function normalizeRoute(array $raw): ?array
    {
        $departure = TypeCoerce::toStringMap($raw['departure'] ?? []);
        $arrival = TypeCoerce::toStringMap($raw['arrival'] ?? []);

        $departureId = TypeCoerce::toInt($departure['id'] ?? 0);
        $arrivalId = TypeCoerce::toInt($arrival['id'] ?? 0);
        if ($departureId <= 0 || $arrivalId <= 0) {
            return null;
        }

        $transportType = strtolower(TypeCoerce::toString($raw['type'] ?? 'flight'));
        if (!in_array($transportType, ['flight', 'bus'], true)) {
            $transportType = 'flight';
        }

        $dates = $raw['dates'] ?? [];
        if (!is_array($dates)) {
            $dates = [];
        }

        return [
            'transport_type' => $transportType,
            'departure_id' => $departureId,
            'departure_name' => TypeCoerce::toString($departure['name'] ?? ''),
            'departure_iata' => TypeCoerce::toString($departure['iata_code'] ?? '') ?: null,
            'arrival_id' => $arrivalId,
            'arrival_name' => TypeCoerce::toString($arrival['name'] ?? ''),
            'arrival_iata' => TypeCoerce::toString($arrival['iata_code'] ?? '') ?: null,
            'available_dates' => json_encode($dates),
            'duration' => TypeCoerce::toInt($raw['duration'] ?? 0),
            'last_synced_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Resolve a destination ID to its country code via the sphinx_destinations table.
     * Results are cached in memory (package routes have a small set of unique arrival IDs).
     */
    private function resolveCountryCode(int $destinationId): string
    {
        if (!isset($this->countryCodeCache[$destinationId])) {
            $repo = new PackageRouteRepository();
            $this->countryCodeCache[$destinationId] = $repo->getCountryCodeForDestination($destinationId);
        }
        return $this->countryCodeCache[$destinationId];
    }

    /**
     * Whether a route's departure is an area (a county, a country), not a
     * city. Cached in memory: the routes leave from a few dozen places.
     */
    private function isArea(int $destinationId): bool
    {
        return $this->areaCache[$destinationId] ??= (new PackageRouteRepository())->isArea($destinationId);
    }

    /**
     * Upsert routes using the unique key (transport_type, departure_id, arrival_id, duration).
     * @param list<array<string, mixed>> $batch
     */
    private function upsertBatch(array $batch): int
    {
        $repo = new PackageRouteRepository();
        $affected = 0;
        foreach ($batch as $row) {
            $repo->upsert($row);
            $affected++;
        }
        return $affected;
    }
}
