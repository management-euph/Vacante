{** Novoton -> Categories: where hotels become products
   (docs/novoton-category-mapping-plan.md, phase 2).

   Every hotel goes to the root category, then its country, then its resort.
   The root is the add-on setting hotels_category_id, chosen here or on the
   settings page; the country and resort categories are created with their
   first hotel and remembered by ID. The list shows each destination sold
   with the category the next product run uses, and "Test a hotel" where one
   hotel would go (Services\Categories\CategoriesPage: nothing is created).
   Saving never moves a product.

   Travel Core's destination picker styles give the layout, the summary, the
   chips, the badges and the unsaved bar; categories.css adds the page's own
   parts and categories.js the search, the filters, opening a country and the
   unsaved changes. Both load inside the capture: the admin's AJAX navigation
   runs only the mainbox's scripts. **}

{capture name="mainbox"}
{style src="addons/travel_core/destination-picker.css"}
{style src="addons/novoton_holidays/categories.css"}

{$_nc = $novoton_categories}
{$_p = $_nc.page}
{$_t = $_p.tiles}
<div class="travel-dest travel-cron nvt-cat" id="nvt-cat" data-nvt-cat data-nvt-cat-words="{$_nc.words_json|escape:html}">

    {if !$_nc.root_ok}
        <div class="alert alert-error nvt-cat__alert" role="alert">
            <span class="nvt-cat__alert-text">{if $_p.root_problem == "missing"}{__("novoton_holidays.cat_alert_root_missing", ["[n]" => $_nc.waiting, "[id]" => $_p.root_id])}{else}{__("novoton_holidays.cat_alert_no_root", ["[n]" => $_nc.waiting])}{/if}</span>
            <a class="btn btn-small" href="#nvt-cat-root">{__("novoton_holidays.cat_choose_root")}</a>
        </div>
    {/if}
    {if $_p.warnings > 0}
        <div class="alert alert-warning nvt-cat__alert">
            <span class="nvt-cat__alert-text">{__("novoton_holidays.cat_alert_warnings", [$_p.warnings])}</span>
            <button type="button" class="btn btn-small" data-nvt-cat-show="warn">{__("novoton_holidays.cat_show_them")}</button>
        </div>
    {/if}

    <p class="muted travel-dest__intro">{__("novoton_holidays.cat_intro")}</p>

    <div class="travel-cron-tiles travel-dest__tiles">
        <div class="travel-cron-tile">
            <div class="travel-cron-tile__label">{__("novoton_holidays.cat_tile_sold")}</div>
            <div class="travel-cron-tile__value">{__("novoton_holidays.cat_n_countries", [$_t.countries])} <span class="nvt-cat-unit">· {__("novoton_holidays.cat_n_resorts", [$_t.resorts])}</span></div>
            <div class="travel-cron-tile__note">{__("novoton_holidays.cat_tile_sold_note")}</div>
        </div>
        {if $_nc.root_ok}
            <div class="travel-cron-tile">
                <div class="travel-cron-tile__label">{__("novoton_holidays.cat_tile_ready")}</div>
                <div class="travel-cron-tile__value">{__("novoton_holidays.cat_n_countries", [$_t.ready_countries])} <span class="nvt-cat-unit">· {__("novoton_holidays.cat_n_resorts", [$_t.ready_resorts])}</span></div>
                <div class="travel-cron-tile__note">{__("novoton_holidays.cat_tile_ready_note")}</div>
            </div>
            <div class="travel-cron-tile">
                <div class="travel-cron-tile__label">{__("novoton_holidays.cat_tile_new")}</div>
                <div class="travel-cron-tile__value">{__("novoton_holidays.cat_n_countries", [$_t.new_countries])} <span class="nvt-cat-unit">· {__("novoton_holidays.cat_n_resorts", [$_t.new_resorts])}</span></div>
                <div class="travel-cron-tile__note">{__("novoton_holidays.cat_tile_new_note")}</div>
            </div>
            <div class="travel-cron-tile{if $_t.to_move > 0} travel-cron-tile--warn{/if}">
                <div class="travel-cron-tile__label">{__("novoton_holidays.cat_tile_to_move")}</div>
                <div class="travel-cron-tile__value">{$_t.to_move}</div>
                <div class="travel-cron-tile__note">{__("novoton_holidays.cat_tile_to_move_note", [$_t.products])}</div>
            </div>
        {else}
            <div class="travel-cron-tile travel-cron-tile--bad">
                <div class="travel-cron-tile__label">{__("novoton_holidays.cat_tile_waiting")}</div>
                <div class="travel-cron-tile__value">{$_nc.waiting}</div>
                <div class="travel-cron-tile__note">{__("novoton_holidays.cat_tile_waiting_note")}</div>
            </div>
            <div class="travel-cron-tile">
                <div class="travel-cron-tile__label">{__("novoton_holidays.cat_tile_products")}</div>
                <div class="travel-cron-tile__value">{$_t.products}</div>
                <div class="travel-cron-tile__note">{__("novoton_holidays.cat_tile_products_note")}</div>
            </div>
        {/if}
    </div>

    <div class="travel-dest__cols">
        <div class="travel-dest__main">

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
                        <ul class="nvt-cat-examples" data-nvt-cat-examples>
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
                        <p class="nvt-cat-stale" data-nvt-cat-stale hidden>{__("novoton_holidays.cat_stale")}</p>
                    </div>
                </div>
            </form>

            <div class="travel-dest__toolbar">
                <div class="travel-dest__search">
                    <label for="nvt-cat-search" class="travel-dest-sr">{__("novoton_holidays.cat_search")}</label>
                    <input type="search" id="nvt-cat-search" data-nvt-cat-search placeholder="{__("novoton_holidays.cat_search")|escape:html}" autocomplete="off">
                </div>
                {* Without a root nothing is new, to check or to move: only the search. *}
                {if $_nc.root_ok}
                <div class="travel-dest-chips" role="group" aria-label="{__("novoton_holidays.cat_filter_label")|escape:html}">
                    <button type="button" class="travel-dest-chip" data-nvt-cat-filter="all" aria-pressed="true">{__("novoton_holidays.cat_filter_all")} <b>{$_t.countries}</b></button>
                    <button type="button" class="travel-dest-chip" data-nvt-cat-filter="new" aria-pressed="false">{__("novoton_holidays.cat_filter_new")} <b>{$_p.filters.new}</b></button>
                    <button type="button" class="travel-dest-chip" data-nvt-cat-filter="warn" aria-pressed="false">{__("novoton_holidays.cat_filter_warn")} <b>{$_p.filters.warn}</b></button>
                    <button type="button" class="travel-dest-chip" data-nvt-cat-filter="to_move" aria-pressed="false">{__("novoton_holidays.cat_filter_to_move")} <b>{$_p.filters.to_move}</b></button>
                </div>
                {/if}
                <span class="muted" data-nvt-cat-count aria-live="polite"></span>
            </div>

            <div class="nvt-cat-tablewrap">
                <table class="nvt-cat-table" data-nvt-cat-table>
                    <thead>
                        <tr>
                            <th scope="col">{__("novoton_holidays.cat_col_destination")}</th>
                            <th scope="col" class="nvt-cat-table__num">{__("novoton_holidays.cat_col_products")}</th>
                            <th scope="col">{__("novoton_holidays.cat_col_category")}</th>
                        </tr>
                    </thead>
                    {foreach $_p.countries as $_c}
                        <tbody class="nvt-cat-country" data-nvt-cat-country="nvt-cat-r-{$_c@index}" data-key="{$_c.key|escape:html}" data-search="{$_c.search|escape:html}"
                               data-new="{$_c.new}" data-warn="{$_c.warn}" data-to-move="{$_c.to_move}">
                            <tr>
                                <td>
                                    <button type="button" class="nvt-cat-toggle" aria-expanded="false" aria-controls="nvt-cat-r-{$_c@index}" data-nvt-cat-toggle>
                                        <span class="nvt-cat-toggle__arrow" aria-hidden="true">▶</span>
                                        <strong>{$_c.name|escape:html}</strong>
                                    </button>
                                    {if $_c.warn > 0}<span class="travel-dest-badge travel-dest-badge--s nvt-cat-badge--warn">⚠ {__("novoton_holidays.cat_n_warn", ["[n]" => $_c.warn])}</span>{/if}
                                    <div class="nvt-cat-meta">{__("novoton_holidays.cat_n_resorts", [$_c.resorts])} · {__("novoton_holidays.cat_n_hotels", [$_c.hotels])}</div>
                                </td>
                                <td class="nvt-cat-table__num">
                                    <strong>{if $_c.products > 0}{$_c.products}{else}—{/if}</strong>
                                    {if $_c.to_move > 0}<span class="nvt-cat-move">{__("novoton_holidays.cat_n_to_move", ["[n]" => $_c.to_move])}</span>{/if}
                                </td>
                                <td>{include file="addons/novoton_holidays/components/category_level.tpl" level=$_c.level}</td>
                            </tr>
                        </tbody>
                        <tbody class="nvt-cat-resorts" id="nvt-cat-r-{$_c@index}" hidden>
                            {foreach $_c.rows as $_r}
                                <tr data-search="{$_r.search|escape:html}" data-state="{$_r.level.state}" data-warn="{if $_r.level.warn}1{else}0{/if}" data-to-move="{$_r.to_move}">
                                    <td>
                                        <span class="nvt-cat-resort">{$_r.name|escape:html}</span>
                                        <div class="nvt-cat-meta">{__("novoton_holidays.cat_n_hotels", [$_r.hotels])}</div>
                                    </td>
                                    <td class="nvt-cat-table__num">
                                        {if $_r.products > 0}{$_r.products}{else}—{/if}
                                        {if $_r.to_move > 0}<span class="nvt-cat-move">{__("novoton_holidays.cat_n_to_move", ["[n]" => $_r.to_move])}</span>{/if}
                                    </td>
                                    <td>
                                        {if $_r.key == ""}
                                            {include file="addons/novoton_holidays/components/category_level.tpl" level=$_r.level note=__("novoton_holidays.cat_note_country")}
                                        {elseif $_r.same_as != ""}
                                            {include file="addons/novoton_holidays/components/category_level.tpl" level=$_r.level same_as=$_r.same_as}
                                        {else}
                                            {include file="addons/novoton_holidays/components/category_level.tpl" level=$_r.level}
                                        {/if}
                                    </td>
                                </tr>
                            {foreachelse}
                                <tr><td colspan="3" class="muted">{__("novoton_holidays.cat_no_resorts")}</td></tr>
                            {/foreach}
                        </tbody>
                    {foreachelse}
                        <tbody><tr><td colspan="3" class="muted">{__("novoton_holidays.cat_none_sold", ["[link]" => $_nc.destinations_url])}</td></tr></tbody>
                    {/foreach}
                </table>
                <div class="travel-dest__empty" data-nvt-cat-none hidden>{__("novoton_holidays.cat_no_match")}</div>
                {if $_nc.not_sold_n > 0}
                    <p class="nvt-cat-foot">{__("novoton_holidays.cat_not_sold", ["[countries]" => $_nc.not_sold|escape:html, "[link]" => $_nc.destinations_url])}</p>
                {/if}
            </div>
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
            {if $_nc.root_ok}
                <div class="travel-dest__srow"><span>{__("novoton_holidays.cat_tile_ready")}</span><strong>{$_t.ready_countries} · {$_t.ready_resorts}</strong></div>
                <div class="travel-dest__srow"><span>{__("novoton_holidays.cat_tile_new")}</span><strong>{$_t.new_countries} · {$_t.new_resorts}</strong></div>
            {/if}
            <ul class="nvt-cat-pending-list" data-nvt-cat-pending-list></ul>
            <div class="travel-dest__pending is-clean" data-nvt-cat-pending aria-live="polite"></div>
            <button type="submit" form="nvt-cat-form" class="btn btn-primary travel-dest__wide">{__("novoton_holidays.cat_save")}</button>
            <button type="button" class="btn travel-dest__wide" data-nvt-cat-undo>{__("travel_core.dest_undo")}</button>
            <p class="muted travel-dest__note">{__("novoton_holidays.cat_save_note")}</p>

            <div class="travel-dest__outside">
                <h4>{__("novoton_holidays.cat_existing_title")}</h4>
                <div class="travel-dest__srow"><span>{__("novoton_holidays.cat_tile_products")}</span><strong>{$_t.products}</strong></div>
                {if $_nc.root_ok}
                    <div class="travel-dest__srow"><span>{__("novoton_holidays.cat_tile_to_move")}</span><strong{if $_t.to_move > 0} class="travel-cron-hint--warn"{/if}>{$_t.to_move}</strong></div>
                    {if $_t.to_move > 0}
                        <ul class="nvt-cat-movelist">
                            {foreach $_p.countries as $_c}
                                {if $_c.to_move > 0}<li>{$_c.name|escape:html} · <strong>{$_c.to_move}</strong></li>{/if}
                            {/foreach}
                        </ul>
                    {/if}
                    <p class="muted travel-dest__note">{__("novoton_holidays.cat_existing_note")}</p>
                {else}
                    <p class="muted travel-dest__note">{__("novoton_holidays.cat_existing_note_no_root")}</p>
                {/if}
            </div>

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
