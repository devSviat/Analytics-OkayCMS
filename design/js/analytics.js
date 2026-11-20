/* VIEW_ITEM_LIST */
function isHrefPresent(product) {
    const el = document.querySelector(`[href*="${product.href.replace(/^\//, '')}"]`)
    return !!(el && el.offsetParent)
}
document.addEventListener('DOMContentLoaded', function () {
    if (route_name == 'user_favorites') {
        if (okay.products && okay.products.length) {
            const list = okay.products.filter(product => product.item_list_name == 'User Wishlist' && isHrefPresent(product))
            view_item_list(list);
        }
    }
    if (route_name == 'user_browsed') {
        if (okay.products && okay.products.length) {
            const list = okay.products.filter(product => product.item_list_name == 'User Browsed Products' && isHrefPresent(product))
            view_item_list(list);
        }
    }
    if (route_name == 'user' || route_name == 'user_browsed') {
        $(document).one('click', 'a[href="#user_wishlist"]', function (e) {
            if (okay.products && okay.products.length) {
                const list = okay.products.filter(product => product.item_list_name == 'User Wishlist' && isHrefPresent(product))
                view_item_list(list);
            }
        });
    }
    if (route_name == 'user' || route_name == 'user_favorites') {
        $(document).one('click', 'a[href="#user_browsed"]', function (e) {
            if (okay.products && okay.products.length) {
                const list = okay.products.filter(product => product.item_list_name == 'User Browsed Products' && isHrefPresent(product))
                view_item_list(list);
            }
        });
    }
    if (['order', 'cart', 'user', 'user_browsed', 'user_favorites'].indexOf(route_name) < 0 && okay.products && okay.products.length) {
        const list = okay.products.filter(product => product.item_list_name && isHrefPresent(product));
        view_item_list(list);
    }
});
function view_item_list(list) {
    if (ga4_analytics && list && list.length)
        dataLayer.push({
            event: 'view_item_list',
            ecommerce: {
                items: list.map(function (val) {
                    return {
                        item_name: val.item_name,
                        item_id: val.item_id,
                        price: parseFloat(val.price),
                        currency: val.currency,
                        item_brand: val.item_brand,
                        item_category: val.item_category,
                        item_list_name: val.item_list_name,
                        index: val.index
                    };
                })
            }
        });
}

/* VIEW_ITEM */
if (route_name === 'product') {
    if (okay.products) {
        const product = okay.products.find(function (val) {
            return !val.item_list_name;
        });
        if (ga4_analytics && product) {
            dataLayer.push({'ecommerce': undefined});
            dataLayer.push({
                event: 'view_item',
                ecommerce: {
                    currency: okay.main_currency,
                    value: parseFloat(product.price),
                    items: [{
                        item_name: product.item_name,
                        item_id: product.item_id,
                        price: parseFloat(product.price),
                        currency: product.currency,
                        item_brand: product.item_brand,
                        item_category: product.item_category,
                    }]
                }
            });
        }
    }
}

/* SELECT_ITEM. Перехід не перехоплюється: Ctrl/середній клік мусять відкривати нову вкладку,
   а тег GA4 шле хіт через sendBeacon, тож затримка переходу йому не потрібна. */
if (ga4_analytics && ['order', 'cart'].indexOf(route_name) < 0) {
    $(document).on('click', '.product_preview__image a, .product_preview__name_link, a[data-product]', function () {
        if ($(this).hasClass('fn_wishlist') || $(this).parents('.block__popup_cart').length) {
            return;
        }
        let clicked_list = false;
        if ($(this).closest('.main-products__featured').length)
            clicked_list = 'Mainpage Featured';
        if ($(this).closest('.main-products__new').length)
            clicked_list = 'Mainpage New';
        if ($(this).closest('.main-products__sale').length)
            clicked_list = 'Mainpage Discounted';
        if ($(this).closest('#user_wishlist').length)
            clicked_list = 'User Wishlist';
        if ($(this).closest('#user_browsed').length)
            clicked_list = 'User Browsed Products';

        const prod_href = this.pathname;
        if (!okay.products || !prod_href) {
            return;
        }
        const clicked = okay.products.find(function (val) {
            if (clicked_list)
                return prod_href.indexOf(val.href) >= 0 && val.item_list_name == clicked_list;
            return prod_href.indexOf(val.href) >= 0;
        });
        if (clicked) {
            dataLayer.push({ecommerce: undefined});
            dataLayer.push({
                event: 'select_item',
                ecommerce: {
                    items: [{
                        item_name: clicked.item_name,
                        item_id: clicked.item_id,
                        price: parseFloat(clicked.price),
                        currency: clicked.currency,
                        item_brand: clicked.item_brand,
                        item_category: clicked.item_category,
                        item_list_name: clicked.item_list_name,
                        index: clicked.index
                    }]
                }
            });
        }
    });
}

