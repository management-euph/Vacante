{*
 * Feature Mappings › Packages — which CS-Cart feature each package fact is
 * written to (PackageFeaturesPageView). A package is a hotel sold with
 * transport, so the facts go to the hotel's own product. The feature keeps
 * its own style: Nights is the shortest stay in a number feature and each
 * length in a list; "Package available" needs a single checkbox. Transport
 * and month are linked to the values the admin created; departure cities and
 * airports get a value created when it is missing. A feature that already
 * holds a hotel detail (Feature Mappings › Hotels) is flagged and never
 * written. Every feature is offered, the tab's group first
 * (components/feature_select.tpl).
 *}
{capture name="mainbox"}

{include file="addons/travel_core/views/travel_feature_mappings/tabs.tpl"}

{$pp = $package_page}

<p class="travel-fm-intro">{__("travel_core.fmp_intro")}</p>

<form action="{"travel_circuit_features.update_packages"|fn_url}" method="post" name="package_features_form" class="form-horizontal">
    <input type="hidden" name="security_hash" value="{$security_hash}">

    <div class="control-group">
        <label class="control-label" for="fmp_group">{__("travel_core.fmp_group")}</label>
        <div class="controls">
            <select id="fmp_group" name="package_features[group_id]">
                <option value="0">{__("travel_core.fmc_group_any")}</option>
                {foreach $pp.groups as $group_id => $group_name}
                    <option value="{$group_id}"{if $pp.group_id == $group_id} selected="selected"{/if}>{$group_name}</option>
                {/foreach}
            </select>
            <p class="muted description">{__("travel_core.fm_group_hint")}</p>
        </div>
    </div>

    <div class="table-responsive-wrapper">
    <table class="table table-middle table--relative table-responsive">
        <thead>
            <tr>
                <th width="16%">{__("travel_core.fmp_col_fact")}</th>
                <th width="24%">{__("travel_core.fmc_col_feature")}</th>
                <th width="14%">{__("travel_core.fmc_col_type")}</th>
                <th>{__("travel_core.fmc_col_rule")}</th>
                <th width="12%">{__("travel_core.fmp_col_suppliers")}</th>
            </tr>
        </thead>
        <tbody>
        {foreach $pp.rows as $row}
            {$field = $row.field}
            <tr>
                <td data-th="{__("travel_core.fmp_col_fact")}"><strong>{__("travel_core.fmp_field_`$field`")}</strong></td>
                <td data-th="{__("travel_core.fmc_col_feature")}">
                    {include file="addons/travel_core/components/feature_select.tpl"
                        name="package_features[features][`$field`]"
                        selected=$row.feature_id
                        optgroups=$pp.optgroups
                        placement=$row.placement
                        label=__("travel_core.fmp_field_`$field`")
                        group_name=$pp.group_name
                        feature_group=$row.feature_group
                    }
                    {if $row.hotel_detail}
                        {$hotel_detail = $row.hotel_detail}
                        <div class="travel-fm-flag"><span class="travel-fm-bad">{__("travel_core.fmp_hotel_detail", ["[detail]" => __("travel_core.fmh_field_`$hotel_detail`")])}</span></div>
                    {/if}
                </td>
                <td data-th="{__("travel_core.fmc_col_type")}">
                    {if !$row.style}
                        <span class="muted">—</span>
                    {elseif $row.style == "C" && !$row.needs}
                        {__("travel_core.fmp_style_checkbox")}
                    {else}
                        {$feature_style = $row.style}{__("travel_core.fmc_type_`$feature_style`")}
                    {/if}
                    {if $row.needs}
                        {$needs = $row.needs}
                        <div class="travel-fm-flag"><span class="travel-fm-bad">{__("travel_core.fmp_needs_`$needs`")}</span></div>
                    {/if}
                </td>
                <td data-th="{__("travel_core.fmc_col_rule")}">{__("travel_core.fmp_rule_`$field`")}</td>
                <td data-th="{__("travel_core.fmp_col_suppliers")}">{if $row.suppliers}{", "|implode:$row.suppliers|escape:"html"}{else}<span class="muted">—</span>{/if}</td>
            </tr>
        {/foreach}
        </tbody>
    </table>
    </div>

    <p class="muted">{__("travel_core.fmp_later")}</p>

    <h4>{__("travel_core.fmc_transport_values")}</h4>
    {if $pp.transport_variants}
        {foreach $pp.transports as $code}
            <div class="control-group">
                <label class="control-label" for="fmp_transport_{$code}"><code>{$code}</code></label>
                <div class="controls">
                    <select id="fmp_transport_{$code}" name="package_features[values][transport][{$code}]">
                        <option value="0">{__("travel_core.fmc_not_linked")}</option>
                        {foreach $pp.transport_variants as $variant_id => $variant_name}
                            <option value="{$variant_id}"{if $pp.config.values.transport.$code == $variant_id} selected="selected"{/if}>{$variant_name}</option>
                        {/foreach}
                    </select>
                </div>
            </div>
        {/foreach}
    {else}
        <p class="muted">{__("travel_core.fmc_values_first")}</p>
    {/if}

    <h4>{__("travel_core.fmc_month_values")}</h4>
    {if $pp.month_variants}
        <p class="muted">{__("travel_core.fmc_month_hint")}</p>
        {for $month = 1 to 12}
            <div class="control-group">
                <label class="control-label" for="fmp_month_{$month}">{__("travel_core.fmc_month_`$month`")}</label>
                <div class="controls">
                    <select id="fmp_month_{$month}" name="package_features[values][month][{$month}]">
                        <option value="0">{__("travel_core.fmc_not_linked")}</option>
                        {foreach $pp.month_variants as $variant_id => $variant_name}
                            <option value="{$variant_id}"{if $pp.config.values.month.$month == $variant_id} selected="selected"{/if}>{$variant_name}</option>
                        {/foreach}
                    </select>
                </div>
            </div>
        {/for}
    {else}
        <p class="muted">{__("travel_core.fmc_values_first")}</p>
    {/if}

    <div class="buttons-container">
        <button type="submit" class="btn btn-primary">{__("save")}</button>
    </div>
</form>

{* cm-confirm asks first; cm-comet shows CS-Cart's progress bar while every
   supplier's hotel products are written. *}
<form action="{"travel_circuit_features.apply_packages"|fn_url}" method="post" class="form-inline travel-fm-apply">
    <input type="hidden" name="security_hash" value="{$security_hash}">
    <button type="submit"
            class="btn cm-confirm cm-comet"
            data-ca-confirm-text="{__("travel_core.fmp_apply_confirm")|escape:"html"}">
        <i class="icon-magic"></i> {__("travel_core.fmp_apply")}
    </button>
    <span class="muted">{__("travel_core.fmp_apply_hint")}</span>
</form>

{/capture}

{include file="common/mainbox.tpl"
    title=__("travel_core.feature_mappings")
    content=$smarty.capture.mainbox
}
