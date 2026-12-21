'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const components = ['booking.form', 'booking.my', 'admin.board', 'nsi.panel', 'eventlog'];

function vue(version) {
    const constructor = function () {};
    constructor.component = function () {};
    if (version !== undefined) {
        constructor.version = version;
    }
    return constructor;
}

function loadApi(component, globalVue, BX) {
    const script = path.join(root, 'local/components/enplus', component, 'templates/.default/script.js');
    const previousVue = global.Vue;
    const previousBX = global.BX;
    global.Vue = globalVue;
    global.BX = BX;
    delete require.cache[require.resolve(script)];
    try {
        const api = require(script);
        assert.equal(typeof api.mount, 'function', component + ' CommonJS mount export');
        assert.equal(typeof api.resolveVueConstructor, 'function', component + ' resolver export');
        return api.resolveVueConstructor();
    } finally {
        if (previousVue === undefined) {
            delete global.Vue;
        } else {
            global.Vue = previousVue;
        }
        if (previousBX === undefined) {
            delete global.BX;
        } else {
            global.BX = previousBX;
        }
    }
}

test('all five components reject Vue 3 and prefer BX.VueVendorV2', () => {
    for (const component of components) {
        const globalVue = vue('3.4.0');
        const vendor = vue('2.6.14');
        const selected = loadApi(component, globalVue, {VueVendorV2: vendor});
        assert.equal(selected, vendor, component);
    }
});

test('all five components keep a real Vue 2 global constructor', () => {
    for (const component of components) {
        const globalVue = vue('2.6.12');
        const vendor = vue('2.6.14');
        const selected = loadApi(component, globalVue, {VueVendorV2: vendor});
        assert.equal(selected, globalVue, component);
    }
});

test('all five components request ui.vue instead of mounting Vue 3', () => {
    for (const component of components) {
        const calls = [];
        const selected = loadApi(component, vue('3.4.0'), {
            loadExt: extension => {
                calls.push(extension);
                return {then: function () {}};
            }
        });
        assert.equal(selected, null, component);
        assert.deepEqual(calls, ['ui.vue'], component);
    }
});

test('all five components preserve legacy mocks and BX.VueVendor fallback', () => {
    for (const component of components) {
        const legacy = vue(undefined);
        assert.equal(loadApi(component, legacy, {}), legacy, component + ' legacy mock');

        const vendor = vue(undefined);
        const selected = loadApi(component, vue('3.4.0'), {VueVendor: vendor});
        assert.equal(selected, vendor, component + ' BX.VueVendor');
    }
});
