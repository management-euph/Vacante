{** "Test a hotel" on the Categories page (views/novoton_categories/manage.tpl):
   where one hotel goes, level by level, as the next product run would put
   it. Nothing is created.

   $test     Services\Categories\CategoriesPage::probe(): hotel (hotel_id,
             hotel_name, country, resort, product_id, category_id), sold,
             root_problem, root_label, levels [{level, view}], target,
             product_path, in_place
   $others   more hotels the search matched: [{name, url}]
   $root_id  the root category **}
{$_h = $test.hotel}
<div class="nvt-cat-test__result" role="status">
    <p class="nvt-cat-test__hotel">
        <code>NVT{$_h.hotel_id|escape:html}</code> <strong>{$_h.hotel_name|escape:html}</strong><br>
        <span class="muted">{$_h.resort|escape:html}, {$_h.country|escape:html}</span>
    </p>

    {if $test.root_problem != ""}
        <p class="nvt-cat-goes nvt-cat-goes--none">{if $test.root_problem == "missing"}{__("novoton_holidays.cat_test_root_missing", ["[id]" => $root_id])}{else}{__("novoton_holidays.cat_test_no_root")}{/if}</p>
    {elseif !$test.levels}
        <p class="nvt-cat-goes nvt-cat-goes--off">{__("novoton_holidays.cat_test_no_country")}</p>
    {else}
        {if !$test.sold}
            <p class="nvt-cat-goes nvt-cat-goes--off">{__("novoton_holidays.cat_test_not_sold")}</p>
        {/if}
        <ol class="nvt-cat-test__levels">
            <li>
                <span class="nvt-cat-test__what">{__("novoton_holidays.cat_test_root")}</span>
                {$test.root_label|escape:html} <code>#{$root_id}</code>
                <span class="muted">— {__("novoton_holidays.cat_test_chosen")}</span>
            </li>
            {foreach $test.levels as $_lv}
                {$_v = $_lv.view}
                <li>
                    <span class="nvt-cat-test__what">{if $_lv.level == "country"}{__("novoton_holidays.cat_test_country")}{else}{__("novoton_holidays.cat_test_resort")}{/if}</span>
                    {$_v.name|escape:html}{if $_v.category_id > 0} <code>#{$_v.category_id}</code>{/if}
                    <span class="muted">— {if $_v.state == "remembered"}{__("novoton_holidays.cat_test_state_remembered")}{elseif $_v.state == "found"}{__("novoton_holidays.cat_test_state_found")}{else}{__("novoton_holidays.cat_test_state_new")}{/if}</span>
                    {if $_v.lost == "deleted"}
                        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_deleted", ["[id]" => $_v.lost_id])}</span>
                    {elseif $_v.lost == "moved_out"}
                        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_moved_out", ["[id]" => $_v.lost_id, "[path]" => $_v.lost_path|escape:html])}</span>
                    {/if}
                    {if $_v.status == "D"}
                        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_disabled")}</span>
                    {elseif $_v.status == "H"}
                        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_hidden")}</span>
                    {/if}
                </li>
            {/foreach}
        </ol>
        <p class="nvt-cat-goes">
            {__("novoton_holidays.cat_test_goes", ["[path]" => $test.target.path|escape:html])}
            {if $test.target.category_id > 0}<code>#{$test.target.category_id}</code>{else}<span class="muted">({__("novoton_holidays.cat_test_new")})</span>{/if}
        </p>
        {if $_h.product_id > 0}
            {if $test.in_place}
                <p class="nvt-cat-note nvt-cat-note--ok">{__("novoton_holidays.cat_test_in_place", ["[id]" => $_h.product_id])}</p>
            {elseif $test.product_path != ""}
                <p class="nvt-cat-note">{__("novoton_holidays.cat_test_elsewhere", ["[id]" => $_h.product_id, "[path]" => $test.product_path|escape:html])}</p>
            {else}
                <p class="nvt-cat-note">{__("novoton_holidays.cat_test_no_category", ["[id]" => $_h.product_id])}</p>
            {/if}
        {else}
            <p class="nvt-cat-note">{__("novoton_holidays.cat_test_no_product")}</p>
        {/if}
    {/if}

    {if $others}
        <p class="nvt-cat-test__others">
            {__("novoton_holidays.cat_test_others")}
            {foreach $others as $_o}<a href="{$_o.url}">{$_o.name|escape:html}</a>{if !$_o@last}, {/if}{/foreach}
        </p>
    {/if}
</div>
