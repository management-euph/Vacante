<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;

/**
 * Feature Mappings › Packages (docs/packages-features-seo-plan.md §3): the
 * tab saves which feature each package fact goes to, and "Apply to all
 * hotels with packages" writes them with CS-Cart's progress bar. Its labels
 * are built from the fact's name, so each one is checked here.
 */
final class PackageFeaturesTabWiringTest extends TestCase
{
    private static function addon(string $path): string
    {
        return dirname(__DIR__, 3) . '/' . $path;
    }

    private static function template(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 6) . '/design/backend/templates/addons/travel_core/views/travel_circuit_features/packages.tpl');
    }

    public function testTheControllerSavesAndApplies(): void
    {
        $controller = SourceCode::code(self::addon('controllers/backend/travel_circuit_features.php'));

        self::assertStringContainsString("if (\$mode === 'update_packages') {", $controller);
        self::assertStringContainsString("PackageFeatureConfig::save(is_array(\$_REQUEST['package_features'] ?? null) ? \$_REQUEST['package_features'] : []);", $controller);
        self::assertStringContainsString("if (\$mode === 'apply_packages') {", $controller);
        self::assertStringContainsString('return fn_travel_core_run_long_task(', $controller, 'with the progress bar');
        self::assertStringContainsString("->applyAll(date('Y-m-d'))", $controller);
        self::assertStringContainsString("in_array(\$mode, ['update_packages', 'apply_packages'], true) ? 'travel_circuit_features.packages'", $controller, 'back to the Packages tab');
        self::assertStringContainsString("\$view->assign('package_page', PackageFeaturesPageView::load(TypeCoerce::toString(DESCR_SL)));", $controller);
    }

    public function testTheTabPostsToItsOwnModes(): void
    {
        $template = self::template();

        self::assertStringContainsString('<form action="{"travel_circuit_features.update_packages"|fn_url}" method="post"', $template);
        self::assertStringContainsString('<form action="{"travel_circuit_features.apply_packages"|fn_url}" method="post"', $template);
        self::assertSame(2, substr_count($template, '<input type="hidden" name="security_hash" value="{$security_hash}">'));
        self::assertStringContainsString('class="btn cm-confirm cm-comet"', $template, 'asks first, then shows the progress bar');
        self::assertStringContainsString('name="package_features[features][`$field`]"', $template);
        self::assertStringContainsString('name="package_features[values][transport][{$code}]"', $template);
        self::assertStringContainsString('name="package_features[values][month][{$month}]"', $template);
        self::assertStringNotContainsString('onclick=', $template);
        self::assertStringNotContainsString('style="', $template);
    }

    /** The labels made from a fact's name, a needed style or a hotel detail exist in both languages. */
    public function testEveryBuiltLabelIsSeeded(): void
    {
        /** @var array<string, array<string, string>> $keys */
        $keys = require self::addon('lang_keys.php');
        $template = self::template();

        $built = [];
        foreach (PackageFeatureConfig::FIELDS as $field) {
            $built[] = 'travel_core.fmp_field_' . $field;
            $built[] = 'travel_core.fmp_rule_' . $field;
        }
        foreach (['checkbox', 'number', 'list'] as $needs) {
            $built[] = 'travel_core.fmp_needs_' . $needs;
        }
        foreach (array_keys(HotelFeatureSettings::FIELDS) as $detail) {
            $built[] = 'travel_core.fmh_field_' . $detail;
        }
        foreach ($built as $key) {
            self::assertNotSame('', $keys[$key]['en'] ?? '', $key);
            self::assertNotSame('', $keys[$key]['ro'] ?? '', $key);
        }

        foreach (['__("travel_core.fmp_field_`$field`")', '__("travel_core.fmp_rule_`$field`")', '__("travel_core.fmp_needs_`$needs`")', '__("travel_core.fmh_field_`$hotel_detail`")'] as $label) {
            self::assertStringContainsString($label, $template, 'the label the checks above stand for');
        }
    }
}
