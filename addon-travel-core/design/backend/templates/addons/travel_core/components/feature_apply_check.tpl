{** Above the Apply button of the Circuits and Packages tabs: what it writes
   from the saved choices, and what it skips and why, by the rules the
   writers follow (FeatureTabView::apply()). While a choice is not saved yet
   the script holds the button and shows "Save first": Apply is a form of its
   own, so it would leave the choice out. The form's data-travel-fg-apply is
   how many details it writes; at 0 the button stays off.

   Params: apply. **}
<div class="travel-fm-apply__check">
    <strong>{__("travel_core.fga_title")}</strong>
    <ul>
        {foreach $apply.lines as $line}
            <li>{$line|escape:"html"}</li>
        {/foreach}
    </ul>
    <span class="travel-fm-apply__save" data-travel-fg-save-first hidden>{__("travel_core.fga_save_first")}</span>
</div>
