{*
 * Feature Mappings › Circuits — which CS-Cart feature each circuit fact is
 * written to (CircuitFeaturesPageView). The feature keeps its own style
 * (number, text, list), so the storefront filters stay CS-Cart's. Transport
 * and month values are found by name, or the admin chooses one; those, and
 * countries, departure cities and tags, get a value created when it is missing. Every feature is
 * listed, by CS-Cart feature group; one that Hotels or Packages uses can't be
 * chosen (components/feature_select.tpl).
 *}
{capture name="mainbox"}

{include file="addons/travel_core/views/travel_feature_mappings/tabs.tpl"}

{$cp = $circuit_page}

<p class="travel-fm-intro">{__("travel_core.fmc_intro")}</p>

{include file="addons/travel_core/components/feature_attention.tpl" lines=$cp.attention}

<form action="{"travel_circuit_features.update"|fn_url}" method="post" name="circuit_features_form" class="form-horizontal">
    <input type="hidden" name="security_hash" value="{$security_hash}">

    <div class="table-responsive-wrapper">
    <table class="table table-middle table--relative table-responsive">
        <thead>
            <tr>
                <th width="16%">{__("travel_core.fmc_col_fact")}</th>
                <th width="28%">{__("travel_core.fmc_col_feature")}</th>
                <th width="15%">{__("travel_core.fmc_col_type")}</th>
                <th>{__("travel_core.fmc_col_rule")}</th>
            </tr>
        </thead>
        <tbody>
        {foreach $cp.rows as $row}
            {$field = $row.field}
            <tr>
                <td data-th="{__("travel_core.fmc_col_fact")}"><strong>{__("travel_core.fmc_field_`$field`")}</strong></td>
                <td data-th="{__("travel_core.fmc_col_feature")}">
                    {include file="addons/travel_core/components/feature_select.tpl"
                        name="circuit_features[features][`$field`]"
                        choice=$row.choice
                        optgroups=$cp.optgroups
                        label=__("travel_core.fmc_field_`$field`")
                    }
                </td>
                <td data-th="{__("travel_core.fmc_col_type")}">{include file="addons/travel_core/components/feature_need.tpl"}</td>
                <td data-th="{__("travel_core.fmc_col_rule")}">{__("travel_core.fmc_rule_`$field`")}</td>
            </tr>
        {/foreach}
        </tbody>
    </table>
    </div>

    <p class="muted">{__("travel_core.fmc_values_hint")}</p>

    <h4>{__("travel_core.fmc_transport_values")}</h4>
    {if $cp.transport_variants}
        {foreach $cp.transports as $code}
            <div class="control-group">
                <label class="control-label" for="fmc_transport_{$code}"><code>{$code}</code></label>
                <div class="controls">
                    <select id="fmc_transport_{$code}" name="circuit_features[values][transport][{$code}]">
                        <option value="0">{__("travel_core.fmc_value_auto")}</option>
                        {foreach $cp.transport_variants as $variant_id => $variant_name}
                            <option value="{$variant_id}"{if $cp.values.transport.$code == $variant_id} selected="selected"{/if}>{$variant_name|escape:"html"}</option>
                        {/foreach}
                    </select>
                </div>
            </div>
        {/foreach}
    {else}
        <p class="muted">{__("travel_core.fmc_values_first")}</p>
    {/if}

    <h4>{__("travel_core.fmc_month_values")}</h4>
    {if $cp.month_variants}
        {for $month = 1 to 12}
            <div class="control-group">
                <label class="control-label" for="fmc_month_{$month}">{__("travel_core.fmc_month_`$month`")}</label>
                <div class="controls">
                    <select id="fmc_month_{$month}" name="circuit_features[values][month][{$month}]">
                        <option value="0">{__("travel_core.fmc_value_auto")}</option>
                        {foreach $cp.month_variants as $variant_id => $variant_name}
                            <option value="{$variant_id}"{if $cp.values.month.$month == $variant_id} selected="selected"{/if}>{$variant_name|escape:"html"}</option>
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

{* cm-confirm asks first *}
<form action="{"travel_circuit_features.apply"|fn_url}" method="post" class="form-inline travel-fm-apply" data-travel-fg-apply="{$cp.apply.count}">
    <input type="hidden" name="security_hash" value="{$security_hash}">
    {include file="addons/travel_core/components/feature_apply_check.tpl" apply=$cp.apply}
    <button type="submit"
            class="btn cm-confirm"
            data-ca-confirm-text="{__("travel_core.fmc_apply_confirm")|escape:"html"}"{if $cp.apply.count <= 0} disabled="disabled"{/if}>
        <i class="icon-magic"></i> {__("travel_core.fmc_apply")}
    </button>
    <span class="muted">{__("travel_core.fmc_apply_hint")}</span>
</form>

{/capture}

{include file="common/mainbox.tpl"
    title=__("travel_core.feature_mappings")
    content=$smarty.capture.mainbox
}
