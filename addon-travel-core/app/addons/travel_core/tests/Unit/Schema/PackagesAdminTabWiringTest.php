<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The hotel product's read-only "Packages" tab in the admin
 * (docs/packages-features-seo-plan.md §5): the product page asks the hotel's
 * supplier for its package routes only for a product that is no circuit,
 * draws the tab only when that supplier lists them, and shows the page
 * without it when anything fails.
 */
final class PackagesAdminTabWiringTest extends TestCase
{
    private static function addon(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    private static function repo(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 6) . '/' . $path);
    }

    public function testTheProductPageAsksTheHotelsSupplier(): void
    {
        $controller = self::addon('controllers/backend/products.post.php');

        $circuit = (int) strpos($controller, '$circuit = TravelProviderRegistry::resolveCircuit($productId, $productCode);');
        $packages = (int) strpos($controller, 'if ($circuit === null) {');
        self::assertGreaterThan(0, $circuit);
        self::assertGreaterThan($circuit, $packages, 'a circuit gets its own tab, not this one');
        self::assertStringContainsString('$owner = TravelProviderRegistry::resolveProductOwner($productId, $productCode);', $controller);
        self::assertStringContainsString("TravelProviderRegistry::packageRoutes(\$owner->providerName, \$owner->hotelId, date('Y-m-d'))", $controller);
        self::assertStringContainsString('if ($owner !== null && $routes !== null) {', $controller, 'no tab when the supplier sells no packages');
        self::assertStringContainsString("Registry::set('navigation.tabs.travel_packages', [", $controller);
        self::assertStringContainsString("\$view->assign('travel_packages_admin', \$packagesAdmin);", $controller);
        self::assertStringContainsString("'Packages admin tab failed: '", $controller, 'a failure only leaves the tab out');
    }

    public function testTheTabDrawsTheRoutes(): void
    {
        $template = self::repo('design/backend/templates/addons/travel_core/hooks/products/tabs_extra.post.tpl');

        self::assertStringContainsString('{if $travel_packages_admin}', $template);
        self::assertStringContainsString('<div id="content_travel_packages" class="cm-hide-save-button {if $selected_section !== "travel_packages"}hidden{/if}">', $template);
        self::assertStringContainsString('<!--content_travel_packages--></div>', $template);
        foreach (['package_admin_readonly_text', 'package_admin_places', 'package_admin_routes', 'package_admin_by_month', 'package_admin_explain'] as $key) {
            self::assertStringContainsString('__("travel_core.' . $key . '"', $template, $key);
        }
    }

    /**
     * "Features written" (§3): the package facts as the routes sync wrote
     * them to the product, with a way to the mapping.
     */
    public function testTheTabShowsTheFeaturesWritten(): void
    {
        $controller = self::addon('controllers/backend/products.post.php');
        $tab = (int) strpos($controller, "\$view->assign('travel_packages_admin', \$packagesAdmin);");
        $features = (int) strpos($controller, "\$view->assign('travel_packages_features', PackageFeaturesWrittenView::load(\$productId, TypeCoerce::toString(DESCR_SL)));");
        self::assertGreaterThan(0, $tab);
        self::assertGreaterThan($tab, $features, 'only with the tab');

        $template = self::repo('design/backend/templates/addons/travel_core/hooks/products/tabs_extra.post.tpl');
        $section = (int) strpos($template, '{foreach $travel_packages_features as $tpf}');
        self::assertGreaterThan((int) strpos($template, '<div id="content_travel_packages"'), $section);
        self::assertLessThan((int) strpos($template, '<!--content_travel_packages--></div>'), $section, 'inside the Packages tab');
        self::assertStringContainsString('{"travel_circuit_features.packages"|fn_url}', $template);
        foreach (['package_admin_features', 'package_admin_values', 'package_admin_no_value', 'package_admin_features_note', 'fmp_col_fact', 'fm_feature_missing'] as $key) {
            self::assertStringContainsString('__("travel_core.' . $key . '"', $template, $key);
        }
    }
}
