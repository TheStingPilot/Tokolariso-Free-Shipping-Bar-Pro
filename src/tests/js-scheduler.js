/** Deterministic scheduler tests of the real bar script, without network or WordPress. */
'use strict';
const assert = require('assert/strict');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const root = process.argv[2] || path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'assets/js/free-shipping-bar-6-bar.js'), 'utf8');

function browser(blocks = true) {
    let now = 0, serial = 0;
    const timers = new Map(), events = [], bodyEvents = [], observers = [], subscribers = [], requests = [];
    const state = {
        address: {country: 'NL', postcode: '1234AB', city: 'Town'},
        cart: {items: [{key: 'a', id: 1, quantity: 1}], totals: {total_items: '500', total_items_tax: '45'}, shippingRates: []},
        product: '/product/one', quantity: '1', rowText: 'Product 5.45',
        cookie: 'woocommerce_cart_hash=one', pickup: false, language: 'nl', empty: false
    };
    const noop = () => {};
    const calls = {hideBar: 0, counter: []};
    const helpers = {DEBUG: false};
    ['debugLog', 'escapeHtml', 'safeImage', 'storeCartAddress', 'syncSydneyCartCounter'].forEach(n => helpers[n] = noop);
    helpers.hideBar = () => { calls.hideBar++; };
    helpers.setCartCounterValue = value => { calls.counter.push(value); };
    helpers.getBlocksCartData = () => blocks ? state.cart : null;
    helpers.getBlocksStoreAddress = () => blocks ? state.address : null;
    helpers.getCheckoutDomAddress = () => state.address;
    helpers.getStoredCartAddress = () => null;
    helpers.isCartVisiblyEmpty = () => state.empty;
    helpers.normalizeCartAddress = a => a;
    const row = {
        get textContent() { return state.rowText; },
        querySelector(selector) {
            if (selector.startsWith('input.qty')) return {name: 'cart[a][qty]', value: state.quantity};
            if (selector.startsWith('[data-cart')) return {getAttribute: () => 'a'};
            return {getAttribute: () => state.product};
        }
    };
    const cartRoot = {querySelectorAll: () => [row]};
    const document = {
        readyState: 'complete',
        get cookie() { return state.cookie; },
        documentElement: {get lang() { return state.language; }},
        body: {classList: {contains: () => false}, addEventListener: (type, fn) => bodyEvents.push({type, fn})},
        dispatchEvent: noop,
        querySelector: selector => selector === '.woocommerce-cart-form, .wc-block-cart-items' || (blocks && selector === '.wc-block-cart-items') ? cartRoot : null,
        querySelectorAll(selector) {
            if (selector === 'input[type="radio"]' || selector.startsWith('input[name^=')) {
                return [{checked: true, value: state.pickup ? 'local_pickup:1' : 'wbsng:1'}];
            }
            return [];
        }
    };
    function timer(fn, delay, interval = false) {
        const id = ++serial;
        timers.set(id, {fn, at: now + delay, interval: interval ? delay : 0});
        return id;
    }
    const ctx = {
        console, URLSearchParams, Date, document,
        fsb_ajax: {url: '/admin-ajax.php', i18n: {}},
        free_shipment_progressbar_bar: helpers,
        addEventListener: noop,
        setTimeout: (fn, delay) => timer(fn, delay),
        clearTimeout: id => timers.delete(id),
        setInterval: (fn, delay) => timer(fn, delay, true),
        clearInterval: id => timers.delete(id),
        CustomEvent: function(type, options) { this.type = type; this.detail = options.detail; },
        MutationObserver: function(fn) { observers.push(fn); this.observe = noop; },
        fetch: url => new Promise((resolve, reject) => requests.push({url, resolve, reject, at: now})),
        jQuery: () => ({on: (types, fn) => events.push({types: types.split(' '), fn})})
    };
    if (blocks) ctx.wp = {data: {
        select: () => ({}),
        dispatch: () => ({invalidateResolutionForStore: noop}),
        subscribe: fn => subscribers.push(fn)
    }};
    ctx.window = ctx;
    vm.createContext(ctx);
    vm.runInContext(source, ctx);
    async function settle() { for (let i = 0; i < 25; i++) await Promise.resolve(); }
    async function advance(ms) {
        const end = now + ms;
        for (;;) {
            const next = [...timers.entries()].filter(([,t]) => t.at <= end).sort((a,b) => a[1].at - b[1].at)[0];
            if (!next) break;
            const [id, t] = next;
            now = t.at;
            if (t.interval) t.at += t.interval; else timers.delete(id);
            t.fn();
            await settle();
        }
        now = end;
        await settle();
    }
    return {
        state, ctx, requests, advance, settle, calls,
        event: type => events.filter(h => h.types.includes(type)).forEach(h => h.fn({type})),
        store: () => subscribers.forEach(fn => fn()),
        mutation: () => observers.forEach(fn => fn()),
        address: () => ['input', 'change', 'blur'].forEach(type => bodyEvents.filter(h => h.type === type).forEach(h => h.fn({target: {name: 'shipping_postcode', id: ''}}))),
        shipping: () => bodyEvents.filter(h => h.type === 'click').forEach(h => h.fn({target: {closest: s => s === '.wc-block-checkout__shipping-method-option' ? {} : null}})),
        async respond(index = requests.length - 1) {
            requests[index].resolve({ok: true, text: async () => JSON.stringify({show: false, cart_count: state.empty ? 0 : 1})});
            await settle();
        }
    };
}

