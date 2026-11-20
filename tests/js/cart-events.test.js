// Usage: node cart-events.test.js [path to analytics.js]
// Cart requests in every shape the themes send them (GET, POST string, object, FormData) map to one event each.
// Built-in node modules only, no npm. Exit code 1 on any failed assertion.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const script = process.argv[2] || path.join(__dirname, '../../../../../Okay/Modules/Sviat/Analytics/design/js/analytics.js');
const src = fs.readFileSync(script, 'utf8');

function load() {
    let handler = null;
    const chain = {
        on() { return chain; }, one() { return chain; },
        ajaxSuccess(fn) { handler = fn; return chain; },
    };
    const ctx = {
        dataLayer: [],
        document: { addEventListener() {} },
        route_name: '', controller: '', ga4_analytics: true,
        okay: {
            main_currency: 'UAH',
            products: [{ item_name: 'Prod', item_brand: 'B', item_category: 'C', variants: { '501': { price: '100', name: 'V' } } }],
            purchases: { '777': { item_name: 'InCart', price: 50, quantity: 3 } },
        },
        URLSearchParams, FormData: class {}, console,
    };
    ctx.$ = ctx.jQuery = () => chain;
    ctx.jQuery.isEmptyObject = o => !o || !Object.keys(o).length;
    vm.createContext(ctx);
    vm.runInContext(src, ctx);
    return (settings) => {
        const before = ctx.dataLayer.length;
        handler({}, {}, settings, {});
        return ctx.dataLayer.slice(before).filter(e => e.event)
            .map(e => `${e.event} id=${e.ecommerce.items[0].item_id} qty=${e.ecommerce.items[0].quantity}`).join(', ') || '(none)';
    };
}

const fd = new FormData();
fd.append('action', 'remove_citem'); fd.append('variant_id', '501');

// One cart, requests in order: quantities carry over from the previous step.
const cases = [
    ['GET stock add_citem', { url: '/ajax/cart_ajax.php?action=add_citem&variant_id=501&amount=2', type: 'GET' }, 'add_to_cart id=501 qty=2'],
    ['POST theme add_citem', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=add_citem&variant_id=501&amount=1&customer_csrf_token=x' }, 'add_to_cart id=501 qty=1'],
    ['POST update_citem 3->5', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=update_citem&variant_id=777&amount=5&customer_csrf_token=x' }, 'add_to_cart id=777 qty=2'],
    ['POST update_citem 5->5 (blur)', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=update_citem&variant_id=777&amount=5&customer_csrf_token=x' }, '(none)'],
    ['POST update_citem 5->4', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=update_citem&variant_id=777&amount=4&customer_csrf_token=x' }, 'remove_from_cart id=777 qty=1'],
    ['POST remove_citem', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=remove_citem&variant_id=777&customer_csrf_token=x' }, 'remove_from_cart id=777 qty=4'],
    ['POST coupon_apply', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=coupon_apply&coupon_code=x' }, '(none)'],
    ['POST object data add_citem', { url: '/ajax/cart_ajax.php', type: 'POST', data: { action: 'add_citem', variant_id: '501', amount: '1' } }, 'add_to_cart id=501 qty=1'],
    ['POST FormData remove_citem', { url: '/ajax/cart_ajax.php', type: 'POST', data: fd }, 'remove_from_cart id=501 qty=4'],
    ['POST unknown variant', { url: '/ajax/cart_ajax.php', type: 'POST', data: 'action=add_citem&variant_id=999&amount=1' }, '(none)'],
];

const send = load();
let failed = 0;
for (const [name, settings, expected] of cases) {
    try { assert.strictEqual(send(settings), expected); console.log('ok   ' + name); }
    catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + e.message); }
}

console.log(failed ? `${failed} failed` : 'all passed');
process.exit(failed ? 1 : 0);
