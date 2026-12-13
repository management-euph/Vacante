<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Cron\Commands;

use Tygh\Addons\Eurosite\Providers\EurositePackageModesProvider;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\TravelCore\Services\PackageFeatures;
use Tygh\Addons\TravelCore\Services\PackageSeo;

/**
 * mode `package_routes` — where Eurosite's packages go, the cities they leave
 * from and their departure dates (getPackageNVRoutesRequest) →
 * ?:eurosite_package_routes. Weekly, through `full`.
 *
 * Asked once for plane packages and once for coach ones: the answer does not
 * say how a package travels, so this is how each route learns it. A
 * transport whose call fails keeps its routes from the last run; the run
 * fails only when neither answers.
 */
final class PackageRoutesSyncCommand extends AbstractSyncCommand
{
    /** The transports asked, each on its own. */
    public const array TRANSPORTS = ['plane', 'bus'];

    #[\Override]
    public static function getModes(): array
    {
        return ['package_routes'];
    }

    #[\Override]
    public static function getDescription(): string
    {
        return 'Sync the package routes: destinations, departure cities and dates, for plane and coach (getPackageNVRoutesRequest)';
    }

    #[\Override]
    public function execute(array $params = []): array
    {
        return $this->runLogged('package_routes', function (): array {
            $api = Container::getApi();
            $routes = Container::packageRoutes();
            $now = date('Y-m-d H:i:s');
            $stats = ['total' => 0, 'synced' => 0, 'failed' => 0];
            $errors = [];
            foreach (self::TRANSPORTS as $transport) {
                try {
                    $answer = $api->getPackageRoutes($transport);
                    $written = $routes->replaceTransport($transport, $answer, $now);
                    $stats['total'] += count($answer);
                    $stats['synced'] += $written;
                    $stats[$transport] = $written;
                    $this->output(sprintf('  %s: %d routes', $transport, $written));
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $errors[] = $transport . ': ' . $e->getMessage();
                    $this->output(sprintf('  %s: FAILED, its routes from the last run are kept: %s', $transport, $e->getMessage()));
                }
            }
            // The hotels' package features (Feature Mappings › Packages) and
            // their Packages SEO texts follow the saved routes and the
            // calendar: a hotel whose last departure has passed loses them,
            // even on a night both calls failed (the routes of the last run
            // are kept).
            $this->writePackageFeatures();
            $this->writePackageSeo();
            if ($stats['failed'] === count(self::TRANSPORTS)) {
                throw new \RuntimeException(implode('; ', $errors));
            }

            return $errors === [] ? $stats : $stats + ['error' => implode('; ', $errors)];
        });
    }

    /**
     * Every Eurosite hotel product's package features, from the saved routes
     * (Travel Core's PackageFeatures). A failure is reported, never the
     * job's undoing.
     */
    private function writePackageFeatures(): void
    {
        try {
            $result = (new PackageFeatures())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'));
        } catch (\Throwable $e) {
            $this->output('  package features not written: ' . $e->getMessage());
            fn_log_event('general', 'runtime', ['message' => 'Eurosite: package features failed: ' . $e->getMessage()]);

            return;
        }
        if ($result['written'] > 0 || $result['cleared'] > 0) {
            $this->output(sprintf('  package features written for %d hotel products, cleared for %d', $result['written'], $result['cleared']));
        }
        foreach ($result['notes'] as $line) {
            $this->output('  package features not written: ' . $line);
        }
    }

    /**
     * Every Eurosite hotel product's page title, meta description and
     * keywords from the Packages templates while it has a departure ahead,
     * its Hotels texts back once it has none (Travel Core's PackageSeo). A
     * failure is reported, never the job's undoing.
     */
    private function writePackageSeo(): void
    {
        try {
            $result = (new PackageSeo())->applyProvider(EurositePackageModesProvider::PROVIDER, date('Y-m-d'));
        } catch (\Throwable $e) {
            $this->output('  package SEO texts not written: ' . $e->getMessage());
            fn_log_event('general', 'runtime', ['message' => 'Eurosite: package SEO texts failed: ' . $e->getMessage()]);

            return;
        }
        if ($result['written'] > 0 || $result['reverted'] > 0) {
            $this->output(sprintf('  package SEO texts written for %d hotel products, given back to %d', $result['written'], $result['reverted']));
        }
    }
}
