{*
 * One CS-Cart feature choice on a Feature Mappings page: every feature, by
 * CS-Cart feature group, the features in no group last (FeatureOptgroups).
 * Each reads as Products › Features names it: its admin Name and its id
 * ("Beach access #5"), so features sharing a storefront name stay apart.
 *
 * Hotels, circuits and packages share no feature, so one that another tab
 * uses can't be chosen. The feature saved here still can, whoever else uses
 * it: Save keeps it until another is chosen.
 *
 * Under the list: the chosen feature's style, the group it is in, and Edit,
 * which opens it in Products › Features in a new tab (its style, group and
 * categories are set there, never here); then what is wrong with it: another
 * detail uses it too, its style cannot hold this detail, none of its values
 * is linked, or it no longer exists.
 *
 * All of it follows the choice before Save (feature-mapping-form.js, loaded
 * by components/feature_form_texts.tpl). The script also says in the list
 * itself what each feature is used for ("Transport #21 · used by Packages ›
 * Transport"), the form's other rows included: the feature a row holds, and
 * on Hotels the ones its values have (data-travel-fg-values).
 *
 * Params: name, choice (FeatureTabView::choice() or valueChoice()),
 * optgroups, label (for the screen reader); optional: select_id, and unset_note
 * (the line while no feature is chosen; the list is then outlined).
 *}
{$unset_note = $unset_note|default:""}
{$feature_in = ""}
<div class="travel-fg-field{if $unset_note && $choice.feature_id <= 0} is-unset{/if}" data-travel-fg-field data-travel-fg-name="{$choice.name|escape:"html"}" data-travel-fg-fits="{$choice.styles}"{if $choice.values} data-travel-fg-values="{$choice.values|escape:"html"}"{/if}{if $choice.facility} data-travel-fg-facility{/if}{if $choice.gone} data-travel-fg-gone{/if}>
    <select name="{$name}"{if $select_id|default:""} id="{$select_id}"{/if} aria-label="{$label}" data-travel-fg-feature>
        <option value="0">{__("travel_core.fmc_not_mapped")}</option>
        {foreach $optgroups as $optgroup}
            {if $optgroup.group_id}
                {$optgroup_name = $optgroup.name|default:"#`$optgroup.group_id`"}
                {$optgroup_in = __("travel_core.fg_tag_in", ["[group]" => $optgroup_name])}
            {else}
                {$optgroup_name = __("travel_core.fmc_ungrouped")}
                {$optgroup_in = __("travel_core.fg_tag_none")}
            {/if}
            {if $choice.feature_id > 0 && isset($optgroup.features[$choice.feature_id])}{$feature_in = $optgroup_in}{/if}
            <optgroup label="{$optgroup_name|escape:"html"}" data-travel-fg-in="{$optgroup_in|escape:"html"}">
                {foreach $optgroup.features as $feature_id => $feature}
                    {$used = $choice.uses.$feature_id|default:[]}
                    <option value="{$feature_id}" data-travel-fg-type="{$feature.style}"{if $used} data-travel-fg-used="{$used.text|escape:"html"}" data-travel-fg-uses="{$used.count}"{/if}{if $choice.feature_id == $feature_id} selected="selected"{elseif $used && $used.blocked} disabled="disabled"{/if}>{if $feature.name}{$feature.name|escape:"html"} {/if}#{$feature_id}</option>
                {/foreach}
            </optgroup>
        {/foreach}
    </select>
    <div class="travel-fg-meta">
        {if $unset_note}<span class="travel-fg-meta__note is-warn" data-travel-fg-unset{if $choice.feature_id > 0} hidden{/if}>{$unset_note}</span>{/if}
        <span class="travel-fg-meta__group" data-travel-fg-group{if !$feature_in} hidden{/if}>
            <span class="travel-fg-meta__note" data-travel-fg-type-name>{if $choice.style}{$feature_style = $choice.style}{__("travel_core.fmc_type_`$feature_style`")}{/if}</span>
            <span class="travel-fg-tag" data-travel-fg-group-text>{$feature_in|escape:"html"}</span>
            <a class="travel-fg-edit" href="{"product_features.update?feature_id=`$choice.feature_id`"|fn_url}" target="_blank" rel="noopener noreferrer" title="{__("travel_core.fg_edit")|escape:"html"}" aria-label="{__("edit")}: {$label}">{__("edit")}<span aria-hidden="true"> &nearr;</span></a>
        </span>
    </div>
    {* Read out as they appear *}
    <div class="travel-fg-flags" aria-live="polite">
        <div class="travel-fm-flag" data-travel-fg-also{if !$choice.also} hidden{/if}><span class="travel-fm-bad">{$choice.also|escape:"html"}</span></div>
        <div class="travel-fm-flag" data-travel-fg-misfit{if !$choice.misfit} hidden{/if}><span class="travel-fm-bad">{$needs = $choice.need}{__("travel_core.fmp_needs_`$needs`")}</span></div>
        {if $choice.unlinked}<div class="travel-fm-flag" data-travel-fg-saved-note><span class="travel-fm-bad">{$choice.unlinked|escape:"html"}</span></div>{/if}
        {if $choice.gone}<div class="travel-fm-flag" data-travel-fg-saved-note><span class="travel-fm-bad">{__("travel_core.fm_feature_missing", ["[id]" => $choice.feature_id])}</span></div>{/if}
    </div>
</div>
