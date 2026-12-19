<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;

/**
 * Feature groups on the Feature Mappings tabs (docs/packages-features-seo-plan.md
 * §2): the hotel feature settings moved from Settings › Travel Core to a card
 * on the Hotels tab, keeping their values; every tab lists the features by its
 * group and flags one outside it, linking to Products › Features.
 */
final class FeatureGroupsWiringTest extends TestCase
{
    private static function addonPath(string $path): string
    {
        return dirname(__DIR__, 3) . '/' . $path;
    }

    private static function design(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 6) . '/design/backend/templates/addons/travel_core/' . $path);
    }

    public function testTheSettingsStayButAreHiddenAndTheHeaderLinksToTheCard(): void
    {
        $xml = simplexml_load_file(self::addonPath('addon.xml'));
        self::assertNotFalse($xml);

        $types = [];
        $defaults = [];
        foreach ($xml->xpath('//settings//items/item[@id]') ?: [] as $item) {
            $types[(string) $item['id']] = (string) $item->type;
            $defaults[(string) $item['id']] = (string) $item->default_value;
        }

        foreach (HotelFeatureSettings::FIELDS as $setting) {
            self::assertSame('hidden', $types[$setting] ?? null, $setting . ' keeps its value and its readers, off the settings page');
            self::assertSame('0', $defaults[$setting], $setting);
        }
        self::assertSame('template', $types['feature_mapping_header'] ?? null);
        self::assertSame('feature_mapping_link.tpl', $defaults['feature_mapping_header']);

        $link = self::design('settings/feature_mapping_link.tpl');
        self::assertStringContainsString('{"travel_feature_mappings.manage"|fn_url}#hotel_features', $link);
        self::assertStringContainsString('__("travel_core.fm_settings_moved")', $link);
    }

    public function testTheHotelsTabSavesTheCard(): void
    {
        $controller = SourceCode::code(self::addonPath('controllers/backend/travel_feature_mappings.php'));

        self::assertStringContainsString("if (\$mode === 'update_features') {", $controller);
        self::assertStringContainsString("HotelFeatureSettings::saveFromRequest(\$_REQUEST['hotel_features'] ?? null, TypeCoerce::toString(DESCR_SL));", $controller);
        self::assertStringContainsString("\$view->assign('hotel_card', HotelFeaturesCardView::load(TypeCoerce::toString(DESCR_SL), \$typeStats));", $controller);

        $settings = SourceCode::code(self::addonPath('src/Services/HotelFeatureSettings.php'));
        self::assertStringContainsString('self::save(self::normalize(', $settings, 'only features and groups the store has');
        self::assertStringContainsString('$settings->updateValue($setting, ', $settings, 'the same settings, so nothing is migrated');

        // The dashboard (manage.tpl without feature_type) is its own file
        $page = self::design('views/travel_feature_mappings/components/dashboard.tpl');
        self::assertStringContainsString('{include file="addons/travel_core/views/travel_feature_mappings/components/dashboard.tpl"}', self::design('views/travel_feature_mappings/manage.tpl'));
        self::assertStringContainsString('<section class="travel-fm-details" id="hotel_features" aria-labelledby="fmh_title">', $page);
        self::assertStringContainsString('{"travel_feature_mappings.update_features"|fn_url}', $page);
        self::assertStringContainsString('name="hotel_features[group_id]"', $page);
        self::assertStringContainsString('name="hotel_features[features][`$row.type`]"', $page);
        self::assertStringContainsString('<a href="#hotel_features">{__("travel_core.fm_attention_choose_feature")}', $page, '"Choose feature" opens the card');
        self::assertStringNotContainsString('selected_section=general"|fn_url}">{__("travel_core.fm_attention_choose_feature")', $page, 'not the settings any more');
    }

    public function testBothTabsListEveryFeatureByTheirGroup(): void
    {
        $circuits = SourceCode::code(self::addonPath('controllers/backend/travel_circuit_features.php'));
        self::assertStringContainsString('$features = FeatureCatalog::features($lang);', $circuits, 'every feature, not only the group\'s');
        self::assertStringContainsString("\$view->assign('circuit_optgroups', FeatureGroupChoice::optgroups(\$features, \$groups, \$groupId));", $circuits);
        self::assertStringContainsString('FeatureGroupChoice::placement($featureId, $features, $groupId)', $circuits);

        $component = 'addons/travel_core/components/feature_select.tpl';
        self::assertStringContainsString('{include file="' . $component . '"', self::design('views/travel_circuit_features/manage.tpl'));
        self::assertStringContainsString('{include file="' . $component . '"', self::design('views/travel_feature_mappings/components/dashboard.tpl'));

        $select = self::design('components/feature_select.tpl');
        self::assertStringContainsString('<optgroup label="{$optgroup_label|escape:"html"}">', $select);
        self::assertStringContainsString('{if $placement == "outside"}', $select);
        self::assertStringContainsString('{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>', $select, 'name and id, as Products › Features shows them');
        self::assertStringContainsString('{"product_features.update?feature_id=`$selected`"|fn_url}', $select, 'its group is changed in Products › Features');
    }
}
