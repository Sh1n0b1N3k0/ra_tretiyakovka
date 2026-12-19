'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const api = require(path.resolve(__dirname, '../../../local/components/enplus/booking.my/templates/.default/script.js'));
const component = api.component;

function context(items) {
    const value = {initialItems: items || [
        {id: 1, status: 'new', status_title: 'Новая', can_cancel: true, is_overdue: false, date_from: '2026-12-17', date_to: '2026-12-18', return_date: '2026-12-21', card_qty: 4},
        {id: 2, status: 'issued', status_title: 'Выдано', can_cancel: false, is_overdue: true, date_from: '2026-12-17', date_to: '2026-12-17', return_date: '2026-12-18', card_qty: 2}
    ], ...component.methods};
    Object.assign(value, component.data.call(value));
    return value;
}

function deferred() {
    let resolve, reject;
    const promise = new Promise((res, rej) => { resolve = res; reject = rej; });
    return {promise, resolve, reject};
}

test('status colors distinguish new, issued and overdue and cancel is new-only', () => {
    const vm = context();
    assert.equal(vm.statusClass(vm.items[0]), 'new');
    assert.equal(vm.statusClass(vm.items[1]), 'overdue');
    assert.equal(vm.statusText(vm.items[1]), 'Просрочено');
    vm.requestCancel(vm.items[1]);
    assert.equal(vm.confirmingId, null);
    vm.requestCancel(vm.items[0]);
    assert.equal(vm.confirmingId, 1);
    assert.equal(vm.formatDate('2026-12-17'), '17.12.2026');
});

test('dismissed confirmation sends no request', () => {
    let calls = 0;
    global.BX = {ajax: {runAction: () => { calls++; }}};
    const vm = context();
    vm.requestCancel(vm.items[0]);
    vm.dismissCancel();
    assert.equal(vm.confirmingId, null);
    assert.equal(calls, 0);
});

test('successful confirm uses numeric id, prevents doubles and removes card without reload', async () => {
    const request = deferred();
    const calls = [];
    global.BX = {ajax: {runAction: (action, options) => { calls.push({action, options}); return request.promise; }}};
    const vm = context([{id: 707, status: 'new', status_title: 'Новая', can_cancel: true}]);
    vm.requestCancel(vm.items[0]);
    const pending = vm.confirmCancel(vm.items[0]);
    assert.equal(vm.confirmCancel(vm.items[0]), undefined);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].action, 'enplus:booking.BookingController.cancel');
    assert.deepEqual(calls[0].options, {data: {id: 707}});
    request.resolve({data: {status: 'cancelled'}});
    await pending;
    assert.equal(vm.items.length, 0);
    assert.equal(vm.cancellingId, null);
});

test('cancel errors preserve the card and expose a visible message', async () => {
    const request = deferred();
    global.BX = {ajax: {runAction: () => request.promise}};
    const vm = context([{id: 1, status: 'new', status_title: 'Новая', can_cancel: true}]);
    vm.requestCancel(vm.items[0]);
    const pending = vm.confirmCancel(vm.items[0]);
    request.reject({errors: [{message: 'WRONG_STATUS'}]});
    await pending;
    assert.equal(vm.items.length, 1);
    assert.equal(vm.error, 'WRONG_STATUS');
    assert.equal(vm.cancellingId, null);
});

test('template provides immediate list, empty state, confirmation and anti-double bindings', () => {
    assert.match(component.template, /data-booking-my-empty/);
    assert.match(component.template, /data-booking-cancel-confirm/);
    assert.match(component.template, /:disabled="cancellingId !== null"/);
    assert.match(component.template, /item.status === 'new' && item.can_cancel/);
});

const fs = require('node:fs');

test('empty state has a clear title and actionable booking hint', () => {
    assert.match(component.template, /Нет активных броней/);
    assert.match(component.template, /Выберите даты и количество карт/);
    assert.match(component.template, /role="status"/);
});

test('mobile CSS keeps full-width flex cards and 44px 16px touch controls', () => {
    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/components/enplus/booking.my/templates/.default/layout.css'
    ), 'utf8');
    assert.match(css, /@media \(max-width: 767px\)/);
    assert.match(css, /display: flex/);
    assert.match(css, /flex-direction: column/);
    assert.match(css, /font-size: 16px/);
    assert.match(css, /min-height: 44px/);
    assert.match(css, /width: 100%/);
    assert.match(css, /button:focus-visible/);
});
