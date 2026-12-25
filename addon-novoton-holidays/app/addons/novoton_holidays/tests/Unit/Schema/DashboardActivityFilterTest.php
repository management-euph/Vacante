<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The activity card reads as the jobs card does: each row names its job with
 * its log type under it and says how long it ran in minutes, and a filter by
 * job sits beside Toate / Eșuate (Services\SyncActivityView).
 *
 * Source-text assertions: the controller and templates run inside CS-Cart,
 * which this repository does not ship.
 */
final class DashboardActivityFilterTest extends TestCase
{
    private static function controller(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/controllers/backend/novoton_holidays.php');
    }

    /** The template without Smarty comments, which may quote what the code must not do. */
    private static function card(): string
    {
        $path = dirname(__DIR__, 6) . '/design/backend/templates/addons/novoton_holidays/components/activity.tpl';

        return (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($path));
    }

    /** The filter form, whole. */
    private static function form(): string
    {
        self::assertSame(1, preg_match('/<form class="novoton-activity__filter".*?<\/form>/s', self::card(), $m), 'one filter form');

        return $m[0];
    }

    public function testEachRowNamesItsJobWithItsTypeUnderIt(): void
    {
        $card = self::card();

        self::assertStringContainsString(
            '{if $log.name}' . "\n"
            . '                                    <strong>{$log.name|escape:html}</strong>' . "\n"
            . '                                    <div><code class="travel-cron-job__mode">{$log.code|escape:html}</code></div>' . "\n"
            . '                                {else}' . "\n"
            . '                                    <code>{$log.code|escape:html}</code>' . "\n"
            . '                                {/if}',
            $card,
        );
        self::assertStringContainsString('{$log.duration|escape:html|default:"—"}', $card, 'a run still going shows a dash');
        self::assertStringNotContainsString('duration_seconds', $card, 'the seconds are words now');
        self::assertStringNotContainsString('sync_type', $card);
    }

    /**
     * A plain GET form with its own Show button: choosing in the select
     * changes nothing until then (a page that reloads as a keyboard user
     * arrows through the options is a WCAG 3.2.2 failure).
     */
    public function testTheJobFilterIsAFormWithItsOwnButton(): void
    {
        $form = self::form();

        self::assertStringContainsString('action="{""|fn_url}#novoton-activity" method="get"', $form);
        self::assertStringContainsString('<input type="hidden" name="dispatch" value="novoton_holidays.manage" />', $form);
        self::assertStringContainsString('{if $search.activity}<input type="hidden" name="activity" value="{$search.activity|escape:html}" />{/if}', $form, 'the failed-runs filter stays on');
        self::assertStringContainsString('<label for="novoton-activity-job">{__("novoton_holidays.dash_col_job")}</label>', $form);
        self::assertStringContainsString('<select id="novoton-activity-job" name="job">', $form);
        self::assertStringContainsString('<option value="">{__("novoton_holidays.dash_activity_job_all")}</option>', $form);
        self::assertStringContainsString('<option value="{$_choice.value|escape:html}"{if $_choice.value == $search.job} selected{/if}>{$_choice.label|escape:html}</option>', $form);
        self::assertStringContainsString('<button type="submit" class="btn">{__("novoton_holidays.dash_activity_job_show")}</button>', $form);
        self::assertDoesNotMatchRegularExpression('/onchange|cm-submit|cm-ajax/', $form);
    }

    public function testTheButtonsKeepTheJobChosen(): void
    {
        $card = self::card();

        self::assertStringContainsString('href="{$novoton_activity_links.all|fn_url}#novoton-activity"', $card);
        self::assertStringContainsString('href="{$novoton_activity_links.failed|fn_url}#novoton-activity"', $card);
        self::assertStringNotContainsString('"novoton_holidays.manage?activity=failed"|fn_url', $card);
    }

    /**
     * Folded on load as Cron commands is, with its fold (cron-jobs.js): the
     * heading is the button, the filters and the list are what it hides. A
     * list the admin asked for (a filter, another page) comes unfolded.
     */
    public function testTheCardIsFoldedUntilItsListIsAskedFor(): void
    {
        $card = self::card();

        self::assertStringContainsString('{$_open = $search.activity || $search.job || $search.page > 1}', $card);
        self::assertStringContainsString('<section id="novoton-activity" class="travel-cron-card travel-cron-card--flush novoton-activity" aria-labelledby="novoton-activity-title" data-travel-cron-fold>', $card);
        self::assertStringContainsString('aria-expanded="{if $_open}true{else}false{/if}" aria-controls="novoton-activity-tools novoton-activity-list" data-travel-cron-fold-toggle>' . "\n" . '                {include file="addons/travel_core/components/fold_chevron.tpl"}', $card, 'the admin\'s one chevron, straight inside the button that turns it');
        foreach (['<div id="novoton-activity-tools" class="novoton-activity__tools"', '<div id="novoton-activity-list"'] as $part) {
            self::assertStringContainsString($part . ' data-travel-cron-fold-part{if !$_open} hidden{/if}>', $card);
        }

        $line = substr($card, (int) strpos($card, 'travel-cron-commands__summary'), 700);
        self::assertStringContainsString('{if $novoton_activity_failed} &middot; <span class="travel-cron-text--bad">{__("novoton_holidays.dash_activity_runs_failed", ["[n]" => $novoton_activity_failed])}</span>{/if}', $line, 'folded, it still says that runs failed');

        // The filters are a flex box: without this a hidden one would show.
        $less = (string) file_get_contents(dirname(__DIR__, 6) . '/design/backend/css/addons/novoton_holidays/styles.less');
        self::assertMatchesRegularExpression('/\.novoton-activity__tools\[hidden\] \{\s*display: none;/', $less);
    }

    public function testAnEmptyFilteredListSaysSo(): void
    {
        self::assertStringContainsString(
            '{if $search.activity || $search.job}{__("novoton_holidays.dash_activity_none_filtered")}{else}{__("novoton_holidays.dash_activity_none")}{/if}',
            self::card(),
        );
    }

    /** The list, its count buttons and its pages all follow the job chosen; the choices come from one GROUP BY. */
    public function testTheControllerNarrowsEverythingToTheJob(): void
    {
        $src = self::controller();

        self::assertStringContainsString('$log_counts = $syncLogRepo->countsByType();', $src);
        self::assertStringContainsString("\$activity_job = SyncActivityView::selected(RequestCoerce::string(\$_REQUEST, 'job'), \$log_counts);", $src);
        self::assertStringContainsString('$activity_types = SyncActivityView::types($activity_job);', $src);
        self::assertMatchesRegularExpression('/\$syncLogRepo->findPaginated\(\s*max\(1, RequestCoerce::int\(\$_REQUEST, \'page\', 1\)\),\s*max\(1, RequestCoerce::int\(\$_REQUEST, \'items_per_page\', 10\)\),\s*\$activity_types,\s*\$activity_status,\s*\)/', $src);
        self::assertStringContainsString("\$view->assign('recent_syncs', SyncActivityView::rows(TypeCoerce::toRowList(\$activity['items']), \$activity_words));", $src);
        self::assertStringContainsString("'job' => \$activity_job,", $src);
        self::assertStringContainsString("\$syncLogRepo->count(\$activity_types, 'failed')", $src);
        self::assertStringContainsString('$syncLogRepo->count($activity_types))', $src);
        self::assertStringContainsString("\$view->assign('novoton_activity_jobs', SyncActivityView::choices(\$log_counts, \$activity_job, \$activity_words));", $src);
        self::assertStringContainsString("\$view->assign('novoton_activity_links', SyncActivityView::links(\$activity_job));", $src);
    }
}
