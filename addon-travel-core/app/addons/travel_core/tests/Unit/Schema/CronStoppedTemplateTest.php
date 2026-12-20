<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * Needs attention's line for a cron that seems to have stopped
 * (components/cron_stopped.tpl, from Cron\CronStoppedAlert), as the Novoton,
 * Sphinx and Eurosite dashboards include it: one fix for all the late jobs,
 * the jobs folded under it with their own Run, every text escaped, no key.
 *
 * Source-text assertions: the template renders inside CS-Cart's Smarty,
 * which this repository does not ship.
 */
final class CronStoppedTemplateTest extends TestCase
{
    private static function repo(): string
    {
        return dirname(__DIR__, 6);
    }

    /** The template without its Smarty comments, which may quote what the code must not do. */
    private static function code(): string
    {
        $path = self::repo() . '/design/backend/templates/addons/travel_core/components/cron_stopped.tpl';
        self::assertFileExists($path);

        return (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($path));
    }

    /** One <li> of the attention list, the alert's own words, all escaped, and nothing that holds the key. */
    public function testItIsOneLineOfTheAttentionListWithEveryTextEscaped(): void
    {
        $tpl = self::code();

        self::assertStringStartsWith('<li class="travel-cron-attention__item travel-cron-stopped">', trim(substr($tpl, (int) strpos($tpl, '<li'))));
        self::assertStringEndsWith('</li>', trim($tpl));
        self::assertSame(substr_count($tpl, '<li'), substr_count($tpl, '</li>'));

        foreach (['{$alert.title|escape:html}', '{$alert.sentence|escape:html}', '{$alert.show|escape:html}', '{$_job.name|escape:html}'] as $printed) {
            self::assertStringContainsString($printed, $tpl);
        }
        self::assertDoesNotMatchRegularExpression('/\{\$(alert|_job)\.(title|sentence|show|name)\}/', $tpl, 'no text unescaped');
        self::assertStringNotContainsString('nofilter', $tpl);

        foreach (['access_key', '_cron.run', '.url', '.cli', 'key_masked'] as $secret) {
            self::assertStringNotContainsString($secret, $tpl, 'the line names no command and no key');
        }
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+="/i', $tpl, 'no inline event handlers');
    }

    /**
     * The fix that serves every job: with a key, the commands card (the link
     * unfolds it, as the jobs card's "Copy the commands again" does); with
     * none, the key's card on Travel Core -> Tools, where Generate is.
     */
    public function testTheButtonLeadsToTheCommandsOrToTheKey(): void
    {
        $tpl = self::code();

        self::assertMatchesRegularExpression(
            '/\{if \$has_key\}\s*<a class="btn btn-primary" href="#\{\$commands_id\}">\{__\("travel_core\.jobs_stopped_check"\)\}<\/a>\s*'
            . '\{else\}\s*<a class="btn btn-primary" href="\{"travel_tools\.manage"\|fn_url\}#travel-cron-key-title">\{__\("travel_core\.jobs_set_key"\)\}<\/a>\s*\{\/if\}/',
            $tpl,
        );

        $js = (string) file_get_contents(self::repo() . '/js/addons/travel_core/cron-jobs.js');
        self::assertStringContainsString("closest('a[href^=\"#\"]')", $js, 'a link to the folded card unfolds it, from anywhere on the page');
        self::assertStringContainsString("each('form.travel-cron-run-form'", $js, 'every Run form on the page, not only the jobs card\'s');

        $tools = (string) file_get_contents(self::repo() . '/design/backend/templates/addons/travel_core/views/travel_tools/manage.tpl');
        self::assertStringContainsString('<h3 id="travel-cron-key-title">', $tools, 'the link lands on the key\'s card');
    }

