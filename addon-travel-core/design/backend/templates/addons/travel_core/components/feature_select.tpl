{*
 * One CS-Cart feature choice on a Feature Mappings tab (FeatureGroupChoice):
 * the tab's group first, then the other groups and the features in no group,
 * one <optgroup> each. Under it, a tag says where the chosen feature stands
 * against the tab's group: in it, or in another group or none, with a link
 * to change its group in Products › Features (this page never moves a
 * feature); with no group chosen, just the group it is in. A feature that no
 * longer exists is flagged instead.
 *
 * The tag, the lists' order and the "(this tab's group)" label follow the
 * group bar's choice and the row's own choice as they change, before Save
 * (feature-group-bar.js, components/feature_group_bar.tpl): each <optgroup>
 * carries its group, its place with no group chosen and both its labels.
 *
 * Each feature reads as Products › Features names it: its admin Name and its
 * id ("Beach access #5"), so features sharing a storefront name stay apart.
 *
 * The tag names the group of the <optgroup> that holds the chosen feature,
 * as the script does.
 *
 * Params: name, selected (feature_id), optgroups, placement, label (for the
 * screen reader), group_id and group_name (the tab's group: 0 and "" for
 * none); optional: note (a line before the tag about the saved feature,
 * hidden while the row holds another choice), note_warn, and mark_unset (an
 * unset row's list is outlined).
 *}
{$mark_unset = $mark_unset|default:false}
{$feature_group = ""}
<div class="travel-fg-field{if $mark_unset && $selected <= 0} is-unset{/if}" data-travel-fg-field{if $mark_unset} data-travel-fg-mark-unset{/if}{if $placement == "missing"} data-travel-fg-missing{/if}>
    <select name="{$name}" aria-label="{$label}" data-travel-fg-feature>
        <option value="0">{__("travel_core.fmc_not_mapped")}</option>
        {foreach $optgroups as $optgroup}
            {if $optgroup.group_id}
                {$optgroup_name = $optgroup.name|default:"#`$optgroup.group_id`"}
                {$optgroup_chosen = __("travel_core.fm_optgroup_chosen", ["[group]" => $optgroup_name])}
            {else}
                {$optgroup_name = __("travel_core.fmc_ungrouped")}
                {$optgroup_chosen = $optgroup_name}
            {/if}
            {if $optgroup.chosen}{$optgroup_label = $optgroup_chosen}{else}{$optgroup_label = $optgroup_name}{/if}
            {if $optgroup.group_id && $selected > 0 && isset($optgroup.features[$selected])}{$feature_group = $optgroup_name}{/if}
            <optgroup label="{$optgroup_label|escape:"html"}" data-travel-fg-group="{$optgroup.group_id}" data-travel-fg-sort="{$optgroup.sort}" data-travel-fg-name="{if $optgroup.group_id}{$optgroup_name|escape:"html"}{/if}" data-travel-fg-plain="{$optgroup_name|escape:"html"}" data-travel-fg-chosen="{$optgroup_chosen|escape:"html"}">
                {foreach $optgroup.features as $feature_id => $feature}
                    <option value="{$feature_id}"{if $selected == $feature_id} selected="selected"{/if}>{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>
                {/foreach}
            </optgroup>
        {/foreach}
    </select>
    <div class="travel-fg-meta">
        {if $note}<span class="travel-fg-meta__note{if $note_warn|default:false} is-warn{/if}" data-travel-fg-saved-note>{$note}</span>{/if}
        <span class="travel-fg-meta__tag" data-travel-fg-tag>{strip}
            {if $selected > 0 && $placement != "missing" && $placement != "none"}
                {if !$group_id}
                    <span class="travel-fg-tag">{if $feature_group}{__("travel_core.fg_tag_in", ["[group]" => $feature_group])|escape:"html"}{else}{__("travel_core.fg_tag_none")}{/if}</span>
                {elseif $placement == "outside"}
                    <span class="travel-fg-tag is-out">{if $feature_group}{__("travel_core.fg_tag_out", ["[current]" => $feature_group, "[group]" => $group_name|default:"#`$group_id`"])|escape:"html"}{else}{__("travel_core.fg_tag_out_none", ["[group]" => $group_name|default:"#`$group_id`"])|escape:"html"}{/if}</span>
                    <a class="travel-fg-change" href="{"product_features.update?feature_id=`$selected`"|fn_url}" target="_blank" rel="noopener noreferrer" title="{__("travel_core.fm_change_group")|escape:"html"}">{__("travel_core.fg_change")}<span aria-hidden="true"> &nearr;</span></a>
                {else}
                    <span class="travel-fg-tag is-in">{__("travel_core.fg_tag_in", ["[group]" => $group_name|default:"#`$group_id`"])|escape:"html"}</span>
                {/if}
            {/if}
        {/strip}</span>
    </div>
    {if $placement == "missing"}
        <div class="travel-fm-flag" data-travel-fg-saved-note><span class="travel-fm-bad">{__("travel_core.fm_feature_missing", ["[id]" => $selected])}</span></div>
    {/if}
</div>
