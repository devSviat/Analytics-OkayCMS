{* Іконки: Tabler Icons (MIT): circle-check, clock, circle-x, arrow-back-up. *}
{$A = $sviat__analytics_order|default:null}
{if $A && ($A.rows || $A.refunded || $A.canRefund)}
<div class="sviat-analytics">
    {foreach $A.rows as $system => $state}
        <div class="sviat-analytics__row sviat-analytics__row--{$state|escape}">
            {if $state == 'sent'}<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0"/><path d="M9 12l2 2l4 -4"/></svg>
            {elseif $state == 'after_payment'}<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0"/><path d="M12 7v5l3 3"/></svg>
            {else}<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0"/><path d="M10 10l4 4m0 -4l-4 4"/></svg>{/if}
            <b>GA4</b>
            <span>{$btr->getTranslation('sviat__analytics__state_'|cat:$state)|escape}</span>
        </div>
    {/foreach}
    {if $A.refunded}
        <div class="sviat-analytics__row sviat-analytics__row--refund" id="ga4_refund_sent">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14l-4 -4l4 -4"/><path d="M5 10h11a4 4 0 1 1 0 8h-1"/></svg>
            <b>GA4</b> <span>{$btr->sviat__analytics__ga_refund_sent|escape}</span>
        </div>
    {/if}
{if $A.canRefund}
    <button type="button" id="analytics_refund_button" class="btn btn_small btn-outline-warning sviat-analytics__refund" aria-expanded="false" aria-controls="sviat__refund_box">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14l-4 -4l4 -4"/><path d="M5 10h11a4 4 0 1 1 0 8h-1"/></svg>
        <span>{$btr->sviat__analytics__refund|escape}</span>
    </button>
    <div id="sviat__refund_box" class="sviat-analytics__panel" hidden>
        <div class="sviat-analytics__modes">
            <label><input type="radio" name="refund_mode" value="all" checked> {$btr->sviat__analytics__all|escape}</label>
            <label><input type="radio" name="refund_mode" value="partial"> {$btr->sviat__analytics__partial|escape}</label>
        </div>
        <div id="sviat__refund_products" class="sviat-analytics__products" hidden>
            {foreach $purchases as $purchase}
                {if $purchase->product}
                    <div class="sviat-analytics__product">
                        <label>
                            <input type="checkbox" value="{$purchase->id|escape}" class="fn_sviat_refund_item">
                            <a target="_blank" href="{url controller=ProductAdmin id=$purchase->product->id}">{$purchase->product_name|escape}</a>
                            {if $purchase->variant_name}<span class="font_12 text_grey">({$purchase->variant_name|escape})</span>{/if}
                        </label>
                        <input type="number" data-refund-amount="{$purchase->id|escape}" value="{$purchase->amount|escape}" class="form-control" min="1" step="1" max="{$purchase->amount|escape}">
                    </div>
                {/if}
            {/foreach}
        </div>
        <button type="button" class="btn btn_small btn-warning" id="sviat__refund_submit">{$btr->sviat__analytics__send_refund|escape}</button>
    </div>
    <script>
        $(function () {
            var toggle = document.getElementById('analytics_refund_button');
            var box = document.getElementById('sviat__refund_box');
            var products = document.getElementById('sviat__refund_products');
            toggle.addEventListener('click', function () {
                box.hidden = !box.hidden;
                toggle.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
            });
            box.querySelectorAll('input[name="refund_mode"]').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    products.hidden = radio.value !== 'partial' || !radio.checked;
                });
            });
            document.getElementById('sviat__refund_submit').addEventListener('click', function () {
                var submit = this;
                var mode = box.querySelector('input[name="refund_mode"]:checked').value;
                var data = { refund_mode: mode, order_id: {$order->id|intval} };
                if (mode === 'partial') {
                    data.items = [];
                    products.querySelectorAll('.fn_sviat_refund_item:checked').forEach(function (item) {
                        data.items.push({ id: item.value, amount: products.querySelector('[data-refund-amount="' + item.value + '"]').value });
                    });
                }
                submit.disabled = true;
                $.ajax({
                    url: '{url_generator route="Sviat_Analytics_refund"}',
                    type: 'POST',
                    data: data,
                    success: function () {
                        box.hidden = true;
                        toggle.hidden = true;
                        toastr.success('{$btr->sviat__analytics__refund_sent|escape:'javascript'}');
                    },
                    error: function () {
                        submit.disabled = false;
                        toastr.error('{$btr->sviat__analytics__refund_error|escape:'javascript'}');
                    }
                });
            });
        });
    </script>
{/if}
</div>
<style>
    .sviat-analytics { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
    .sviat-analytics__row { display: inline-flex; align-items: center; gap: 8px; line-height: 1.4; }
    .sviat-analytics__row svg { flex: none; }
    .sviat-analytics__row span { color: var(--ok-ink-muted, #676e75); }
    .sviat-analytics__row--sent svg, .sviat-analytics__row--refund svg { color: var(--ok-success, #2e7d32); }
    .sviat-analytics__row--after_payment svg { color: var(--ok-ink-muted, #676e75); }
    .sviat-analytics__row--not_sent svg { color: var(--ok-danger, #c8352c); }
    .sviat-analytics__refund { display: inline-flex; align-items: center; gap: 6px; margin-top: 4px; }
    .sviat-analytics__panel { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; width: 100%; padding: 12px; border: 1px solid var(--ok-line, #e4e6e9); border-radius: 8px; }
    .sviat-analytics__panel[hidden], .sviat-analytics__products[hidden] { display: none; }
    .sviat-analytics__modes { display: flex; flex-wrap: wrap; gap: 16px; }
    .sviat-analytics__modes label, .sviat-analytics__product label { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-weight: 400; }
    .sviat-analytics__products { display: flex; flex-direction: column; gap: 6px; width: 100%; }
    .sviat-analytics__product { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .sviat-analytics__product .form-control { width: 70px; flex: none; }
</style>
{/if}
