<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Tests\Support\SourceCode;

/**
 * Feature Mappings › one hotel detail's values. Its old bulk buttons posted
 * dispatch_extra, which nothing read: Activate, Deactivate and Delete did
 * nothing. Every action now posts bulk_action (and select_all=Y for every
 * value the filters match) from js/addons/travel_core/feature-mappings.js,
 * and a fixed list says that its standard values stay.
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
        // It reads bulk_action, map_ids[] or select_all, and deletable_only: FeatureMapBulkTest
        self::assertStringContainsString('$bulk->applyRequest($_REQUEST, $query)', $controller);

        $script = self::repo('js/addons/travel_core/feature-mappings.js');
        self::assertStringContainsString("add('bulk_action', action);", $script);
        self::assertStringContainsString("add('select_all', 'Y');", $script);
        self::assertStringContainsString("add('map_ids[]', id);", $script);
        self::assertStringContainsString("add('deletable_only', 'Y');", $script);
    }

    public function testAFixedListSaysItsStandardValuesStay(): void
    {
        $page = self::repo('design/backend/templates/addons/travel_core/views/travel_feature_mappings/manage.tpl');

        self::assertMatchesRegularExpression(
            '~\{if \$fm_list\.fixed\}\s*<div class="travel-fm-note" role="note">.*?__\("travel_core\.fml_fixed_title".*?__\("travel_core\.fml_fixed_text"\)~s',
            $page,
        );
        self::assertStringContainsString('data-ca-fm-deletable="{if $m.can_delete}Y{else}N{/if}"', $page, 'Delete only for what can be deleted');
        self::assertStringContainsString('data-ca-fm-deletable="{$fm_list.deletable}"', $page);
        self::assertStringContainsString('{if $fm_list.deletable > 0}{__("travel_core.fml_hint")}{else}{__("travel_core.fml_hint_no_delete")}{/if}', $page);
        self::assertStringContainsString('<dialog class="travel-fm-dialog" data-ca-fm-dialog', $page, 'Delete asks first');
        self::assertStringContainsString('{script src="js/addons/travel_core/feature-mappings.js"}', $page);
        self::assertStringNotContainsString('<script>', $page);
    }

    public function testTheDialogSaysWhatHappensToHotels(): void
    {
        $page = self::repo('design/backend/templates/addons/travel_core/views/travel_feature_mappings/manage.tpl');

        // A one-value feature keeps a hotel's value; checkboxes are rewritten
        // from what is still mapped; a dynamic list adds a value back.
        self::assertMatchesRegularExpression(
            '~\{if \$fm_list\.fixed\}.*?fml_del_fixed_one.*?\{if \$fm_list\.one_value\}.*?fml_del_hotels_keep_one.*?\{else\}.*?fml_del_hotels_lose_one.*?\{/if\}\s*\{else\}.*?fml_del_dynamic_one.*?\{/if\}~s',
            $page,
        );
    }
}
