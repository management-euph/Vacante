{* Run one cron job from a provider's dashboard, through the add-on's own
   run_job action (novoton_holidays.run_job, …).

   A POST form, never a link to the public cron URL — that URL carries the
   shared cron key, which a link leaks into browser history and Referer
   headers, and a GET "Reset" can be fired by any page the admin opens. CS-Cart
   checks the security_hash. (The ⋯ menu's Run cron URL is the one link to
   it, the plain run only, which the admin chooses to open: job_row.tpl.)

   Where the job's log goes, cron-jobs.js (loaded by jobs_card.tpl) decides:
     show="row"    the job's row: the form is posted in the page, the row
                   shows the run going, then its new state and "View log";
                   a Run outside the row (Needs attention, a tool) runs
                   there too, and beside it the job's state shows while it
                   runs and how it ended;
     show="log"    a report (Check status, Reset progress): its log opens at
                   once in a window inside the page;
     none          a new window, posted into by the script (CS-Cart's admin
                   scripts took the submit over and ignored target="_blank").
   target="_blank" stays as the fallback without JavaScript.

   Params: run_dispatch (the add-on's run_job action), job (mode), label,
           action (status|force_full|reset|force, optional), class (button
           classes), confirm (question to ask first, optional), menuitem
           (true inside a ⋯ menu), show (row|log, optional). *}
<form action="{""|fn_url}" method="post" target="_blank" class="travel-cron-run-form"{if $confirm} data-travel-cron-confirm="{$confirm|escape:html}"{/if}{if $show} data-travel-cron-show="{$show|escape:html}"{/if}>
    <input type="hidden" name="dispatch" value="{$run_dispatch|escape:html}" />
    <input type="hidden" name="security_hash" value="{$security_hash}" />
    <input type="hidden" name="job" value="{$job|escape:html}" />
    {if $action}<input type="hidden" name="job_action" value="{$action|escape:html}" />{/if}
    <button type="submit" class="{$class|default:"btn"}"{if $menuitem} role="menuitem"{/if}>{$label}</button>
</form>
