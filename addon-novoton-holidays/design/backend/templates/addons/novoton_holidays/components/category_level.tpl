{** One destination's category on the Categories page
   (views/novoton_categories/manage.tpl): what it is, where it is, and what
   needs a look.

   $level    a Level of Services\Categories\CategoriesPage: state (remembered,
             found, new, none), category_id, path (from the root down),
             status (A, D, H), lost (deleted, moved_out), lost_id, lost_path
   $same_as  for a second spelling of a resort: the resort's name
   $note     the caller's own line (a resort that goes to its country) **}
{$_l = $level}
{$_same = $same_as|default:""}
{$_note = $note|default:""}
<div class="nvt-cat-level">
    {if $_same != ""}
        <span class="travel-dest-badge travel-dest-badge--s nvt-cat-badge--same">{__("novoton_holidays.cat_badge_same")}</span>
    {elseif $_l.state == "remembered"}
        <span class="travel-dest-badge travel-dest-badge--s nvt-cat-badge--auto">{__("novoton_holidays.cat_badge_auto")}</span>
    {elseif $_l.state == "found"}
        <span class="travel-dest-badge travel-dest-badge--s nvt-cat-badge--found">{__("novoton_holidays.cat_badge_found")}</span>
    {elseif $_l.state == "new"}
        <span class="travel-dest-badge travel-dest-badge--s nvt-cat-badge--new">{__("novoton_holidays.cat_badge_new")}</span>
    {else}
        <span class="travel-dest-badge travel-dest-badge--s nvt-cat-badge--none">{__("novoton_holidays.cat_badge_none")}</span>
    {/if}

    {if $_l.state == "none"}
        <span class="nvt-cat-note nvt-cat-note--bad">{__("novoton_holidays.cat_note_none")}</span>
    {elseif $_l.category_id > 0}
        <span class="nvt-cat-path">{$_l.path|escape:html} <code>#{$_l.category_id}</code></span>
    {else}
        <span class="nvt-cat-path nvt-cat-path--new">{$_l.path|escape:html}</span>
    {/if}

    {if $_note != ""}
        <span class="nvt-cat-note">{$_note}</span>
    {elseif $_same != ""}
        <span class="nvt-cat-note">{__("novoton_holidays.cat_note_same", ["[name]" => $_same|escape:html])}</span>
    {elseif $_l.state == "found"}
        <span class="nvt-cat-note">{__("novoton_holidays.cat_note_found")}</span>
    {elseif $_l.state == "new"}
        <span class="nvt-cat-note">{__("novoton_holidays.cat_note_new")}</span>
    {/if}

    {if $_l.status == "D"}
        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_disabled")}</span>
    {elseif $_l.status == "H"}
        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_hidden")}</span>
    {/if}
    {if $_l.lost == "deleted"}
        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_deleted", ["[id]" => $_l.lost_id])}</span>
    {elseif $_l.lost == "moved_out"}
        <span class="nvt-cat-warn"><span aria-hidden="true">⚠</span> {__("novoton_holidays.cat_warn_moved_out", ["[id]" => $_l.lost_id, "[path]" => $_l.lost_path|escape:html])}</span>
    {/if}
</div>
