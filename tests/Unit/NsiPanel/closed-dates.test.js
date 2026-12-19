'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const component = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/nsi.panel/templates/.default/script.js'
)).component;

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((resolvePromise, rejectPromise) => {
        resolve = resolvePromise;
        reject = rejectPromise;
    });

    return {promise, resolve, reject};
}

function storage(initial) {
    const values = {...initial};

    return {
        values,
        get length() {
            return Object.keys(values).length;
        },
        key: index => Object.keys(values)[index] || null,
        removeItem: key => {
            delete values[key];
        }
    };
}

function context(initialClosedDates = []) {
    const value = {
        initialItems: [],
        initialClosedDates,
        $refs: {},
        ...component.methods
    };
    Object.assign(value, component.data.call(value));

    return value;
}

function flush() {
    return new Promise(resolve => setImmediate(resolve));
}

test('date input accepts ISO and Russian formats and rejects invalid dates', () => {
    assert.equal(component.methods.normalizeClosedDate('2026-12-23'), '2026-12-23');
    assert.equal(component.methods.normalizeClosedDate('23.12.2026'), '2026-12-23');
    assert.equal(component.methods.normalizeClosedDate('30.02.2026'), null);
    assert.equal(component.methods.normalizeClosedDate('not-a-date'), null);
    assert.equal(component.methods.formatClosedDate('2026-12-23'), '23.12.2026');
});

test('initial dates and added dates are sorted ASC', () => {
    const value = context([
        {id: 1, date: '2026-12-24', display_date: '24.12.2026'},
        {id: 2, date: '2026-12-22', display_date: '22.12.2026'}
    ]);
    value.closedDates.push(value.createClosedDate({id: 3, date: '2026-12-23'}));

    assert.deepEqual(
        component.computed.sortedClosedDates.call(value).map(item => item.date),
        ['2026-12-22', '2026-12-23', '2026-12-24']
    );
});

test('add requires confirmation and clears only availability cache after success', async () => {
    const request = deferred();
    let confirmCallback;
    let confirmation = '';
    let calls = [];
    global.localStorage = storage({
        'enplus.booking.availability.matrix': 'cached',
        'enplus.booking.closed_dates': 'cached',
        'enplus.booking.form.started_at': 'keep',
        'other.matrix': 'keep'
    });
    global.BX = {
        confirm: (message, callback) => {
            confirmation = message;
            confirmCallback = callback;
        },
        ajax: {
            runAction: (action, options) => {
                calls.push({action, options});
                return request.promise;
            }
        }
    };

    const value = context();
    value.newClosedDate = '23.12.2026';
    value.requestAddClosedDate();

    assert.match(confirmation, /23\.12\.2026/);
    assert.equal(calls.length, 0, 'AJAX must not run before confirmation');

    confirmCallback();
    assert.equal(calls[0].action, 'enplus:booking.NsiController.closeddateAdd');
    assert.deepEqual(calls[0].options, {data: {date: '2026-12-23'}});
    assert.equal(value.closedDateStatus, 'saving');
    assert.equal(global.localStorage.values['enplus.booking.availability.matrix'], 'cached');

    request.resolve({data: {id: 1, date: '2026-12-23', source: 'manual'}});
    await flush();

    assert.equal(value.closedDates.length, 1);
    assert.equal(value.newClosedDate, '');
    assert.equal(value.closedDateStatus, 'saved');
    assert.equal(global.localStorage.values['enplus.booking.availability.matrix'], undefined);
    assert.equal(global.localStorage.values['enplus.booking.closed_dates'], undefined);
    assert.equal(global.localStorage.values['enplus.booking.form.started_at'], 'keep');
    assert.equal(global.localStorage.values['other.matrix'], 'keep');
});

test('every deletion asks for confirmation and success makes the date available again', async () => {
    const request = deferred();
    let confirmCallback;
    let confirmations = 0;
    let calls = [];
    global.localStorage = storage({'enplus.booking.availability.2026-12': 'cached'});
    global.BX = {
        confirm: (message, callback) => {
            confirmations++;
            assert.match(message, /23\.12\.2026/);
            confirmCallback = callback;
        },
        ajax: {
            runAction: (action, options) => {
                calls.push({action, options});
                return request.promise;
            }
        }
    };

    const value = context([{id: 1, date: '2026-12-23', display_date: '23.12.2026'}]);
    const item = value.closedDates[0];
    value.requestDeleteClosedDate(item);

    assert.equal(confirmations, 1);
    assert.equal(calls.length, 0);
    assert.equal(value.closedDates.length, 1);

    confirmCallback();
    assert.equal(calls[0].action, 'enplus:booking.NsiController.closeddateDelete');
    assert.deepEqual(calls[0].options, {data: {date: '2026-12-23'}});
    assert.equal(item.deleting, true);

    request.resolve({data: {date: '2026-12-23'}});
    await flush();

    assert.equal(value.closedDates.length, 0);
    assert.equal(item.deleting, false);
    assert.equal(value.closedDateStatus, 'saved');
    assert.equal(global.localStorage.values['enplus.booking.availability.2026-12'], undefined);
});

test('failed deletion preserves the row and cached matrix', async () => {
    const request = deferred();
    global.localStorage = storage({'enplus.booking.matrix': 'cached'});
    global.BX = {ajax: {runAction: () => request.promise}};
    const value = context([{id: 1, date: '2026-12-23', display_date: '23.12.2026'}]);
    const item = value.closedDates[0];

    const saving = value.deleteClosedDate(item);
    request.reject({errors: [{message: 'DELETE_FAILED'}]});
    await saving;

    assert.equal(value.closedDates.length, 1);
    assert.equal(item.deleting, false);
    assert.equal(value.closedDateStatus, 'error');
    assert.equal(value.closedDateMessage, 'DELETE_FAILED');
    assert.equal(global.localStorage.values['enplus.booking.matrix'], 'cached');
});

test('BX.calendar writes the selected value back to the form', () => {
    let options;
    const input = {value: ''};
    global.BX = {
        calendar: calendarOptions => {
            options = calendarOptions;
        }
    };
    const value = context();
    value.$refs.closedDateInput = input;

    value.openClosedDateCalendar();
    assert.equal(options.node, input);
    assert.equal(options.field, input);
    assert.equal(options.bTime, false);

    input.value = '23.12.2026';
    options.callback();
    assert.equal(value.newClosedDate, '23.12.2026');
});

test('closed-date template exposes datepicker, add, confirmation-backed delete and status', () => {
    assert.match(component.template, /ref="closedDateInput"/);
    assert.match(component.template, /@focus="openClosedDateCalendar"/);
    assert.match(component.template, /@click="requestAddClosedDate"/);
    assert.match(component.template, /@click="requestDeleteClosedDate\(item\)"/);
    assert.match(component.template, /v-for="item in sortedClosedDates"/);
    assert.match(component.template, /closedDateStatusText\(\)/);
});