/* ADD_TO_WISHLIST */
$(document).on('click', '.fn_wishlist', function () {
    if (!$(this).hasClass('selected')) {
        const prod_id = $(this).data('id');
        if (okay.products) {
            const clicked = okay.products.find(function (val) {
                return val.product_id == prod_id;
            });
            if (ga4_analytics && clicked) {
                dataLayer.push({ecommerce: undefined});
                dataLayer.push({
                    event: 'add_to_wishlist',
                    ecommerce: {
                        currency: okay.main_currency,
                        value: parseFloat(clicked.price),
                        items: [{
                            item_name: clicked.item_name,
                            item_id: clicked.item_id,
                            price: parseFloat(clicked.price),
                            currency: clicked.currency,
                            item_brand: clicked.item_brand,
                            item_category: clicked.item_category,
                            item_list_name: clicked.item_list_name,
                            index: clicked.index
                        }]
                    }
                });
            }
        }
    }
});

/* VIEW_CART, BEGIN_CHECKOUT */
if (ga4_analytics && controller == 'CartController' && !jQuery.isEmptyObject(okay.purchases)) {
    // Кількість у кошику міняється без перезавантаження, тож сума рахується на момент події.
    const cartValue = () => Math.round(Object.values(okay.purchases)
        .reduce((sum, val) => sum + parseFloat(val.price) * parseInt(val.quantity), 0) * 100) / 100;
    dataLayer.push({'ecommerce': undefined});
    dataLayer.push({
        event: 'view_cart',
        ecommerce: {
            currency: okay.main_currency,
            value: okay.cart_total,
            items: Object.values(okay.purchases)
        }
    });

    /* Перша взаємодія з будь-яким полем покупця. input і change, бо автозаповнення
       браузера фокусу не дає; кількість товарів і капча — не початок оформлення. */
    const checkoutFields = 'input:not([type]), input[type="text"], input[type="tel"], input[type="email"], textarea';
    const notCheckout = '[name^="amounts"], [name="captcha_code"]';
    const checkoutForm = $('input[name="name"]').closest('form');
    let checkoutStarted = false;
    checkoutForm.on('focusin input change', checkoutFields, function () {
        if (checkoutStarted || $(this).is(notCheckout))
            return;
        checkoutStarted = true;
        dataLayer.push({ ecommerce: undefined });
        dataLayer.push({
            event: 'begin_checkout',
            ecommerce: {
                currency: okay.main_currency,
                value: cartValue(),
                items: Object.values(okay.purchases)
            }
        });
    });
}

/* Тема на ядрі форку шле кошик POST-ом (CSRF), і action/variant_id/amount їдуть у тілі;
   сток шле GET, і jQuery дописує ті самі поля в адресу. */
function analyticsRequestParams(settings) {
    const query = settings.url.split('#')[0].split('?')[1] || '';
    const params = new URLSearchParams(query);
    // Рядок форми, FormData чи об'єкт (processData: false) URLSearchParams розбирає однаково.
    if (settings.data && ['string', 'object'].includes(typeof settings.data)) {
        new URLSearchParams(settings.data).forEach(function (value, key) {
            params.set(key, value);
        });
    }
    return params;
}

