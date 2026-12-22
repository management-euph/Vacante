{** The end of a Feature Mappings form (the Hotels, Circuits and Packages
   tabs): Save, and before it "Not saved yet" with Undo while a choice
   differs from what was loaded. feature-mapping-form.js shows it, and keeps
   the lines under each row's list up to date (components/feature_select.tpl). **}
<span class="travel-fg-unsaved" data-travel-fg-unsaved hidden>
    {__("travel_core.fg_unsaved")}
    <button type="button" class="btn" data-travel-fg-undo>{__("travel_core.fg_undo")}</button>
</span>
<button type="submit" class="btn btn-primary">{__("save")}</button>
{include file="addons/travel_core/components/feature_form_texts.tpl"}
