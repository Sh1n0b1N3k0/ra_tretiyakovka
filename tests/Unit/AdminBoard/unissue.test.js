'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const component = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/admin.board/templates/.default/script.js'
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

function flush() {
    return new Promise(resolve => setImmediate(resolve));
}

function context() {
    const value = {...component.methods};
    Object.assign(value, component.data.call(value));
    value.loaded = true;
    value.returnToday = '2026-12-16';
    return value;
}

function booking() {
    return {
        id: 920010,
        status: 'issued',
        return_date: '2026-12-16',
        is_overdue: true,
        created_at: '2026-12-16T14:00:00+03:00',
        issued_at: '2026-12-16T14:00:00+03:00'
    };
}

function requestsMock() {
    const requests = [];
    global.BX = {
        ajax: {
            runAction: (action, options) => {
                const request = deferred();
                requests.push({action, options, ...request});
                return request.promise;
            }
        }
    };
    return requests;
}

test('unissue asks for confirmation, prevents doubles and refreshes into new', async () => {
    const requests = requestsMock();
    let confirmCallback;
    let confirmation;
    global.BX.confirm = (message, callback) => {
        confirmation = message;
        confirmCallback = callback;
    };
    const value = context();
    const card = booking();
    value.columns = {new: [], issued: [card], done: []};

    value.runOperation('unissue', card);
    assert.equal(confirmation, 'Вернуть заявку в «Новые»?');
    assert.equal(requests.length, 0, 'Unissue ran before confirmation');
    assert(value.isOverdue(card));
    assert(value.isReturnToday(card));

    confirmCallback();
    await flush();
    assert.equal(requests[0].action, 'enplus:booking.AdminController.unissue');
    assert.deepEqual(requests[0].options, {data: {id: 920010}});
    assert.equal(value.operationId, 920010);
    assert.equal(value.performOperation('unissue', card), undefined);
    assert.equal(requests.length, 1, 'Double unissue was sent');

    requests[0].resolve({data: {bookingId: 920010, status: 'new'}});
    await flush();
    assert.equal(requests[1].action, 'enplus:booking.BookingController.adminList');
    const returned = {...card, status: 'new', issued_at: null};
    requests[1].resolve({data: {new: [returned], issued: [], done: [], server_time: '2026-12-16T15:00:00+03:00'}});
    await flush();

    assert.equal(value.operationId, null);
    assert.equal(value.columns.new[0].status, 'new');
    assert.equal(value.columns.issued.length, 0);
    assert.equal(value.isReturnToday(returned), false);
    assert.equal(value.isOverdue(returned), false);
    assert.equal(value.success, 'Выдача отменена');
});

test('dismissing unissue confirmation sends no request and preserves badges', () => {
    const requests = requestsMock();
    global.BX.confirm = () => {};
    const value = context();
    const card = booking();
    value.columns = {new: [], issued: [card], done: []};

    value.runOperation('unissue', card);

    assert.equal(requests.length, 0);
    assert.equal(value.columns.issued[0], card);
    assert(value.isOverdue(card));
    assert(value.isReturnToday(card));
    assert.equal(value.operationId, null);
});

test('unissue errors keep the issued card and do not trigger refresh', async () => {
    const requests = requestsMock();
    const value = context();
    const card = booking();
    value.columns = {new: [], issued: [card], done: []};

    const pending = value.performOperation('unissue', card);
    requests[0].reject({errors: [{message: 'WRONG_STATUS'}]});
    await pending;

    assert.equal(value.operationId, null);
    assert.equal(value.error, 'WRONG_STATUS');
    assert.equal(requests.length, 1);
    assert.equal(value.columns.issued[0], card);
    assert(value.isOverdue(card));
    assert(value.isReturnToday(card));
});

test('unissue button exists only in the issued actions and not in new', () => {
    assert.match(component.template, /class="[^"]*admin-board__unissue"/);
    assert.match(component.template, /@click="runOperation\('unissue', item\)"/);
    assert.match(component.template, /Отмена выдачи/);
    assert.equal(component.template.includes('booking_for_employee'), false);

    const newActions = component.template.match(/<div class="admin-board__actions" v-if="column.status === 'new'">([\s\S]*?)<\/div>/);
    assert.equal(newActions[1].includes('unissue'), false);
});
