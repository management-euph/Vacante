{*
 * One CS-Cart feature choice on a Feature Mappings tab: every feature, by
 * CS-Cart feature group, the features in no group last (FeatureOptgroups).
 * Under it, the group the chosen feature is in, and Edit, which opens that
 * feature in Products › Features in a new tab: its group and categories are
 * set there, never here. A feature that no longer exists is flagged instead.
 *
 * The line follows the row's choice before Save (feature-mapping-form.js,
 * loaded by components/feature_form_foot.tpl): each <optgroup> carries its
 * line's text, and the script puts the chosen feature's id in Edit's address.
 *
 * Each feature reads as Products › Features names it: its admin Name and its
 * id ("Beach access #5"), so features sharing a storefront name stay apart.
 *
 * Params: name, selected (feature_id), missing (that feature no longer
 * exists), optgroups, label (for the screen reader); optional: note (a line
 * before the group about the saved feature, hidden while the row holds
 * another choice), note_warn, and mark_unset (an unset row's list is
 * outlined).
 *}
{$mark_unset = $mark_unset|default:false}
{$feature_in = ""}
<div class="travel-fg-field{if $mark_unset && $selected <= 0} is-unset{/if}" data-travel-fg-field{if $mark_unset} data-travel-fg-mark-unset{/if}{if $missing} data-travel-fg-missing{/if}>
    <select name="{$name}" aria-label="{$label}" data-travel-fg-feature>
        <option value="0">{__("travel_core.fmc_not_mapped")}</option>
        {foreach $optgroups as $optgroup}
            {if $optgroup.group_id}
                {$optgroup_name = $optgroup.name|default:"#`$optgroup.group_id`"}
                {$optgroup_in = __("travel_core.fg_tag_in", ["[group]" => $optgroup_name])}
            {else}
                {$optgroup_name = __("travel_core.fmc_ungrouped")}
                {$optgroup_in = __("travel_core.fg_tag_none")}
            {/if}
            {if $selected > 0 && isset($optgroup.features[$selected])}{$feature_in = $optgroup_in}{/if}
            <optgroup label="{$optgroup_name|escape:"html"}" data-travel-fg-in="{$optgroup_in|escape:"html"}">
                {foreach $optgroup.features as $feature_id => $feature}
                    <option value="{$feature_id}"{if $selected == $feature_id} selected="selected"{/if}>{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>
                {/foreach}
            </optgroup>
        {/foreach}
    </select>
    <div class="travel-fg-meta">
        {if $note}<span class="travel-fg-meta__note{if $note_warn|default:false} is-warn{/if}" data-travel-fg-saved-note>{$note}</span>{/if}
        <span class="travel-fg-meta__group" data-travel-fg-group{if !$feature_in} hidden{/if}>
            <span class="travel-fg-tag" data-travel-fg-group-text>{$feature_in|escape:"html"}</span>
            <a class="travel-fg-edit" href="{"product_features.update?feature_id=`$selected`"|fn_url}" target="_blank" rel="noopener noreferrer" title="{__("travel_core.fg_edit")|escape:"html"}" aria-label="{__("edit")}: {$label}">{__("edit")}<span aria-hidden="true"> &nearr;</span></a>
        </span>
    </div>
    {if $missing}
        <div class="travel-fm-flag" data-travel-fg-saved-note><span class="travel-fm-bad">{__("travel_core.fm_feature_missing", ["[id]" => $selected])}</span></div>
    {/if}
</div>