let passed = 0;
async function test(name, fn) { await fn(); passed++; console.log('PASS: ' + name); }
async function ready(blocks = true) {
    const b = browser(blocks);
    await b.advance(1000);
    assert.equal(b.requests.length, 1);
    await b.respond();
    return b;
}
(async () => {
    await test('unchanged WooCommerce event burst sends no extra requests', async () => {
        const b = await ready();
        ['added_to_cart','wc_fragments_refreshed','updated_wc_div','updated_checkout'].forEach(b.event);
        b.store(); b.mutation();
        await b.advance(2000);
        assert.equal(b.requests.length, 1);
    });
    await test('one changed cart and overlapping triggers produce one request', async () => {
        const b = await ready();
        b.state.cart.items[0].quantity = 2; b.state.quantity = '2';
        b.event('added_to_cart'); b.event('wc_fragments_refreshed'); b.store(); b.mutation();
        await b.advance(1000);
        assert.equal(b.requests.length, 2);
        await b.respond(); b.event('updated_cart_totals'); await b.advance(1000);
        assert.equal(b.requests.length, 2);
    });
    await test('same-total product replacement is detected by Blocks', async () => {
        const b = await ready(); b.state.cart.items[0].id = 2;
        b.store(); await b.advance(500); assert.equal(b.requests.length, 2);
    });
    await test('same-total product replacement is detected in Classic DOM', async () => {
        const b = await ready(false); b.state.product = '/product/two';
        b.event('updated_wc_div'); await b.advance(500); assert.equal(b.requests.length, 2);
    });
    await test('Classic cart hash change without cart DOM changes is detected', async () => {
        const b = await ready(false); b.state.cookie = 'woocommerce_cart_hash=two';
        b.event('added_to_cart'); await b.advance(500); assert.equal(b.requests.length, 2);
    });
    await test('unchanged address blur does nothing; rapid edits use latest address', async () => {
        const b = await ready(); b.address(); await b.advance(1500);
        assert.equal(b.requests.length, 1);
        b.state.address.postcode = '2000'; b.address(); await b.advance(200);
        b.state.address.postcode = '3000'; b.address(); await b.advance(1300);
        assert.equal(b.requests.length, 2);
        assert.equal(new URL(b.requests[1].url, 'https://test/').searchParams.get('postcode'), '3000');
    });
    await test('slow request retains latest state once and suppresses stale publication', async () => {
        const b = browser(); await b.advance(600);
        assert.equal(b.requests.length, 1);
        b.state.cart.items[0].quantity = 2; b.store(); await b.advance(500);
        b.state.cart.items[0].quantity = 3; b.store(); await b.advance(500);
        assert.equal(b.requests.length, 1);
        await b.respond(0);
        assert.equal(b.ctx.free_shipment_progressbarLastProgressData, undefined);
        await b.advance(500);
        assert.equal(b.requests.length, 2);
        await b.respond(1); await b.advance(1000); assert.equal(b.requests.length, 2);
    });
    await test('state changed and reverted during request needs no follow-up', async () => {
        const b = browser(); await b.advance(600);
        b.state.cart.items[0].id = 2; b.store(); await b.advance(400);
        b.state.cart.items[0].id = 1; b.store(); await b.advance(400);
        await b.respond(0); await b.advance(1000); assert.equal(b.requests.length, 1);
    });
    await test('pickup hides without fetching; returning to delivery refreshes', async () => {
        const b = await ready(); b.state.pickup = true; b.shipping(); await b.advance(500);
        assert.equal(b.requests.length, 1);
        b.state.pickup = false; b.shipping(); await b.advance(500); assert.equal(b.requests.length, 2);
    });
    await test('coupon, shipping rate, language and item extension changes are detected', async () => {
        const b = await ready();
        const changes = [
            () => b.state.cart.coupons = [{code: 'discount'}],
            () => b.state.cart.shippingRates = [{shipping_rates: [{rate_id: 'wbsng:2', selected: true}]}],
            () => b.state.language = 'en',
            () => b.state.cart.items[0].extensions = {giftcard: {amount: 100}}
        ];
        for (const change of changes) { change(); b.store(); await b.advance(500); await b.respond(); }
        assert.equal(b.requests.length, 5);
    });
    await test('object key reordering is not a cart change', async () => {
        const b = await ready(); b.state.cart.totals = {total_items_tax: '45', total_items: '500'};
        b.store(); await b.advance(500); assert.equal(b.requests.length, 1);
    });
    await test('failed request does not loop and can retry on a subsequent event', async () => {
        const b = browser(); await b.advance(600); b.requests[0].reject(new Error('offline')); await b.settle();
        await b.advance(2000); assert.equal(b.requests.length, 1);
        b.event('updated_checkout'); await b.advance(500); assert.equal(b.requests.length, 2);
    });
    await test('empty cart with a remaining cart cookie still fetches once; repeated empty events deduplicated', async () => {
        const b = browser(); b.state.empty = true; b.state.cart.items = [];
        await b.advance(1000); await b.respond();
        b.event('removed_from_cart'); b.mutation(); await b.advance(1000);
        assert.equal(b.requests.length, 1);
    });
    await test('2.4.2: no cart cookies means no request; bar hidden and counter 0 locally', async () => {
        for (const blocks of [true, false]) {
            const b = browser(blocks); b.state.cookie = ''; b.state.empty = true; b.state.cart.items = [];
            await b.advance(2000);
            assert.equal(b.requests.length, 0);
            assert.ok(b.calls.hideBar >= 1);
            assert.deepEqual(b.calls.counter, [0]);
            ['wc_fragments_refreshed', 'updated_wc_div', 'removed_from_cart'].forEach(b.event); b.store(); b.mutation();
            await b.advance(2000);
            assert.equal(b.requests.length, 0);
            assert.deepEqual(b.calls.counter, [0]);
        }
    });
    await test('2.4.2: unrelated cookies do not count as a cart cookie', async () => {
        const b = browser(); b.state.cookie = 'wp_woocommerce_session_x=1; xwoocommerce_cart_hash=1; woocommerce_items_in_cart=';
        await b.advance(2000); assert.equal(b.requests.length, 0);
    });
    await test('2.4.2: adding to cart after an empty start loads the bar once', async () => {
        const b = browser(false); b.state.cookie = ''; b.state.empty = true;
        await b.advance(1000); assert.equal(b.requests.length, 0);
        b.state.cookie = 'woocommerce_items_in_cart=1; woocommerce_cart_hash=abc'; b.state.empty = false;
        b.event('added_to_cart'); b.event('wc_fragments_refreshed'); await b.advance(1000);
        assert.equal(b.requests.length, 1);
        await b.respond(); b.event('wc_fragments_refreshed'); await b.advance(1000);
        assert.equal(b.requests.length, 1);
    });
    await test('2.4.2: items_in_cart cookie alone is enough to load the bar', async () => {
        const b = browser(); b.state.cookie = 'woocommerce_items_in_cart=1';
        await b.advance(1000); assert.equal(b.requests.length, 1);
    });
    await test('2.4.2: emptying the cart (cookies removed) hides without a request', async () => {
        const b = await ready(false);
        b.state.cookie = ''; b.state.empty = true; b.state.product = '';
        b.event('removed_from_cart'); await b.advance(1000);
        assert.equal(b.requests.length, 1);
        assert.equal(b.calls.counter[b.calls.counter.length - 1], 0);
    });
    console.log('PASS: ' + passed + ' scheduler scenarios; no real HTTP requests made.');
})().catch(error => { console.error(error); process.exitCode = 1; });
