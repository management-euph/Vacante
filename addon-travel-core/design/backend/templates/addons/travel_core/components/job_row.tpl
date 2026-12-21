{* One scheduled job on a provider's dashboard: name, schedule, last run, Run and ⋯.

   Params: job (a CronJobPlan row), has_key, run_dispatch (the add-on's
   run_job action), row_extra (the add-on's template shown under the name and
   description, optional).

   The key is never printed as text: the ⋯ menu's copy items carry the real
   commands in data-copy (cron-jobs.js copies them), and Run posts to the
   add-on's run_job action, which needs no key. One link carries it, on
   purpose: ⋯ › Run cron URL opens the job's cron URL in a new window, the
   way a crontab or a cron service calls it, so the admin sees the real
   address run. The browser keeps that address in its history; the endpoints
   answer in plain text, so the page loads nothing that could send it on,
   and rel="noreferrer" sends no Referer with the click.

   Run starts the job right here (cron-jobs.js): the row says it is running,
   with a clock, then shows its new state, read again from the dashboard,
   and "View log" for what the run printed. So the script finds the row by
   its job (data-travel-cron-job) and its last-run cell by its class; a
   running job's cell carries when it started, for its clock. *}
{if $job.labelled}
    {$_job_name = __($job.name_key)}
{else}
    {$_job_name = $job.mode}
{/if}
<tr class="travel-cron-job{if $job.recommended} travel-cron-job--recommended{/if}" data-travel-cron-job="{$job.mode|escape:html}">
    <td>
        <strong>{$_job_name}</strong>
        {if $job.recommended}<span class="travel-cron-job__badge">{__("travel_core.jobs_recommended")}</span>{/if}
        <div class="travel-cron-job__desc">{if $job.labelled}{__($job.desc_key)}{else}{$job.description|escape:html}{/if}</div>
        <code class="travel-cron-job__mode">{$job.mode|escape:html}</code>
        {if $row_extra}{include file=$row_extra job=$job}{/if}
    </td>
    <td>
        {__($job.schedule_key, $job.schedule_params)}
        {if $job.cron}<div><code class="travel-cron-job__cron">{$job.cron|escape:html}</code></div>{/if}
    </td>
    <td class="travel-cron-job__state" data-travel-cron-state="{$job.state|escape:html}"{if $job.state == "running"} data-travel-cron-started="{$job.at|escape:html}"{/if}>
        {$_at = $job.at|date_format:"`$settings.Appearance.date_format`, `$settings.Appearance.time_format`"}
        {** How long ago a finished run ended, in its pill ("Întârziat · acum 15
           zile"); the date stays under it. The count goes in positionally, [$n]:
           that is what makes CS-Cart pick the plural form. **}
        {$_ago = ""}
        {if $job.ago.key && $job.ago.n}{$_ago = __($job.ago.key, [$job.ago.n])}{elseif $job.ago.key}{$_ago = __($job.ago.key)}{/if}
        {if $job.state == "ok"}
            <span class="travel-cron-pill travel-cron-pill--ok"><i class="icon-ok" aria-hidden="true"></i> {__("travel_core.jobs_state_ok")}{if $_ago} <span aria-hidden="true">·</span> {$_ago}{/if}</span>
            <div class="travel-cron-hint">{__("travel_core.jobs_finished_at", ["[date]" => $_at])}</div>
        {elseif $job.state == "late"}
            <span class="travel-cron-pill travel-cron-pill--warn"><i class="icon-time" aria-hidden="true"></i> {__("travel_core.jobs_state_late")}{if $_ago} <span aria-hidden="true">·</span> {$_ago}{/if}</span>
            <div class="travel-cron-hint">{__("travel_core.jobs_finished_at", ["[date]" => $_at])}</div>
        {elseif $job.state == "failed"}
            <span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-remove" aria-hidden="true"></i> {__("travel_core.jobs_state_failed")}{if $_ago} <span aria-hidden="true">·</span> {$_ago}{/if}</span>
            <div class="travel-cron-hint">{__("travel_core.jobs_finished_at", ["[date]" => $_at])}</div>
            {if $job.error}<div class="travel-cron-hint travel-cron-hint--bad">{$job.error|escape:html}</div>{/if}
        {elseif $job.state == "running"}
            {include file="addons/travel_core/components/job_running.tpl"}
            <div class="travel-cron-hint">{__("travel_core.jobs_started_at", ["[date]" => $_at])}</div>
        {elseif $job.state == "stalled"}
            <span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-warning-sign" aria-hidden="true"></i> {__("travel_core.jobs_state_stalled")}</span>
            <div class="travel-cron-hint travel-cron-hint--bad">{__("travel_core.jobs_stalled_hint", ["[date]" => $_at])}</div>
        {else}
            <span class="travel-cron-pill travel-cron-pill--none">{__("travel_core.jobs_state_never")}</span>
        {/if}
    </td>
    <td class="right travel-cron-table__actions">
        <div class="travel-cron-job__actions">
            {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$job.mode label=__("travel_core.jobs_run") class="btn btn-primary" show="row"}
            <div class="travel-cron-menu-wrap">
                <button type="button" class="btn travel-cron-menu-toggle"
                        aria-haspopup="true" aria-expanded="false"
                        aria-controls="travel-cron-menu-{$job.mode}"
                        aria-label="{__("travel_core.jobs_more_actions")|escape:html}: {$_job_name|escape:html}">&#8943;</button>
                <div class="travel-cron-menu" id="travel-cron-menu-{$job.mode}" role="menu" hidden>
                    {if $has_key}
                        <a role="menuitem" class="travel-cron-menu__item travel-cron-menu__item--link" href="{$job.url|escape:html}" target="_blank" rel="noopener noreferrer">
                            <span class="travel-cron-menu__label">{__("travel_core.jobs_run_url")} <svg class="travel-cron-menu__icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 4h6v6"/><path d="M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg></span>
                            <span class="travel-cron-menu__sub">{__("travel_core.jobs_run_url_hint")}</span>
                        </a>
                        <div class="travel-cron-menu__divider" role="separator"></div>
                        {if $job.crontab_line}
                            <button type="button" role="menuitem" class="travel-cron-menu__item travel-cron-copy" data-copy="{$job.crontab_line|escape:html}">{__("travel_core.jobs_copy_crontab_line")}</button>
                        {/if}
                        <button type="button" role="menuitem" class="travel-cron-menu__item travel-cron-copy" data-copy="{$job.url|escape:html}">{__("travel_core.jobs_copy_url")}</button>
                        <button type="button" role="menuitem" class="travel-cron-menu__item travel-cron-copy" data-copy="{$job.cli|escape:html}">{__("travel_core.jobs_copy_cli")}</button>
                    {else}
                        <div class="travel-cron-menu__note">{__("travel_core.jobs_menu_needs_key")}</div>
                    {/if}
                    {if $job.has_status || $job.redo_all || $job.force_full || $job.resettable || $job.extras}
                        <div class="travel-cron-menu__divider" role="separator"></div>
                    {/if}
                    {** The runs among them (Redo all, Force full sync, the add-on's own)
                       go in the row, as Run does; Check status and Reset progress
                       run nothing and only print a report: it opens at once in the
                       log window (show="log"). **}
                    {if $job.has_status}
                        {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$job.mode action="status" label=__("travel_core.jobs_check_status") class="travel-cron-menu__item" menuitem=true show="log"}
                    {/if}
                    {if $job.redo_all}
                        {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$job.mode action="force" label=__("travel_core.jobs_redo_all") class="travel-cron-menu__item" menuitem=true confirm=__("travel_core.jobs_redo_all_confirm", ["[job]" => $_job_name]) show="row"}
                    {/if}
                    {if $job.force_full}
                        {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$job.mode action="force_full" label=__("travel_core.jobs_force_full") class="travel-cron-menu__item" menuitem=true confirm=__("travel_core.jobs_force_full_confirm", ["[job]" => $_job_name]) show="row"}
                    {/if}
                    {* The add-on's own items (CronJobPlan::EXTRA_ACTIONS), labelled from its packs. *}
                    {foreach from=$job.extras item=_extra}
                        {$_confirm = ""}
                        {if isset($_extra.confirm)}{$_confirm = __($_extra.confirm, ["[job]" => $_job_name])}{/if}
                        {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$job.mode action=$_extra.action label=__($_extra.label) class="travel-cron-menu__item" menuitem=true confirm=$_confirm show="row"}
                    {/foreach}
                    {if $job.resettable}
                        {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$job.mode action="reset" label=__("travel_core.jobs_reset_progress") class="travel-cron-menu__item travel-cron-menu__item--danger" menuitem=true confirm=__("travel_core.jobs_reset_confirm", ["[job]" => $_job_name]) show="log"}
                    {/if}
                </div>
            </div>
        </div>
    </td>
</tr>
