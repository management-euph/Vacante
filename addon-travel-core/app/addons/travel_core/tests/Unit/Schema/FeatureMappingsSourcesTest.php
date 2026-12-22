<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The Sources column once rendered one "," pill per row: Smarty 5 passes
 * the piped value as the modifier's FIRST argument, so {$x|explode:","}
 * ran explode($x, ","). The pages now get the providers pre-grouped
 * (FeatureMappingsView) instead of exploding a GROUP_CONCAT.
 */
final class FeatureMappingsSourcesTest extends TestCase
{
    /** The Hotels tab: manage.tpl (one detail's values) and its dashboard. */
    private static function template(): string
    {
        $dir = dirname(__DIR__, 3) . '/../../../design/backend/templates/addons/travel_core/views/travel_feature_mappings/';
        $tpl = file_get_contents($dir . 'manage.tpl');
        $dashboard = file_get_contents($dir . 'components/dashboard.tpl');
        self::assertIsString($tpl);
        self::assertIsString($dashboard);

        return $tpl . "\n" . $dashboard;
    }

    public function testNoModifierTakesTheDelimiterAsItsArgument(): void
    {
        self::assertStringNotContainsString('|explode:","', self::template());
    }

    public function testSourcesAreListedPerProvider(): void
    {
        $tpl = self::template();

        // Dashboard: one chip per provider; list: each provider's values.
        self::assertStringContainsString('from=$row.providers', $tpl);
        self::assertStringContainsString('$m.provider_values[$chip.provider]', $tpl);
    }

    public function testDashboardListsAliasGaps(): void
    {
        self::assertStringContainsString('$alias_gaps', self::template());

        $page = file_get_contents(dirname(__DIR__, 3) . '/src/ViewModels/FeatureDashboardView.php');
        self::assertIsString($page);
        self::assertStringContainsString("'alias_gaps' => AliasCoverage::gaps(\$aliasCounts),", $page);
    }
}
