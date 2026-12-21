{** Needs attention's line for the jobs the cron no longer runs
   (Cron\CronStoppedAlert): one line instead of one per late job, saying
   whether the cron seems to have stopped or runs, but not every job, with
   the fix that serves them all, and the jobs folded under it, each with its
   own Run. An <li> of the dashboard's attention list, printed where the
   first of its jobs was; the dashboard leaves those jobs out of its own
   lines (alert.folded).

   A job's Run goes in the job's row (show="row", cron-jobs.js); its line
   (data-travel-cron-for) says the job is running, then how it ended.

   Params:
     alert         CronStoppedAlert::build()
     has_key       FALSE: no command can run yet, so the fix is a key (its card
                   on Travel Core -> Tools), as in the jobs card's warning
     commands_id   the commands card's id: the link unfolds it (cron-jobs.js)
     run_dispatch  the add-on's run_job action, e.g. novoton_holidays.run_job **}
{$_format = "`$settings.Appearance.date_format`, `$settings.Appearance.time_format`"}
<li class="travel-cron-attention__item travel-cron-stopped">
    <span class="travel-cron-attention__text">
        <strong>{$alert.title|escape:html}</strong>
        {$alert.sentence|escape:html}
        {if $alert.last_run}{__("travel_core.jobs_stopped_last", ["[date]" => $alert.last_run|date_format:$_format])}{/if}
    </span>
    {if $has_key}
        <a class="btn btn-primary" href="#{$commands_id}">{__("travel_core.jobs_stopped_check")}</a>
    {else}
        <a class="btn btn-primary" href="{"travel_tools.manage"|fn_url}#travel-cron-key-title">{__("travel_core.jobs_set_key")}</a>
    {/if}
    <details class="travel-cron-stopped__jobs">
        <summary class="travel-fold">{include file="addons/travel_core/components/fold_chevron.tpl"}<span>{$alert.show|escape:html}</span></summary>
        <ul class="travel-cron-stopped__list">
            {foreach from=$alert.jobs item=_job}
                <li class="travel-cron-stopped__job" data-travel-cron-for="{$_job.mode|escape:html}">
                    <span class="travel-cron-stopped__what">
                        <strong>{$_job.name|escape:html}</strong>
                        {if $_job.kind == "late"}
                            <span class="travel-cron-pill travel-cron-pill--warn"><i class="icon-time" aria-hidden="true"></i> {__("travel_core.jobs_state_late")}</span>
                            <span class="travel-cron-hint">{__("travel_core.jobs_finished_at", ["[date]" => $_job.at|date_format:$_format])}</span>
                        {else}
                            <span class="travel-cron-pill travel-cron-pill--none">{__("travel_core.jobs_state_never")}</span>
                        {/if}
                    </span>
                    {include file="addons/travel_core/components/run_job.tpl" run_dispatch=$run_dispatch job=$_job.mode label=__("travel_core.jobs_run") class="btn" show="row"}
                </li>
            {/foreach}
        </ul>
    </details>
</li>
