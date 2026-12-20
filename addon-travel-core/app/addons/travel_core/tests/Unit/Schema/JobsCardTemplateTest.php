<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The scheduled-jobs cards every provider's dashboard includes
 * (components/jobs_card.tpl, job_row.tpl, run_job.tpl, commands_card.tpl):
 * the cron key is never printed, and rides in one link only (⋯ › Run cron
 * URL, which the admin asked for), every action is a protected POST to the
 * add-on's own run action, every state is worded, and every label exists.
 *
 * Source-text assertions: the templates render inside CS-Cart's Smarty,
 * which this repository does not ship.
 */
final class JobsCardTemplateTest extends TestCase
{
    private const string COMPONENTS = '/design/backend/templates/addons/travel_core/components/';

    /** ⋯ › Run cron URL: the one link with the key, opening in a new window, sending no Referer and no opener. */
    private const string RUN_URL_LINK = '<a role="menuitem" class="travel-cron-menu__item travel-cron-menu__item--link" href="{$job.url|escape:html}" target="_blank" rel="noopener noreferrer">';

    private static function repo(): string
    {
        return dirname(__DIR__, 6);
    }

    /** The template without Smarty comments, which may quote what the code must not do. */
    private static function code(string $name): string
    {
        $path = self::repo() . self::COMPONENTS . $name . '.tpl';
        self::assertFileExists($path);

        return (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($path));
    }

    /** @return array<string, string> */
    private static function templates(): array
    {
        return [
            'jobs_card' => self::code('jobs_card'),
            'job_row' => self::code('job_row'),
            'run_job' => self::code('run_job'),
            'commands_card' => self::code('commands_card'),
            'jobs_tile' => self::code('jobs_tile'),
            'job_running' => self::code('job_running'),
        ];
    }

    /** No text, and no link but Run cron URL, carries the key or a command. */
    public function testNoLinkOrTextCarriesTheCronKey(): void
    {
        foreach (self::templates() as $name => $src) {
            self::assertStringNotContainsString('access_key', $src, "{$name}: the key must not be in the markup");
            self::assertStringNotContainsString('_cron.run', $src, "{$name}: no link to a public cron URL");
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+="/i', $src, "{$name}: no inline event handlers");
            $others = str_replace(self::RUN_URL_LINK, '', $src);
            self::assertDoesNotMatchRegularExpression('/<a\b[^>]*\{\$(job|cli|url|key)/', $others, "{$name}: no command in a link");
        }
    }

    /**
     * ⋯ › Run cron URL opens the job's own cron URL in a new window, as a
     * crontab or a cron service calls it, so the admin sees the real address
     * run (Run posts to admin.php, which is all its window shows). The one
     * link with the key: only with a key set, first in the menu, for the
     * plain run only (the actions that undo or redo work stay POSTs that ask
     * first), sending no Referer and handing the new window no opener.
     */
    public function testRunCronUrlOpensTheJobsCronUrlInANewWindow(): void
    {
        $row = self::templates()['job_row'];

        self::assertSame(1, substr_count($row, self::RUN_URL_LINK));
        preg_match_all('/<a\b[^>]*>/', $row, $links);
        self::assertSame([self::RUN_URL_LINK], $links[0], 'the only link in the row');

        $keyed = substr($row, (int) strpos($row, '{if $has_key}'));
        $keyed = substr($keyed, 0, (int) strpos($keyed, '{else}'));
        self::assertStringStartsWith('{if $has_key}' . "\n" . '                        ' . self::RUN_URL_LINK, $keyed, 'first in the menu, only with a key');
        self::assertStringContainsString('{__("travel_core.jobs_run_url")}', $keyed);
        self::assertStringContainsString('{__("travel_core.jobs_run_url_hint")}', $keyed, 'says where it opens');
        self::assertMatchesRegularExpression('/<\/a>\s*<div class="travel-cron-menu__divider" role="separator"><\/div>\s*\{if \$job\.crontab_line\}/', $keyed, 'set apart from the copy items');

        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        self::assertMatchesRegularExpression('/a\.travel-cron-menu__item,\s*a\.travel-cron-menu__item:hover,\s*a\.travel-cron-menu__item:focus \{[^}]*box-sizing: border-box;[^}]*text-decoration: none;/', $css, 'looks like the items around it');
    }

