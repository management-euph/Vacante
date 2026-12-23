<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;

/**
 * The CS-Cart features on the Feature Mappings tabs (docs/packages-features-seo-plan.md
 * §2): the hotel feature settings moved from Settings › Travel Core to a card
 * on the Hotels tab, keeping their values; every tab lists all the features by
 * CS-Cart group and chooses no group of its own; each row names the style and
 * the group of its feature, with a link that edits it in Products › Features,
 * and says when another detail uses it too or its style cannot hold it; each
 * tab has its number of details to check; and "Apply" says what it writes.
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
        self::assertStringContainsString('$checks = FeatureMappingChecks::load($lang);', $controller);
        self::assertStringContainsString('FeatureDashboardView::build($repo, $checks, $aliasCounts, $registered, ', $controller);

        $settings = SourceCode::code(self::addonPath('src/Services/HotelFeatureSettings.php'));
        self::assertStringContainsString('self::save(self::normalize(', $settings, 'only features the store has');
        self::assertStringContainsString('$settings->updateValue($setting, ', $settings, 'the same settings, so nothing is migrated');

        // The dashboard (manage.tpl without feature_type) is its own file
        $page = self::design('views/travel_feature_mappings/components/dashboard.tpl');
        self::assertStringContainsString('{include file="addons/travel_core/views/travel_feature_mappings/components/dashboard.tpl"}', self::design('views/travel_feature_mappings/manage.tpl'));
        self::assertStringContainsString('<section class="travel-fm-details" id="hotel_features" aria-labelledby="fmh_title">', $page);
        self::assertStringContainsString('{"travel_feature_mappings.update_features"|fn_url}', $page);
        self::assertStringContainsString('name="hotel_features[features][`$row.type`]"', $page);
        self::assertStringContainsString('{include file="addons/travel_core/components/feature_attention.tpl" lines=$hotel_card.attention choose_href="#hotel_features" alias_gaps=$alias_gaps type_labels=$type_labels}', $page);
        self::assertStringContainsString('<a href="{$choose_href}">{__("travel_core.fm_attention_choose_feature")}', self::design('components/feature_attention.tpl'), '"Choose feature" opens the card');
    }

    public function testEveryTabListsEveryFeatureByItsCsCartGroup(): void
    {
        $circuits = SourceCode::code(self::addonPath('controllers/backend/travel_circuit_features.php'));
        self::assertStringContainsString('$checks = FeatureMappingChecks::load(TypeCoerce::toString(DESCR_SL));', $circuits);
        self::assertStringContainsString("\$view->assign('circuit_page', CircuitFeaturesPageView::build(\$checks));", $circuits);

        $lists = ['optgroups=$hotel_card.optgroups', 'optgroups=$cp.optgroups', 'optgroups=$pp.optgroups'];
        foreach (self::TABS as $i => $tab) {
            $page = self::design($tab);
            self::assertStringContainsString('{include file="addons/travel_core/components/feature_select.tpl"', $page, $tab);
            self::assertStringContainsString('choice=$row.choice', $page, $tab);
            self::assertStringContainsString($lists[$i], $page, $tab);
        }
        self::assertStringContainsString('FeatureOptgroups::build($checks->features, $checks->groups)', SourceCode::code(self::addonPath('src/ViewModels/FeatureMappingEditView.php')), 'a value\'s Edit page too');

        $select = self::design('components/feature_select.tpl');
        self::assertStringContainsString('<optgroup label="{$optgroup_name|escape:"html"}" data-travel-fg-in="{$optgroup_in|escape:"html"}">', $select);
        self::assertStringContainsString('{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>', $select, 'name and id, as Products › Features shows them');
        self::assertStringContainsString('{if $choice.gone}<div class="travel-fm-flag" data-travel-fg-saved-note><span class="travel-fm-bad">{__("travel_core.fm_feature_missing", ["[id]" => $choice.feature_id])}', $select, 'the flag of a feature that no longer exists');
        self::assertStringContainsString('<a class="travel-fg-edit" href="{"product_features.update?feature_id=`$choice.feature_id`"|fn_url}" target="_blank" rel="noopener noreferrer"', $select, 'its style and group are changed in Products › Features');
        self::assertStringContainsString('aria-label="{__("edit")}: {$label}"', $select, 'each row\'s Edit has its own name for a screen reader');
    }

    /**
     * A feature another tab uses can't be chosen. The one saved in the row
     * can, whoever else uses it: a browser leaves a disabled option out of
     * the form, and Save would then unmap the row.
     */
    public function testAFeatureUsedElsewhereIsClosedButNeverTheSavedOne(): void
    {
        $select = self::design('components/feature_select.tpl');

        self::assertStringContainsString('{if $choice.feature_id == $feature_id} selected="selected"{elseif $used && $used.blocked} disabled="disabled"{/if}', $select);
        self::assertSame(1, substr_count($select, 'disabled="disabled"'));
        self::assertStringContainsString('{if $used} data-travel-fg-used="{$used.text|escape:"html"}" data-travel-fg-uses="{$used.count}"{/if}', $select);
        self::assertStringContainsString('{if $choice.values} data-travel-fg-values="{$choice.values|escape:"html"}"{/if}', $select, 'JSON: its quotes must not end the attribute');
    }

    /** Beside each tab's name, from the checks its own page shows. */
    public function testEachTabHasItsNumberOfDetailsToCheck(): void
    {
        $tabs = self::design('views/travel_feature_mappings/tabs.tpl');
        self::assertStringContainsString('{if $tab_count > 0} <span class="travel-fm-tabs__count"', $tabs, 'nothing to check, no number');
        foreach (['hotels' => 'travel_feature_mappings.manage', 'circuits' => 'travel_circuit_features.manage', 'packages' => 'travel_circuit_features.packages'] as $tab => $dispatch) {
            self::assertStringContainsString("\"{$tab}\" => \"{$dispatch}\"", $tabs);
        }

        self::assertStringContainsString("['fm_tab_counts' => FeatureTabView::counts(\$checks, \$aliasCounts)]", SourceCode::code(self::addonPath('controllers/backend/travel_feature_mappings.php')), 'on the dashboard and on a detail\'s list');
        self::assertStringContainsString("\$view->assign('fm_tab_counts', FeatureTabView::counts(\$checks, FeatureMapper::getRepository()->getAliasCountsBySource()));", SourceCode::code(self::addonPath('controllers/backend/travel_circuit_features.php')));
    }

    /** "Apply" is a form of its own beside Save: it says what the saved choices write, and is off while they write nothing. */
    public function testApplySaysWhatItWritesAndSkips(): void
    {
        foreach (['views/travel_circuit_features/manage.tpl' => '$cp', 'views/travel_circuit_features/packages.tpl' => '$pp'] as $tab => $page) {
            $template = self::design($tab);
            self::assertStringContainsString("{include file=\"addons/travel_core/components/feature_attention.tpl\" lines={$page}.attention}", $template, $tab);
            self::assertStringContainsString("data-travel-fg-apply=\"{{$page}.apply.count}\"", $template, $tab);
            self::assertStringContainsString("{include file=\"addons/travel_core/components/feature_apply_check.tpl\" apply={$page}.apply}", $template, $tab);
            self::assertStringContainsString("{if {$page}.apply.count <= 0} disabled=\"disabled\"{/if}", $template, $tab);
            self::assertSame(1, substr_count($template, '{include file="addons/travel_core/components/feature_need.tpl"}'), $tab . ': the style each detail needs');
        }
        self::assertStringContainsString('data-travel-fg-save-first hidden>{__("travel_core.fga_save_first")}</span>', self::design('components/feature_apply_check.tpl'));
    }

    /** A group decides nothing on this page, so no tab chooses, posts or keeps one. */
    public function testNoTabChoosesAGroup(): void
    {
        foreach (self::TABS as $tab) {
            $page = self::design($tab);
            self::assertStringNotContainsString('group_id', $page, $tab);
            self::assertSame(1, substr_count($page, '{include file="addons/travel_core/components/feature_form_foot.tpl"}'), $tab . ': one Save');
        }

        $func = SourceCode::code(self::addonPath('func.php'));
        $heal = substr($func, (int) strpos($func, 'function fn_travel_core_ensure_schema('));
        self::assertStringContainsString("fn_set_storage_data('travel_core_hotel_features', '');", substr($heal, 0, (int) strpos($heal, "\n}\n")), 'the group the Hotels tab kept is deleted');
    }

    public function testSaveSaysWhatIsNotSavedYet(): void
    {
        $foot = self::design('components/feature_form_foot.tpl');

        self::assertStringContainsString('<span class="travel-fg-unsaved" data-travel-fg-unsaved hidden>', $foot, 'hidden until a choice changes');
        self::assertStringContainsString('<button type="button" class="btn" data-travel-fg-undo>{__("travel_core.fg_undo")}</button>', $foot);
        self::assertStringContainsString('<button type="submit" class="btn btn-primary">{__("save")}</button>', $foot);
        self::assertStringContainsString('{include file="addons/travel_core/components/feature_form_texts.tpl"}', $foot);

        $texts = self::design('components/feature_form_texts.tpl');
        self::assertStringContainsString('{script src="js/addons/travel_core/feature-mapping-form.js"}', $texts);
        $edit = self::design('views/travel_feature_mappings/edit.tpl');
        self::assertStringContainsString('{include file="addons/travel_core/components/feature_form_texts.tpl"}', $edit, 'the list of a value\'s Edit page follows its choice too');
        self::assertStringNotContainsString('feature_form_foot.tpl', $edit, 'that page has a Save of its own');
        self::assertStringContainsString("if (document.getElementById('cscart_feature_id').value !== String(featureId)) {", $edit, 'a slow answer for another feature never fills the list of values');
    }

    public function testTheScriptLooksForWhatTheTemplatesWrite(): void
    {
        $hooks = static function (string $code): array {
            preg_match_all('/\bdata-travel-fg-[a-z-]+/', $code, $found);
            $names = array_values(array_unique($found[0]));
            sort($names);

            return $names;
        };
        $script = $hooks((string) file_get_contents(dirname(__DIR__, 6) . '/js/addons/travel_core/feature-mapping-form.js'));

        self::assertCount(27, $script);
        $templates = '';
        foreach (['components/feature_select.tpl', 'components/feature_form_foot.tpl', 'components/feature_form_texts.tpl', 'components/feature_apply_check.tpl', 'views/travel_circuit_features/manage.tpl', 'views/travel_circuit_features/packages.tpl'] as $template) {
            $templates .= self::design($template);
        }
        self::assertSame($script, $hooks($templates));
    }

    /** The labels built from a style, in both languages: "Style it needs", a feature's own style, and why it cannot hold a detail. */
    public function testEveryBuiltLabelIsSeeded(): void
    {
        /** @var array<string, array<string, string>> $keys */
        $keys = require self::addonPath('lang_keys.php');
        $styles = ['S', 'N', 'E', 'M', 'O', 'T', 'C', 'D', 'other'];

        self::assertStringContainsString('{foreach ["' . implode('", "', $styles) . '"] as $feature_style}', self::design('components/feature_form_texts.tpl'), 'every style the script may name');
        foreach ([...array_map(static fn (string $style): string => 'fmc_type_' . $style, $styles), 'fgu_style_list', 'fgu_style_list_many', 'fgu_style_number', 'fgu_style_checkbox', 'fmp_needs_list', 'fmp_needs_number', 'fmp_needs_checkbox', 'fmc_tab_hotels', 'fmc_tab_circuits', 'fmc_tab_packages'] as $key) {
            self::assertNotSame('', $keys['travel_core.' . $key]['en'] ?? '', $key);
            self::assertNotSame('', $keys['travel_core.' . $key]['ro'] ?? '', $key);
        }
    }
}
