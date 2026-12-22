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
 * CS-Cart group and chooses no group of its own, and each row names the group
 * its feature is in, with a link that edits it in Products › Features.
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
        self::assertStringContainsString('self::save(self::normalize(', $settings, 'only features the store has');
        self::assertStringContainsString('$settings->updateValue($setting, ', $settings, 'the same settings, so nothing is migrated');

        // The dashboard (manage.tpl without feature_type) is its own file
        $page = self::design('views/travel_feature_mappings/components/dashboard.tpl');
        self::assertStringContainsString('{include file="addons/travel_core/views/travel_feature_mappings/components/dashboard.tpl"}', self::design('views/travel_feature_mappings/manage.tpl'));
        self::assertStringContainsString('<section class="travel-fm-details" id="hotel_features" aria-labelledby="fmh_title">', $page);
        self::assertStringContainsString('{"travel_feature_mappings.update_features"|fn_url}', $page);
        self::assertStringContainsString('name="hotel_features[features][`$row.type`]"', $page);
        self::assertStringContainsString('<a href="#hotel_features">{__("travel_core.fm_attention_choose_feature")}', $page, '"Choose feature" opens the card');
        self::assertStringNotContainsString('selected_section=general"|fn_url}">{__("travel_core.fm_attention_choose_feature")', $page, 'not the settings any more');
    }

    public function testEveryTabListsEveryFeatureByItsCsCartGroup(): void
    {
        $circuits = SourceCode::code(self::addonPath('controllers/backend/travel_circuit_features.php'));
        self::assertStringContainsString('$features = FeatureCatalog::features($lang);', $circuits, 'every feature');
        self::assertStringContainsString("\$view->assign('circuit_optgroups', FeatureOptgroups::build(\$features, FeatureCatalog::groups(\$lang)));", $circuits);
        self::assertStringContainsString('$missing[$field] = FeatureOptgroups::isMissing($featureId, $features);', $circuits);
        self::assertStringContainsString("\$view->assign('circuit_missing', \$missing);", $circuits);

        $missing = ['missing=$row.missing', 'missing=$circuit_missing.$field', 'missing=$row.missing'];
        foreach (self::TABS as $i => $tab) {
            $page = self::design($tab);
            self::assertStringContainsString('{include file="addons/travel_core/components/feature_select.tpl"', $page, $tab);
            self::assertStringContainsString($missing[$i], $page, $tab . ': a deleted feature is flagged');
        }

        $select = self::design('components/feature_select.tpl');
        self::assertStringContainsString('<optgroup label="{$optgroup_name|escape:"html"}" data-travel-fg-in="{$optgroup_in|escape:"html"}">', $select);
        self::assertStringContainsString('{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>', $select, 'name and id, as Products › Features shows them');
        self::assertMatchesRegularExpression('/\{if \$missing\}\s*<div class="travel-fm-flag" data-travel-fg-saved-note><span class="travel-fm-bad">\{__\("travel_core\.fm_feature_missing", \["\[id\]" => \$selected\]\)\}/', $select, 'the flag of a feature that no longer exists');
        self::assertStringContainsString('<a class="travel-fg-edit" href="{"product_features.update?feature_id=`$selected`"|fn_url}" target="_blank" rel="noopener noreferrer"', $select, 'its group is changed in Products › Features');
        self::assertStringContainsString('aria-label="{__("edit")}: {$label}"', $select, 'each row\'s Edit has its own name for a screen reader');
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
        self::assertStringContainsString('{script src="js/addons/travel_core/feature-mapping-form.js"}', $foot);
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

        self::assertCount(10, $script);
        self::assertSame($script, $hooks(self::design('components/feature_select.tpl') . self::design('components/feature_form_foot.tpl')));
    }
}
