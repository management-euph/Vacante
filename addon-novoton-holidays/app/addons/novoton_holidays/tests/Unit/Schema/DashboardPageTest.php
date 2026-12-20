<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The rest of the dashboard: the attention strip, the tools, excluded resorts
 * and the paginated sync activity.
 *
 * Source-text assertions: the templates render inside CS-Cart's Smarty,
 * which this repository does not ship.
 */
final class DashboardPageTest extends TestCase
{
    private static function repo(): string
    {
        return dirname(__DIR__, 6);
    }

    private static function code(string $path): string
    {
        return (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents(self::repo() . '/design/backend/templates/addons/novoton_holidays/' . $path));
    }

    private static function controller(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/controllers/backend/novoton_holidays.php');
    }

    /** The whole <div> a marker opens, the divs inside it included. */
    private static function block(string $tpl, string $open): string
    {
        $start = strpos($tpl, $open);
        self::assertIsInt($start, $open);
        preg_match_all('/<div\b|<\/div>/', $tpl, $m, PREG_OFFSET_CAPTURE, $start);
        $depth = 0;
        foreach ($m[0] as [$tag, $at]) {
            $depth += $tag === '</div>' ? -1 : 1;
            if ($depth === 0) {
                return substr($tpl, $start, $at + 6 - $start);
            }
        }
        self::fail("{$open} does not close");
    }

    /**
     * Two columns once the dashboard is wide enough (Travel Core's
     * travel-cron-layout): Needs attention and the long cards on the left,
     * the short ones beside them, the tiles across both. Narrower, one
     * column, in the order the page always had.
     */
    public function testTheShortCardsSitBesideTheLongOnes(): void
    {
        $tpl = self::code('views/novoton_holidays/manage.tpl');
        self::assertStringContainsString('<div class="novoton-dashboard travel-cron travel-cron--columns">', $tpl);

        $layout = self::block($tpl, '<div class="travel-cron-layout">');
        $side = self::block($layout, '<div class="travel-cron-layout__side">');
        $main = self::block($layout, '<div class="travel-cron-layout__main">');
        self::assertStringNotContainsString('travel-cron-tiles', $layout, 'the tiles stay across the top');
        self::assertLessThan(strpos($layout, $side), (int) strpos($layout, 'travel-cron-card travel-cron-attention'), 'Needs attention first');
        self::assertStringContainsString($side . "\n\n        " . $main, $layout, 'the long cards right after the side column');
        self::assertSame('</div>', trim(substr($layout, (int) strpos($layout, $main) + strlen($main))), 'and nothing after them');

        foreach (['travel-cron-card travel-cron-tools', 'components/destinations_card.tpl', 'components/availability_card.tpl'] as $short) {
            self::assertStringContainsString($short, $side);
        }
        foreach (['components/jobs_card.tpl', 'components/commands_card.tpl', 'components/activity.tpl'] as $long) {
            self::assertStringContainsString($long, $main);
        }
    }

    /** Each attention item carries the one action that fixes it: a Run of its job. */
    public function testEveryAttentionItemRunsItsJob(): void
    {
        $tpl = self::code('views/novoton_holidays/manage.tpl');
        $start = strpos($tpl, '{foreach from=$novoton_attention item=item}');
        self::assertIsInt($start);
        $loop = substr($tpl, $start, (int) strpos($tpl, '{/foreach}', $start) - $start);

        self::assertStringContainsString('travel_core/components/run_job.tpl" run_dispatch="novoton_holidays.run_job" job=$item.mode', $loop);
        foreach (['failed', 'stalled', 'never', 'late'] as $kind) {
            self::assertStringContainsString('$item.kind == "' . $kind . '"', $loop);
        }
        self::assertStringContainsString('{$item.error|escape:html}', $loop);
    }

