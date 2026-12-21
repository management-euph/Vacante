{*
    The product page's read-only "Circuit" tab (docs/circuit-page-plan.md
    step 5): what the circuit's supplier sync holds for this product,
    ViewModels\CircuitAdminView. Nothing here is editable: the next sync
    would overwrite it. Shown only for a product a supplier claims as a
    circuit (controllers/backend/products.post.php).
*}
{if $travel_circuit_admin}
{$tca = $travel_circuit_admin}
<div id="content_travel_circuit" class="cm-hide-save-button {if $selected_section !== "travel_circuit"}hidden{/if}">
    <div class="alert alert-info">
        <strong>{__("travel_core.circuit_admin_readonly")}</strong>
        {__("travel_core.circuit_admin_readonly_text", ["[provider]" => $tca.provider|escape:html])}
    </div>

    {* Every fact keeps its row: one the supplier did not send says so. *}
    {capture name="tca_none"}<span class="muted">{__("travel_core.circuit_admin_not_sent")}</span>{/capture}
    {$tca_none = $smarty.capture.tca_none}
    {include file="common/subheader.tpl" title=__("travel_core.circuit_admin_tab") target="#travel_circuit_facts"}
    <div id="travel_circuit_facts" class="in collapse row-fluid">
        <div class="span6">
        <table class="table table-middle table--relative">
            <tbody>
                <tr><td width="40%">{__("travel_core.circuit_admin_id")}</td><td>{$tca.provider|escape:html} · {$tca.circuit_id|escape:html}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_status")}</td><td><span class="label label-success">{__("travel_core.circuit_admin_active")}</span> {__("travel_core.circuit_admin_departures_ahead", ["[n]" => $tca.departures_total])}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_transport")}</td><td>{if $tca.transport}{__("travel_core.circuit_admin_transport_`$tca.transport`")}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_duration")}</td><td>{if $tca.days || $tca.nights}{__("travel_core.circuit_admin_days_nights", ["[days]" => $tca.days, "[nights]" => $tca.nights])}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_destinations")}</td><td>{if $tca.route}{$tca.route|escape:html}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_departure_cities")}</td><td>{if $tca.departure_cities}{$tca.departure_cities|escape:html}{else}{$tca_none nofilter}{/if}</td></tr>
            </tbody>
        </table>
        </div>
        <div class="span6">
        <table class="table table-middle table--relative">
            <tbody>
                <tr><td width="40%">{__("travel_core.circuit_admin_tags")}</td><td>{if $tca.tags}{", "|implode:$tca.tags|escape:html}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_difficulty")}</td><td>{if $tca.difficulty}{__("travel_core.circuit_admin_difficulty_value", ["[level]" => $tca.difficulty])} · {__("travel_core.circuit_difficulty_`$tca.difficulty`")}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_group")}</td><td>{if $tca.group_min || $tca.group_max}{__("travel_core.circuit_admin_travellers", ["[min]" => $tca.group_min|default:"—", "[max]" => $tca.group_max|default:"—"])}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_age")}</td><td>{if $tca.age_min || $tca.age_max}{$tca.age_min|default:"—"} – {$tca.age_max|default:"—"}{elseif $tca.has_details}<span class="muted">{__("travel_core.circuit_admin_age_not_required")}</span>{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_accommodation")}</td><td>{if $tca.hotel || $tca.hotel_stars}{$tca.hotel|escape:html}{if $tca.hotel_stars} · {$tca.hotel_stars}★{/if}{else}{$tca_none nofilter}{/if}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_media")}</td><td>{if $tca.photo_count || $tca.documents}{__("travel_core.circuit_admin_media_value", ["[photos]" => $tca.photo_count, "[documents]" => $tca.documents|count])}{else}{$tca_none nofilter}{/if}</td></tr>
            </tbody>
        </table>
        </div>
    </div>

    {include file="common/subheader.tpl" title=__("travel_core.circuit_admin_itinerary", ["[n]" => $tca.days_list|count]) target="#travel_circuit_days"}
    <div id="travel_circuit_days" class="in collapse">
        {if $tca.days_list}
        <div class="table-responsive-wrapper">
        <table class="table table-middle table--relative table-responsive">
            <thead><tr>
                <th width="6%">{__("travel_core.circuit_admin_day")}</th>
                <th>{__("travel_core.circuit_admin_day_title")}</th>
                <th>{__("travel_core.circuit_hotel")}</th>
                <th>{__("travel_core.circuit_admin_meals")}</th>
                <th width="8%">{__("travel_core.circuit_admin_photos")}</th>
                <th width="30%">{__("travel_core.circuit_admin_text")}</th>
            </tr></thead>
            <tbody>
                {foreach $tca.days_list as $tca_day}
                    <tr>
                        <td>{$tca_day.number}</td>
                        <td>{$tca_day.title|default:"—"|escape:html}{if $tca_day.highlighted} <span class="label label-warning">{__("travel_core.circuit_day_highlight")}</span>{/if}</td>
                        <td>{$tca_day.hotel|default:"—"|escape:html}{if $tca_day.stars} · {$tca_day.stars}★{/if}</td>
                        <td>{$tca_day.meals|default:"—"|escape:html}</td>
                        <td>{if $tca_day.photos}{$tca_day.photos}{else}<span class="muted">{__("travel_core.circuit_admin_none")}</span>{/if}</td>
                        <td>{if $tca_day.text}<details><summary class="travel-fold">{include file="addons/travel_core/components/fold_chevron.tpl"}<a>{__("travel_core.circuit_admin_show")}</a></summary><div style="white-space: pre-line;">{$tca_day.text|escape:html}</div></details>{else}—{/if}</td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
        </div>
        {else}
            <p class="no-items">{__("travel_core.circuit_admin_no_program")}</p>
        {/if}
    </div>

    {include file="common/subheader.tpl" title=__("travel_core.circuit_menu_include") target="#travel_circuit_include"}
    <div id="travel_circuit_include" class="in collapse row-fluid">
        <div class="span6">
            <h5>{__("travel_core.circuit_included")}</h5>
            {if $tca.included}<ul>{foreach $tca.included as $tca_item}<li>{$tca_item|escape:html}</li>{/foreach}</ul>{else}<p>{$tca_none nofilter}</p>{/if}
        </div>
        <div class="span6">
            <h5>{__("travel_core.circuit_not_included")}</h5>
            {if $tca.not_included}<ul>{foreach $tca.not_included as $tca_item}<li>{$tca_item|escape:html}</li>{/foreach}</ul>{else}<p>{$tca_none nofilter}</p>{/if}
        </div>
    </div>

    {if $tca.excursions}
    {include file="common/subheader.tpl" title=__("travel_core.circuit_menu_excursions") target="#travel_circuit_excursions"}
    <div id="travel_circuit_excursions" class="in collapse">
        <ul>{foreach $tca.excursions as $tca_item}<li>{$tca_item.title|escape:html}{if $tca_item.price} · {$tca_item.price|escape:html}{/if}</li>{/foreach}</ul>
    </div>
    {/if}

    {if $tca.notes}
    {include file="common/subheader.tpl" title=__("travel_core.circuit_admin_notes") target="#travel_circuit_notes"}
    <div id="travel_circuit_notes" class="in collapse">
        <table class="table table-middle table--relative">
            <thead><tr><th>{__("travel_core.circuit_admin_note_title")}</th><th>{__("travel_core.circuit_admin_shown_in")}</th></tr></thead>
            <tbody>
                {foreach $tca.notes as $tca_note}
                    <tr><td>{$tca_note.title|default:"—"|escape:html}</td><td>{__("travel_core.circuit_admin_section_`$tca_note.shown_in`")}</td></tr>
                {/foreach}
            </tbody>
        </table>
    </div>
    {/if}

    {include file="common/subheader.tpl" title=__("travel_core.circuit_admin_departures", ["[n]" => $tca.departures_total]) target="#travel_circuit_departures"}
    <div id="travel_circuit_departures" class="in collapse">
        {if $tca.departures}
            <table class="table table-middle table--relative">
                <thead><tr>
                    <th>{__("travel_core.departure_date")}</th>
                    <th>{__("travel_core.departure_from")}</th>
                    <th>{__("travel_core.circuit_admin_supplier_price")}</th>
                    <th>{__("travel_core.circuit_admin_availability")}</th>
                </tr></thead>
                <tbody>
                    {foreach $tca.departures as $tca_dep}
                        <tr>
                            <td>{$tca_dep.date|escape:html}</td>
                            <td>{$tca_dep.city|default:"—"|escape:html}</td>
                            <td>{$tca_dep.price|escape:html}</td>
                            <td>{$tca_dep.availability|default:"—"|escape:html}{if $tca_dep.seats !== null} · {$tca_dep.seats}{/if}</td>
                        </tr>
                    {/foreach}
                </tbody>
            </table>
            {if $tca.departures_total > $tca.departures|count}<p class="muted">{__("travel_core.circuit_admin_more_departures", ["[n]" => $tca.departures_total - $tca.departures|count])}</p>{/if}
        {else}
            <p class="no-items">{__("travel_core.circuit_admin_no_departures")}</p>
        {/if}
    </div>

    {if $tca.documents}
    {include file="common/subheader.tpl" title=__("travel_core.circuit_documents") target="#travel_circuit_documents"}
    <div id="travel_circuit_documents" class="in collapse">
        <ul>{foreach $tca.documents as $tca_doc}<li><a href="{$tca_doc.url|escape:html}" target="_blank" rel="noopener">{$tca_doc.title|default:$tca_doc.url|escape:html}</a></li>{/foreach}</ul>
    </div>
    {/if}
