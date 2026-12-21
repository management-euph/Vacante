{*
 * Feature Mappings › Hotels, the dashboard (travel_feature_mappings.manage
 * without feature_type):
 *   - the intro, and Maintenance: link every missing variant, restore the
 *     standard values;
 *   - tiles: values, values not linked yet, provider values, raw values;
 *   - what needs attention;
 *   - "CS-Cart features for hotel details": one row per hotel detail with
 *     the feature it is written to, its values, whether they are in CS-Cart
 *     yet and the providers that send them (HotelFeaturesCardView). Its
 *     form saves the features (travel_feature_mappings.update_features);
 *   - the raw values no alias maps, and the facilities scan.
 *
 * Its own file: manage.tpl's pagination pair goes around that page's only
 * table, the list of one detail's values (PaginationPairTest).
 *}

<div class="travel-fm-dash">

    <div class="travel-fm-top">
        <p class="travel-fm-intro">{__("travel_core.fm_intro")}</p>

        {* Bootstrap's dropdown, as the core's tools menus; each item posts
           (cm-post) once confirmed (cm-confirm) *}
        <div class="btn-group travel-fm-maint">
            <button type="button" class="btn dropdown-toggle" data-toggle="dropdown" aria-haspopup="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4Z"/></svg>
                {__("travel_core.fmd_maintenance")}
                <span class="caret"></span>
            </button>
            <ul class="dropdown-menu pull-right travel-fm-maint__menu" role="menu" aria-label="{__("travel_core.fmd_maintenance")|escape:'html'}">
                <li role="presentation">
                    <a role="menuitem" class="cm-post cm-confirm" href="{"travel_feature_mappings.resolve_variants"|fn_url}"
                       data-ca-confirm-text="{__("travel_core.fmd_link_confirm")|escape:'html'}">
                        <strong>{__("travel_core.fmd_link")}</strong>
                        <span>{__("travel_core.fmd_link_text")}</span>
                    </a>
                </li>
                <li role="presentation">
                    <a role="menuitem" class="cm-post cm-confirm" href="{"travel_feature_mappings.reseed"|fn_url}"
                       data-ca-confirm-text="{__("travel_core.fmd_restore_confirm")|escape:'html'}">
                        <strong>{__("travel_core.fmd_restore")}</strong>
                        <span>{__("travel_core.fmd_restore_text")}</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>

    {* Tiles *}
    <div class="travel-fm-tiles">
        <div class="travel-fm-tile">
            <span class="travel-fm-tile__label">{__("travel_core.fmd_tile_values")}</span>
            <span class="travel-fm-tile__value">{$mapping_stats.total}</span>
            <span class="travel-fm-tile__hint">{__("travel_core.fmd_tile_values_hint", ["[count]" => $type_stats|count])}</span>
        </div>
        <div class="travel-fm-tile{if $mapping_stats.unmapped > 0} travel-fm-tile--warn{/if}">
            <span class="travel-fm-tile__label">{__("travel_core.fmd_tile_unlinked")}</span>
            <span class="travel-fm-tile__value">{$mapping_stats.unmapped}</span>
            <span class="travel-fm-tile__hint">{if $mapping_stats.unmapped > 0}{__("travel_core.fmd_tile_unlinked_hint")}{else}{__("travel_core.fmd_tile_unlinked_none")}{/if}</span>
        </div>
        <div class="travel-fm-tile">
            <span class="travel-fm-tile__label">{__("travel_core.fmd_tile_aliases")}</span>
            <span class="travel-fm-tile__value">{$mapping_stats.aliases}</span>
            <span class="travel-fm-tile__hint">{__("travel_core.fm_tile_aliases_hint", ["[count]" => $alias_providers])}</span>
        </div>
        <a class="travel-fm-tile travel-fm-tile--link" href="{"travel_feature_mappings.unmapped"|fn_url}">
            <span class="travel-fm-tile__label">{__("travel_core.fm_tile_raw")}</span>
            <span class="travel-fm-tile__value">{$unmapped_count}</span>
            <span class="travel-fm-tile__hint">{if $unmapped_count > 0}{__("travel_core.fmd_tile_raw_review")} &rarr;{else}{__("travel_core.fmd_tile_raw_none")}{/if}</span>
        </a>
    </div>

    {* Needs attention: providers with NO alias for a type they need (their
       hotels never get that feature, AliasCoverage), hotel details with no
       CS-Cart feature (their values reach no hotel), and features outside
       the tab's group. *}
    {$attention = $alias_gaps|count}
    {foreach from=$type_stats item=stat}{if $stat.feature_id <= 0 && $stat.total > 0}{$attention = $attention + 1}{/if}{/foreach}
    {if $hotel_card.outside > 0}{$attention = $attention + 1}{/if}
    {if $attention > 0}
        <div class="travel-fm-attention" role="region" aria-labelledby="fm_attention_title">
            <strong class="travel-fm-attention__title" id="fm_attention_title">{__("travel_core.fm_needs_attention")}</strong>
            <ul>
                {foreach from=$alias_gaps item=gap}
                    {$gap_type = $gap.feature_type}
                    <li>{__("travel_core.fm_alias_gap", ["[provider]" => $gap.provider|capitalize, "[feature]" => $type_labels.$gap_type|default:$gap_type])}
                        &middot; <a href="{"travel_feature_mappings.manage?feature_type=`$gap_type`&provider=!`$gap.provider`"|fn_url}">{__("travel_core.fm_alias_gap_open")} &rarr;</a></li>
                {/foreach}
                {foreach from=$type_stats key=ft item=stat}
                    {if $stat.feature_id <= 0 && $stat.total > 0}
                        <li>{__("travel_core.fmd_attention_no_feature", ["[detail]" => __("travel_core.fmh_field_`$ft`")])}
                            &middot; <a href="#hotel_features">{__("travel_core.fm_attention_choose_feature")} &darr;</a></li>
                    {/if}
                {/foreach}
                {if $hotel_card.outside > 0}
                    <li>{__("travel_core.fmh_attention_outside", ["[count]" => $hotel_card.outside, "[group]" => $hotel_card.group_name|escape:"html"])}
                        &middot; <a href="#hotel_features">{__("travel_core.fm_alias_gap_open")} &darr;</a></li>
                {/if}
            </ul>
            {if $alias_gaps}<span class="muted">{__("travel_core.fm_alias_gaps_hint")}</span>{/if}
        </div>
    {/if}

    {* CS-Cart features for hotel details, moved here from the addon's
       settings (still its feature_id_* settings, hidden there now): the
       feature each detail is written to, listed by the tab's group (the bar
       under the title, components/feature_group_bar.tpl), with that
       detail's values. *}
    <section class="travel-fm-details" id="hotel_features" aria-labelledby="fmh_title">
        <form action="{"travel_feature_mappings.update_features"|fn_url}" method="post" name="hotel_features_form">
            <input type="hidden" name="security_hash" value="{$security_hash}">

            <div class="travel-fm-details__head">
                <h3 id="fmh_title">{__("travel_core.fmh_title")}</h3>
                <p>{__("travel_core.fmd_details_intro")}</p>
            </div>

            <div class="travel-fm-details__bar">
                {include file="addons/travel_core/components/feature_group_bar.tpl"
                    id="fmh_group"
                    name="hotel_features[group_id]"
                    label=__("travel_core.fmh_group")
                    groups=$hotel_card.groups
                    group_id=$hotel_card.group_id
                    group_name=$hotel_card.group_name
                    summary=$hotel_card.summary
                }
            </div>

            <div class="travel-fm-details__scroll">
                <table class="travel-fm-details__table">
                    <thead>
                        <tr>
                            <th scope="col">{__("travel_core.fmh_col_detail")}</th>
                            <th scope="col">{__("travel_core.fmc_col_feature")}</th>
                            <th scope="col">{__("travel_core.fmh_col_values")}</th>
                            <th scope="col">{__("travel_core.fmd_col_in_cscart")}</th>
                            <th scope="col">{__("travel_core.fmd_col_providers")}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach $hotel_card.rows as $row}
                            {$detail = __("travel_core.fmh_field_`$row.type`")}
                            {$values_url = "travel_feature_mappings.manage?feature_type=`$row.type`"|fn_url}
                            <tr>
                                <th scope="row">
                                    {if $row.values > 0}<a href="{$values_url}">{$detail}</a>{else}{$detail}{/if}
                                </th>
                                <td>
                                    {* The style of the saved feature, or a warning while none is
                                       chosen, on the line of its group tag *}
                                    {$row_unset = $row.feature_id <= 0}
                                    {if $row_unset}
                                        {$row_note = __("travel_core.fmd_not_written")}
                                    {elseif $row.style}
                                        {$row_note = __("travel_core.fmc_type_`$row.style`")}
                                    {else}
                                        {$row_note = ""}
                                    {/if}
                                    <div class="travel-fm-details__feature">
                                        {include file="addons/travel_core/components/feature_select.tpl"
                                            name="hotel_features[features][`$row.type`]"
                                            selected=$row.feature_id
                                            optgroups=$hotel_card.optgroups
                                            placement=$row.placement
                                            label=__("travel_core.fmd_feature_for", ["[detail]" => $detail])
                                            group_id=$hotel_card.group_id
                                            group_name=$hotel_card.group_name
                                            note=$row_note
                                            note_warn=$row_unset
                                            mark_unset=true
                                        }
                                    </div>
                                </td>
                                <td>
                                    {if $row.values > 0}
                                        <a class="travel-fm-details__values" href="{$values_url}">{__("travel_core.fmh_values", ["[count]" => $row.values])} &rarr;</a>
                                    {else}
                                        <span class="muted">&mdash;</span>
                                    {/if}
                                </td>
                                <td>
                                    {if $row.note == "by_name"}
                                        <span class="travel-fm-details__note">{__("travel_core.fmh_note_by_name")}</span>
                                    {elseif $row.values <= 0 || $row.feature_id <= 0}
                                        <span class="muted">&mdash;</span>
                                    {elseif $row.unlinked > 0}
                                        <a class="travel-fm-variant is-pending" href="{$values_url}"><span class="travel-fm-ring" aria-hidden="true"></span>{__("travel_core.fmd_unlinked", ["[count]" => $row.unlinked])}</a>
                                    {else}
                                        <span class="travel-fm-variant is-linked">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                                            {__("travel_core.fmd_all_linked")}
                                        </span>
                                    {/if}
                                </td>
                                <td>
                                    {if $row.note == "derived"}
                                        <span class="travel-fm-details__note">{__("travel_core.fmh_note_derived")}</span>
                                    {elseif $row.providers}
                                        <span class="travel-fm-chips">
                                            {foreach from=$row.providers item=chip}
                                                {if $chip.state == 'ok'}
                                                    <span class="travel-fm-chip travel-fm-chip--ok" title="{__("travel_core.fm_chip_count", ["[count]" => $chip.count])|escape:'html'}">{$chip.label|escape:'html'}</span>
                                                {else}
                                                    <span class="travel-fm-chip travel-fm-chip--missing">{__("travel_core.fm_chip_none", ["[provider]" => $chip.label|escape:'html'])}</span>
                                                {/if}
                                            {/foreach}
                                        </span>
                                    {elseif $row.note == "by_name"}
                                        <span class="travel-fm-details__note">{__("travel_core.fmd_by_name_providers")}</span>
                                    {else}
                                        <span class="muted">&mdash;</span>
                                    {/if}
                                </td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>

            <div class="travel-fm-details__foot">
                <span class="travel-fg-unsaved" data-travel-fg-unsaved hidden>{__("travel_core.fg_unsaved")}</span>
                <button type="submit" class="btn btn-primary">{__("save")}</button>
            </div>
        </form>
    </section>

    {* Raw values the providers send that match no alias *}
    <div class="travel-fm-raw">
        <div class="travel-fm-raw__text">
            <strong>{__("travel_core.fm_raw_title")}</strong>
            {if $unmapped_count > 0}
                <span>{__("travel_core.fm_raw_text", ["[count]" => $unmapped_count])}</span>
                <a href="{"travel_feature_mappings.unmapped"|fn_url}">{__("travel_core.fm_review", ["[count]" => $unmapped_count])} &rarr;</a>
            {else}
                <span class="travel-fm-raw__ok">{__("travel_core.fm_raw_none")}</span>
            {/if}
        </div>
        {if $scan_providers}
            <form action="{"travel_feature_mappings.scan_facilities"|fn_url}" method="post" class="travel-fm-raw__scan">
                <input type="hidden" name="security_hash" value="{$security_hash}">
                <label for="fm_scan_provider">{__("travel_core.fm_scan_facilities")}</label>
                <select id="fm_scan_provider" name="scan_provider">
                    {foreach from=$scan_providers item=sp}
                        <option value="{$sp|escape:'html'}">{$sp|capitalize|escape:'html'}</option>
                    {/foreach}
                </select>
                <select name="batch_size" aria-label="{__("travel_core.fm_batch_size")}">
                    <option value="250">250</option>
                    <option value="500" selected>500</option>
                    <option value="1000">1000</option>
                </select>
                <button type="submit" class="travel-fm-btn cm-confirm" data-ca-confirm-text="{__("travel_core.fm_scan_confirm")|escape:'html'}">{__("travel_core.fm_scan")}</button>
            </form>
        {/if}
    </div>

</div>
