{** A job that is running: its pill, with room for the clock cron-jobs.js
   keeps beside it ("Rulează · 0:12", how long the run has been going; hidden
   until the script fills it). Printed in the job's row (job_row.tpl), and in
   the jobs card's <template> for a run started from the row (jobs_card.tpl),
   so both read the same. **}
<span class="travel-cron-pill travel-cron-pill--none"><i class="icon-refresh" aria-hidden="true"></i> {__("travel_core.jobs_state_running")}<span class="travel-cron-elapsed" data-travel-cron-elapsed hidden> <span aria-hidden="true">·</span> <span role="timer"></span></span></span>