$(document).ajaxSuccess(function (event, xhr, settings, data) {
    const params = analyticsRequestParams(settings);
    const action = params.get('action');
    if (settings.url.includes("infinit_scroll=1")) {
        Object.assign(okay.products, data.products);
    } else if (settings.url.includes("ajax=1")) {
        okay.products = data.products;
    } else if (action === 'add_item' || action === 'add_citem') {
        const varId = params.get('variant_id');
        const qty = parseInt(params.get('amount'));
        if (okay.purchases[varId]) {
            okay.purchases[varId].quantity += qty;
            analyticsChangedCart(okay.purchases[varId], varId, qty);
        } else {
            const added = (okay.products || []).find(p => p.variants && Object.keys(p.variants).some(v => v == varId));
            if (!added)
                return;
            added.item_id = varId;
            added.quantity = qty;
            added.price = parseFloat(added.variants[varId].price);
            added.item_variant = added.variants[varId].name;
            okay.purchases[String(varId)] = added;
            analyticsChangedCart(added, varId, qty);
        }
    } else if (action === 'update_item' || action === 'update_citem') {
        const varId = params.get('variant_id');
        if (okay.purchases[varId]) {
            const new_qty = parseInt(params.get('amount'));
            const change_qty = new_qty - okay.purchases[varId].quantity;
            // onblur поля кількості шле update і без зміни: подія з quantity 0 нічого не означає.
            if (change_qty === 0 || isNaN(change_qty))
                return;
            analyticsChangedCart(okay.purchases[varId], varId, change_qty);
            okay.purchases[varId].quantity = new_qty;
        }
    } else if (action === 'remove_item' || action === 'remove_citem') {
        const varId = params.get('variant_id');
        if (okay.purchases[varId]) {
            const remove_qty = -parseInt(okay.purchases[varId].quantity);
            analyticsChangedCart(okay.purchases[varId], varId, remove_qty);
            delete okay.purchases[varId];
        }
    }
});

/* ADD_TO_CART, REMOVE_FROM_CART */
function analyticsChangedCart(item, variantId, qty) {
    if (!ga4_analytics || !qty)
        return;
    const quantity = Math.abs(qty);
    const price = parseFloat(item.price);
    dataLayer.push({ecommerce: undefined});
    dataLayer.push({
        event: qty < 0 ? 'remove_from_cart' : 'add_to_cart',
        ecommerce: {
            currency: okay.main_currency,
            value: Math.round(price * quantity * 100) / 100,
            items: [{
                item_name: item.item_name,
                item_id: variantId,
                price: price,
                currency: okay.main_currency,
                item_variant: item.item_variant,
                item_brand: item.item_brand,
                item_category: item.item_category,
                quantity: quantity,
                ...(item.item_list_name ? {item_list_name: item.item_list_name, index: item.index} : {})
            }]
        }
    });
}

/* PURCHASE. Позначку «надіслано» ставить лише eventCallback: GTM кличе його, коли теги
   події відпрацювали. Не дійшло (блокувальник, GTM не завантажився) — позначки немає,
   і покупку дошле сервер, коли менеджер відкриє замовлення. Маршрут приймає лише POST
   зі своєї сторінки й лише піднімає позначку, тож опускати її звідси нема чим і нема навіщо. */
if (ga4_analytics && route_name === 'order' && order_url && ![1, 10, 11].includes(order_analytics_sent)
    && (!analytics_after_payment || order_paid)) {
    let reported = false;
    dataLayer.push({ecommerce: undefined});
    dataLayer.push({
        event: 'purchase',
        ecommerce: {
            transaction_id: order_transaction_id,
            value: order_value,
            shipping: order_shipping,
            currency: okay.main_currency,
            ...(typeof order_coupon !== 'undefined' ? {coupon: order_coupon} : {}),
            items: Object.values(okay.order_purchases)
        },
        eventCallback: function () {
            if (reported)
                return;
            reported = true;
            // keepalive: покупець може піти зі сторінки одразу після callback.
            void fetch(`${okay.router['Sviat_Analytics_purchase']}/${encodeURIComponent(order_url)}`,
                {method: 'POST', keepalive: true, credentials: 'same-origin'});
        }
    });
}
