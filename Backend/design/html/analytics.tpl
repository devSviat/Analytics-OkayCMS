{$meta_title = $btr->sviat__analytics__settings_heading|escape scope=global}

<div class="main_header">
    <div class="main_header__item">
        <div class="main_header__inner">
            <div class="box_heading heading_page">{$btr->sviat__analytics__settings_heading|escape}</div>
            <div class="box_btn_heading">
                <a class="btn btn_small btn-outline-info analytics_readme" href="https://github.com/devSviat/Analytics-OkayCMS#readme" target="_blank" rel="noopener" title="{$btr->sviat__analytics__readme_hint|escape}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 19c-4.3 1.4 -4.3 -2.5 -6 -3m12 5v-3.5c0 -1 .1 -1.4 -.5 -2c2.8 -.3 5.5 -1.4 5.5 -6a4.6 4.6 0 0 0 -1.3 -3.2a4.2 4.2 0 0 0 -.1 -3.2s-1.1 -.3 -3.5 1.3a12.3 12.3 0 0 0 -6.2 0c-2.4 -1.6 -3.5 -1.3 -3.5 -1.3a4.2 4.2 0 0 0 -.1 3.2a4.6 4.6 0 0 0 -1.3 3.2c0 4.6 2.7 5.7 5.5 6c-.6 .6 -.6 1.2 -.5 2v3.5"/></svg>
                    <span>{$btr->sviat__analytics__readme|escape}</span>
                </a>
            </div>
        </div>
    </div>
</div>

{if $message_success}
    <div class="row">
        <div class="col-lg-12 col-md-12 col-sm-12">
            <div class="alert alert--center alert--icon alert--success">
                <div class="alert__content">
                    <div class="alert__title">{$btr->sviat__analytics__settings_saved|escape}</div>
                </div>
            </div>
        </div>
    </div>
{/if}

{if $rejected}
    <div class="row">
        <div class="col-lg-12 col-md-12 col-sm-12">
            <div class="alert alert--icon alert--error">
                <div class="alert__content">
                    <div class="alert__title">{$btr->sviat__analytics__rejected_title|escape}</div>
                    <ul class="analytics_rejected">
                        {foreach $rejected as $field => $value}
                            <li>
                                <b>{$btr->getTranslation("sviat__analytics__`$field`")|escape}</b>{if $value !== ''} «{$value|escape}»{/if}:
                                {$btr->getTranslation("sviat__analytics__rejected_`$field`")|escape}
                            </li>
                        {/foreach}
                    </ul>
                    <p>{$btr->sviat__analytics__rejected_keep|escape}</p>
                </div>
            </div>
        </div>
    </div>
{/if}

{if $analytics_off_reason}
    <div class="row">
        <div class="col-lg-12 col-md-12 col-sm-12">
            <div class="alert alert--icon alert--warning">
                <div class="alert__content">
                    {if $settings->sviat__analytics__send_from_copy}
                        <div class="alert__title">{$btr->sviat__analytics__events_copy_on|escape}</div>
                    {else}
                        <div class="alert__title">{$btr->sviat__analytics__events_off|escape}</div>
                        <p>{$btr->getTranslation("sviat__analytics__events_off_`$analytics_off_reason`")|escape}</p>
                    {/if}
                </div>
            </div>
        </div>
    </div>
{/if}

