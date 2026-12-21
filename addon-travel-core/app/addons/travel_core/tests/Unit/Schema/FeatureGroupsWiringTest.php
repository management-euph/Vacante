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
 * group, chosen in a bar that checks the chosen features against it, and tags
 * one outside it on its row, linking to Products › Features.
 */
final class FeatureGroupsWiringTest extends TestCase
{
    /** The Hotels, Circuits and Packages tabs' forms */
    private const array TABS = [
        'views/travel_feature_mappings/components/dashboard.tpl',
        'views/travel_circuit_features/manage.tpl',
        'views/travel_circuit_features/packages.tpl',
    ];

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

    public function testEveryTabListsEveryFeatureByItsGroup(): void
    {
        $circuits = SourceCode::code(self::addonPath('controllers/backend/travel_circuit_features.php'));
        self::assertStringContainsString('$features = FeatureCatalog::features($lang);', $circuits, 'every feature, not only the group\'s');
        self::assertStringContainsString("\$view->assign('circuit_optgroups', FeatureGroupChoice::optgroups(\$features, \$groups, \$groupId));", $circuits);
        self::assertStringContainsString('FeatureGroupChoice::placement($featureId, $features, $groupId)', $circuits);

        $component = 'addons/travel_core/components/feature_select.tpl';
        foreach (self::TABS as $tab) {
            self::assertStringContainsString('{include file="' . $component . '"', self::design($tab), $tab);
        }

        $select = self::design('components/feature_select.tpl');
        self::assertStringContainsString(
            '<optgroup label="{$optgroup_label|escape:"html"}" data-travel-fg-group="{$optgroup.group_id}" data-travel-fg-sort="{$optgroup.sort}"',
            $select,
            'the script puts a group chosen on the page first and the others back in their place',
        );
        self::assertStringContainsString('{elseif $placement == "outside"}', $select);
        self::assertStringContainsString('<span class="travel-fg-tag is-out">', $select, 'a tag on the row, not a red line');
        self::assertStringContainsString('{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>', $select, 'name and id, as Products › Features shows them');
        self::assertStringContainsString('{"product_features.update?feature_id=`$selected`"|fn_url}', $select, 'its group is changed in Products › Features');
    }

    public function testEveryTabChoosesItsGroupInTheBar(): void
    {
        $bar = 'addons/travel_core/components/feature_group_bar.tpl';
        $names = ['hotel_features[group_id]', 'circuit_features[group_id]', 'package_features[group_id]'];
        $summaries = ['summary=$hotel_card.summary', 'summary=$circuit_summary', 'summary=$pp.summary'];
        foreach (self::TABS as $i => $tab) {
            $page = self::design($tab);
            self::assertStringContainsString('{include file="' . $bar . '"', $page, $tab);
            self::assertStringContainsString('name="' . $names[$i] . '"', $page, $tab . ' posts its group as before');
            self::assertStringContainsString($summaries[$i], $page, $tab . ': the check as saved');
            self::assertStringContainsString('<span class="travel-fg-unsaved" data-travel-fg-unsaved hidden>', $page, $tab . ': "Not saved yet" beside Save too');
            self::assertStringNotContainsString('<select name="' . $names[$i] . '"', $page, $tab . ': no second group choice');
        }

        $circuits = SourceCode::code(self::addonPath('controllers/backend/travel_circuit_features.php'));
        self::assertStringContainsString("\$view->assign('circuit_summary', FeatureGroupChoice::summary(\$config['features'], \$features, \$groupId));", $circuits);

        $template = self::design('components/feature_group_bar.tpl');
        self::assertStringContainsString('{script src="js/addons/travel_core/feature-group-bar.js"}', $template);
        self::assertStringContainsString('<button type="submit" class="btn btn-primary">{__("save")}</button>', $template, 'Save in the bar submits the tab\'s form');
    }

    public function testTheScriptReadsOnlyTextsTheBarCarries(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 6) . '/js/addons/travel_core/feature-group-bar.js');
        $template = self::design('components/feature_group_bar.tpl');

        self::assertGreaterThan(0, (int) preg_match_all("/text\\(bar, '([a-z-]+)'\\)/", $script, $plain), 'texts read by name');
        $names = $plain[1];
        self::assertSame(1, preg_match_all("/text\\(bar, total === 1 \\? '([a-z-]+)' : '([a-z-]+)'\\)/", $script, $either));
        $names = array_unique(array_merge($names, $either[1], $either[2]));
        self::assertGreaterThan(15, count($names));
        foreach ($names as $name) {
            self::assertStringContainsString(' data-travel-fg-' . $name . '="', $template, $name);
        }
    }
}
