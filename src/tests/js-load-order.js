/**
 * Optional Node.js check (2.3.1+): node tests/js-load-order.js [plugin directory]
 * Loads the six bar scripts in a minimal fake browser and verifies that
 *  - the normal order starts the bar without console errors and removes the namespace;
 *  - a missing or out-of-order script is reported by the self-check instead of failing silently.
 */
'use strict';
const vm = require('vm');
const fs = require('fs');
const path = require('path');
const root = process.argv[2] || path.join(__dirname, '..');
const parts = ['1-core', '2-address-storage', '3-cart-state', '4-checkout-address', '5-sydney-counter', '6-bar'];

function run(list) {
    const listeners = {}, errors = [];
    const ctx = { setTimeout, clearTimeout, console: { log() {}, error: (...a) => errors.push(a.join(' ')) } };
    ctx.window = ctx;
    ctx.fsb_ajax = { debug: false, i18n: {} };
    ctx.addEventListener = (event, fn) => { listeners[event] = fn; };
    ctx.document = {
        readyState: 'loading',
        body: { classList: { contains: () => false }, addEventListener() {} },
        getElementById: () => null, querySelector: () => null, querySelectorAll: () => []
    };
    ctx.MutationObserver = function () { this.observe = () => {}; };
    vm.createContext(ctx);
    let thrown = null;
    for (const part of list) {
        const file = path.join(root, 'assets', 'js', 'free-shipping-bar-' + part + '.js');
        try { vm.runInContext(fs.readFileSync(file, 'utf8'), ctx, { filename: file }); } catch (e) { thrown = e.message; }
    }
    return { errors, thrown, started: typeof listeners.load === 'function', namespaceLeft: 'free_shipment_progressbar_bar' in ctx };
}

const failures = [];
const normal = run(parts);
if (normal.errors.length || normal.thrown || !normal.started || normal.namespaceLeft) {
    failures.push('Normal order: ' + JSON.stringify(normal));
}
const cases = {
    'without 2-address-storage': parts.filter(p => p !== '2-address-storage'),
    '6-bar before 5-sydney-counter': ['1-core', '2-address-storage', '3-cart-state', '4-checkout-address', '6-bar', '5-sydney-counter'],
    'without 1-core': parts.slice(1)
};
for (const [name, list] of Object.entries(cases)) {
    const r = run(list);
    const reported = r.errors.some(e => e.indexOf('[Free Shipping Bar]') === 0 && e.indexOf('Missing helpers') > 0);
    if (r.started || !reported || r.thrown) {
        failures.push(name + ' was not reported by the self-check: ' + JSON.stringify(r));
    }
}
if (failures.length) {
    console.error('FAIL:\n - ' + failures.join('\n - '));
    process.exit(1);
}
console.log('PASS: normal load order starts cleanly; ' + Object.keys(cases).length + ' broken load orders are reported by the self-check.');
