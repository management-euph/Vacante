<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The activity card's "Delete logs…": a dialog that says how many rows its
 * choice deletes, then a POST to novoton_holidays.delete_logs, which CS-Cart
 * checks with the security_hash and which takes only the dialog's own
 * choices (SyncLogRepository::clear() keeps what the syncs resume from).
 *
 * Source-text assertions: the controller and templates run inside CS-Cart,
 * which this repository does not ship.
 */
final class DashboardLogsClearTest extends TestCase
{
    private static function addon(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function controller(): string
    {
        return (string) file_get_contents(self::addon() . '/controllers/backend/novoton_holidays.php');
    }

    /** The template without Smarty comments, which may quote what the code must not do. */
    private static function card(): string
    {
        $path = dirname(__DIR__, 6) . '/design/backend/templates/addons/novoton_holidays/components/activity.tpl';

        return (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($path));
    }

    /** @return string the delete_logs handler's body */
    private static function handler(): string
    {
        $src = self::controller();
        $start = strpos($src, "if (\$mode === 'delete_logs') {");
        self::assertIsInt($start, 'no delete_logs handler');
        $end = strpos($src, "\n    }\n", $start);
        self::assertIsInt($end);

        return substr($src, $start, $end - $start);
    }

    public function testItDeletesOnlyOnAPost(): void
    {
        $src = self::controller();
        $post = strpos($src, "if (\$_SERVER['REQUEST_METHOD'] === 'POST') {");
        $handler = strpos($src, "if (\$mode === 'delete_logs') {");
        self::assertIsInt($post);
        self::assertIsInt($handler);
        $postEnds = strpos($src, "\n}\n", $post);
        self::assertIsInt($postEnds);

        self::assertGreaterThan($post, $handler);
        self::assertLessThan($postEnds, $handler, 'delete_logs must sit inside the POST block: a GET must not delete');
    }

    /** Only the dialog's choices: "all", or "older" with one of its ages; anything else deletes nothing. */
    public function testItTakesOnlyTheDialogsChoices(): void
    {
        $body = self::handler();

        self::assertStringContainsString("fn_check_permissions('manage_catalog', 'update', 'admin')", $body);
        self::assertStringContainsString("if (\$scope === 'all') {\n            \$older_than = null;", $body);
        self::assertStringContainsString("\$scope === 'older' && in_array(\$days, \\Tygh\\Addons\\NovotonHolidays\\Repository\\SyncLogRepository::CLEAR_AGES, true)", $body);
        self::assertMatchesRegularExpression("/\\} else \\{\\s*fn_set_notification\\('E'[^;]*dash_logs_clear_invalid[^;]*;\\s*return \\[CONTROLLER_STATUS_REDIRECT, 'novoton_holidays\\.manage'\\];/", $body);
        self::assertStringContainsString("->clear(\$older_than, RequestCoerce::string(\$_REQUEST, 'keep_failed') === 'Y')", $body);
        self::assertStringContainsString("'novoton_holidays.dash_logs_cleared', ['[n]' => \$deleted]", $body, 'says how many rows went');
        self::assertStringContainsString('DestinationPicker::plurals(', $body, 'in the right plural');
    }

    public function testThePermissionSchemaKnowsTheAction(): void
    {
        $schema = [];
        require self::addon() . '/schemas/permissions/admin.post.php';
        self::assertSame(['permissions' => 'manage_catalog'], $schema['novoton_holidays']['modes']['delete_logs'] ?? null, 'as the dashboard itself');
    }

    /**
     * The dashboard hands the dialog its words only when the log has rows,
     * counted over the whole log: it deletes from every job's rows, whichever
     * job the card is showing.
     */
    public function testTheDashboardHandsTheDialogItsWords(): void
    {
        $src = self::controller();
        self::assertStringContainsString('$log_total = TypeCoerce::toInt(array_sum($log_counts));', $src);
        self::assertMatchesRegularExpression('/if \(\$log_total > 0\) \{\s*\$view->assign\(\'novoton_logs_clear\', \\\\Tygh\\\\Addons\\\\NovotonHolidays\\\\Services\\\\SyncLogClearView::build\(\s*\$syncLogRepo->clearCounts\(\),\s*\$log_total,/', $src);
    }

    public function testTheDialogPostsWithTheSecurityHash(): void
    {
        $card = self::card();

        // The card's one form that posts (the job filter beside it is a GET form).
        preg_match_all('/<form\b[^>]*method="post"[^>]*>.*?<\/form>/s', $card, $forms);
        self::assertCount(1, $forms[0]);
        self::assertSame(2, substr_count($card, '<form '), 'the dialog and the job filter');
        $form = $forms[0][0];
        self::assertStringContainsString('<form action="{""|fn_url}" method="post"', $form);
        self::assertStringContainsString('<input type="hidden" name="dispatch" value="novoton_holidays.delete_logs" />', $form);
        self::assertStringContainsString('<input type="hidden" name="security_hash" value="{$security_hash}" />', $form);
        self::assertStringContainsString('<input type="radio" name="scope" value="older" checked />', $form);
        self::assertStringContainsString('<input type="radio" name="scope" value="all" />', $form);
        self::assertStringContainsString('<select name="days"', $form);
        self::assertStringContainsString('<option value="{$_age.days}"{if $_age@first} selected{/if}>{$_age.label|escape:html}</option>', $form);
        self::assertStringContainsString('<input type="checkbox" name="keep_failed" value="Y" checked />', $form, 'failed runs kept unless unticked');
        self::assertStringContainsString('data-novoton-logs-clear-submit{if !$novoton_logs_clear.initial.n} disabled{/if}', $form);
    }

    /**
     * The button and its dialog show only when the log has rows; the dialog
     * sits outside the pagination container the pager redraws, and carries
     * every choice's words for the script.
     */
    public function testTheDialogSitsOutsideThePagerAndCarriesItsWords(): void
    {
        $card = self::card();

        self::assertStringContainsString('{if $novoton_logs_clear}' . "\n" . '                <button type="button" class="btn novoton-activity__clear" aria-haspopup="dialog" aria-controls="novoton-logs-clear" data-novoton-logs-clear-open>{__("novoton_holidays.dash_logs_clear_open")}</button>', $card);
        $dialog = strpos($card, '<dialog id="novoton-logs-clear"');
        $pager = strpos($card, '{include file="common/pagination.tpl"');
        self::assertIsInt($dialog);
        self::assertIsInt($pager);
        self::assertLessThan($pager, $dialog);
        self::assertStringContainsString('data-choices="{$novoton_logs_clear.choices|json_encode|escape:html}"', $card);
        self::assertStringContainsString('aria-labelledby="novoton-logs-clear-title"', $card);
        self::assertStringContainsString('{script src="js/addons/novoton_holidays/sync-log-clear.js"}', $card);
        self::assertFileExists(dirname(__DIR__, 6) . '/js/addons/novoton_holidays/sync-log-clear.js');
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+="/i', $card, 'no inline event handlers');
        self::assertStringNotContainsString('<script', $card, 'no inline script');
    }

    /** Every label the dialog and the handler use exists, in both languages. */
    public function testEveryLabelExists(): void
    {
        /** @var array<string, array<string, string>> $lang */
        $lang = require self::addon() . '/lang_keys.php';
        $src = self::card() . self::handler()
            . (string) file_get_contents(self::addon() . '/src/Services/SyncLogClearView.php');
        preg_match_all('/(?:__\(|\$t\()"?\'?(novoton_holidays\.dash_logs_[a-z_]+)/', $src, $m);

        self::assertGreaterThanOrEqual(15, count(array_unique($m[1])));
        foreach (array_unique($m[1]) as $key) {
            self::assertArrayHasKey($key, $lang, $key);
            self::assertNotSame('', $lang[$key]['en'] ?? '', $key);
            self::assertNotSame('', $lang[$key]['ro'] ?? '', $key);
        }
    }
}
