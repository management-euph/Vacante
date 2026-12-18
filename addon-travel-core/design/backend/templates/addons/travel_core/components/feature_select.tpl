{*
 * One CS-Cart feature choice on a Feature Mappings tab (FeatureGroupChoice):
 * the tab's group first, then the other groups and the features in no group,
 * one <optgroup> each. Under it, a flag when the chosen feature sits outside
 * the tab's group, with a link to change its group in Products › Features
 * (this page never moves a feature), or when it no longer exists.
 *
 * Each feature reads as Products › Features names it: its admin Name and its
 * id ("Beach access #5"), so features sharing a storefront name stay apart.
 *
 * Params: name, selected (feature_id), optgroups, placement, label (for the
 * screen reader), group_name (the tab's group), feature_group (the chosen
 * feature's group, "" when it is in none).
 *}
<select name="{$name}" aria-label="{$label}">
    <option value="0">{__("travel_core.fmc_not_mapped")}</option>
    {foreach $optgroups as $optgroup}
        {if $optgroup.group_id}
            {$optgroup_name = $optgroup.name|default:"#`$optgroup.group_id`"}
            {if $optgroup.chosen}{$optgroup_label = __("travel_core.fm_optgroup_chosen", ["[group]" => $optgroup_name])}{else}{$optgroup_label = $optgroup_name}{/if}
        {else}
            {$optgroup_label = __("travel_core.fmc_ungrouped")}
        {/if}
        <optgroup label="{$optgroup_label|escape:"html"}">
            {foreach $optgroup.features as $feature_id => $feature}
                <option value="{$feature_id}"{if $selected == $feature_id} selected="selected"{/if}>{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>
            {/foreach}
        </optgroup>
    {/foreach}
</select>
{if $placement == "outside"}
    <div class="travel-fm-flag">
        <span class="travel-fm-bad">{if $feature_group}{__("travel_core.fm_outside_group", ["[group]" => $group_name|escape:"html", "[current]" => $feature_group|escape:"html"])}{else}{__("travel_core.fm_outside_group_none", ["[group]" => $group_name|escape:"html"])}{/if}</span>
        &middot; <a href="{"product_features.update?feature_id=`$selected`"|fn_url}" target="_blank" rel="noopener noreferrer">{__("travel_core.fm_change_group")} &rarr;</a>
    </div>
{elseif $placement == "missing"}
    <div class="travel-fm-flag"><span class="travel-fm-bad">{__("travel_core.fm_feature_missing", ["[id]" => $selected])}</span></div>
{/if}