    /** Every place the real commands reach the page is an attribute Copy reads, never visible text. */
    public function testTheRealCommandsOnlyRideInDataAttributes(): void
    {
        // Run cron URL's link aside (testRunCronUrlOpensTheJobsCronUrlInANewWindow).
        $row = str_replace(self::RUN_URL_LINK, '', self::templates()['job_row']);
        foreach (['$job.crontab_line', '$job.url', '$job.cli'] as $real) {
            self::assertStringContainsString('data-copy="{' . $real . '|escape:html}"', $row);
            self::assertSame(1, substr_count($row, '{' . $real), "{$real} appears outside its data-copy");
        }

        $card = self::templates()['commands_card'];
        self::assertStringContainsString('data-crontab-cli="{$cli|escape:html}"', $card);
        self::assertStringContainsString('data-crontab-url="{$url|escape:html}"', $card);
        self::assertStringContainsString('data-key="{$key|escape:html}"', $card);
        self::assertStringContainsString('<pre class="travel-cron-commands__text" data-travel-cron-text>{$masked|escape:html}</pre>', $card);
        // A plan's texts too: data-crontab-<plan>-cli and -url.
        self::assertStringContainsString('data-crontab-{$_plan.key|escape:html}-cli="{$_plan.cli|escape:html}"', $card);
        self::assertStringContainsString('data-crontab-{$_plan.key|escape:html}-url="{$_plan.url|escape:html}"', $card);
        preg_match_all('/\{\$(cli|url|key|_plan\.cli|_plan\.url)\|escape:html\}/', $card, $m, PREG_OFFSET_CAPTURE);
        self::assertCount(5, $m[0]);
        foreach ($m[0] as [$use, $at]) {
            $before = substr($card, max(0, $at - 50), 50);
            self::assertMatchesRegularExpression('/data-[a-z{}$._|:-]+="$/', $before, "{$use} is printed outside a data-* attribute");
        }
        // A plan's masked text is what the card shows on load, never its real one.
        self::assertStringContainsString('{$masked = $_plan.masked}', $card);
        self::assertStringNotContainsString('{$_plan.masked', $card);
    }

    /**
     * An add-on with more than one way to schedule its jobs offers them as
     * plans: one shown at a time, the first on load, each with its hint, and
     * the switch on its own row, where long names wrap.
     */
    public function testTheCommandsCardOffersPlansOneAtATime(): void
    {
        $card = self::templates()['commands_card'];

        self::assertStringContainsString('data-plan="{$_plan_key|escape:html}"', $card, 'the plan shown on load');
        self::assertStringContainsString('data-travel-cron-plan="{$_plan.key|escape:html}" aria-pressed="{if $smarty.foreach.plans.first}true{else}false{/if}"', $card);
        self::assertStringContainsString('{$_plan.label|escape:html}', $card);
        self::assertStringContainsString('data-travel-cron-plan-hint="{$_plan.key|escape:html}"{if !$smarty.foreach.plans.first} hidden{/if}>{$_plan.hint|escape:html}', $card);
        self::assertStringContainsString('<div class="travel-cron-commands__plans" role="group" aria-labelledby="{$card_id}-plans">', $card);
        self::assertStringContainsString('{__("travel_core.jobs_plan_label")}', $card);

        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        self::assertMatchesRegularExpression('/\.travel-cron-commands__plans \{[^}]*flex-wrap: wrap;/', $css);
        self::assertMatchesRegularExpression('/\.travel-cron-commands__plans \.btn \{[^}]*white-space: normal;/', $css);

        $js = (string) file_get_contents(self::repo() . '/js/addons/travel_core/cron-jobs.js');
        self::assertStringContainsString("root.getAttribute('data-plan')", $js);
    }

