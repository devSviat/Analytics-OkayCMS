// Usage: node analytics-events.test.js [path to analytics.js]
// Built-in node modules only, no npm. Exit code 1 on any failed assertion.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const script = process.argv[2] || path.join(__dirname, '../../../../../Okay/Modules/Sviat/Analytics/design/js/analytics.js');
const src = fs.readFileSync(script, 'utf8');
let failed = 0;
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); }
    catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + e.message); }
}

function load(globals) {
    const handlers = { ajax: null, doc: [], form: [] };
    const el = (props = {}) => Object.assign({ classes: [], parentsSel: [], closestSel: [], is: () => false }, props);
    function wrap(target) {
        const t = target || {};
        return {
            on(evts, sel, fn) {
                (t === 'FORM' ? handlers.form : handlers.doc).push({ evts, sel, fn }); return this;
            },
            one() { return this; },
            ajaxSuccess(fn) { handlers.ajax = fn; return this; },
            closest(sel) { return t === 'NAME_INPUT' ? wrap('FORM') : { length: (t.closestSel || []).includes(sel) ? 1 : 0 }; },
            parents(sel) { return { length: (t.parentsSel || []).includes(sel) ? 1 : 0 }; },
            hasClass(c) { return (t.classes || []).includes(c); },
            is(sel) { return typeof t.is === 'function' ? t.is(sel) : false; },
        };
    }
    const $ = (arg) => wrap(arg === 'input[name="name"]' ? 'NAME_INPUT' : arg);
    $.isEmptyObject = o => !o || !Object.keys(o).length;
    const timers = [];
    const fetches = [];
    const ctx = Object.assign({
        dataLayer: [], document: { addEventListener() {} }, console,
        route_name: '', controller: '', ga4_analytics: true,
        okay: { main_currency: 'UAH', products: [], purchases: {}, router: { Sviat_Analytics_purchase: '/ajax/analytics/purchase' } },
        URLSearchParams, FormData: class {},
        setTimeout: (fn, ms) => timers.push({ fn, ms }),
        fetch: (url, opts) => { fetches.push({ url, opts }); return Promise.resolve(); },
        $, jQuery: $,
    }, globals);
    vm.createContext(ctx);
    vm.runInContext(src, ctx);
    return { ctx, handlers, timers, fetches, el };
}
const events = ctx => ctx.dataLayer.filter(e => e.event);

test('add_to_cart value = price x quantity (GET, stock)', () => {
    const { ctx, handlers } = load({
        okay: { main_currency: 'UAH', purchases: {}, products: [{ item_name: 'P', variants: { '501': { price: '100.50', name: 'V' } } }] },
    });
    handlers.ajax({}, {}, { url: '/ajax/cart_ajax.php?action=add_citem&variant_id=501&amount=3' }, {});
    const ev = events(ctx);
    assert.strictEqual(ev.length, 1);
    assert.strictEqual(ev[0].event, 'add_to_cart');
    assert.strictEqual(ev[0].ecommerce.value, 301.5);
    assert.strictEqual(ev[0].ecommerce.items[0].quantity, 3);
    assert.strictEqual(ev[0].ecommerce.items[0].price, 100.5);
});

test('update +2 and remove use price x changed quantity (POST, fork)', () => {
    const { ctx, handlers } = load({
        okay: { main_currency: 'UAH', products: [], purchases: { '777': { item_name: 'C', price: 50, quantity: 3 } } },
    });
    handlers.ajax({}, {}, { url: '/ajax/cart_ajax.php', data: 'action=update_citem&variant_id=777&amount=5' }, {});
    handlers.ajax({}, {}, { url: '/ajax/cart_ajax.php', data: 'action=remove_citem&variant_id=777' }, {});
    const ev = events(ctx);
    assert.deepStrictEqual(ev.map(e => [e.event, e.ecommerce.value, e.ecommerce.items[0].quantity]),
        [['add_to_cart', 100, 2], ['remove_from_cart', 250, 5]]);
});

test('update without change gives no event', () => {
    const { ctx, handlers } = load({
        okay: { main_currency: 'UAH', products: [], purchases: { '777': { item_name: 'C', price: 50, quantity: 3 } } },
    });
    handlers.ajax({}, {}, { url: '/ajax/cart_ajax.php', data: 'action=update_citem&variant_id=777&amount=3' }, {});
    assert.strictEqual(events(ctx).length, 0);
});

test('select_item pushes without preventDefault or navigation', () => {
    const { ctx, handlers, el } = load({
        route_name: 'category',
        okay: { main_currency: 'UAH', purchases: {}, products: [{ href: '/products/p1', item_name: 'P1', item_id: 11, price: 5, item_list_name: 'Cat', index: 1 }] },
    });
    const h = handlers.doc.find(x => x.evts === 'click' && /product_preview__name_link/.test(x.sel));
    assert.ok(h, 'click handler registered');
    assert.ok(!/product-card-quickview/.test(h.sel), 'dead selector removed');
    let prevented = false;
    const e = { preventDefault() { prevented = true; }, stopPropagation() { prevented = true; }, ctrlKey: true };
    h.fn.call(Object.assign(el(), { pathname: '/products/p1' }), e);
    assert.strictEqual(prevented, false);
    assert.deepStrictEqual(events(ctx).map(x => x.event), ['select_item']);
    assert.ok(!/location\.href\s*=/.test(src));
});