<!--content_travel_circuit--></div>
{/if}

{*
    The hotel product's read-only "Packages" tab
    (docs/packages-features-seo-plan.md §5): how the hotel is sold with
    transport, from its supplier's saved package routes,
    ViewModels\PackageAdminView. Nothing here is editable: the next routes
    sync replaces it. Shown for a hotel whose supplier sells packages, even
    one no route reaches (controllers/backend/products.post.php).
*}
{if $travel_packages_admin}
{$tpa = $travel_packages_admin}
<div id="content_travel_packages" class="cm-hide-save-button {if $selected_section !== "travel_packages"}hidden{/if}">
    <div class="alert alert-info">
        <strong>{__("travel_core.circuit_admin_readonly")}</strong>
        {__("travel_core.package_admin_readonly_text", ["[provider]" => $tpa.provider|escape:html])}
    </div>

    {include file="common/subheader.tpl" title=__("travel_core.package_admin_tab") target="#travel_packages_facts"}
    <div id="travel_packages_facts" class="in collapse row-fluid">
        <div class="span6">
        <table class="table table-middle table--relative">
            <tbody>
                <tr><td width="40%">{__("travel_core.package_admin_id")}</td><td>{$tpa.provider|escape:html} · {$tpa.hotel_id|escape:html}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_status")}</td><td>
                    {if $tpa.status === "sold"}
                        <span class="label label-success">{__("travel_core.package_admin_sold")}</span>
                        {__("travel_core.circuit_admin_departures_ahead", ["[n]" => $tpa.departures_total])}
                    {else}
                        <span class="label">{__("travel_core.package_stay_only")}</span>
                        {if $tpa.status === "ended"}{__("travel_core.package_admin_reason_ended")}{else}{__("travel_core.package_admin_reason_none")}{/if}
                    {/if}
                </td></tr>
                <tr><td>{__("travel_core.package_admin_on_page")}</td><td>{__("travel_core.package_stay_only")}{foreach $tpa.modes as $tpa_mode} · {if $tpa_mode === "bus"}{__("travel_core.package_by_bus")}{else}{__("travel_core.package_by_plane")}{/if}{/foreach}</td></tr>
                {if $tpa.status === "sold"}
                <tr><td>{__("travel_core.circuit_admin_transport")}</td><td>{foreach $tpa.modes as $tpa_mode}{if !$tpa_mode@first}, {/if}{__("travel_core.circuit_admin_transport_`$tpa_mode`")}{/foreach}</td></tr>
                <tr><td>{__("travel_core.circuit_admin_departure_cities")}</td><td>{foreach $tpa.departure_cities as $tpa_cities}{if !$tpa_cities@first}<br>{/if}{__("travel_core.circuit_admin_transport_`$tpa_cities.transport`")}: {$tpa_cities.cities|escape:html}{/foreach}</td></tr>
                <tr><td>{__("travel_core.package_admin_nights")}</td><td>{$tpa.nights|escape:html}</td></tr>
                {/if}
            </tbody>
        </table>
        </div>
        <div class="span6">
        <table class="table table-middle table--relative">
            <tbody>
                <tr><td width="40%">{__("travel_core.package_admin_places")}</td><td>
                    {foreach $tpa.places as $tpa_place}
                        {if !$tpa_place@first} → {/if}{$tpa_place.name|escape:html}{if $tpa_place.type} <span class="muted">({__("travel_core.package_admin_place_`$tpa_place.type`")})</span>{/if}{if $tpa_place.routes} <span class="label label-info">{__("travel_core.package_admin_place_routes", ["[n]" => $tpa_place.routes])}</span>{/if}
                    {foreachelse}
                        <span class="muted">{__("travel_core.package_admin_no_place")}</span>
                    {/foreach}
                </td></tr>
                {if $tpa.status === "sold"}
                <tr><td>{__("travel_core.package_admin_season")}</td><td>{$tpa.season_first|escape:html} – {$tpa.season_last|escape:html}</td></tr>
                <tr><td>{__("travel_core.package_admin_next")}</td><td>{$tpa.next.date|escape:html} · {__("travel_core.circuit_admin_transport_`$tpa.next.transport`")} · {$tpa.next.city|escape:html}</td></tr>
                {/if}
                <tr><td>{__("travel_core.package_admin_prices")}</td><td>{__("travel_core.package_admin_prices_live")}</td></tr>
                <tr><td>{__("travel_core.package_admin_synced")}</td><td>{if $tpa.synced_at}{$tpa.synced_at|escape:html}{else}<span class="muted">{__("travel_core.package_admin_never")}</span>{/if}</td></tr>
            </tbody>
        </table>
        </div>
    </div>
    {if $tpa.status !== "sold"}
        <p class="muted">{__("travel_core.package_admin_explain")}</p>
    {/if}

    {include file="common/subheader.tpl" title=__("travel_core.package_admin_routes", ["[n]" => $tpa.routes_total]) target="#travel_packages_routes"}
    <div id="travel_packages_routes" class="in collapse">
        {if $tpa.routes}
        <div class="table-responsive-wrapper">
        <table class="table table-middle table--relative table-responsive">
            <thead><tr>
                <th>{__("travel_core.circuit_admin_transport")}</th>
                <th>{__("travel_core.package_admin_from")}</th>
                <th>{__("travel_core.package_admin_to")}</th>
                <th>{__("travel_core.package_admin_nights")}</th>
                <th>{__("travel_core.package_admin_departures")}</th>
                <th>{__("travel_core.package_admin_first_last")}</th>
            </tr></thead>
            <tbody>
                {foreach $tpa.routes as $tpa_route}
                    <tr>
                        <td>{__("travel_core.circuit_admin_transport_`$tpa_route.transport`")}</td>
                        <td>{$tpa_route.from|default:"—"|escape:html}{if $tpa_route.from_code} <span class="muted">{$tpa_route.from_code|escape:html}</span>{/if}</td>
                        <td>{$tpa_route.to|default:"—"|escape:html}{if $tpa_route.to_code} <span class="muted">{$tpa_route.to_code|escape:html}</span>{/if}</td>
                        <td>{$tpa_route.nights|default:"—"|escape:html}</td>
                        <td>{if $tpa_route.departures}{$tpa_route.departures}{else}<span class="muted">{__("travel_core.package_admin_none_ahead")}</span>{/if}</td>
                        <td>{if $tpa_route.departures}{$tpa_route.first|escape:html} → {$tpa_route.last|escape:html}{else}—{/if}</td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
        </div>
        {else}
            <p class="no-items">{__("travel_core.package_admin_reason_none")}</p>
        {/if}
    </div>

    {if $tpa.month_rows}
    {include file="common/subheader.tpl" title=__("travel_core.package_admin_by_month", ["[n]" => $tpa.departures_total]) target="#travel_packages_months"}
    <div id="travel_packages_months" class="in collapse">
        <div class="table-responsive-wrapper">
        <table class="table table-middle table--relative">
            <thead><tr>
                <th>{__("travel_core.package_admin_route")}</th>
                {foreach $tpa.months as $tpa_month}<th class="center">{__("travel_core.fmc_month_`$tpa_month.month`")} {$tpa_month.year}</th>{/foreach}
                <th class="center">{__("travel_core.package_admin_total")}</th>
            </tr></thead>
            <tbody>
                {foreach $tpa.month_rows as $tpa_row}
                    <tr>
                        <td>{__("travel_core.circuit_admin_transport_`$tpa_row.transport`")} · {$tpa_row.city|escape:html}{if $tpa_row.code} <span class="muted">{$tpa_row.code|escape:html}</span>{/if}</td>
                        {foreach $tpa_row.counts as $tpa_count}<td class="center">{if $tpa_count}{$tpa_count}{else}<span class="muted">—</span>{/if}</td>{/foreach}
                        <td class="center"><strong>{$tpa_row.total}</strong></td>
                    </tr>
                {/foreach}
                <tr>
                    <td><strong>{__("travel_core.package_admin_all")}</strong></td>
                    {foreach $tpa.month_totals as $tpa_count}<td class="center"><strong>{$tpa_count}</strong></td>{/foreach}
                    <td class="center"><strong>{$tpa.departures_total}</strong></td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>
    {/if}

    {* The package facts as features (Feature Mappings › Packages): what the
       package routes sync wrote to this product. A filter on the storefront
       reads these, so a value missing here is missing from the filter. *}
    {include file="common/subheader.tpl" title=__("travel_core.package_admin_features") target="#travel_packages_features"}
    <div id="travel_packages_features" class="in collapse">
        <div class="table-responsive-wrapper">
        <table class="table table-middle table--relative table-responsive">
            <thead><tr>
                <th width="20%">{__("travel_core.fmp_col_fact")}</th>
                <th width="30%">{__("travel_core.fmc_col_feature")}</th>
                <th>{__("travel_core.package_admin_values")}</th>
            </tr></thead>
            <tbody>
                {foreach $travel_packages_features as $tpf}
                    {$tpf_field = $tpf.field}
                    <tr>
                        <td data-th="{__("travel_core.fmp_col_fact")}">{__("travel_core.fmp_field_`$tpf_field`")}</td>
                        <td data-th="{__("travel_core.fmc_col_feature")}">
                            {if !$tpf.feature_id}
                                <span class="muted">{__("travel_core.fmc_not_mapped")}</span>
                            {elseif $tpf.missing}
                                <span class="travel-fm-bad">{__("travel_core.fm_feature_missing", ["[id]" => $tpf.feature_id])}</span>
                            {else}
                                {$tpf.feature|default:"#`$tpf.feature_id`"|escape:html}
                            {/if}
                        </td>
                        <td data-th="{__("travel_core.package_admin_values")}">
                            {if !$tpf.feature_id || $tpf.missing}
                                —
                            {elseif $tpf.checked}
                                {__("yes")}
                            {elseif $tpf.values}
                                {", "|implode:$tpf.values|escape:html}
                            {else}
                                <span class="muted">{__("travel_core.package_admin_no_value")}</span>
                            {/if}
                        </td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
        </div>
        <p class="muted">
            {__("travel_core.package_admin_features_note")}
            <a href="{"travel_circuit_features.packages"|fn_url}">{__("travel_core.fm_settings_open")} &rarr;</a>
        </p>
    </div>
<!--content_travel_packages--></div>
{/if}
