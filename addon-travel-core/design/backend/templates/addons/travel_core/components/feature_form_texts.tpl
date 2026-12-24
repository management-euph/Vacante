{** Once in each form with lists of components/feature_select.tpl: the
   script that keeps the lists and their lines up to date
   (feature-mapping-form.js), and what it says, in the admin's language:
   what a feature is used for ([use] is replaced), and the name of each
   feature style. **}
<span hidden data-travel-fg-texts
      data-travel-fg-used-by="{__("travel_core.fgu_used")|escape:"html"}"
      data-travel-fg-also-one="{__("travel_core.fgu_also_one")|escape:"html"}"
      data-travel-fg-also-many="{__("travel_core.fgu_also_many")|escape:"html"}"
      {foreach ["S", "N", "E", "M", "O", "T", "C", "D", "other"] as $feature_style}data-travel-fg-type-{$feature_style|lower}="{__("travel_core.fmc_type_`$feature_style`")|escape:"html"}" {/foreach}></span>
{script src="js/addons/travel_core/feature-mapping-form.js"}
