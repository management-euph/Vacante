{*
 * Booking page (travel_bookings.view): the technical details, across the
 * page below its two columns, folded away. Its head says how things stand
 * (sent or not and why, whether the supplier answered, how many of its
 * fields are still empty) and copies everything for the supplier's support.
 * Open, it shows the booking's note and what it means, the supplier's
 * fields, the exchange with the supplier as steps with a code viewer, and
 * the hotel's rooms as the supplier names them.
 *
 * $bv_tech: ViewModels\BookingTechnicalPanel ([] when the provider keeps
 * nothing); $bv_provider: the provider's name.
 *
 * Folding, the steps and line wrapping: js/addons/travel_core/booking-technical.js;
 * the copy buttons: order-booking-card.js. Core Smarty only: it renders
 * inside the page's mainbox capture. Styling: admin_styles.css .travel-bv__tech*.
 *}
{if $bv_tech}
<section class="travel-bv__tech" aria-labelledby="travel_bv_tech_toggle">
    <div class="travel-bv__tech-head">
        <h3 class="travel-bv__tech-heading">
            <button type="button" class="travel-bv__tech-toggle" id="travel_bv_tech_toggle" aria-expanded="false" aria-controls="travel_bv_tech_body" data-ca-travel-bv-toggle>
                <svg class="travel-bv__chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                <span>{__("travel_core.bv_technical")}</span>
            </button>
        </h3>
        <div class="travel-bv__chips">
            {if $bv_tech.state == "not_sent"}
                <span class="travel-bv__chip travel-bv__chip--warn">{__("travel_core.bv_tech_chip_not_sent")}{if $bv_tech.reason} &middot; {$bv_tech.reason|escape:html}{/if}</span>
            {elseif $bv_tech.state == "failed"}
                <span class="travel-bv__chip travel-bv__chip--bad">{__("travel_core.bv_tech_chip_failed")}{if $bv_tech.reason} &middot; {$bv_tech.reason|escape:html}{/if}</span>
            {elseif $bv_tech.state == "awaiting"}
                <span class="travel-bv__chip travel-bv__chip--warn">{__("travel_core.bv_tech_chip_awaiting")}</span>
            {/if}
            {if $bv_tech.answer == "none"}
                <span class="travel-bv__chip">{__("travel_core.bv_tech_chip_no_answer")}</span>
            {elseif $bv_tech.answer == "received"}
                <span class="travel-bv__chip travel-bv__chip--ok">{__("travel_core.bv_tech_chip_answer")}</span>
            {/if}
            {if $bv_tech.empty_fields}
                <span class="travel-bv__chip">{if $bv_tech.fields_kind == "ids"}{__("travel_core.bv_tech_n_empty_ids", [$bv_tech.empty_fields])}{else}{__("travel_core.bv_tech_n_empty_fields", [$bv_tech.empty_fields])}{/if}</span>
            {/if}
        </div>
        <button type="button" class="btn travel-bv__tech-copy" data-ca-travel-copy="{$bv_tech.copy|escape:html}" data-ca-travel-copied="{__("travel_core.obc_copied")|escape:html}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"></rect><path d="M5 15V5a2 2 0 0 1 2-2h10"></path></svg>
            <span data-ca-travel-copy-label>{__("travel_core.bv_tech_copy_all")}</span>
        </button>
    </div>

    <div class="travel-bv__tech-body" id="travel_bv_tech_body" hidden>
        <p class="travel-bv__tech-hint">{__("travel_core.bv_technical_hint")}</p>

        {* The booking's note: why it was not sent, the API's error. *}
        {if $bv_tech.note}
            <div class="travel-bv__alert travel-bv__alert--{$bv_tech.note.tone}" role="status">
                <svg class="travel-bv__alert-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                <div class="travel-bv__alert-body">
                    <strong>{if $bv_tech.state == "not_sent"}{__("travel_core.bv_tech_not_sent_title", ["[provider]" => $bv_provider])}{elseif $bv_tech.state == "failed"}{__("travel_core.bv_tech_failed_title", ["[provider]" => $bv_provider])}{else}{__("travel_core.bv_tech_note_title")}{/if}</strong>
                    {if $bv_tech.note.explain}
                        <span>{$bv_tech.note.explain|escape:html}</span>
                        <span class="travel-bv__alert-raw">{__("travel_core.bv_tech_note_label")}: {$bv_tech.note.text|escape:html}</span>
                    {else}
                        <span class="travel-bv__alert-raw">{$bv_tech.note.text|escape:html}</span>
                    {/if}
                </div>
            </div>
        {/if}

        {* The supplier's fields: an empty one says so, and when it fills in. *}
        {if $bv_tech.fields}
            <div class="travel-bv__tech-section">
                <h4 class="travel-bv__tech-h">{if $bv_tech.fields_kind == "ids"}{__("travel_core.bv_tech_ids")}{else}{__("travel_core.bv_tech_fields")}{/if}</h4>
                <div class="travel-bv__tiles">
                    {foreach from=$bv_tech.fields item="bv_field"}
                        <div class="travel-bv__tile{if $bv_field.value === ""} travel-bv__tile--empty{/if}">
                            <span class="travel-bv__tile-label">{$bv_field.label|escape:html}{if $bv_field.name} <code>{$bv_field.name|escape:html}</code>{/if}</span>
                            {if $bv_field.value === ""}
                                <span class="travel-bv__tile-value">{__("travel_core.bv_tech_empty_value")}</span>
                                <span class="travel-bv__tile-hint">{if $bv_field.hint}{$bv_field.hint|escape:html}{else}{__("travel_core.bv_tech_empty_hint")}{/if}</span>
                            {else}
                                <span class="travel-bv__tile-value">{$bv_field.value|escape:html}</span>
                            {/if}
                        </div>
                    {/foreach}
                </div>
            </div>
        {/if}

        {* The exchange, step by step, each step's text in the viewer below (tabs). *}
        {if $bv_tech.steps}
            <div class="travel-bv__tech-section">
                <h4 class="travel-bv__tech-h" id="travel_bv_steps_h">{if $bv_tech.steps_kind == "exchange"}{__("travel_core.bv_tech_exchange")}{else}{__("travel_core.bv_tech_raw")}{/if}</h4>
                <div class="travel-bv__xsteps" role="tablist" aria-labelledby="travel_bv_steps_h">
                    {foreach from=$bv_tech.steps item="bv_step"}
                        <button type="button" role="tab" id="{$bv_step.id}_tab" class="travel-bv__xstep" aria-selected="{if $bv_step.selected}true{else}false{/if}" aria-controls="{$bv_step.id}" tabindex="{if $bv_step.selected}0{else}-1{/if}" data-ca-travel-bv-tab>
                            <span class="travel-bv__xstep-title">
                                {if $bv_step.number}<span class="travel-bv__xstep-no{if $bv_step.empty} travel-bv__xstep-no--empty{/if}">{$bv_step.number}</span>{/if}
                                <span>{if $bv_step.kind == "data"}{__("travel_core.bv_tech_step_data")}{elseif $bv_step.kind == "request" && $bv_tech.state == "not_sent"}{__("travel_core.bv_tech_step_request_prepared")}{elseif $bv_step.kind == "request"}{__("travel_core.bv_tech_step_request_sent")}{elseif $bv_step.kind == "answer"}{__("travel_core.bv_tech_step_answer", ["[provider]" => $bv_provider])}{else}{$bv_step.label|escape:html}{/if}</span>
                            </span>
                            {if $bv_step.name}<code class="travel-bv__xstep-name">{$bv_step.name|escape:html}</code>{/if}
                            <span class="travel-bv__xstep-meta{if $bv_step.empty && $bv_step.kind == "answer"} travel-bv__xstep-meta--warn{/if}">
                                {if $bv_step.empty && $bv_step.kind == "answer"}{__("travel_core.bv_tech_meta_nothing_received")}{elseif $bv_step.empty}{__("travel_core.bv_tech_meta_empty")}{else}{if $bv_step.format_label}{$bv_step.format_label} &middot; {/if}{if $bv_step.kind == "request" && $bv_tech.state == "not_sent"}{__("travel_core.bv_tech_meta_not_sent")}{else}{__("travel_core.bv_tech_n_lines", [$bv_step.line_count])}{/if}{/if}
                            </span>
                        </button>
                    {/foreach}
                </div>

                {foreach from=$bv_tech.steps item="bv_step"}
                    <div class="travel-bv__viewer" role="tabpanel" id="{$bv_step.id}" aria-labelledby="{$bv_step.id}_tab" tabindex="0"{if !$bv_step.selected} hidden{/if}>
                        <div class="travel-bv__viewer-bar">
                            <span class="travel-bv__viewer-title">{if $bv_step.kind == "data"}{__("travel_core.bv_tech_panel_data")}{elseif $bv_step.kind == "request" && $bv_tech.state == "not_sent"}{__("travel_core.bv_tech_panel_request_prepared", ["[provider]" => $bv_provider])}{elseif $bv_step.kind == "request"}{__("travel_core.bv_tech_panel_request_sent", ["[provider]" => $bv_provider])}{elseif $bv_step.kind == "answer"}{__("travel_core.bv_tech_step_answer", ["[provider]" => $bv_provider])}{else}{$bv_step.label|escape:html}{/if}{if $bv_step.name} <code>({$bv_step.name|escape:html})</code>{/if}</span>
                            {if !$bv_step.empty}
                                <label class="travel-bv__wrap"><input type="checkbox" data-ca-travel-bv-wrap> {__("travel_core.bv_tech_wrap")}</label>
                                <button type="button" class="btn btn-small" data-ca-travel-copy="{$bv_step.value|escape:html}" data-ca-travel-copied="{__("travel_core.obc_copied")|escape:html}">{__("travel_core.obc_copy")}</button>
                                <a class="btn btn-small" href="data:text/plain;charset=utf-8,{$bv_step.value|escape:url}" download="{$bv_step.filename|escape:html}">{__("travel_core.bv_tech_download")}</a>
                            {/if}
                        </div>
                        {if $bv_step.empty}
                            <div class="travel-bv__viewer-empty">
                                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 12h-6l-2 3h-4l-2-3H2"></path><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1z"></path></svg>
                                {if $bv_step.kind == "answer"}
                                    <strong>{__("travel_core.bv_tech_no_answer")}</strong>
                                    <span>{if $bv_tech.state == "not_sent"}{__("travel_core.bv_tech_no_answer_not_sent", ["[provider]" => $bv_provider])}{if $bv_tech.reason} ({$bv_tech.reason|escape:html}){/if}. {/if}{__("travel_core.bv_tech_no_answer_text", ["[provider]" => $bv_provider])}</span>
                                {else}
                                    <strong>{__("travel_core.bv_tech_nothing_kept")}</strong>
                                    <span>{__("travel_core.bv_tech_nothing_kept_text")}</span>
                                {/if}
                            </div>
                        {else}
                            <div class="travel-bv__code-wrap">
                                <ol class="travel-bv__code">
                                    {foreach from=$bv_step.lines item="bv_line"}<li>{foreach from=$bv_line item="bv_tok"}{if $bv_tok.c}<span class="travel-bv__tok--{$bv_tok.c}">{$bv_tok.t|escape:html}</span>{else}{$bv_tok.t|escape:html}{/if}{/foreach}</li>{/foreach}
                                </ol>
                            </div>
                            <div class="travel-bv__viewer-foot">
                                <span>{if $bv_step.format_label}{$bv_step.format_label} &middot; {/if}{__("travel_core.bv_tech_n_lines", [$bv_step.line_count])}</span>
                                {if $bv_step.masked}<span>{__("travel_core.bv_tech_masked")}</span>{/if}
                            </div>
                        {/if}
                    </div>
                {/foreach}
            </div>
        {/if}

        {* The hotel's rooms as the supplier names them, by type, the booked ones marked. *}
        {if $bv_tech.rooms}
            <div class="travel-bv__tech-section">
                <div class="travel-bv__tech-h-row">
                    <h4 class="travel-bv__tech-h">{__("travel_core.bv_tech_hotel_rooms")}</h4>
                    <span class="travel-bv__tech-sub">{__("travel_core.bv_tech_n_types", [$bv_tech.rooms.count])}{if $bv_tech.rooms.source}, {__("travel_core.bv_tech_from")} <code>{$bv_tech.rooms.source|escape:html}</code>{/if}{if $bv_tech.rooms.booked} &middot; {__("travel_core.bv_tech_booked")}: <strong>{$bv_tech.rooms.booked|escape:html}</strong>{/if}</span>
                </div>
                <div class="travel-bv__room-groups">
                    {foreach from=$bv_tech.rooms.groups item="bv_group"}
                        <div class="travel-bv__room-group">
                            <div class="travel-bv__room-group-head"><code>{$bv_group.code|escape:html}</code><span>{__("travel_core.bv_tech_n_types", [$bv_group.count])}</span></div>
                            <ul class="travel-bv__room-chips">
                                {foreach from=$bv_group.rooms item="bv_hroom"}
                                    <li class="travel-bv__room-chip{if $bv_hroom.booked} travel-bv__room-chip--booked{/if}">{$bv_hroom.name|escape:html}{if $bv_hroom.booked} &middot; {__("travel_core.bv_tech_booked")}{/if}</li>
                                {/foreach}
                            </ul>
                        </div>
                    {/foreach}
                </div>
            </div>
        {/if}
    </div>
</section>
{/if}
