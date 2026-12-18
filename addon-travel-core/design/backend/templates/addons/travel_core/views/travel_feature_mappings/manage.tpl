{*
 * Travel Core - Feature Mappings, Hotels tab
 *
 * Two modes:
 *   - Dashboard (no feature_type): components/dashboard.tpl
 *   - List (feature_type selected): one hotel detail's values, paginated
 *     and searchable, with each provider's values. Ticking values opens the
 *     selection bar (Activate, Disable, Link variants, Delete); a row's
 *     status menu changes that value alone; Delete asks first in a dialog.
 *     js/addons/travel_core/feature-mappings.js drives them, and every
 *     action posts travel_feature_mappings.bulk_update.
 *
 * A fixed list (stars, meal plan, room type, property type, travel group:
 * FeatureMapBulk::isFixedList) keeps its standard values: the bar never
 * offers Delete for them, and the server refuses it too.
 *}

{capture name="mainbox"}

{include file="addons/travel_core/views/travel_feature_mappings/tabs.tpl"}

{if $view_mode == 'dashboard'}

    {include file="addons/travel_core/views/travel_feature_mappings/components/dashboard.tpl"}

{else}

    {* ══════════════════════════ LIST MODE (paginated) ══════════════════════════ *}

    {$fm_type = $search.feature_type}
    {$fm_total = $type_stats.total|default:$search.total_items}
    {if $configured_feature_id > 0}
        {$fm_feature = "`$configured_feature_name` #`$configured_feature_id`"}
    {else}
        {$fm_feature = ""}
    {/if}

    <div class="travel-fm-head">
        <a class="travel-fm-back" href="{"travel_feature_mappings.manage"|fn_url}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
            {__("travel_core.fm_back_dashboard")}
        </a>
        <h2 class="travel-fm-head__title">{$type_label}</h2>
        <p class="travel-fm-head__sub">
            {if $fm_total == 1}{__("travel_core.fml_count_one")}{else}{__("travel_core.fml_count", ["[count]" => $fm_total])}{/if}
            &middot;
            {if $configured_feature_id > 0}
                {__("travel_core.fml_written_to")}
                <a href="{"product_features.update?feature_id=`$configured_feature_id`"|fn_url}">{$fm_feature|escape:'html'}</a>
            {else}
                <a class="travel-fm-warn-link" href="{"travel_feature_mappings.manage"|fn_url}#hotel_features">{__("travel_core.fml_no_feature")}</a>
            {/if}
        </p>
    </div>

    {* A fixed list keeps its standard values (FeatureMapBulk::canDelete) *}
    {if $fm_list.fixed}
        <div class="travel-fm-note" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
            <span><strong>{__("travel_core.fml_fixed_title", ["[type]" => $type_label])}</strong>
                {__("travel_core.fml_fixed_text")}</span>
        </div>
    {/if}

    {* Providers that map through aliases but have none for this type:
       FeatureMapper never gives their hotels this feature. *}
    {foreach from=$missing_providers item=gap}
        <div class="travel-fm-banner">
            <span class="travel-fm-banner__text">
                <strong>{__("travel_core.fm_list_missing_title", ["[provider]" => $gap.label|escape:'html'])}</strong>
                {__("travel_core.fm_list_missing_text", ["[provider]" => $gap.label|escape:'html', "[feature]" => $type_label])}
            </span>
            {if $gap.reseedable}
                <form action="{"travel_feature_mappings.reseed_aliases"|fn_url}" method="post">
                    <input type="hidden" name="security_hash" value="{$security_hash}">
                    <input type="hidden" name="provider" value="{$gap.provider|escape:'html'}">
                    <input type="hidden" name="feature_type" value="{$fm_type|escape:'html'}">
                    <button type="submit" class="btn btn-warning">{__("travel_core.fm_reseed_provider", ["[provider]" => $gap.label|escape:'html'])}</button>
                </form>
            {else}
                <span class="muted">{__("travel_core.fm_list_missing_manual")}</span>
            {/if}
        </div>
    {/foreach}

    {* Values with no CS-Cart variant yet: a sync links each one the first
       time it gives a hotel that value; "Link variants now" does it here. *}
    {if $type_stats.unmapped > 0 && $fm_list.can_link}
        <div class="travel-fm-callout">
            <div class="travel-fm-callout__body">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                <div class="travel-fm-callout__text">
                    <strong>{if $type_stats.unmapped == 1}{__("travel_core.fml_unlinked_one")}{else}{__("travel_core.fml_unlinked", ["[count]" => $type_stats.unmapped])}{/if}</strong>
                    <span>{__("travel_core.fml_unlinked_text", ["[feature]" => $configured_feature_name|default:$fm_feature|escape:'html'])}</span>
                </div>
            </div>
            <form action="{"travel_feature_mappings.resolve_variants"|fn_url}" method="post">
                <input type="hidden" name="security_hash" value="{$security_hash}">
                {foreach $fm_list.params as $fm_param => $fm_value}
                    <input type="hidden" name="{$fm_param}" value="{$fm_value|escape:'html'}">
                {/foreach}
                <button type="submit" class="travel-fm-btn travel-fm-btn--amber">{__("travel_core.fml_link_now")}</button>
            </form>
        </div>
    {/if}

    {* Search & filters *}
    <form action="{""|fn_url}" method="get" class="travel-fm-filters">
        <input type="hidden" name="dispatch" value="travel_feature_mappings.manage">
        <input type="hidden" name="feature_type" value="{$fm_type|escape:'html'}">

        <input type="search" name="q" value="{$search.q|escape:'html'}" placeholder="{__("travel_core.fm_search_placeholder")}" aria-label="{__("search")}">

        <select name="provider" aria-label="{__("travel_core.fm_filter_provider")}">
            <option value="">{__("travel_core.fm_filter_all_providers")}</option>
            {foreach from=$providers key=pname item=plabel}
                <option value="{$pname|escape:'html'}" {if $search.provider == $pname}selected{/if}>{__("travel_core.fm_filter_has", ["[provider]" => $plabel|escape:'html'])}</option>
                <option value="!{$pname|escape:'html'}" {if $search.provider == "!`$pname`"}selected{/if}>{__("travel_core.fm_filter_missing", ["[provider]" => $plabel|escape:'html'])}</option>
            {/foreach}
        </select>

        <select name="status" aria-label="{__("status")}">
            <option value="">{__("travel_core.fm_filter_any_status")}</option>
            <option value="A" {if $search.status == 'A'}selected{/if}>{__("active")}</option>
            <option value="D" {if $search.status == 'D'}selected{/if}>{__("disabled")}</option>
        </select>

        <select name="mapping_source" aria-label="{__("travel_core.fm_created_by")}">
            <option value="">{__("travel_core.fm_created_by")}: {__("all")}</option>
            <option value="seed" {if $search.mapping_source == 'seed'}selected{/if}>{__("travel_core.fm_created_by_seed")}</option>
            <option value="auto" {if $search.mapping_source == 'auto'}selected{/if}>{__("travel_core.fm_created_by_auto")}</option>
            <option value="manual" {if $search.mapping_source == 'manual'}selected{/if}>{__("travel_core.fm_created_by_manual")}</option>
        </select>

        <button type="submit" class="btn btn-primary">{__("search")}</button>
        {if $fm_list.filtered}
            <a href="{$fm_list.reset_url|fn_url}" class="btn">{__("reset")}</a>
        {/if}
    </form>

    {* Top Pagination *}
    {include file="common/pagination.tpl" save_current_url=true}

    {if $mappings}
    {* The list's form: its hidden fields (the list's filters and page) go
       with every action, and the server sends the browser back to the same
       list. feature-mappings.js posts it with bulk_action and map_ids[], or
       select_all=Y for every value the filters match. *}
    <form action="{"travel_feature_mappings.bulk_update"|fn_url}" method="post" name="fm_bulk_form" class="travel-fm-list"
          aria-label="{__("travel_core.fml_values_of", ["[type]" => $type_label])|escape:'html'}"
          data-ca-fm-list
          data-ca-fm-type="{$type_label|escape:'html'}"
          data-ca-fm-total="{$fm_list.total}"
          data-ca-fm-deletable="{$fm_list.deletable}"
          data-ca-fm-linkable="{$fm_list.linkable}"
          data-ca-fm-t-none="{__("travel_core.fm_select_all")|escape:'html'}"
          data-ca-fm-t-selected="{__("travel_core.fml_selected")|escape:'html'}"
          data-ca-fm-t-page="{__("travel_core.fml_select_page")|escape:'html'}"
          data-ca-fm-t-page-done="{__("travel_core.fml_page_selected")|escape:'html'}"
          {if $fm_list.filtered}
          data-ca-fm-t-every="{__("travel_core.fml_select_matching")|escape:'html'}"
          data-ca-fm-t-every-done="{__("travel_core.fml_matching_selected")|escape:'html'}"
          {else}
          data-ca-fm-t-every="{__("travel_core.fml_select_every")|escape:'html'}"
          data-ca-fm-t-every-done="{__("travel_core.fml_every_selected")|escape:'html'}"
          {/if}
          data-ca-fm-t-every-clear="{__("travel_core.fml_clear_selection")|escape:'html'}"
          data-ca-fm-t-link="{__("travel_core.fml_link_count")|escape:'html'}"
          data-ca-fm-t-delete="{__("delete")|escape:'html'}"
          data-ca-fm-t-delete-some="{__("travel_core.fml_delete_count")|escape:'html'}">
        <input type="hidden" name="security_hash" value="{$security_hash}">
        {foreach $fm_list.params as $fm_param => $fm_value}
            <input type="hidden" name="{$fm_param}" value="{$fm_value|escape:'html'}">
        {/foreach}

        {* The selection bar: a hint until a value is ticked, then what can
           be done to the ticked values. It stays in view while the list
           scrolls. *}
        <div class="travel-fm-bar" data-ca-fm-bar>
            <label class="travel-fm-bar__all">
                <input type="checkbox" data-ca-fm-all>
                <span data-ca-fm-label aria-live="polite">{__("travel_core.fm_select_all")}</span>
            </label>
            <span class="travel-fm-bar__hint" data-ca-fm-idle>{if $fm_list.deletable > 0}{__("travel_core.fml_hint")}{else}{__("travel_core.fml_hint_no_delete")}{/if}</span>
            <div class="travel-fm-bar__actions" data-ca-fm-actions hidden>
                <button type="button" class="travel-fm-textbtn" data-ca-fm-page hidden></button>
                <button type="button" class="travel-fm-textbtn" data-ca-fm-clear>{__("travel_core.fml_clear")}</button>
                <span class="travel-fm-bar__sep" aria-hidden="true"></span>
                <button type="button" class="travel-fm-btn" data-ca-fm-do="activate">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1e6b34" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    {__("travel_core.fml_activate")}
                </button>
                <button type="button" class="travel-fm-btn" data-ca-fm-do="deactivate">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5b6573" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m5.7 5.7 12.6 12.6"/></svg>
                    {__("travel_core.fml_disable")}
                </button>
                {if $fm_list.can_link}
                    <button type="button" class="travel-fm-btn" data-ca-fm-do="link" hidden>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1565c0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>
                        <span data-ca-fm-link-label></span>
                    </button>
                {/if}
                <span class="travel-fm-bar__fill"></span>
                <button type="button" class="travel-fm-btn travel-fm-btn--danger" data-ca-fm-delete hidden>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                    <span data-ca-fm-delete-label>{__("delete")}</span>
                </button>
            </div>
        </div>

        {* With the whole page ticked on a list of several pages: every value
           the filters match *}
        <div class="travel-fm-strip" data-ca-fm-strip hidden>
            <span data-ca-fm-strip-text></span>
            <button type="button" class="travel-fm-textbtn" data-ca-fm-strip-button></button>
        </div>

        <div class="travel-fm-list__scroll">
            <table class="travel-fm-list__table">
                <thead>
                    <tr>
                        <th scope="col" class="travel-fm-list__check"><span class="travel-fm-sr">{__("travel_core.fml_col_select")}</span></th>
                        <th scope="col">{__("travel_core.fml_col_code")}</th>
                        <th scope="col">{__("travel_core.fm_display_en")}</th>
                        <th scope="col">{__("travel_core.fm_display_ro")}</th>
                        <th scope="col">{__("travel_core.fml_col_variant")}</th>
                        <th scope="col">{__("travel_core.fm_col_values")}</th>
                        <th scope="col">{__("status")}</th>
                        <th scope="col" class="travel-fm-list__edit"><span class="travel-fm-sr">{__("edit")}</span></th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$mappings item=m}
                    {$fm_name = $m.display_name_en|default:$m.canonical_code}
                    <tr class="travel-fm-row{if $m.status != 'A'} is-off{/if}" data-ca-fm-row
                        data-ca-fm-status="{if $m.status == 'A'}A{else}D{/if}"
                        data-ca-fm-linkable="{if $m.can_link}Y{else}N{/if}"
                        data-ca-fm-deletable="{if $m.can_delete}Y{else}N{/if}"
                        data-ca-fm-name="{$fm_name|escape:'html'}">
                        <td class="travel-fm-list__check">
                            <label class="travel-fm-check">
                                <input type="checkbox" name="map_ids[]" value="{$m.map_id}" data-ca-fm-check aria-label="{__("travel_core.fml_select_value", ["[value]" => $fm_name])|escape:'html'}">
                            </label>
                        </td>
                        <td><span class="travel-fm-code">{$m.canonical_code|escape:'html'}</span></td>
                        <td>
                            <span class="travel-fm-name">{$m.display_name_en|default:'-'|escape:'html'}</span>
                            {if $m.from_provider}
                                <span class="travel-fm-tag" title="{__("travel_core.fml_from_provider_hint")|escape:'html'}">{__("travel_core.fml_from_provider")}</span>
                            {/if}
                        </td>
                        <td>{$m.display_name_ro|default:'-'|escape:'html'}</td>
                        <td>
                            {if $m.linked}
                                <span class="travel-fm-variant is-linked">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                                    <span>{$m.variant_name|default:$fm_name|escape:'html'}</span>
                                    <span class="travel-fm-variant__id">#{$m.cscart_variant_id}</span>
                                    {if $m.variant_source == 'manual'}<i class="icon-lock" title="{__("travel_core.fm_variant_kept")|escape:'html'}" aria-label="{__("travel_core.fm_variant_kept")|escape:'html'}"></i>{/if}
                                </span>
                            {else}
                                <span class="travel-fm-variant is-pending"><span class="travel-fm-ring" aria-hidden="true"></span>{__("travel_core.fml_not_linked")}</span>
                                {if !$m.can_link}
                                    <span class="travel-fm-variant__hint">{__("travel_core.fm_variant_kept")}</span>
                                {elseif $m.status == 'A' && $fm_list.can_link}
                                    <span class="travel-fm-variant__hint">{__("travel_core.fml_not_linked_hint")}</span>
                                {/if}
                            {/if}
                        </td>
                        <td>
                            <div class="travel-fm-values">
                                {if $coverage}
                                    {foreach from=$coverage item=chip}
                                        {$vals = $m.provider_values[$chip.provider]|default:''}
                                        {if $vals}
                                            <div class="travel-fm-values__row" data-ca-fm-provider="{$chip.label|escape:'html'}" data-ca-fm-count="{$vals|count}">
                                                <span class="travel-fm-values__provider">{$chip.label|escape:'html'}</span>
                                                {foreach from=$vals item=val}<code>{$val|escape:'html'}</code>{/foreach}
                                            </div>
                                        {elseif $chip.state == 'missing'}
                                            <div class="travel-fm-values__row travel-fm-values__row--missing">
                                                <span class="travel-fm-values__provider">{$chip.label|escape:'html'}</span>
                                                <span class="travel-fm-values__none">{__("travel_core.fm_no_alias")}</span>
                                            </div>
                                        {/if}
                                    {/foreach}
                                {else}
                                    {foreach from=$m.provider_values key=src item=vals}
                                        <div class="travel-fm-values__row" data-ca-fm-provider="{$src|capitalize|escape:'html'}" data-ca-fm-count="{$vals|count}">
                                            <span class="travel-fm-values__provider">{$src|capitalize|escape:'html'}</span>
                                            {foreach from=$vals item=val}<code>{$val|escape:'html'}</code>{/foreach}
                                        </div>
                                    {foreachelse}
                                        <span class="muted">&mdash;</span>
                                    {/foreach}
                                {/if}
                            </div>
                        </td>
                        <td>
                            {* Changes this value alone (feature-mappings.js) *}
                            <span class="travel-fm-status">
                                <span class="travel-fm-dot" aria-hidden="true"></span>
                                <select data-ca-fm-status aria-label="{__("travel_core.fml_status_of", ["[value]" => $fm_name])|escape:'html'}">
                                    <option value="A"{if $m.status == 'A'} selected="selected"{/if}>{__("active")}</option>
                                    <option value="D"{if $m.status != 'A'} selected="selected"{/if}>{__("disabled")}</option>
                                </select>
                            </span>
                        </td>
                        <td class="travel-fm-list__edit">
                            <a href="{"travel_feature_mappings.edit?map_id=`$m.map_id`"|fn_url}" class="travel-fm-icon-btn" title="{__("edit")}" aria-label="{__("travel_core.fml_edit_value", ["[value]" => $fm_name])|escape:'html'}">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                            </a>
                        </td>
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>

        {* Delete asks first: what goes with the values, what stays.
           feature-mappings.js fills it from the ticked rows: the one or
           many form of each line, [count], [type] and [providers]. *}
        <dialog class="travel-fm-dialog" data-ca-fm-dialog aria-labelledby="fm_delete_title" aria-describedby="fm_delete_values"
                data-ca-fm-t-more="{__("travel_core.fml_del_more")|escape:'html'}">
            <div class="travel-fm-dialog__head">
                <span class="travel-fm-dialog__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg></span>
                <div class="travel-fm-dialog__heading">
                    <h3 id="fm_delete_title" data-ca-fm-one="{__("travel_core.fml_del_title_one")|escape:'html'}" data-ca-fm-many="{__("travel_core.fml_del_title")|escape:'html'}"></h3>
                    <p id="fm_delete_values" data-ca-fm-values></p>
                </div>
            </div>
            <ul class="travel-fm-dialog__list">
                <li data-ca-fm-aliases
                    data-ca-fm-one="{__("travel_core.fml_del_aliases_one")|escape:'html'}"
                    data-ca-fm-many="{__("travel_core.fml_del_aliases")|escape:'html'}"
                    data-ca-fm-every="{__("travel_core.fml_del_aliases_every")|escape:'html'}"></li>
                {if $fm_list.fixed}
                    <li data-ca-fm-one="{__("travel_core.fml_del_fixed_one")|escape:'html'}" data-ca-fm-many="{__("travel_core.fml_del_fixed")|escape:'html'}"></li>
                    {if $fm_list.one_value}
                        <li data-ca-fm-one="{__("travel_core.fml_del_hotels_keep_one")|escape:'html'}" data-ca-fm-many="{__("travel_core.fml_del_hotels_keep")|escape:'html'}"></li>
                    {else}
                        <li data-ca-fm-one="{__("travel_core.fml_del_hotels_lose_one")|escape:'html'}" data-ca-fm-many="{__("travel_core.fml_del_hotels_lose")|escape:'html'}"></li>
                    {/if}
                {else}
                    <li data-ca-fm-one="{__("travel_core.fml_del_dynamic_one")|escape:'html'}" data-ca-fm-many="{__("travel_core.fml_del_dynamic")|escape:'html'}"></li>
                {/if}
                <li>{if $configured_feature_id > 0}{__("travel_core.fml_del_variants", ["[feature]" => $fm_feature|escape:'html'])} {/if}{__("travel_core.fml_del_final")}</li>
                <li class="travel-fm-dialog__kept" data-ca-fm-kept hidden
                    data-ca-fm-one="{__("travel_core.fml_del_kept_one", ["[type]" => $type_label])|escape:'html'}"
                    data-ca-fm-many="{__("travel_core.fml_del_kept", ["[type]" => $type_label])|escape:'html'}"></li>
            </ul>
            <div class="travel-fm-dialog__tip">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                <span data-ca-fm-one="{__("travel_core.fml_del_tip_one")|escape:'html'}" data-ca-fm-many="{__("travel_core.fml_del_tip")|escape:'html'}"></span>
            </div>
            <div class="travel-fm-dialog__buttons">
                <button type="button" class="travel-fm-btn" data-ca-fm-cancel>{__("cancel")}</button>
                <button type="button" class="travel-fm-btn travel-fm-btn--outline" data-ca-fm-instead>{__("travel_core.fml_disable_instead")}</button>
                <button type="button" class="travel-fm-btn travel-fm-btn--delete" data-ca-fm-confirm
                        data-ca-fm-one="{__("travel_core.fml_del_button_one")|escape:'html'}"
                        data-ca-fm-many="{__("travel_core.fml_del_button")|escape:'html'}"></button>
            </div>
        </dialog>
    </form>

    {else}
    <p class="no-items">{if $fm_list.filtered}{__("travel_core.fm_unmapped_none_filtered")}{else}{__("no_data")}{/if}</p>
    {/if}

    {* Bottom Pagination *}
    {include file="common/pagination.tpl"}

{/if}

{script src="js/addons/travel_core/feature-mappings.js"}

{/capture}

{capture name="buttons"}
    <a href="{"addons.update?addon=travel_core&selected_section=general"|fn_url}" class="btn">
        <i class="icon-cog"></i> {__("settings")}
    </a>
{/capture}

{include file="common/mainbox.tpl"
    title=__("travel_core.feature_mappings")
    content=$smarty.capture.mainbox
    buttons=$smarty.capture.buttons
}
