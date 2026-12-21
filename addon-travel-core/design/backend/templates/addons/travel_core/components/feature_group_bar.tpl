{** The feature group a Feature Mappings tab lists first (FeatureGroupChoice),
   as a bar across the top of the tab's form, alike on the Hotels, Circuits
   and Packages tabs:

   - the choice;
   - the check beside it: where the chosen features stand against the group
     (FeatureGroupChoice::summary()), and, when every one sits in one other
     group, a button that chooses that group;
   - once anything in the form changes, "Not saved yet" with Undo and Save.

   The server writes the check as saved. feature-group-bar.js keeps it, each
   row's group tag (feature_select.tpl) and the lists' order up to date as
   the group or a feature changes, before Save; its texts are on the bar.

   Params: id and name (the select's), label, groups (id => name), group_id
   (the saved group, 0 for none), group_name, summary. **}
{$total = $summary.total|default:0}
{$outside = $summary.outside|default:0}
{$home_id = $summary.home_id|default:0}
{$home_name = $summary.home_name|default:"#`$home_id`"}
{$group_label = $group_name|default:"#`$group_id`"}
{if !$group_id}
    {$check_state = "none"}
    {$check_text = __("travel_core.fg_check_any")}
{elseif !$total}
    {$check_state = "none"}
    {$check_text = __("travel_core.fg_check_empty")}
{elseif !$outside}
    {$check_state = "in"}
    {if $total == 1}
        {$check_text = __("travel_core.fg_check_one_in", ["[group]" => $group_label])}
    {else}
        {$check_text = __("travel_core.fg_check_all_in", ["[count]" => $total, "[group]" => $group_label])}
    {/if}
{else}
    {$check_state = "out"}
    {if $total == 1}
        {$check_text = __("travel_core.fg_check_one_out", ["[group]" => $group_label])}
    {elseif $outside == 1}
        {$check_text = __("travel_core.fg_check_out_one", ["[total]" => $total, "[group]" => $group_label])}
    {else}
        {$check_text = __("travel_core.fg_check_out", ["[count]" => $outside, "[total]" => $total, "[group]" => $group_label])}
    {/if}
{/if}
<div class="travel-fg-bar" data-travel-fg-bar
     data-travel-fg-any="{__("travel_core.fg_check_any")|escape:"html"}"
     data-travel-fg-empty="{__("travel_core.fg_check_empty")|escape:"html"}"
     data-travel-fg-all-in="{__("travel_core.fg_check_all_in")|escape:"html"}"
     data-travel-fg-one-in="{__("travel_core.fg_check_one_in")|escape:"html"}"
     data-travel-fg-out="{__("travel_core.fg_check_out")|escape:"html"}"
     data-travel-fg-out-one="{__("travel_core.fg_check_out_one")|escape:"html"}"
     data-travel-fg-one-out="{__("travel_core.fg_check_one_out")|escape:"html"}"
     data-travel-fg-home-all="{__("travel_core.fg_home_all")|escape:"html"}"
     data-travel-fg-home-one="{__("travel_core.fg_home_one")|escape:"html"}"
     data-travel-fg-use-text="{__("travel_core.fg_use")|escape:"html"}"
     data-travel-fg-tag-in="{__("travel_core.fg_tag_in")|escape:"html"}"
     data-travel-fg-tag-out="{__("travel_core.fg_tag_out")|escape:"html"}"
     data-travel-fg-tag-out-none="{__("travel_core.fg_tag_out_none")|escape:"html"}"
     data-travel-fg-tag-none="{__("travel_core.fg_tag_none")|escape:"html"}"
     data-travel-fg-change="{__("travel_core.fg_change")|escape:"html"}"
     data-travel-fg-change-title="{__("travel_core.fm_change_group")|escape:"html"}"
     data-travel-fg-change-url="{"product_features.update?feature_id=0"|fn_url}">
    <div class="travel-fg-bar__row">
        <label class="travel-fg-bar__label" for="{$id}">{$label}</label>
        <select class="travel-fg-bar__select" id="{$id}" name="{$name}" aria-describedby="{$id}_check {$id}_hint" data-travel-fg-group-select>
            <option value="0">{__("travel_core.fmc_group_any")}</option>
            {foreach $groups as $option_id => $option_name}
                <option value="{$option_id}"{if $group_id == $option_id} selected="selected"{/if}>{$option_name|default:"#`$option_id`"|escape:"html"}</option>
            {/foreach}
        </select>
        <div class="travel-fg-check">
            <span class="travel-fg-check__chip is-{$check_state}" id="{$id}_check" role="status" data-travel-fg-chip>{$check_text|escape:"html"}</span>
            <span class="travel-fg-check__home" data-travel-fg-home{if $check_state != "out" || !$home_id} hidden{/if}>
                <span data-travel-fg-home-text>{if $home_id}{if $total == 1}{__("travel_core.fg_home_one", ["[group]" => $home_name])|escape:"html"}{else}{__("travel_core.fg_home_all", ["[group]" => $home_name])|escape:"html"}{/if}{/if}</span>
                <button type="button" class="btn travel-fg-check__use" data-travel-fg-use="{$home_id}">{if $home_id}{__("travel_core.fg_use", ["[group]" => $home_name])|escape:"html"}{/if}</button>
            </span>
        </div>
        <div class="travel-fg-bar__unsaved" data-travel-fg-unsaved hidden>
            <span class="travel-fg-unsaved">{__("travel_core.fg_unsaved")}</span>
            <button type="button" class="btn" data-travel-fg-undo>{__("travel_core.fg_undo")}</button>
            <button type="submit" class="btn btn-primary">{__("save")}</button>
        </div>
    </div>
    <p class="travel-fg-bar__hint" id="{$id}_hint">{__("travel_core.fm_group_hint")}</p>
</div>
{script src="js/addons/travel_core/feature-group-bar.js"}
