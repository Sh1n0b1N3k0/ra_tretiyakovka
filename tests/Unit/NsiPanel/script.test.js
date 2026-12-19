'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const api = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/nsi.panel/templates/.default/script.js'
));
const component = api.component;

function createContext() {
    return {
        initialItems: [],
        ...component.methods
    };
}

function createItem(overrides = {}) {
    const context = createContext();
    return {
        ...context.createItem({
            date: '2026-12-20',
            display_date: '20.12.2026',
            total: 10,
            available: 6,
            reserved: 4
        }),
        ...overrides
    };
}

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((resolvePromise, rejectPromise) => {
        resolve = resolvePromise;
        reject = rejectPromise;
    });

    return {promise, resolve, reject};
}

test('initial data maps CardStock values without modifying them', () => {
    const context = createContext();
    context.initialItems = [{
        date: '2026-12-20',
        display_date: '20.12.2026',
        total: 10,
        available: 6,
        reserved: 4
    }];

    const state = component.data.call(context);

    assert.equal(state.items[0].date, '2026-12-20');
    assert.equal(state.items[0].displayDate, '20.12.2026');
    assert.equal(state.items[0].savedTotal, 10);
    assert.equal(state.items[0].available, 6);
    assert.equal(state.items[0].reserved, 4);
    assert.equal(state.items[0].dirty, false);
});

test('input and blur keep the changed state until the AJAX response', async () => {
    const request = deferred();
    let call;
    global.BX = {
        ajax: {
            runAction: (action, options) => {
                call = {action, options};
                return request.promise;
            }
        }
    };

    const item = createItem();
    const cell = {textContent: '12'};
    component.methods.onTotalInput(item, {target: cell});

    assert.equal(item.dirty, true);
    assert.match(component.methods.statusText(item), /Не сохранено/);

    const saving = component.methods.onTotalBlur.call(createContext(), item, {target: cell});

    assert.equal(call.action, 'enplus:booking.NsiController.stockUpdate');
    assert.deepEqual(call.options, {data: {date: '2026-12-20', total: 12}});
    assert.equal(item.saving, true);
    assert.equal(item.dirty, true);
    assert.match(component.methods.statusText(item), /Не сохранено/);
    assert.equal(component.methods.save.call(createContext(), item, 12, cell), undefined);

    request.resolve({data: {total: 12, available: 8, reserved: 4}});
    await saving;

    assert.equal(item.savedTotal, 12);
    assert.equal(item.draftTotal, '12');
    assert.equal(item.available, 8);
    assert.equal(item.reserved, 4);
    assert.equal(item.dirty, false);
    assert.equal(item.saving, false);
    assert.equal(component.methods.statusText(item), 'Сохранено');
    assert.equal(cell.textContent, '12');
});

test('Enter delegates to blur, which triggers the same save operation', () => {
    const item = createItem({dirty: true, draftTotal: '12'});
    let delegated = false;
    const enterContext = {
        onTotalBlur: (editedItem) => {
            delegated = editedItem === item;
        }
    };
    component.methods.onEnter.call(enterContext, item, {target: {textContent: '12'}});
    assert.equal(delegated, true);

    let saved;
    const context = createContext();
    context.save = (editedItem, total) => {
        saved = {editedItem, total};
    };
    component.methods.onTotalBlur.call(context, item, {target: {textContent: '12'}});
    assert.deepEqual(saved, {editedItem: item, total: 12});
});

test('failed AJAX keeps the draft and exposes a visible unsaved error', async () => {
    const request = deferred();
    global.BX = {ajax: {runAction: () => request.promise}};
    const item = createItem({dirty: true, draftTotal: '12'});

    const saving = component.methods.save(item, 12, {textContent: '12'});
    request.reject({errors: [{message: 'TOTAL_BELOW_RESERVED'}]});
    await saving;

    assert.equal(item.draftTotal, '12');
    assert.equal(item.dirty, true);
    assert.equal(item.saving, false);
    assert.equal(item.status, 'error');
    assert.match(component.methods.statusText(item), /Не сохранено/);
    assert.match(component.methods.statusText(item), /TOTAL_BELOW_RESERVED/);
});

test('invalid values and Escape do not call AJAX', () => {
    let calls = 0;
    global.BX = {ajax: {runAction: () => { calls++; }}};
    const item = createItem({dirty: true, draftTotal: 'abc'});

    component.methods.onTotalBlur.call(createContext(), item, {target: {textContent: 'abc'}});
    assert.equal(calls, 0);
    assert.equal(item.status, 'error');
    assert.match(component.methods.statusText(item), /целое неотрицательное/);

    let blurred = false;
    const cell = {textContent: 'abc', blur: () => { blurred = true; }};
    component.methods.onEscape(item, {target: cell});
    assert.equal(item.draftTotal, '10');
    assert.equal(item.dirty, false);
    assert.equal(cell.textContent, '10');
    assert.equal(blurred, true);
    assert.equal(calls, 0);
});

test('template binds contenteditable, blur, Enter and row changed state', () => {
    assert.match(component.template, /contenteditable/);
    assert.match(component.template, /@blur="onTotalBlur\(item, \$event\)"/);
    assert.match(component.template, /@keydown\.enter\.prevent="onEnter\(item, \$event\)"/);
    assert.match(component.template, /:class="\{changed: item\.dirty, saving: item\.saving\}"/);
    assert.match(component.template, /statusText\(item\)/);
});
