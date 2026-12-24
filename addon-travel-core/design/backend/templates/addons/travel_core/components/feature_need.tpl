{** The "Style it needs" cell of a Circuits or Packages row: a list, a
   number, or a single checkbox (FeatureTabView::choice()). A detail with
   several values keeps them all in a list of checkboxes; a list with one
   value keeps the first only. Uses $row. **}
{$needs = $row.choice.need}
{if $needs == "list" && $row.several}{__("travel_core.fgu_style_list_many")}{else}{__("travel_core.fgu_style_`$needs`")}{/if}
