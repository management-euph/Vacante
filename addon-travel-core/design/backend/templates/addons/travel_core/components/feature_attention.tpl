{** "Needs attention" on a Feature Mappings tab: the details with no CS-Cart
   feature, and those whose feature another detail uses too, cannot hold
   them, has no value linked or no longer exists (FeatureTabView). On the
   Hotels tab first the providers with no alias for a detail they need:
   their hotels never get it (AliasCoverage).

   Params: lines; optional: choose_href (where a feature is chosen, when the
   rows are not right below), alias_gaps and type_labels (Hotels). **}
{$alias_gaps = $alias_gaps|default:[]}
{if $alias_gaps || $lines}
    <div class="travel-fm-attention" role="region" aria-labelledby="fm_attention_title">
        <strong class="travel-fm-attention__title" id="fm_attention_title">{__("travel_core.fm_needs_attention")}</strong>
        <ul>
            {foreach $alias_gaps as $gap}
                {$gap_type = $gap.feature_type}
                <li>{__("travel_core.fm_alias_gap", ["[provider]" => $gap.provider|capitalize, "[feature]" => $type_labels.$gap_type|default:$gap_type])}
                    &middot; <a href="{"travel_feature_mappings.manage?feature_type=`$gap_type`&provider=!`$gap.provider`"|fn_url}">{__("travel_core.fm_alias_gap_open")} &rarr;</a></li>
            {/foreach}
            {foreach $lines as $line}
                <li>{$line|escape:"html"}{if $choose_href|default:""} &middot; <a href="{$choose_href}">{__("travel_core.fm_attention_choose_feature")} &darr;</a>{/if}</li>
            {/foreach}
        </ul>
        {if $alias_gaps}<span class="muted">{__("travel_core.fm_alias_gaps_hint")}</span>{/if}
    </div>
{/if}
