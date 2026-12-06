{* Settings › Travel Core: the "Feature Mapping" fields (the CS-Cart feature
   each hotel detail is written to) are chosen on Feature Mappings › Hotels
   now, "CS-Cart features for hotel details". They are still this addon's
   feature_id_* settings, hidden here, so nothing was moved in the database. *}
{include file="common/subheader.tpl" title=__("travel_core.fm_settings_header")}
<div class="control-group setting-wide">
    <div class="controls">
        <p class="muted">
            {__("travel_core.fm_settings_moved")}
            <a href="{"travel_feature_mappings.manage"|fn_url}#hotel_features">{__("travel_core.fm_settings_open")} &rarr;</a>
        </p>
    </div>
</div>