    /**
     * A cron that seems to have stopped is one line of Needs attention
     * (Travel Core's CronStoppedAlert and components/cron_stopped.tpl), where
     * the first job it holds was: the jobs it holds get no line of their own,
     * and its button opens the commands card.
     */
    public function testAStoppedCronIsOneLineOfNeedsAttention(): void
    {
        $tpl = self::code('views/novoton_holidays/manage.tpl');
        $start = strpos($tpl, '{foreach from=$novoton_attention item=item}');
        self::assertIsInt($start);

        self::assertMatchesRegularExpression(
            '/^\{foreach from=\$novoton_attention item=item\}\s*'
            . '\{if isset\(\$novoton_cron_stopped\.folded\[\$item\.mode\]\) && \$novoton_cron_stopped\.folded\[\$item\.mode\] == \$item\.kind\}\s*'
            . '\{if \$item\.mode == \$novoton_cron_stopped\.jobs\.0\.mode\}\s*'
            . '\{include file="addons\/travel_core\/components\/cron_stopped\.tpl" alert=\$novoton_cron_stopped has_key=\$novoton_cron_has_key commands_id="novoton-crontab" run_dispatch="novoton_holidays\.run_job"\}\s*'
            . '\{\/if\}\s*\{continue\}\s*\{\/if\}/',
            substr($tpl, $start),
        );
        self::assertStringContainsString('card_id="novoton-crontab"', $tpl);
        self::assertStringContainsString("\$view->assign('novoton_cron_stopped', \\Tygh\\Addons\\TravelCore\\Cron\\CronStoppedAlert::build(\$job_stages));", self::controller());
    }

    /** Recompute calendar prices rewrites every hotel: a confirmed POST, never a link. */
    public function testRecomputeCalendarIsAConfirmedPost(): void
    {
        $tpl = self::code('views/novoton_holidays/manage.tpl');

        self::assertStringNotContainsString('"novoton_holidays.recompute_calendar_prices"|fn_url', $tpl);
        self::assertMatchesRegularExpression('/run_job\.tpl" run_dispatch="novoton_holidays\.run_job" job="recompute_calendar_prices"[^}]*confirm=__\(/', $tpl);

        $controller = self::controller();
        $start = strpos($controller, "if (\$mode === 'recompute_calendar_prices') {");
        self::assertIsInt($start);
        $body = substr($controller, $start, 600);
        self::assertStringContainsString("if (\$_SERVER['REQUEST_METHOD'] !== 'POST') {", $body);
    }

    /**
     * The Destinations page is Travel Core's destination picker: resort names
     * come from the API, printed escaped and posted back as the stored name;
     * disabling products is its own form, never nested in (or sent by) Save.
     */
    public function testTheDestinationsPageIsTheSharedPicker(): void
    {
        $tpl = self::code('views/novoton_destinations/manage.tpl');
        self::assertStringContainsString('{include file="addons/travel_core/components/destination_picker.tpl" dest=$novoton_destinations}', $tpl);

        $controller = (string) file_get_contents(dirname(__DIR__, 3) . '/controllers/backend/novoton_destinations.php');
        self::assertStringContainsString("TypeCoerce::toString(fn_url('novoton_destinations.save'))", $controller);
        self::assertStringContainsString("fn_url('novoton_destinations.disable_outside')", $controller);

        $core = dirname(__DIR__, 7) . '/addon-travel-core/design/backend/templates/addons/travel_core/components/';
        $body = (string) file_get_contents($core . 'destination_country_body.tpl');
        self::assertStringContainsString('name="dest[{$_c.key|escape:html}][items][]" value="{$_i.value|escape:html}"{if $_i.selected} checked{/if}', $body);
        self::assertStringContainsString('{$_i.label|escape:html}', $body);
        $country = (string) file_get_contents($core . 'destination_country.tpl');
        self::assertStringContainsString('name="dest[{$_c.key|escape:html}][mode]" value="{$_m.value}"', $country);

        $page = (string) file_get_contents($core . 'destination_picker.tpl');
        $main = strpos($page, 'id="{$_d.id}-dest-form"');
        self::assertIsInt($main);
        $mainEnd = strpos($page, '</form>', $main);
        $disable = strpos($page, '<form action="{$_d.outside_url}"');
        self::assertIsInt($disable);
        self::assertGreaterThan($mainEnd, $disable);
    }