test('begin_checkout fires once on first field interaction, autofill change counts, qty does not', () => {
    const { ctx, handlers, el } = load({
        controller: 'CartController',
        okay: { main_currency: 'UAH', products: [], purchases: { '1': { item_id: '1', price: 10, quantity: 2 } }, cart_total: 20 },
    });
    assert.deepStrictEqual(events(ctx).map(x => x.event), ['view_cart']);
    const h = handlers.form[0];
    assert.ok(h && /input/.test(h.evts) && /change/.test(h.evts) && /focusin/.test(h.evts));
    const qty = el({ is: sel => sel.includes('[name^="amounts"]') });
    h.fn.call(qty, { type: 'change' });
    assert.deepStrictEqual(events(ctx).map(x => x.event), ['view_cart'], 'amount field does not start checkout');
    const phone = el();
    h.fn.call(phone, { type: 'change' });
    h.fn.call(phone, { type: 'input' });
    h.fn.call(phone, { type: 'focusin' });
    const ev = events(ctx);
    assert.deepStrictEqual(ev.map(x => x.event), ['view_cart', 'begin_checkout']);
    assert.strictEqual(ev[1].ecommerce.value, 20);
});

test('begin_checkout value follows quantity changed on the cart page', () => {
    const { ctx, handlers, el } = load({
        controller: 'CartController',
        okay: { main_currency: 'UAH', products: [], purchases: { '1': { item_id: '1', price: 10, quantity: 2 } }, cart_total: 20 },
    });
    handlers.ajax({}, {}, { url: '/ajax/cart_ajax.php', data: 'action=update_citem&variant_id=1&amount=5' }, {});
    handlers.form[0].fn.call(el(), { type: 'change' });
    const bc = events(ctx).find(e => e.event === 'begin_checkout');
    assert.strictEqual(bc.ecommerce.value, 50);
});

function orderGlobals(extra) {
    return Object.assign({
        route_name: 'order', order_url: 'abc', order_analytics_sent: 0, analytics_after_payment: false, order_paid: 0,
        order_value: 100, order_shipping: 0, order_transaction_id: '42',
        okay: { main_currency: 'UAH', products: [], purchases: {}, order_purchases: { 1: { item_id: '1' } }, router: { Sviat_Analytics_purchase: '/ajax/analytics/purchase' } },
    }, extra);
}

test('purchase marker only after eventCallback, POST once, no downgrade path', () => {
    const { ctx, timers, fetches } = load(orderGlobals());
    const p = events(ctx).find(e => e.event === 'purchase');
    assert.ok(p && typeof p.eventCallback === 'function');
    assert.ok(!('eventTimeout' in p), 'GTM must not fire the callback on its own timeout');
    assert.strictEqual(fetches.length, 0, 'nothing reported before callback');
    assert.strictEqual(timers.length, 0, 'no timeout report: the route only raises the marker');
    p.eventCallback();
    p.eventCallback();
    assert.strictEqual(fetches.length, 1, 'reported once');
    assert.strictEqual(fetches[0].url, '/ajax/analytics/purchase/abc');
    assert.strictEqual(fetches[0].opts.method, 'POST');
    assert.strictEqual(fetches[0].opts.keepalive, true);
    assert.ok(!/ga4=/.test(src), 'no ga4 flag in the request: the server decides the value');
});

test('order url is encoded into the path', () => {
    const { ctx, fetches } = load(orderGlobals({ order_url: 'a/b?c' }));
    events(ctx).find(e => e.event === 'purchase').eventCallback();
    assert.strictEqual(fetches[0].url, '/ajax/analytics/purchase/a%2Fb%3Fc');
});

test('purchase already sent (10) or GA4 off: nothing happens', () => {
    for (const g of [orderGlobals({ order_analytics_sent: 10 }), orderGlobals({ ga4_analytics: false })]) {
        const { ctx, timers, fetches } = load(g);
        assert.strictEqual(events(ctx).length, 0);
        assert.strictEqual(timers.length + fetches.length, 0);
    }
});

test('after-payment mode waits for payment', () => {
    const { ctx } = load(orderGlobals({ analytics_after_payment: true, order_paid: 0 }));
    assert.strictEqual(events(ctx).length, 0);
    const paid = load(orderGlobals({ analytics_after_payment: true, order_paid: 1 }));
    assert.strictEqual(events(paid.ctx).length, 1);
});

console.log(failed ? `${failed} failed` : 'all passed');
process.exit(failed ? 1 : 0);
