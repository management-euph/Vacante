{*
 * Feature Mappings — one page, a tab per product type: each type has CS-Cart
 * features of its own. $fm_tab: hotels (default) | circuits | packages.
 * The number on a tab is its details with something to look at, as that
 * tab's "Needs attention" lists them ($fm_tab_counts, FeatureTabView::counts()).
 *}
{$fm_tab = $fm_tab|default:"hotels"}
<ul class="nav nav-tabs travel-fm-tabs">
    {foreach ["hotels" => "travel_feature_mappings.manage", "circuits" => "travel_circuit_features.manage", "packages" => "travel_circuit_features.packages"] as $tab => $dispatch}
        {$tab_count = $fm_tab_counts.$tab|default:0}
        <li{if $fm_tab == $tab} class="active"{/if}>
            <a href="{$dispatch|fn_url}">{__("travel_core.fmc_tab_`$tab`")}{if $tab_count > 0} <span class="travel-fm-tabs__count" title="{__("travel_core.fgu_tab_count", ["[count]" => $tab_count])|escape:"html"}" aria-hidden="true">{$tab_count}</span><span class="travel-fm-sr">({__("travel_core.fgu_tab_count", ["[count]" => $tab_count])})</span>{/if}</a>
        </li>
    {/foreach}
</ul>