    /**
     * Travel Core's admin folds share one arrow (components/fold_chevron.tpl),
     * right while folded and down when unfolded: Cron commands' heading, a
     * country of the Destinations picker and a booking's technical details,
     * buttons with aria-expanded, and every <details>, whose summary
     * (.travel-fold) shows it in place of the browser's marker. The order
     * booking card's two folds say Show / Hide in words instead.
     */
    public function testTheFoldsShareOneArrow(): void
    {
        $chevron = self::code('fold_chevron');
        self::assertStringContainsString('<svg class="travel-fold-chevron" width="16" height="16" viewBox="0 0 24 24"', $chevron);
        self::assertStringContainsString('<path d="M9 6l6 6-6 6"/></svg>', $chevron);
        self::assertStringContainsString('aria-hidden="true" focusable="false"', $chevron, 'the words say what it folds');

        $include = '{include file="addons/travel_core/components/fold_chevron.tpl"}';
        self::assertStringContainsString('data-travel-cron-commands-toggle>' . "\n                " . $include, self::templates()['commands_card']);
        self::assertStringContainsString('<summary class="travel-fold">' . $include . '<span>{__("travel_core.jobs_on_demand_title", ["[n]" => $on_demand|count])}</span></summary>', self::templates()['jobs_card']);
        self::assertStringContainsString('<summary class="travel-fold">' . $include . '<span>{$alert.show|escape:html}</span></summary>', self::code('cron_stopped'));
        self::assertStringNotContainsString('<svg', self::templates()['commands_card'], 'one arrow, drawn in one place');

        // Every <details> of Travel Core's admin templates.
        $root = self::repo() . '/design/backend/templates/addons/travel_core/';
        $folds = 0;
        $words = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'tpl') {
                continue;
            }
            $name = substr($file->getPathname(), strlen($root));
            $src = (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($file->getPathname()));
            preg_match_all('/<summary\b[^>]*>/', $src, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as [$tag, $at]) {
                $after = substr($src, $at + strlen($tag));
                if ($tag === '<summary class="travel-obc__bar">' || str_starts_with($after, '<span class="travel-obc__toggle-open">')) {
                    ++$words;

                    continue;
                }
                self::assertMatchesRegularExpression('/^<summary class="travel-fold( muted)?">$/', $tag, "{$name}: a fold shows the arrow, not the browser's marker");
                self::assertStringStartsWith($include, $after, "{$name}: the arrow comes first");
                ++$folds;
            }
        }
        self::assertSame(7, $folds, 'the folds checked');
        self::assertSame(2, $words, 'the order booking card\'s');

        // The buttons: aria-expanded turns the arrow.
        $country = self::code('destination_country');
        self::assertMatchesRegularExpression('/<button type="button" class="travel-dest-country__toggle" aria-expanded="[^"]+" aria-controls="[^"]+">\s*' . preg_quote($include, '/') . '/', $country);
        self::assertMatchesRegularExpression('/<button type="button" class="travel-bv__tech-toggle" id="travel_bv_tech_toggle" aria-expanded="false" aria-controls="travel_bv_tech_body" data-ca-travel-bv-toggle>\s*' . preg_quote($include, '/') . '/', self::code('booking_technical'));
        $picker = (string) file_get_contents(self::repo() . '/js/addons/travel_core/destination-picker.js');
        foreach ([$country, $picker] as $src) {
            self::assertDoesNotMatchRegularExpression('/[\x{25B6}\x{25BC}]/u', $src, 'no ▶ / ▼ drawn in text');
        }
        self::assertStringNotContainsString('travel-dest-country__arrow', (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/destination-picker.css'));

        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        self::assertMatchesRegularExpression('/\[aria-expanded="true"\] > \.travel-fold-chevron,\s*details\[open\] > summary > \.travel-fold-chevron \{[^}]*transform: rotate\(90deg\);/', $css, 'down when unfolded');
        self::assertMatchesRegularExpression('/summary\.travel-fold \{[^}]*display: flex;[^}]*list-style: none;/', $css, 'no marker of the browser\'s');
        self::assertMatchesRegularExpression('/summary\.travel-fold::-webkit-details-marker \{\s*display: none;/', $css, 'nor Safari\'s');
        self::assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.travel-fold-chevron \{\s*transition: none;/', $css);
        self::assertStringNotContainsString('travel-cron-commands__chevron', $css);
        self::assertStringNotContainsString('travel-bv__chevron', $css);

        $lang = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertSame(['en' => 'Cron commands', 'ro' => 'Comenzi cron'], $lang['travel_core.jobs_commands_title'] ?? null);
    }

    /**
     * Cron commands is folded on load: its heading is the button that
     * unfolds it, saying how many commands there are, and the CLI / URL
     * switch and Copy all stay on the folded line, so copying needs no
     * unfolding. Everything else (the hint, the plans, the commands, the key
     * note, the add-on's extra) is in the body it folds.
     */
    public function testTheCommandsCardIsFoldedBehindItsHeading(): void
    {
        $card = self::templates()['commands_card'];

        self::assertStringContainsString('<h3 class="travel-cron-commands__heading">', $card);
        self::assertStringContainsString('<button type="button" class="travel-cron-commands__toggle" aria-expanded="false" aria-controls="{$card_id}-body" data-travel-cron-commands-toggle>', $card);
        self::assertStringContainsString('<span id="{$card_id}-title" class="travel-cron-commands__title">{__("travel_core.jobs_commands_title")}</span>', $card, 'the section is named by the title alone');
        self::assertStringContainsString('<div id="{$card_id}-body" class="travel-cron-commands__body" data-travel-cron-commands-body hidden>', $card);

        // The count, the card's own or each plan's (only the plan shown).
        self::assertStringContainsString('{__("travel_core.jobs_commands_count", [$count])}', $card);
        self::assertStringContainsString('<span data-travel-cron-plan-count="{$_plan.key|escape:html}"{if !$smarty.foreach.plans.first} hidden{/if}>{__("travel_core.jobs_commands_count", [$_plan.count])}', $card);
        self::assertStringContainsString('{__("travel_core.jobs_commands_for")}', $card);

        $body = (int) strpos($card, 'data-travel-cron-commands-body');
        foreach (['data-travel-cron-format="cli"', 'data-travel-cron-format="url"', 'data-travel-cron-copy-all'] as $folded) {
            self::assertLessThan($body, (int) strpos($card, $folded), "{$folded} stays on the folded line");
        }
        foreach (['jobs_commands_hint', 'travel-cron-commands__plans"', 'data-travel-cron-text', 'jobs_key_hidden_note'] as $inside) {
            self::assertGreaterThan($body, (int) strpos($card, $inside), "{$inside} is folded");
        }
        self::assertMatchesRegularExpression('/\{__\("travel_core\.jobs_open_tools"\)\}<\/a>\s*<\/p>\s*<\/div>\s*<\/section>/', $card, 'the body closes at the end of the card');

        $lang = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertSame('[n] comandă|[n] comenzi|[n] de comenzi', $lang['travel_core.jobs_commands_count']['ro'] ?? null, 'CS-Cart picks the plural form');
        self::assertSame('[n] command|[n] commands', $lang['travel_core.jobs_commands_count']['en'] ?? null);

        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        self::assertMatchesRegularExpression('/data-travel-cron-commands-toggle>\s*\{include file="addons\/travel_core\/components\/fold_chevron\.tpl"\}\s*<span id="\{\$card_id\}-title"/', $card, 'the fold arrow, then the title');
        self::assertMatchesRegularExpression('/\.travel-cron-commands__toggle:focus-visible \{[^}]*outline:/', $css);
        self::assertDoesNotMatchRegularExpression('/\.travel-cron-commands__body \{[^}]*display:/', $css, 'nothing overrides its hidden attribute');

        $js = (string) file_get_contents(self::repo() . '/js/addons/travel_core/cron-jobs.js');
        self::assertStringContainsString("root.querySelector('[data-travel-cron-commands-toggle]')", $js);
        self::assertStringContainsString('window.localStorage', $js, 'an unfolded card is remembered');
    }

    /**
     * With no cron key, the card sends the admin to the key's card on Travel
     * Core -> Tools, where Generate mints a strong key in one click: a key
     * typed by hand into the settings form is how a store ended up with a
     * weak or blank one. That card offers Generate when there is no key.
     */
    public function testWithNoKeyTheCardLeadsToGenerate(): void
    {
        $card = self::templates()['jobs_card'];
        self::assertMatchesRegularExpression(
            '/\{if !\$has_key\}.*<a href="\{"travel_tools\.manage"\|fn_url\}#travel-cron-key-title">\{__\("travel_core\.jobs_set_key"\)\}<\/a>.*\{\/if\}/s',
            $card,
        );
        self::assertStringNotContainsString('addons.update', $card);

        $tools = (string) file_get_contents(self::repo() . '/design/backend/templates/addons/travel_core/views/travel_tools/manage.tpl');
        self::assertStringContainsString('<h3 id="travel-cron-key-title">', $tools, 'the link lands on the key\'s card');
        $noKey = substr($tools, (int) strpos($tools, '{if !$cron_key}'));
        self::assertStringContainsString('{"travel_tools.generate_cron_key"|fn_url}', substr($noKey, 0, (int) strpos($noKey, '{/if}')), 'with no key, the card offers Generate');
    }

    /**
     * CS-Cart escapes every {$…} a template prints, and none of the cards
     * opts out. The commands card's one slot for an add-on's own HTML is
     * gone with its only user, Novoton's XML feed, now under Tools › Export.
     */
    public function testNothingOnTheCardsIsPrintedUnescaped(): void
    {
        foreach (self::templates() as $name => $src) {
            self::assertDoesNotMatchRegularExpression('/\bnofilter\b/', $src, "{$name}: printed unescaped");
        }
        self::assertStringNotContainsString('$extra', self::templates()['commands_card']);
    }

    /**
     * The jobs' tile in each provider's At a glance row: the same words and
     * colours on every dashboard, red when a job failed or stalled, amber
     * when one is late or never ran, a link down to the jobs card.
     */
    public function testTheJobsTileReadsTheSameOnEveryDashboard(): void
    {
        $tile = self::templates()['jobs_tile'];
        self::assertStringContainsString('{if $health.tone == "bad"} travel-cron-tile--bad{elseif $health.tone == "warn"} travel-cron-tile--warn{/if}', $tile);
        foreach (['failing', 'late', 'never', 'ok', 'note', 'open'] as $word) {
            self::assertStringContainsString('__("travel_core.jobs_tile_' . $word . '"', $tile, $word);
        }
        self::assertStringContainsString('<a href="#{$card_id|escape:html}">', $tile);

        $root = dirname(self::repo());
        foreach ([
            'addon-novoton-holidays/design/backend/templates/addons/novoton_holidays/views/novoton_holidays/manage.tpl' => 'health=$novoton_job_health card_id="novoton-cron-jobs"',
            'addon-sphinx-holidays/design/backend/templates/addons/sphinx_holidays/views/sphinx_holidays/manage.tpl' => 'health=$_g.jobs card_id="sphinx-cron-commands"',
            'addon-eurosite/design/backend/templates/addons/eurosite/views/eurosite/manage.tpl' => 'health=$_g.jobs card_id="eurosite-scheduled-jobs"',
        ] as $page => $params) {
            $src = (string) file_get_contents($root . '/' . $page);
            self::assertStringContainsString('{include file="addons/travel_core/components/jobs_tile.tpl" ' . $params . '}', $src, $page);
            self::assertStringNotContainsString('dash_tile_jobs_', $src, $page . ': no copy of its own');
        }
    }

    /** An add-on can show what is its own under a job's name (a catalog's size, a link to its list). */
    public function testARowCanCarryTheAddonsOwnExtras(): void
    {
        self::assertStringContainsString('{if $row_extra}{include file=$row_extra job=$job}{/if}', self::templates()['job_row']);
    }

    /** Run, Check status, Force full sync, Redo all and Reset are POSTs with CS-Cart's CSRF token, to the add-on's run action. */
    public function testEveryActionIsAProtectedPostToTheAddonsRunAction(): void
    {
        foreach (self::templates() as $name => $src) {
            preg_match_all('/<form\b[^>]*>.*?<\/form>/s', $src, $forms);
            foreach ($forms[0] as $form) {
                self::assertMatchesRegularExpression('/method="post"/', $form, "{$name}: a form is not a POST");
                self::assertStringContainsString('name="security_hash"', $form, "{$name}: a POST form without security_hash");
            }
        }

        $run = self::templates()['run_job'];
        self::assertStringContainsString('<input type="hidden" name="dispatch" value="{$run_dispatch|escape:html}" />', $run);
        self::assertStringContainsString('name="security_hash" value="{$security_hash}"', $run);
        self::assertStringContainsString('<input type="hidden" name="job" value="{$job|escape:html}" />', $run);
        self::assertStringContainsString('data-travel-cron-confirm="{$confirm|escape:html}"', $run);

        $row = self::templates()['job_row'];
        preg_match_all('/\{include file="addons\/travel_core\/components\/run_job\.tpl"[^}]*\}/', $row, $includes);
        self::assertCount(6, $includes[0], 'Run, Check status, Redo all, Force full sync, the add-on\'s own items, Reset');
        foreach ($includes[0] as $include) {
            self::assertStringContainsString('run_dispatch=$run_dispatch', $include);
        }
        self::assertStringContainsString('job=$job.mode label=__("travel_core.jobs_run")', $row);
        foreach (['status', 'force_full', 'reset', 'force'] as $action) {
            self::assertStringContainsString('action="' . $action . '"', $row);
        }
        // The ones that undo or redo work ask first.
        self::assertMatchesRegularExpression('/action="force_full"[^}]*confirm=__\("travel_core\.jobs_force_full_confirm"/', $row);
        self::assertMatchesRegularExpression('/action="reset"[^}]*confirm=__\("travel_core\.jobs_reset_confirm"/', $row);
        self::assertMatchesRegularExpression('/action="force"[^}]*confirm=__\("travel_core\.jobs_redo_all_confirm"/', $row);

        $card = self::templates()['jobs_card'];
        self::assertSame(2, substr_count($card, '{include file="addons/travel_core/components/job_row.tpl" job=$job has_key=$has_key run_dispatch=$run_dispatch row_extra=$row_extra|default:""}'), 'the staged rows and the on-demand rows');
    }

    /** Each menu item shows only for a job that answers it (CronJobPlan's row flags), the add-on's own items included. */
    public function testEachMenuItemShowsOnlyForAJobThatAnswersIt(): void
    {
        $row = self::templates()['job_row'];

        foreach (['has_status' => 'status', 'redo_all' => 'force', 'force_full' => 'force_full', 'resettable' => 'reset'] as $flag => $action) {
            self::assertMatchesRegularExpression('/\{if \$job\.' . $flag . '\}\s*\{include file="addons\/travel_core\/components\/run_job\.tpl"[^}]*action="' . $action . '"/', $row, "{$action} is not behind {$flag}");
        }
        self::assertStringContainsString('{foreach from=$job.extras item=_extra}', $row);
        self::assertMatchesRegularExpression('/action=\$_extra\.action label=__\(\$_extra\.label\)[^}]*confirm=\$_confirm show="row"\}/', $row);
        self::assertStringContainsString('{if isset($_extra.confirm)}{$_confirm = __($_extra.confirm, ["[job]" => $_job_name])}{/if}', $row);
        self::assertStringContainsString('{if $job.has_status || $job.redo_all || $job.force_full || $job.resettable || $job.extras}', $row, 'a divider before any action item');
    }

    /** Text that comes from a job or the API is printed escaped; the add-on's labels come from its language packs. */
    public function testRunErrorsAndDescriptionsAreEscaped(): void
    {
        $row = self::templates()['job_row'];

        self::assertStringContainsString('{$job.error|escape:html}', $row);
        self::assertStringContainsString('{$job.description|escape:html}', $row);
        self::assertDoesNotMatchRegularExpression('/\{\$job\.(error|description)\}/', $row);
        self::assertStringContainsString('{$_job_name = __($job.name_key)}', $row);
        self::assertStringContainsString('{__($job.desc_key)}', $row);
        self::assertStringContainsString('{__($stage.title_key)}', self::templates()['jobs_card']);
    }

    /** Every state CronJobPlan::health() returns has its own worded pill. */
    public function testEveryRunStateHasAWordedPill(): void
    {
        $row = self::templates()['job_row'];

        foreach (['ok', 'late', 'failed', 'running', 'stalled'] as $state) {
            self::assertStringContainsString('$job.state == "' . $state . '"', $row);
        }
        foreach (['ok', 'late', 'failed', 'stalled', 'never'] as $state) {
            self::assertStringContainsString('__("travel_core.jobs_state_' . $state . '")', $row);
        }
        // A running job's pill is shared with the run the row starts itself.
        self::assertMatchesRegularExpression('/\{elseif \$job\.state == "running"\}\s*\{include file="addons\/travel_core\/components\/job_running\.tpl"\}/', $row);
        self::assertStringContainsString('__("travel_core.jobs_state_running")', self::templates()['job_running']);
    }

    /**
     * A finished run's pill says how long ago it ended ("Întârziat · acum 15
     * zile"), with the date under it. The count goes to __() positionally:
     * a named ["[n]" => …] would print every plural form at once.
     */
    public function testAFinishedRunSaysHowLongAgo(): void
    {
        $row = self::templates()['job_row'];

        self::assertStringContainsString('{if $job.ago.key && $job.ago.n}{$_ago = __($job.ago.key, [$job.ago.n])}{elseif $job.ago.key}{$_ago = __($job.ago.key)}{/if}', $row);
        $ago = '{if $_ago} <span aria-hidden="true">·</span> {$_ago}{/if}</span>';
        foreach (['ok', 'late', 'failed'] as $state) {
            self::assertStringContainsString('{__("travel_core.jobs_state_' . $state . '")}' . $ago, $row, $state);
        }
        foreach (['running', 'stalled', 'never'] as $state) {
            self::assertStringNotContainsString('{__("travel_core.jobs_state_' . $state . '")}' . $ago, $row, $state);
        }
        self::assertSame(3, substr_count($row, $ago));
        self::assertSame(3, substr_count($row, '{__("travel_core.jobs_finished_at", ["[date]" => $_at])}'), 'the date stays under it');
    }

    /**
     * Run starts the job in its row (cron-jobs.js): the form is posted in the
     * page, the row says it is running, then shows its new state and "View
     * log". So do the menu's runs (Redo all, Force full sync, the add-on's
     * own); Check status and Reset progress run nothing, their report opens
     * at once in the log window. Without JavaScript every form still posts
     * into a new window (target="_blank").
     */
    public function testARunGoesInItsRowAndAReportInTheLogWindow(): void
    {
        $row = self::templates()['job_row'];
        preg_match_all('/\{include file="addons\/travel_core\/components\/run_job\.tpl"[^}]*\}/', $row, $includes);
        $shows = [];
        foreach ($includes[0] as $include) {
            self::assertMatchesRegularExpression('/ show="(row|log)"\}$/', $include, $include);
            preg_match('/action=("[a-z_]+"|\$_extra\.action)/', $include, $action);
            $shows[$action[1] ?? 'run'] = str_ends_with($include, 'show="row"}') ? 'row' : 'log';
        }
        self::assertSame([
            'run' => 'row',
            '"status"' => 'log',
            '"force"' => 'row',
            '"force_full"' => 'row',
            '$_extra.action' => 'row',
            '"reset"' => 'log',
        ], $shows);

        $run = self::templates()['run_job'];
        self::assertStringContainsString('{if $show} data-travel-cron-show="{$show|escape:html}"{/if}', $run);
        self::assertStringContainsString('<form action="{""|fn_url}" method="post" target="_blank" class="travel-cron-run-form"', $run, 'a new window without JavaScript');
    }

    /**
     * The script finds a job's row by its job and the row's last-run cell by
     * its class, and swaps in that cell from the dashboard read again; a
     * running job's cell says when it started, for its clock.
     */
    public function testTheScriptFindsTheRowAndItsLastRunCell(): void
    {
        $row = self::templates()['job_row'];
        self::assertStringContainsString('<tr class="travel-cron-job{if $job.recommended} travel-cron-job--recommended{/if}" data-travel-cron-job="{$job.mode|escape:html}">', $row);
        self::assertStringContainsString('<td class="travel-cron-job__state" data-travel-cron-state="{$job.state|escape:html}"{if $job.state == "running"} data-travel-cron-started="{$job.at|escape:html}"{/if}>', $row);
        self::assertSame(1, substr_count($row, 'travel-cron-job__state'), 'one last-run cell per row');
    }

    /**
     * A running job's pill has room for its clock ("Rulează · 0:12"), hidden
     * until the script fills it, read as a timer, never announced each second.
     */
    public function testARunningJobsPillHasRoomForItsClock(): void
    {
        self::assertSame(
            '<span class="travel-cron-pill travel-cron-pill--none"><i class="icon-refresh" aria-hidden="true"></i> {__("travel_core.jobs_state_running")}<span class="travel-cron-elapsed" data-travel-cron-elapsed hidden> <span aria-hidden="true">·</span> <span role="timer"></span></span></span>',
            trim(self::templates()['job_running']),
        );
    }

    /**
     * A Run outside the row (a Needs attention line, the stopped cron's list,
     * a tool) runs the job in its row, and the script shows the row's state
     * beside it in a slot of its own: laid out in a row, and gone while it
     * has nothing to say (its display would otherwise outdo [hidden]).
     */
    public function testTheJobsStateBesideARunOutsideItsRow(): void
    {
        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        self::assertMatchesRegularExpression('/\.travel-cron-run-status \{[^}]*display: inline-flex;/', $css);
        self::assertMatchesRegularExpression('/\.travel-cron-run-status\[hidden\] \{[^}]*display: none;/', $css);

        $js = (string) file_get_contents(self::repo() . '/js/addons/travel_core/cron-jobs.js');
        self::assertStringContainsString("slot.className = 'travel-cron-run-status';", $js);
        self::assertStringContainsString("each('[data-travel-cron-for]'", $js, 'a line names its job');
    }

    /**
     * What the script writes comes from the card, in the admin's language;
     * the server's clock, so a running job's clock counts from its real
     * start; the pill of a run just started; and a status line that tells a
     * screen reader when a run starts and how it ended.
     */
    public function testTheCardCarriesWhatARunInTheRowNeeds(): void
    {
        $card = self::templates()['jobs_card'];
        foreach ([
            'view-log' => 'jobs_view_log',
            'log-title' => 'jobs_log_title',
            'log-copy' => 'jobs_log_copy',
            'log-close' => 'jobs_log_close',
            'log-empty' => 'jobs_log_empty',
            'not-started' => 'jobs_run_not_started',
            'lost' => 'jobs_run_lost',
        ] as $attr => $key) {
            self::assertStringContainsString('data-txt-' . $attr . '="{__("travel_core.' . $key . '")|escape:html}"', $card);
        }
        self::assertStringContainsString('data-travel-cron-now="{$smarty.now}"', $card);
        self::assertStringContainsString('<template data-travel-cron-running>{include file="addons/travel_core/components/job_running.tpl"}</template>', $card);
        self::assertStringContainsString('<div class="travel-cron-sr" role="status" aria-live="polite" data-travel-cron-live></div>', $card);

        /** @var array<string, array<string, string>> $lang */
        $lang = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertStringContainsString('[job]', $lang['travel_core.jobs_log_title']['en']);
        self::assertStringContainsString('[job]', $lang['travel_core.jobs_log_title']['ro']);
    }

    /** Every label the cards use exists, in both languages. */
    public function testEveryLabelExists(): void
    {
        /** @var array<string, array<string, string>> $lang */
        $lang = require dirname(__DIR__, 3) . '/lang_keys.php';

        $used = [];
        foreach (self::templates() as $src) {
            preg_match_all('/__\("(travel_core\.[a-z0-9_]+)"/', $src, $m);
            $used = [...$used, ...$m[1]];
        }
        self::assertContains('travel_core.jobs_copy_url', $used);
        foreach (array_unique($used) as $key) {
            self::assertArrayHasKey($key, $lang, "label {$key} is missing from lang_keys.php");
            self::assertNotSame('', $lang[$key]['en'] ?? '', $key);
            self::assertNotSame('', $lang[$key]['ro'] ?? '', $key);
        }
    }

    /**
     * The cards load the script that drives them, and its words: inside the
     * page's capture, so admin AJAX navigation runs it too.
     */
    public function testTheCardsLoadTheirScriptAndCarryItsWords(): void
    {
        self::assertFileExists(self::repo() . '/js/addons/travel_core/cron-jobs.js');
        foreach (['jobs_card', 'commands_card'] as $name) {
            $src = self::templates()[$name];
            self::assertStringContainsString('{script src="js/addons/travel_core/cron-jobs.js"}', $src, $name);
            self::assertStringContainsString('data-txt-copied="{__("travel_core.jobs_copied")|escape:html}"', $src, $name);
            self::assertStringContainsString('data-txt-copy-failed="{__("travel_core.jobs_copy_failed")|escape:html}"', $src, $name);
        }
        self::assertStringContainsString('<section id="{$card_id}"', self::templates()['jobs_card'], 'the anchor other pages link to');
    }

    /**
     * An open ⋯ menu is lifted out of the jobs card: the card scrolls
     * sideways, which also clips downwards, and cut off the menus of its last
     * rows. Pinned to the window, it must sit above the page.
     */
    public function testAnOpenMenuIsPinnedAboveThePage(): void
    {
        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        self::assertMatchesRegularExpression('/\.travel-cron-card--flush\s*\{[^}]*overflow-x:\s*auto/', $css, 'the card the menus sit in scrolls sideways');
        self::assertMatchesRegularExpression('/\.travel-cron-menu--floating\s*\{[^}]*position:\s*fixed;[^}]*z-index:\s*1000;/', $css);

        $js = (string) file_get_contents(self::repo() . '/js/addons/travel_core/cron-jobs.js');
        self::assertStringContainsString("document.body.appendChild(menu)", $js);
        self::assertStringContainsString("menu.classList.add('travel-cron-menu--floating')", $js);
    }

    /**
     * At phone width each job stacks instead of scrolling sideways: its name
     * and description across, schedule and last run under them, Run and ⋯
     * beside those (the proposal's phone board; checked rendered at 360,
     * 390 and 600 px when it was built).
     */
    public function testJobsStackAtPhoneWidth(): void
    {
        $css = (string) file_get_contents(self::repo() . '/design/backend/css/addons/travel_core/admin_styles.css');
        $at = strpos($css, '@media (max-width: 600px) {');
        self::assertIsInt($at, 'no phone-width rules');
        $end = strpos($css, "\n}\n", $at);
        self::assertIsInt($end);
        $phone = substr($css, $at, $end - $at);

        self::assertMatchesRegularExpression('/\.travel-cron-jobs__table \.travel-cron-job \{[^}]*display: grid;[^}]*grid-template-columns: minmax\(0, 1fr\) auto;/', $phone);
        self::assertMatchesRegularExpression('/\.travel-cron-job > td:first-child \{[^}]*grid-column: 1 \/ -1;/', $phone, 'name and description across');
        self::assertMatchesRegularExpression('/td\.travel-cron-table__actions \{[^}]*grid-column: 2;[^}]*grid-row: 2 \/ span 2;/', $phone, 'Run and ⋯ beside schedule and last run');
    }
}