    /**
     * The jobs it holds, folded: each with what is wrong (late since when, or
     * never run) and the plain Run of the add-on's run_job action, which
     * asks nothing and undoes nothing. It runs in the job's row (show="row"),
     * and the job's line names its job (data-travel-cron-for), so the script
     * says beside its Run that the job is running, then how it ended
     * (cron-jobs.js; tests/js/travel-core-run-elsewhere.test.mjs).
     */
    public function testTheJobsFoldUnderItEachWithItsRun(): void
    {
        $tpl = self::code();
        $list = substr($tpl, (int) strpos($tpl, '<details class="travel-cron-stopped__jobs">'));

        self::assertStringStartsWith('<details class="travel-cron-stopped__jobs">', $list);
        self::assertStringContainsString('<summary class="travel-fold">{include file="addons/travel_core/components/fold_chevron.tpl"}<span>{$alert.show|escape:html}</span></summary>', $list, 'the dashboards\' fold arrow');
        self::assertStringContainsString('{foreach from=$alert.jobs item=_job}', $list);
        self::assertStringContainsString('<li class="travel-cron-stopped__job" data-travel-cron-for="{$_job.mode|escape:html}">', $list);
        self::assertStringContainsString('<span class="travel-cron-stopped__what">', $list, 'what the script rewrites once the job is no longer late');
        self::assertMatchesRegularExpression(
            '/\{if \$_job\.kind == "late"\}\s*<span class="travel-cron-pill travel-cron-pill--warn">.*\{__\("travel_core\.jobs_state_late"\)\}<\/span>\s*'
            . '<span class="travel-cron-hint">\{__\("travel_core\.jobs_finished_at", \["\[date\]" => \$_job\.at\|date_format:\$_format\]\)\}<\/span>\s*'
            . '\{else\}\s*<span class="travel-cron-pill travel-cron-pill--none">\{__\("travel_core\.jobs_state_never"\)\}<\/span>/s',
            $list,
        );

        preg_match_all('/\{include file="addons\/travel_core\/components\/run_job\.tpl"[^}]*\}/', $tpl, $runs);
        self::assertSame(['{include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$_job.mode label=__("travel_core.jobs_run") class="btn" show="row"}'], $runs[0]);
        self::assertStringContainsString('{if $alert.last_run}{__("travel_core.jobs_stopped_last", ["[date]" => $alert.last_run|date_format:$_format])}{/if}', $tpl, 'no date when the cron never ran');
    }

    /** The folded list takes the line's full width, below its text and button; each job wraps on a phone. */
    public function testItsStyles(): void
    {
        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');

        self::assertMatchesRegularExpression('/\.travel-cron-stopped \{[^}]*flex-wrap: wrap;/', $css);
        self::assertMatchesRegularExpression('/\.travel-cron-stopped__jobs \{[^}]*flex: 1 0 100%;/', $css);
        self::assertMatchesRegularExpression('/\.travel-cron-stopped__jobs > summary \{[^}]*cursor: pointer;/', $css);
        self::assertMatchesRegularExpression('/\.travel-cron-stopped__job \{[^}]*display: flex;[^}]*flex-wrap: wrap;/', $css);
        self::assertMatchesRegularExpression('/\.travel-cron-stopped__what \.travel-cron-hint \{[^}]*white-space: nowrap;/', $css, 'a date never breaks in two');
        self::assertMatchesRegularExpression('/\.travel-cron-attention__text,\s*\.travel-cron-stopped__what \{[^}]*flex: 1 1 auto;/', $css, 'a Run and the job\'s state beside it stay together on the right');
    }

    /**
     * The words the alert builds in PHP (CronStoppedAlert), which no template
     * scan finds: each seeded in both languages, with the same placeholders.
     * The .po files follow lang_keys.php (LangSeedParityTest).
     */
    public function testTheAlertsWordsAreSeededInBothLanguages(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Cron/CronStoppedAlert.php');
        preg_match_all("/'(travel_core\\.jobs_[a-z_]+)'/", $src, $m);
        $keys = array_values(array_unique($m[1]));
        self::assertCount(6, $keys);

        $langKeys = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertIsArray($langKeys);
        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $langKeys);
            $entry = $langKeys[$key];
            self::assertIsArray($entry);
            self::assertNotSame('', $entry['en'] ?? '', $key);
            self::assertNotSame('', $entry['ro'] ?? '', $key);
            preg_match_all('/\[[a-z]+\]/', (string) $entry['en'], $en);
            preg_match_all('/\[[a-z]+\]/', (string) $entry['ro'], $ro);
            self::assertSame($en[0], $ro[0], "{$key}: the same placeholders");
        }
    }
}