<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="session_id" value="{$smarty.session.id}">

    <div class="row">
        <div class="col-lg-12 col-md-12">

            {*Google Tag Manager*}
            <div class="boxed">
                <div class="heading_box">{$btr->sviat__analytics__section_gtm|escape}</div>
                <p class="analytics_lead">{$btr->sviat__analytics__section_gtm_hint|escape}</p>
                <div class="row">
                    <div class="col-lg-4 col-md-6">
                        <div class="heading_label">{$btr->sviat__analytics__gtm_id|escape}</div>
                        <div class="mb-1">
                            <input class="form-control" type="text" name="gtm_id"
                                   value="{$settings->sviat__analytics__gtm_id|escape}"
                                   placeholder="GTM-XXXXXXX" autocomplete="off" spellcheck="false" />
                        </div>
                    </div>
                    <div class="col-lg-8 col-md-6">
                        <div class="heading_label">{$btr->sviat__analytics__gtm_source|escape}</div>
                        {foreach ['google', 'gateway', 'cdn'] as $source}
                            <div class="okay_type_radio_wrap">
                                <input id="fn_gtm_source_{$source}" class="hidden_check fn_gtm_source" type="radio"
                                       name="gtm_source" value="{$source}" {if $gtm_source === $source}checked{/if} />
                                <label for="fn_gtm_source_{$source}" class="okay_type_radio">
                                    <span>{$btr->getTranslation("sviat__analytics__gtm_source_`$source`")|escape}</span>
                                </label>
                            </div>
                        {/foreach}
                    </div>
                </div>
                <div class="row fn_gtm_source_panel" data-source="gateway" {if $gtm_source !== 'gateway'}hidden{/if}>
                    <div class="col-lg-4 col-md-6">
                        <div class="heading_label">
                            {$btr->sviat__analytics__gtm_gateway_path|escape}
                            <i class="fn_tooltips fn_tip_wide hint-bottom-left-t-white-s-small-mobile hint-anim"
                               data-hint="{$btr->sviat__analytics__gtm_gateway_path_hint|escape}"
                               tabindex="0" role="img"
                               aria-label="{$btr->sviat__analytics__gtm_gateway_path_hint|escape}">
                                {include file='svg_icon.tpl' svgId='icon_tooltips'}
                            </i>
                        </div>
                        <div class="mb-1">
                            <input class="form-control" type="text" name="gtm_gateway_path"
                                   value="{$settings->sviat__analytics__gtm_gateway_path|escape}"
                                   placeholder="/gtag" autocomplete="off" spellcheck="false" />
                        </div>
                    </div>
                </div>
                <div class="row fn_gtm_source_panel" data-source="cdn" {if $gtm_source !== 'cdn'}hidden{/if}>
                    <div class="col-lg-12 col-md-12">
                        <div class="alert alert--icon alert--warning">
                            <div class="alert__content">
                                <div class="alert__title">{$btr->sviat__analytics__gtm_cdn_warning_title|escape}</div>
                                <p>{$btr->sviat__analytics__gtm_cdn_warning|escape}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {*Google Analytics 4: серверні події*}
            <div class="boxed">
                <div class="heading_box">{$btr->sviat__analytics__section_ga4|escape}</div>
                <p class="analytics_lead">{$btr->sviat__analytics__section_ga4_hint|escape}</p>
                <div class="row">
                    <div class="col-lg-4 col-md-6">
                        <div class="heading_label">
                            {$btr->sviat__analytics__ga_measurement_id|escape}
                            <i class="fn_tooltips fn_tip_wide hint-bottom-left-t-white-s-small-mobile hint-anim"
                               data-hint="{$btr->sviat__analytics__ga_measurement_id_hint|escape}"
                               tabindex="0" role="img"
                               aria-label="{$btr->sviat__analytics__ga_measurement_id_hint|escape}">
                                {include file='svg_icon.tpl' svgId='icon_tooltips'}
                            </i>
                        </div>
                        <div class="mb-1">
                            <input class="form-control" type="text" name="ga_measurement_id"
                                   value="{$settings->sviat__analytics__ga_measurement_id|escape}"
                                   placeholder="G-XXXXXXXXXX" autocomplete="off" spellcheck="false" />
                        </div>
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <div class="heading_label">
                            {$btr->sviat__analytics__ga_api_secret|escape}
                            <i class="fn_tooltips fn_tip_wide hint-bottom-left-t-white-s-small-mobile hint-anim"
                               data-hint="{$btr->sviat__analytics__api_secret_tooltip|escape}"
                               tabindex="0" role="img"
                               aria-label="{$btr->sviat__analytics__api_secret_tooltip|escape}">
                                {include file='svg_icon.tpl' svgId='icon_tooltips'}
                            </i>
                        </div>
                        <div class="mb-1">
                            <input class="form-control" type="password" name="ga_api_secret" value=""
                                   autocomplete="new-password" spellcheck="false"
                                   placeholder="{if $ga_api_secret_is_set}{$btr->sviat__analytics__ga_api_secret_keep|escape}{else}{$btr->sviat__analytics__ga_api_secret_empty|escape}{/if}" />
                        </div>
                        {if $ga_api_secret_is_set}
                            <label class="mb-1"><input type="checkbox" name="clear_ga_api_secret" value="1"> {$btr->sviat__analytics__ga_api_secret_clear|escape}</label>
                        {/if}
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <div class="heading_label">
                            {$btr->sviat__analytics__ga_debug_mode|escape}
                            <i class="fn_tooltips fn_tip_wide hint-bottom-right-t-white-s-small-mobile hint-anim"
                               data-hint="{$btr->sviat__analytics__ga_debug_mode_hint|escape}"
                               tabindex="0" role="img"
                               aria-label="{$btr->sviat__analytics__ga_debug_mode_hint|escape}">
                                {include file='svg_icon.tpl' svgId='icon_tooltips'}
                            </i>
                        </div>
                        <div class="okay_switch clearfix mb-1">
                            <label class="switch switch-default">
                                <input class="switch-input" name="ga_debug_mode" value="1" type="checkbox"
                                       {if $settings->sviat__analytics__ga_debug_mode}checked=""{/if} />
                                <span class="switch-label"></span>
                                <span class="switch-handle"></span>
                            </label>
                        </div>
                    </div>
                    {if $analytics_off_reason}
                    <div class="col-lg-4 col-md-6">
                        <div class="heading_label">
                            {$btr->sviat__analytics__send_from_copy|escape}
                            <i class="fn_tooltips fn_tip_wide hint-bottom-right-t-white-s-small-mobile hint-anim"
                               data-hint="{$btr->sviat__analytics__send_from_copy_hint|escape}"
                               tabindex="0" role="img"
                               aria-label="{$btr->sviat__analytics__send_from_copy_hint|escape}">
                                {include file='svg_icon.tpl' svgId='icon_tooltips'}
                            </i>
                        </div>
                        <div class="okay_switch clearfix mb-1">
                            <label class="switch switch-default">
                                <input class="switch-input" name="send_from_copy" value="1" type="checkbox"
                                       {if $settings->sviat__analytics__send_from_copy}checked=""{/if} />
                                <span class="switch-label"></span>
                                <span class="switch-handle"></span>
                            </label>
                        </div>
                    </div>
                    {/if}
                </div>
            </div>

            {*Покупка і повернення*}
            <div class="boxed">
                <div class="heading_box">{$btr->sviat__analytics__section_events|escape}</div>
                <div class="row">
                    <div class="col-lg-6 col-md-12">
                        <div class="heading_label">
                            {$btr->sviat__analytics__after_payment|escape}
                            <i class="fn_tooltips fn_tip_wide hint-bottom-left-t-white-s-small-mobile hint-anim"
                               data-hint="{$btr->sviat__analytics__after_payment_hint|escape}"
                               tabindex="0" role="img"
                               aria-label="{$btr->sviat__analytics__after_payment_hint|escape}">
                                {include file='svg_icon.tpl' svgId='icon_tooltips'}
                            </i>
                        </div>
                        <div class="okay_switch clearfix mb-1">
                            <label class="switch switch-default">
                                <input class="switch-input" name="after_payment" value="1" type="checkbox"
                                       {if $settings->sviat__analytics__after_payment}checked=""{/if} />
                                <span class="switch-label"></span>
                                <span class="switch-handle"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-12 col-md-12">
                        <div class="heading_label">{$btr->sviat__analytics__refund_statuses|escape}</div>
                    </div>
                    {foreach $order_statuses as $status}
                        <div class="col-lg-3 col-md-4 col-sm-6">
                            <div class="okay_type_checkbox_wrap">
                                <input id="fn_refund_status_{$status->id}" class="hidden_check" type="checkbox"
                                       name="refund_status_ids[]" value="{$status->id}"
                                       {if $status->id|in_array:$refund_status_ids}checked{/if} />
                                <label for="fn_refund_status_{$status->id}" class="okay_type_checkbox">
                                    <span>{$status->name|escape}</span>
                                </label>
                            </div>
                        </div>
                    {/foreach}
                    <div class="col-lg-12 col-md-12">
                        <div class="alert alert--icon alert--info">
                            <div class="alert__content">
                                <p>{$btr->sviat__analytics__refund_statuses_hint|escape}</p>
                            </div>
                        </div>
                    </div>
                </div>

                {*Кнопка всередині останньої картки, як у settings_general.tpl:
                  на полотні вона висіла над темним підвалом.*}
                <div class="row">
                    <div class="col-lg-12 col-md-12">
                        <button type="submit" class="btn btn_small btn_blue float-md-right">
                            {include file='svg_icon.tpl' svgId='checked'}
                            <span>{$btr->general_apply|escape}</span>
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </div>
</form>

<style>
    .analytics_readme { display: inline-flex; align-items: center; gap: 8px; }
    .analytics_lead { margin: 0 0 16px; color: var(--ok-ink-soft, #545b62); }
    .analytics_rejected { margin: 4px 0 8px; padding-left: 18px; }
    {* .row задає display, і атрибут hidden без цього правила нічого не ховає. *}
    .fn_gtm_source_panel[hidden] { display: none; }
</style>

<script>
    $(document).on('change', '.fn_gtm_source', function () {
        const source = this.value;
        $('.fn_gtm_source_panel').each(function () {
            this.hidden = this.dataset.source !== source;
        });
    });
</script>
