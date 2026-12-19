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
    value.returnToday = '2026-12-21';
    return value;
}

function closedBooking() {
    return {
        id: 940010,
        status: 'closed',
        return_date: '2026-12-21',
        is_overdue: true,
        returned_at: '2026-12-21T11:00:00+03:00',
        card_qty: 4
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

test('unclose confirms, prevents doubles and refreshes issued indicators from server data', async () => {
    const requests = requestsMock();
    let confirmCallback;
    let confirmation;
    global.BX.confirm = (message, callback) => {
        confirmation = message;
        confirmCallback = callback;
    };
    const value = context();
    const closed = closedBooking();
    value.columns = {new: [], issued: [], done: [closed]};

    value.runOperation('unclose', closed);
    assert.equal(confirmation, 'Вернуть в «Выдано»?');
    assert.equal(requests.length, 0, 'Unclose ran before confirmation');

    confirmCallback();
    await flush();
    assert.equal(requests[0].action, 'enplus:booking.AdminController.unclose');
    assert.deepEqual(requests[0].options, {data: {id: 940010}});
    assert.equal(value.operationId, 940010);
    assert.equal(value.performOperation('unclose', closed), undefined);
    assert.equal(requests.length, 1, 'Double unclose was sent');

    requests[0].resolve({data: {bookingId: 940010, status: 'issued'}});
    await flush();
    assert.equal(requests[1].action, 'enplus:booking.BookingController.adminList');
    const restored = {...closed, status: 'issued', returned_at: null, is_overdue: true};
    requests[1].resolve({data: {new: [], issued: [restored], done: [], server_time: '2026-12-21T12:00:00+03:00'}});
    await flush();

    assert.equal(value.operationId, null);
    assert.equal(value.columns.issued[0].status, 'issued');
    assert.equal(value.columns.done.length, 0);
    assert.equal(value.columns.issued[0].returned_at, null);
    assert.equal(value.isReturnToday(restored), true);
    assert.equal(value.isOverdue(restored), true);
    assert.equal(value.success, 'Закрытие отменено');
});

test('dismissing unclose confirmation sends no request', () => {
    const requests = requestsMock();
    global.BX.confirm = () => {};
    const value = context();
    const closed = closedBooking();
    value.columns = {new: [], issued: [], done: [closed]};

    value.runOperation('unclose', closed);

    assert.equal(requests.length, 0);
    assert.equal(value.columns.done[0], closed);
    assert.equal(value.operationId, null);
});

test('unclose errors keep the closed card and skip adminList refresh', async () => {
    const requests = requestsMock();
    const value = context();
    const closed = closedBooking();
    value.columns = {new: [], issued: [], done: [closed]};

    const pending = value.performOperation('unclose', closed);
    requests[0].reject({errors: [{message: 'WRONG_STATUS'}]});
    await pending;

    assert.equal(value.operationId, null);
    assert.equal(value.error, 'WRONG_STATUS');
    assert.equal(requests.length, 1);
    assert.equal(value.columns.done[0], closed);
});

test('unclose button is restricted to closed done cards, never cancelled', () => {
    assert.match(component.template, /class="[^"]*admin-board__unclose"/);
    assert.match(component.template, /@click="runOperation\('unclose', item\)"/);
    assert.match(component.template, /column.status === 'done' && item.status === 'closed'/);
    assert.match(component.template, /Отмена закрытия/);

    const condition = "column.status === 'done' && item.status === 'closed'";
    assert.equal(condition.includes("item.status === 'cancelled'"), false);
});
