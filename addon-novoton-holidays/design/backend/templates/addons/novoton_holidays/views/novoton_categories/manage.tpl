{** Novoton -> Categories: where hotels become products
   (docs/novoton-category-mapping-plan.md, phase 2).

   Every hotel goes to the root category, then its country, then its resort.
   The root is the add-on setting hotels_category_id, chosen here or on the
   settings page; the country and resort categories are created with their
   first hotel and remembered by ID. Destinations says what is sold and
   Products › Categories holds the categories, so this page lists only what
   needs a look among them, and "Test a hotel" shows where one hotel would go
   (Services\Categories\CategoriesPage: nothing is created). Saving never
   moves a product.

   Travel Core's destination picker styles give the layout, the summary and
   the unsaved bar; categories.css adds the page's own parts and
   categories.js the unsaved changes. Both load inside the capture: the
   admin's AJAX navigation runs only the mainbox's scripts. **}

{capture name="mainbox"}
{style src="addons/travel_core/destination-picker.css"}
{style src="addons/novoton_holidays/categories.css"}

{$_nc = $novoton_categories}
{$_p = $_nc.page}
<div class="travel-dest nvt-cat" id="nvt-cat" data-nvt-cat data-nvt-cat-words="{$_nc.words_json|escape:html}">

    {if !$_nc.root_ok}
        <div class="alert alert-error nvt-cat__alert" role="alert">
            <span class="nvt-cat__alert-text">{if $_p.root_problem == "missing"}{__("novoton_holidays.cat_alert_root_missing", ["[n]" => $_nc.waiting, "[id]" => $_p.root_id])}{else}{__("novoton_holidays.cat_alert_no_root", ["[n]" => $_nc.waiting])}{/if}</span>
            <a class="btn btn-small" href="#nvt-cat-root">{__("novoton_holidays.cat_choose_root")}</a>
        </div>
    {/if}

    <p class="muted travel-dest__intro">{__("novoton_holidays.cat_intro")}</p>

    <div class="travel-dest__cols">
        <div class="travel-dest__main">

            {* What needs a look: there only when something does. *}
            {if $_nc.problems || $_p.to_move}
                <section class="nvt-cat-card nvt-cat-look" id="nvt-cat-look" aria-labelledby="nvt-cat-look-title">
                    <h4 id="nvt-cat-look-title" class="nvt-cat-look__title"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_look_title")}</h4>
                    {if $_nc.problems}
                        <ul class="nvt-cat-look__list">
                            {foreach $_nc.problems as $_x}
                                {$_l = $_x.level}
                                <li class="nvt-cat-look__item">
                                    <span class="nvt-cat-look__where">{$_x.where|escape:html}</span>
                                    <div class="nvt-cat-level">
                                        {if $_l.category_id > 0}
                                            <span class="nvt-cat-path">{$_l.path|escape:html} <code>#{$_l.category_id}</code></span>
                                        {else}
                                            <span class="nvt-cat-path nvt-cat-path--new">{$_l.path|escape:html}</span>
                                        {/if}
                                        {if $_l.status == "D"}
                                            <span class="nvt-cat-warn">{__("novoton_holidays.cat_warn_disabled")}</span>
                                        {elseif $_l.status == "H"}
                                            <span class="nvt-cat-warn">{__("novoton_holidays.cat_warn_hidden")}</span>
                                        {/if}
                                        {if $_l.lost == "deleted"}
                                            <span class="nvt-cat-warn">{__("novoton_holidays.cat_warn_deleted", ["[id]" => $_l.lost_id])}</span>
                                        {elseif $_l.lost == "moved_out"}
                                            <span class="nvt-cat-warn">{__("novoton_holidays.cat_warn_moved_out", ["[id]" => $_l.lost_id, "[path]" => $_l.lost_path|escape:html])}</span>
                                        {/if}
                                        {if $_x.url != ""}<a class="nvt-cat-look__open" href="{$_x.url}">{__("novoton_holidays.cat_root_open")}</a>{/if}
                                    </div>
                                </li>
                            {/foreach}
                        </ul>
                    {/if}
                    {if $_p.to_move}
                        <div class="nvt-cat-look__products">
                            <p class="nvt-cat-text">{__("novoton_holidays.cat_look_to_move", [$_nc.to_move])}</p>
                            <ul class="nvt-cat-movelist">
                                {foreach $_p.to_move as $_m}<li>{$_m.name|escape:html} · <strong>{$_m.n}</strong></li>{/foreach}
                            </ul>
                        </div>
                    {/if}
                </section>
            {/if}

            {* The settings: the only form that posts. *}
            <form action="{$_nc.save_url}" method="post" id="nvt-cat-form" class="nvt-cat-card" data-nvt-cat-form aria-labelledby="nvt-cat-where-title">
                <input type="hidden" name="security_hash" value="{$security_hash}">
                <div class="nvt-cat-card__head">
                    <h4 id="nvt-cat-where-title">{__("novoton_holidays.cat_where_title")} <span class="muted nvt-cat-card__sub">{__("novoton_holidays.cat_where_sub")}</span></h4>
                    <span class="travel-dest-badge travel-dest-badge--off">{__("novoton_holidays.cat_one_setting")}</span>
                </div>
                <div class="nvt-cat-card__cols">
                    <div>
                        <label for="nvt-cat-root" class="nvt-cat-label">{__("novoton_holidays.cat_root_label")}</label>
                        <select id="nvt-cat-root" name="hotels_category_id" class="nvt-cat-select" data-nvt-cat-root>
                            {foreach $_nc.root_options as $_o}
                                <option value="{$_o.value}"{if $_o.selected} selected{/if}>{if $_o.value == 0}{__("novoton_holidays.cat_root_choose")}{else}{$_o.label|escape:html}{/if}</option>
                            {/foreach}
                        </select>
                        <p class="nvt-cat-hint">{__("novoton_holidays.cat_root_hint")}{if $_nc.root_url} <a href="{$_nc.root_url}">{__("novoton_holidays.cat_root_open")}</a>{/if}</p>
                        <div class="nvt-cat-inline-alert" data-nvt-cat-noroot{if $_nc.root_ok} hidden{/if}>{__("novoton_holidays.cat_root_none_inline")}</div>

                        <p class="nvt-cat-sub">{__("novoton_holidays.cat_auto_title")}</p>
                        <p class="nvt-cat-text">{__("novoton_holidays.cat_auto_text")}</p>
                        <input type="hidden" name="country_names_per_language" value="N">
                        <label class="nvt-cat-check">
                            <input type="checkbox" name="country_names_per_language" value="Y"{if $_nc.names_per_language} checked{/if} data-nvt-cat-names>
                            {__("novoton_holidays.cat_names_label")}
                        </label>
                        <p class="nvt-cat-hint">{__("novoton_holidays.cat_names_hint")}</p>
                    </div>
                    <div>
                        <p class="nvt-cat-sub nvt-cat-sub--first">{__("novoton_holidays.cat_does_title")}</p>
                        <p class="nvt-cat-text">
                            {__("novoton_holidays.cat_goes_to")}
                            <code class="nvt-cat-pattern"><span data-nvt-cat-pattern-root data-placeholder="{__("novoton_holidays.cat_pattern_root")|escape:html}">{if $_nc.root_ok}{$_p.root_label|escape:html}{else}{__("novoton_holidays.cat_pattern_root")}{/if}</span> {__("novoton_holidays.cat_pattern_tail")}</code><span data-nvt-cat-pattern-wait{if $_nc.root_ok} hidden{/if}>{__("novoton_holidays.cat_pattern_wait")}</span>
                        </p>
                        {if $_p.examples}
                            <ul class="nvt-cat-examples">
                                {foreach $_p.examples as $_ex}
                                    <li>
                                        <span class="nvt-cat-examples__where">{$_ex.where|escape:html}</span>
                                        {if $_ex.kind == "none"}
                                            <span class="nvt-cat-path nvt-cat-path--none">{__("novoton_holidays.cat_not_added")}</span>
                                            <span class="nvt-cat-note nvt-cat-note--bad">{__("novoton_holidays.cat_ex_none")}</span>
                                        {elseif $_ex.kind == "ready"}
                                            <span class="nvt-cat-path">{$_ex.path|escape:html}</span>
                                            <span class="nvt-cat-note nvt-cat-note--ok">{__("novoton_holidays.cat_ex_ready", ["[id]" => $_ex.category_id])}</span>
                                        {else}
                                            <span class="nvt-cat-path nvt-cat-path--new">{$_ex.path|escape:html}</span>
                                            <span class="nvt-cat-note">{if $_ex.kind == "new_country"}{__("novoton_holidays.cat_ex_new_country")}{else}{__("novoton_holidays.cat_ex_new_resort")}{/if}</span>
                                        {/if}
                                    </li>
                                {/foreach}
                            </ul>
                        {elseif $_p.sold}
                            <p class="nvt-cat-hint">{__("novoton_holidays.cat_ex_no_hotels")}</p>
                        {else}
                            <p class="nvt-cat-hint">{__("novoton_holidays.cat_none_sold", ["[link]" => $_nc.destinations_url])}</p>
                        {/if}
                        <p class="nvt-cat-stale" data-nvt-cat-stale hidden>{__("novoton_holidays.cat_stale")}</p>
                    </div>
                </div>
            </form>
        </div>

        <aside class="travel-dest__summary" aria-labelledby="nvt-cat-summary-title">
            <h4 id="nvt-cat-summary-title">{__("novoton_holidays.cat_summary_title")}</h4>
            <div class="travel-dest__srow">
                <span>{__("novoton_holidays.cat_root_label")}</span>
                {if $_nc.root_ok}
                    <strong>{$_p.root_label|escape:html} <span class="muted">#{$_p.root_id}</span></strong>
                {elseif $_p.root_problem == "missing"}
                    <strong class="nvt-cat-bad">{__("novoton_holidays.cat_root_gone", ["[id]" => $_p.root_id])}</strong>
                {else}
                    <strong class="nvt-cat-bad">{__("novoton_holidays.cat_root_not_chosen")}</strong>
                {/if}
            </div>
            <ul class="nvt-cat-pending-list" data-nvt-cat-pending-list></ul>
            <div class="travel-dest__pending is-clean" data-nvt-cat-pending aria-live="polite"></div>
            <button type="submit" form="nvt-cat-form" class="btn btn-primary travel-dest__wide">{__("novoton_holidays.cat_save")}</button>
            <button type="button" class="btn travel-dest__wide" data-nvt-cat-undo>{__("travel_core.dest_undo")}</button>
            <p class="muted travel-dest__note">{__("novoton_holidays.cat_save_note")}</p>

            <div class="travel-dest__outside nvt-cat-test" id="nvt-cat-test">
                <h4>{__("novoton_holidays.cat_test_title")}</h4>
                <form action="{$_nc.test_url}" method="get" class="nvt-cat-test__form">
                    <input type="hidden" name="dispatch" value="novoton_categories.manage">
                    <label for="nvt-cat-test-hotel" class="nvt-cat-label">{__("novoton_holidays.cat_test_label")}</label>
                    <div class="nvt-cat-test__row">
                        <input type="search" id="nvt-cat-test-hotel" name="hotel" value="{$_nc.test_query|escape:html}" placeholder="NVT10482" autocomplete="off">
                        <button type="submit" class="btn">{__("novoton_holidays.cat_test_button")}</button>
                    </div>
                </form>
                {if $_nc.test}
                    {include file="addons/novoton_holidays/components/category_test.tpl" test=$_nc.test others=$_nc.test_others root_id=$_p.root_id}
                {elseif $_nc.test_query != ""}
                    <p class="nvt-cat-test__none" role="status">{__("novoton_holidays.cat_test_no_match", ["[q]" => $_nc.test_query|escape:html])}</p>
                {else}
                    <p class="muted travel-dest__note">{__("novoton_holidays.cat_test_hint")}</p>
                {/if}
            </div>
        </aside>
    </div>

    <div class="travel-dest__savebar" data-nvt-cat-savebar hidden>
        <span class="travel-dest__savebar-text" data-nvt-cat-pending></span>
        <button type="button" class="btn" data-nvt-cat-undo>{__("travel_core.dest_undo_short")}</button>
        <button type="submit" form="nvt-cat-form" class="btn btn-primary">{__("novoton_holidays.cat_save")}</button>
    </div>
</div>

{script src="js/addons/novoton_holidays/categories.js"}
{/capture}

{include file="common/mainbox.tpl"
    title=__("novoton_holidays.cat_page_title")
    content=$smarty.capture.mainbox
}
