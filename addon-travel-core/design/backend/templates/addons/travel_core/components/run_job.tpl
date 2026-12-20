{* Run one cron job from a provider's dashboard, through the add-on's own
   run_job action (novoton_holidays.run_job, …).

   A POST form, never a link to the public cron URL — that URL carries the
   shared cron key, which a link leaks into browser history and Referer
   headers, and a GET "Reset" can be fired by any page the admin opens. CS-Cart
   checks the security_hash. (The ⋯ menu's Run cron URL is the one link to
   it, the plain run only, which the admin chooses to open: job_row.tpl.) The job's log opens in a new window:
   cron-jobs.js (loaded by jobs_card.tpl) opens it and posts into it (CS-Cart's
   admin scripts took the submit over and ignored target="_blank", which stays
   as the no-JS fallback).

   Params: run_dispatch (the add-on's run_job action), job (mode), label,
           action (status|force_full|reset|force, optional), class (button
           classes), confirm (question to ask first, optional), menuitem
           (true inside a ⋯ menu). *}
<form action="{""|fn_url}" method="post" target="_blank" class="travel-cron-run-form"{if $confirm} data-travel-cron-confirm="{$confirm|escape:html}"{/if}>
    <input type="hidden" name="dispatch" value="{$run_dispatch|escape:html}" />
    <input type="hidden" name="security_hash" value="{$security_hash}" />
    <input type="hidden" name="job" value="{$job|escape:html}" />
    {if $action}<input type="hidden" name="job_action" value="{$action|escape:html}" />{/if}
    <button type="submit" class="{$class|default:"btn"}"{if $menuitem} role="menuitem"{/if}>{$label}</button>
</form>
