{*
 * Feature Mappings › Packages — which CS-Cart feature each package fact is
 * written to (PackageFeaturesPageView). A package is a hotel sold with
 * transport, so the facts go to the hotel's own product. The feature keeps
 * its own style: Nights is the shortest stay in a number feature and each
 * length in a list; "Package available" needs a single checkbox. Transport
 * and month values are found by name, or the admin chooses one; those, and
 * departure cities and airports, get a value created when it is missing. Every feature is listed,
 * by CS-Cart feature group; one that Hotels or Circuits uses can't be chosen
 * (components/feature_select.tpl), and one that holds a hotel detail is never
 * written (PackageFeatureAssigner).
 *}
{capture name="mainbox"}

{include file="addons/travel_core/views/travel_feature_mappings/tabs.tpl"}

{$pp = $package_page}

<p class="travel-fm-intro">{__("travel_core.fmp_intro")}</p>

{include file="addons/travel_core/components/feature_attention.tpl" lines=$pp.attention}

<form action="{"travel_circuit_features.update_packages"|fn_url}" method="post" name="package_features_form" class="form-horizontal">
    <input type="hidden" name="security_hash" value="{$security_hash}">

    <div class="table-responsive-wrapper">
    <table class="table table-middle table--relative table-responsive">
        <thead>
            <tr>
                <th width="14%">{__("travel_core.fmp_col_fact")}</th>
                <th width="28%">{__("travel_core.fmc_col_feature")}</th>
                <th width="13%">{__("travel_core.fmc_col_type")}</th>
                <th>{__("travel_core.fmc_col_rule")}</th>
                <th width="11%">{__("travel_core.fmp_col_suppliers")}</th>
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
                        choice=$row.choice
                        optgroups=$pp.optgroups
                        label=__("travel_core.fmp_field_`$field`")
                    }
                </td>
                <td data-th="{__("travel_core.fmc_col_type")}">{include file="addons/travel_core/components/feature_need.tpl"}</td>
                <td data-th="{__("travel_core.fmc_col_rule")}">{__("travel_core.fmp_rule_`$field`")}</td>
                <td data-th="{__("travel_core.fmp_col_suppliers")}">{if $row.suppliers}{", "|implode:$row.suppliers|escape:"html"}{else}<span class="muted">—</span>{/if}</td>
            </tr>
        {/foreach}
        </tbody>
    </table>
    </div>

    <p class="muted">{__("travel_core.fmp_later")}</p>

    <p class="muted">{__("travel_core.fmc_values_hint")}</p>

    <h4>{__("travel_core.fmc_transport_values")}</h4>
    {if $pp.transport_variants}
        {foreach $pp.transports as $code}
            <div class="control-group">
                <label class="control-label" for="fmp_transport_{$code}"><code>{$code}</code></label>
                <div class="controls">
                    <select id="fmp_transport_{$code}" name="package_features[values][transport][{$code}]">
                        <option value="0">{__("travel_core.fmc_value_auto")}</option>
                        {foreach $pp.transport_variants as $variant_id => $variant_name}
                            <option value="{$variant_id}"{if $pp.values.transport.$code == $variant_id} selected="selected"{/if}>{$variant_name|escape:"html"}</option>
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
        {for $month = 1 to 12}
            <div class="control-group">
                <label class="control-label" for="fmp_month_{$month}">{__("travel_core.fmc_month_`$month`")}</label>
                <div class="controls">
                    <select id="fmp_month_{$month}" name="package_features[values][month][{$month}]">
                        <option value="0">{__("travel_core.fmc_value_auto")}</option>
                        {foreach $pp.month_variants as $variant_id => $variant_name}
                            <option value="{$variant_id}"{if $pp.values.month.$month == $variant_id} selected="selected"{/if}>{$variant_name|escape:"html"}</option>
                        {/foreach}
                    </select>
                </div>
            </div>
        {/for}
    {else}
        <p class="muted">{__("travel_core.fmc_values_first")}</p>
    {/if}

    <div class="buttons-container">
        {include file="addons/travel_core/components/feature_form_foot.tpl"}
    </div>
</form>

{* cm-confirm asks first; cm-comet shows CS-Cart's progress bar while every
   supplier's hotel products are written. *}
<form action="{"travel_circuit_features.apply_packages"|fn_url}" method="post" class="form-inline travel-fm-apply" data-travel-fg-apply="{$pp.apply.count}">
    <input type="hidden" name="security_hash" value="{$security_hash}">
    {include file="addons/travel_core/components/feature_apply_check.tpl" apply=$pp.apply}
    <button type="submit"
            class="btn cm-confirm cm-comet"
            data-ca-confirm-text="{__("travel_core.fmp_apply_confirm")|escape:"html"}"{if $pp.apply.count <= 0} disabled="disabled"{/if}>
        <i class="icon-magic"></i> {__("travel_core.fmp_apply")}
    </button>
    <span class="muted">{__("travel_core.fmp_apply_hint")}</span>
</form>

{/capture}

{include file="common/mainbox.tpl"
    title=__("travel_core.feature_mappings")
    content=$smarty.capture.mainbox
}