    /** The dashboard shows a summary of the destinations; the choosing happens on their page. */
    public function testTheDashboardSummarisesTheDestinationsWithoutAForm(): void
    {
        $tpl = self::code('views/novoton_holidays/manage.tpl');

        self::assertStringContainsString('{include file="addons/travel_core/components/destinations_card.tpl" card=$novoton_dest_card}', $tpl);
        self::assertStringContainsString("DestinationsPicker::card(\$destinations, \\Tygh\\Addons\\TravelCore\\Helpers\\TypeCoerce::toString(fn_url('novoton_destinations.manage')))", self::controller());
        $picker = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Services/DestinationsPicker.php');
        self::assertStringContainsString("'id' => 'novoton-destinations'", $picker, 'the anchor other pages link to');
        self::assertStringNotContainsString('save_excluded_resorts', $tpl);
        self::assertStringNotContainsString('<form action="{"novoton_destinations', $tpl);
    }

    /** The resort count query: SUM(product_id > 0) is NULL for a resort with no linked hotel. */
    public function testResortCountsTreatUnlinkedHotelsAsZeroProducts(): void
    {
        $repo = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Repository/HotelReportingRepository.php');
        $start = strpos($repo, 'public function getResortCounts(');
        self::assertIsInt($start);
        $body = substr($repo, $start, 900);

        self::assertStringContainsString('SUM(CASE WHEN product_id > 0 THEN 1 ELSE 0 END) AS products', $body);
        self::assertStringContainsString('GROUP BY country, city', $body);
    }

    /** CS-Cart pagination is a pair around the one list, fed by $search with total_items. */
    public function testActivityIsPaginatedTheCsCartWay(): void
    {
        $tpl = self::code('components/activity.tpl');
        preg_match_all('/\{include file="common\/pagination\.tpl"[^}]*\}/', $tpl, $m, PREG_OFFSET_CAPTURE);

        self::assertCount(2, $m[0], 'common/pagination.tpl opens and closes: included exactly twice');
        self::assertLessThan((int) strpos($tpl, '<table'), $m[0][0][1]);
        self::assertGreaterThan((int) strrpos($tpl, '</table>'), $m[0][1][1]);
        // Cut first, then escaped: cut after escaping, an entity could lose its end.
        self::assertStringContainsString('{$log.error|truncate:160|escape:html}', $tpl);

        $controller = self::controller();
        self::assertMatchesRegularExpression("/\\\$view->assign\\('search', \\[\\s*'page' => \\\$activity\\['page'\\],\\s*'items_per_page' => \\\$activity\\['per_page'\\],\\s*'total_items' => \\\$activity\\['total'\\],/", $controller);
    }

    /** Each page's script loads inside its capture, so it runs after the admin's AJAX navigation too. */
    public function testThePageScriptsLoadInsideTheCapture(): void
    {
        // The jobs card (Travel Core's) loads cron-jobs.js, which serves every
        // Run and Copy on the dashboard: it must sit inside the mainbox capture.
        $tpl = self::code('views/novoton_holidays/manage.tpl');
        $close = strpos($tpl, "{/capture}\n\n{capture name=\"buttons\"}");
        self::assertIsInt($close);
        $at = strpos($tpl, '{include file="addons/travel_core/components/jobs_card.tpl"');
        self::assertIsInt($at, 'the jobs card is not included');
        self::assertLessThan($close, $at);
        $card = (string) file_get_contents(dirname(__DIR__, 7) . '/addon-travel-core/design/backend/templates/addons/travel_core/components/jobs_card.tpl');
        self::assertStringContainsString('{script src="js/addons/travel_core/cron-jobs.js"}', $card);
        self::assertFileDoesNotExist(dirname(__DIR__, 6) . '/js/addons/novoton_holidays/dashboard.js', 'replaced by travel_core/cron-jobs.js');

        // The Destinations page includes the picker inside its capture; the
        // picker loads its own script, so it comes along.
        $dest = self::code('views/novoton_destinations/manage.tpl');
        $include = strpos($dest, 'components/destination_picker.tpl');
        self::assertIsInt($include);
        self::assertLessThan((int) strpos($dest, '{/capture}'), $include);
        self::assertFileDoesNotExist(dirname(__DIR__, 6) . '/js/addons/novoton_holidays/destinations.js', 'replaced by travel_core/destination-picker.js');
    }
}
