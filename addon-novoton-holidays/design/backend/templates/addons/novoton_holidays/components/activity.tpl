{* Recent sync activity on the dashboard, CS-Cart paginated.

   common/pagination.tpl is a PAIR: the first include opens the
   cm-pagination-container, the second draws « ‹ [from - to / total] › » and
   closes it; both read $search (page, items_per_page, total_items), which
   the controller assigns.

   Each row reads as the jobs card does: the job's name with its log type
   under it, and how long it ran in minutes (Services\SyncActivityView). The
   list narrows to the failed runs and to one job's rows: the job filter is a
   plain GET form with its own Show button (choosing in the select changes
   nothing until then), and Toate / Eșuate keep the job chosen.

   "Delete logs…" (shown when the log has rows) opens a dialog: what to delete,
   and how many rows that is for each choice (Services\SyncLogClearView, counted
   with the delete's own rule; js/addons/novoton_holidays/sync-log-clear.js
   swaps them as the admin chooses). It posts to novoton_holidays.delete_logs
   with the security_hash. The dialog sits outside the pagination container,
   which the pager redraws. *}
<section class="travel-cron-card travel-cron-card--flush novoton-activity" aria-labelledby="novoton-activity-title">
    <div class="travel-cron-card__head travel-cron-card__head--pad">
        <h3 id="novoton-activity-title">{__("novoton_holidays.dash_activity_title")}</h3>
        <div class="novoton-activity__tools">
            <div class="btn-group" role="group">
                <a class="btn{if !$search.activity} active{/if}" href="{$novoton_activity_links.all|fn_url}#novoton-activity-title" aria-current="{if !$search.activity}true{else}false{/if}">{__("novoton_holidays.dash_activity_all", ["[n]" => $novoton_activity_all])}</a>
                <a class="btn{if $search.activity} active{/if}" href="{$novoton_activity_links.failed|fn_url}#novoton-activity-title" aria-current="{if $search.activity}true{else}false{/if}">{__("novoton_holidays.dash_activity_failed", ["[n]" => $novoton_activity_failed])}</a>
            </div>
            {if $novoton_activity_jobs}
                <form class="novoton-activity__filter" action="{""|fn_url}#novoton-activity-title" method="get">
                    <input type="hidden" name="dispatch" value="novoton_holidays.manage" />
                    {if $search.activity}<input type="hidden" name="activity" value="{$search.activity|escape:html}" />{/if}
                    <label for="novoton-activity-job">{__("novoton_holidays.dash_col_job")}</label>
                    <select id="novoton-activity-job" name="job">
                        <option value="">{__("novoton_holidays.dash_activity_job_all")}</option>
                        {foreach from=$novoton_activity_jobs item=_choice}
                            <option value="{$_choice.value|escape:html}"{if $_choice.value == $search.job} selected{/if}>{$_choice.label|escape:html}</option>
                        {/foreach}
                    </select>
                    <button type="submit" class="btn">{__("novoton_holidays.dash_activity_job_show")}</button>
                </form>
            {/if}
            {if $novoton_logs_clear}
                <button type="button" class="btn novoton-activity__clear" aria-haspopup="dialog" aria-controls="novoton-logs-clear" data-novoton-logs-clear-open>{__("novoton_holidays.dash_logs_clear_open")}</button>
            {/if}
        </div>
    </div>
    {if $novoton_logs_clear}
        <dialog id="novoton-logs-clear" class="novoton-logs-clear" aria-labelledby="novoton-logs-clear-title" data-novoton-logs-clear data-choices="{$novoton_logs_clear.choices|json_encode|escape:html}">
            <form action="{""|fn_url}" method="post" class="novoton-logs-clear__form">
                <input type="hidden" name="dispatch" value="novoton_holidays.delete_logs" />
                <input type="hidden" name="security_hash" value="{$security_hash}" />
                <h2 id="novoton-logs-clear-title" class="novoton-logs-clear__title">{__("novoton_holidays.dash_logs_clear_title")}</h2>
                <p class="novoton-logs-clear__intro">{__("novoton_holidays.dash_logs_clear_intro")}</p>
                <fieldset class="novoton-logs-clear__choices">
                    <legend>{__("novoton_holidays.dash_logs_clear_what")}</legend>
                    <label class="novoton-logs-clear__choice">
                        <input type="radio" name="scope" value="older" checked />
                        {__("novoton_holidays.dash_logs_clear_older")}
                        <select name="days" aria-label="{__("novoton_holidays.dash_logs_clear_age")|escape:html}">
                            {foreach from=$novoton_logs_clear.ages item=_age}
                                <option value="{$_age.days}"{if $_age@first} selected{/if}>{$_age.label|escape:html}</option>
                            {/foreach}
                        </select>
                    </label>
                    <label class="novoton-logs-clear__choice">
                        <input type="radio" name="scope" value="all" />
                        {__("novoton_holidays.dash_logs_clear_all")}
                    </label>
                    <label class="novoton-logs-clear__choice novoton-logs-clear__choice--keep">
                        <input type="checkbox" name="keep_failed" value="Y" checked />
                        {__("novoton_holidays.dash_logs_clear_keep_failed")}
                    </label>
                </fieldset>
                <p class="novoton-logs-clear__kept"><i class="icon-lock" aria-hidden="true"></i> <span>{__("novoton_holidays.dash_logs_clear_kept")}</span></p>
                <div class="novoton-logs-clear__foot">
                    <p class="novoton-logs-clear__count" aria-live="polite" data-novoton-logs-clear-line>{$novoton_logs_clear.initial.line|escape:html}</p>
                    <div class="novoton-logs-clear__buttons">
                        <button type="button" class="btn" data-novoton-logs-clear-cancel>{__("novoton_holidays.dash_logs_clear_cancel")}</button>
                        <button type="submit" class="btn btn-danger novoton-logs-clear__submit" data-novoton-logs-clear-submit{if !$novoton_logs_clear.initial.n} disabled{/if}>{$novoton_logs_clear.initial.button|escape:html}</button>
                    </div>
                </div>
            </form>
        </dialog>
        {script src="js/addons/novoton_holidays/sync-log-clear.js"}
    {/if}
    {include file="common/pagination.tpl" save_current_page=true}
    {if $recent_syncs}
        <table class="table table-middle travel-cron-table">
            <thead>
                <tr>
                    <th>{__("novoton_holidays.dash_col_date")}</th>
                    <th>{__("novoton_holidays.dash_col_job")}</th>
                    <th class="right">{__("novoton_holidays.dash_col_total")}</th>
                    <th class="right">{__("novoton_holidays.dash_col_updated")}</th>
                    <th class="right">{__("novoton_holidays.dash_col_failed")}</th>
                    <th>{__("novoton_holidays.dash_col_status")}</th>
                    <th class="right">{__("novoton_holidays.dash_col_duration")}</th>
                </tr>
            </thead>
            <tbody>
                {foreach from=$recent_syncs item=log}
                    <tr>
                        <td>{$log.date|date_format:"`$settings.Appearance.date_format`, `$settings.Appearance.time_format`"}</td>
                        <td>
                            {if $log.name}
                                <strong>{$log.name|escape:html}</strong>
                                <div><code class="travel-cron-job__mode">{$log.code|escape:html}</code></div>
                            {else}
                                <code>{$log.code|escape:html}</code>
                            {/if}
                        </td>
                        <td class="right">{$log.total}</td>
                        <td class="right">{$log.updated}</td>
                        <td class="right{if $log.failed > 0} travel-cron-text--bad{/if}">{$log.failed}</td>
                        <td>
                            {if $log.status == 'completed'}
                                <span class="travel-cron-pill travel-cron-pill--ok"><i class="icon-ok" aria-hidden="true"></i> {__("novoton_holidays.dash_activity_ok")}</span>
                            {elseif $log.status == 'failed'}
                                <span class="travel-cron-pill travel-cron-pill--bad"><i class="icon-remove" aria-hidden="true"></i> {__("novoton_holidays.dash_run_failed")}</span>
                                {if $log.error}<div class="travel-cron-hint travel-cron-hint--bad">{$log.error|truncate:160|escape:html}</div>{/if}
                            {elseif $log.status == 'running'}
                                <span class="travel-cron-pill travel-cron-pill--none"><i class="icon-refresh" aria-hidden="true"></i> {__("novoton_holidays.dash_run_running")}</span>
                            {else}
                                <span class="travel-cron-pill travel-cron-pill--none">{$log.status|escape:html}</span>
                            {/if}
                        </td>
                        <td class="right novoton-activity__duration">{$log.duration|escape:html|default:"—"}</td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
    {else}
        <p class="novoton-activity__empty muted">{if $search.activity || $search.job}{__("novoton_holidays.dash_activity_none_filtered")}{else}{__("novoton_holidays.dash_activity_none")}{/if}</p>
    {/if}
    {include file="common/pagination.tpl" save_current_page=true}
</section>
