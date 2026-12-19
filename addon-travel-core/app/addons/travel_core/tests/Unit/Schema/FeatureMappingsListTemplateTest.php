<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;

/**
 * Feature Mappings › one hotel detail's values. Its old bulk buttons posted
 * dispatch_extra, which nothing read: Activate, Deactivate and Delete did
 * nothing. Every action now posts bulk_action (and select_all=Y for every
 * value the filters match) from js/addons/travel_core/feature-mappings.js.
 * A fixed list says that its values stay, and its page has no Delete.
 */
final class FeatureMappingsListTemplateTest extends TestCase
{
    private static function repo(string $path): string
    {
        $text = file_get_contents(dirname(__DIR__, 6) . '/' . $path);
        self::assertIsString($text, $path);

        return $text;
    }

    public function testTheControllerReadsWhatThePagePosts(): void
    {
        $controller = SourceCode::code(dirname(__DIR__, 3) . '/controllers/backend/travel_feature_mappings.php');

        self::assertStringNotContainsString('dispatch_extra', $controller);
        // It reads bulk_action, and map_ids[] or select_all: FeatureMapBulkTest
        self::assertStringContainsString('$bulk->applyRequest($_REQUEST, $query)', $controller);

        $script = self::repo('js/addons/travel_core/feature-mappings.js');
        self::assertStringContainsString("add('bulk_action', action);", $script);
        self::assertStringContainsString("add('select_all', 'Y');", $script);
        self::assertStringContainsString("add('map_ids[]', id);", $script);
        self::assertStringNotContainsString('deletable_only', $script, 'every value of a list can be deleted, or none');
    }

    public function testAFixedListSaysItsValuesStayAndHasNoDelete(): void
    {
        $page = self::repo('design/backend/templates/addons/travel_core/views/travel_feature_mappings/manage.tpl');

        self::assertMatchesRegularExpression(
            '~\{if \$fm_list\.fixed\}\s*<div class="travel-fm-note" role="note">.*?__\("travel_core\.fml_fixed_title".*?__\("travel_core\.fml_fixed_text"\)~s',
            $page,
        );
        self::assertStringContainsString('{if $fm_list.can_delete}{__("travel_core.fml_hint")}{else}{__("travel_core.fml_hint_no_delete")}{/if}', $page);

        // Delete, and its dialog, only where values can be deleted (FeatureMapBulk::canDelete)
        self::assertSame(1, substr_count($page, 'data-ca-fm-delete'), 'one Delete button');
        self::assertMatchesRegularExpression('~\{if \$fm_list\.can_delete\}\s*<span class="travel-fm-bar__fill"></span>\s*<button type="button" class="travel-fm-btn travel-fm-btn--danger" data-ca-fm-delete hidden>~', $page);
        self::assertSame(1, substr_count($page, '<dialog'), 'one dialog');
        self::assertMatchesRegularExpression('~\{if \$fm_list\.can_delete\}\s*<dialog class="travel-fm-dialog" data-ca-fm-dialog~', $page, 'Delete asks first');
        self::assertStringContainsString('{script src="js/addons/travel_core/feature-mappings.js"}', $page);
        self::assertStringNotContainsString('<script>', $page);
    }

    public function testTheDialogSaysAValueAProviderStillSendsComesBack(): void
    {
        $page = self::repo('design/backend/templates/addons/travel_core/views/travel_feature_mappings/manage.tpl');

        // Only a list that grows from what providers send has Delete: their
        // provider values go too, a value a provider still sends comes back
        // at its next sync, and the CS-Cart variants stay.
        self::assertMatchesRegularExpression(
            '~<ul class="travel-fm-dialog__list">\s*<li data-ca-fm-aliases.*?</li>\s*<li data-ca-fm-one="\{__\("travel_core\.fml_del_dynamic_one"\).*?</li>\s*<li>.*?fml_del_variants.*?fml_del_final.*?</li>\s*</ul>~s',
            $page,
        );
    }
}
