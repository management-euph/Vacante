<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageFeatureFacts;

/**
 * Writes the hotels' package features (Feature Mappings › Packages;
 * docs/packages-features-seo-plan.md §3) from each supplier's saved package
 * routes: after its package routes sync, for a hotel product just made, and
 * from the page's "Apply to all hotels with packages".
 *
 * The supplier lists its hotel products with the routes that reach them
 * (PackageFeatureSourceInterface). The facts are made once per set of routes
 * (the hotels of one place share it); the hotels with no departure ahead are
 * cleared together.
 */
final class PackageFeatures
{
    /** Hotel products written between two progress lines. */
    private const int PROGRESS_EVERY = 200;

    /** @var array<string, int> "fact: reason" => how many hotel products */
    private array $reasons = [];

    /**
     * @param PackageFeatureAssigner|null $assigner null: one for the saved mapping
     * @param (\Closure(string): void)|null $progress told each supplier's progress (CS-Cart's progress bar on "Apply")
     */
    public function __construct(private ?PackageFeatureAssigner $assigner = null, private readonly ?\Closure $progress = null)
    {
    }

    /**
     * Every supplier's hotel products ("Apply to all hotels with packages").
     *
     * @param string $today Y-m-d
     *
     * @return array{written: int, cleared: int, notes: list<string>} hotel products written, hotels cleared, why some mapped features were not written
     */
    public function applyAll(string $today): array
    {
        $written = 0;
        $cleared = 0;
        foreach (array_keys(TravelProviderRegistry::packageFeatureProviders()) as $provider) {
            $result = $this->apply($provider, $today, null);
            $written += $result['written'];
            $cleared += $result['cleared'];
        }

        return ['written' => $written, 'cleared' => $cleared, 'notes' => $this->summary()];
    }

    /**
     * One supplier's hotel products, after its package routes sync; or only
     * $productIds (a hotel product just made).
     *
     * @param string $provider the supplier (TravelProviderRegistry's provider name)
     * @param string $today Y-m-d
     * @param list<int>|null $productIds null: all its hotel products
     *
     * @return array{written: int, cleared: int, notes: list<string>} hotel products written, hotels cleared, why some mapped features were not written
     */
    public function applyProvider(string $provider, string $today, ?array $productIds = null): array
    {
        return $this->apply($provider, $today, $productIds) + ['notes' => $this->summary()];
    }

    /**
     * Why mapped features were not written, over every hotel product written
     * by this object: "nights: feature style cannot hold this detail (12 hotels)".
     *
     * @return list<string>
     */
    public function summary(): array
    {
        $lines = [];
        foreach ($this->reasons as $note => $count) {
            $lines[] = $note . ' (' . $count . ($count === 1 ? ' hotel)' : ' hotels)');
        }

        return $lines;
    }

    /**
     * @param list<int>|null $productIds
     *
     * @return array{written: int, cleared: int}
     */
    private function apply(string $provider, string $today, ?array $productIds): array
    {
        $assigner = $this->assigner ??= new PackageFeatureAssigner();
        if ($productIds === [] || $assigner->nothingMapped()) {
            return ['written' => 0, 'cleared' => 0];
        }

        $written = 0;
        $done = 0;
        $idle = [];
        foreach (TravelProviderRegistry::packageProductRoutes($provider, $today, $productIds) as $group) {
            $facts = PackageFeatureFacts::fromRoutes($group['routes'], $today);
            if (!$facts->available) {
                array_push($idle, ...$group['product_ids']);
                continue;
            }
            foreach ($group['product_ids'] as $productId) {
                $written += $assigner->assign($productId, $facts) > 0 ? 1 : 0;
                $this->tally($assigner->report());
                if (++$done % self::PROGRESS_EVERY === 0 && $this->progress !== null) {
                    ($this->progress)($provider . ': ' . $done . ' hotels with packages written');
                }
            }
        }
        $cleared = $assigner->clear($idle);
        if ($this->progress !== null) {
            ($this->progress)($provider . ': ' . $written . ' hotels with packages written, ' . $cleared . ' cleared');
        }

        return ['written' => $written, 'cleared' => $cleared];
    }

    /**
     * @param array<string, string> $report PackageFeatureAssigner::report()
     */
    private function tally(array $report): void
    {
        foreach ($report as $field => $result) {
            if ($result !== PackageFeatureAssigner::REPORT_WRITTEN && $result !== PackageFeatureAssigner::REPORT_CLEARED) {
                $note = $field . ': ' . $result;
                $this->reasons[$note] = ($this->reasons[$note] ?? 0) + 1;
            }
        }
    }
}
