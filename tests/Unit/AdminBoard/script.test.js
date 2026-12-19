'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const scriptPath = path.resolve(
    __dirname,
    '../../../local/components/enplus/admin.board/templates/.default/script.js'
);
const component = require(scriptPath).component;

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

function item(id, status, dateFrom, returnDate, updatedAt = '2026-12-16T10:00:00+03:00') {
    return {
        id,
        status,
        owner_id: 10,
        owner_name: 'Ivan Owner',
        owner_email: 'owner@example.test',
        initiator_id: 11,
        initiator_name: 'Admin Owner',
        initiator_email: 'admin@example.test',
        date_from: dateFrom,
        date_to: dateFrom,
        return_date: returnDate,
        card_qty: 4,
        created_at: '2026-12-16T09:00:00+03:00',
        updated_at: updatedAt,
        issued_at: status === 'new' ? null : '2026-12-16T14:30:00+03:00',
        returned_at: status === 'closed' ? '2026-12-21T11:30:00+03:00' : null
    };
}

function context() {
    const value = {...component.methods};
    Object.assign(value, component.data.call(value));
    value.loaded = true;
    return value;
}

function mockRequests() {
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

test('adminList loads full data and columns are sorted by their business dates', async () => {
    const requests = mockRequests();
    const value = context();
    const loading = value.loadBoard();

    requests[0].resolve({data: {
        new: [item(2, 'new', '2026-12-20', '2026-12-23'), item(1, 'new', '2026-12-19', '2026-12-22')],
        issued: [item(4, 'issued', '2026-12-17', '2026-12-23'), item(3, 'issued', '2026-12-17', '2026-12-22')],
        done: [
            item(5, 'closed', '2026-12-17', '2026-12-21', '2026-12-16T10:00:00+03:00'),
            item(6, 'cancelled', '2026-12-17', '2026-12-21', '2026-12-16T11:00:00+03:00')
        ]
    }});
    await loading;

    assert.equal(requests[0].action, 'enplus:booking.BookingController.adminList');
    assert.deepEqual(value.columnItems('new').map(card => card.id), [1, 2]);
    assert.deepEqual(value.columnItems('issued').map(card => card.id), [3, 4]);
    assert.deepEqual(value.columnItems('done').map(card => card.id), [6, 5]);
    assert.equal(value.loading, false);
    assert.equal(value.columns.new[0].owner_email, 'owner@example.test');
    assert.equal(value.formatDate('2026-12-19'), '19.12.2026');
    assert.equal(value.formatDateTime('2026-12-16T14:30:00+03:00'), '16.12.2026 14:30');
});

async function verifyOperation(action, initialColumns, updatedColumns, expectedAction) {
    const requests = mockRequests();
    let confirmCallback;
    global.BX.confirm = (message, callback) => {
        confirmCallback = callback;
    };
    const value = context();
    value.columns = initialColumns;
    const card = action === 'issue' || action === 'cancel' ? initialColumns.new[0] : initialColumns.issued[0];

    value.runOperation(action, card);
    assert.equal(requests.length, 0, 'Operation ran before confirmation');

    confirmCallback();
    await flush();
    assert.equal(requests[0].action, expectedAction);
    assert.deepEqual(requests[0].options, {data: {id: card.id}});
    assert.equal(value.operationId, card.id);
    assert.equal(value.performOperation(action, card), undefined, 'Double operation was not blocked');
    assert.equal(requests.length, 1);

    requests[0].resolve({data: {bookingId: card.id}});
    await flush();
    assert.equal(requests[1].action, 'enplus:booking.BookingController.adminList');

    requests[1].resolve({data: updatedColumns});
    await flush();

    assert.equal(value.operationId, null);
    assert.deepEqual(value.columns, updatedColumns);
    assert.notEqual(value.success, '');
}

test('issue confirmation moves a card through production action and authoritative refresh', async () => {
    const newCard = item(1, 'new', '2026-12-19', '2026-12-22');
    await verifyOperation(
        'issue',
        {new: [newCard], issued: [], done: []},
        {new: [], issued: [{...newCard, status: 'issued'}], done: []},
        'enplus:booking.AdminController.issue'
    );
});

test('close moves an issued card to done without optimistic mutation', async () => {
    const issued = item(2, 'issued', '2026-12-17', '2026-12-22');
    await verifyOperation(
        'close',
        {new: [], issued: [issued], done: []},
        {new: [], issued: [], done: [{...issued, status: 'closed'}]},
        'enplus:booking.AdminController.close'
    );
});

test('cancel uses booking.cancel and refreshes the done column', async () => {
    const newCard = item(3, 'new', '2026-12-19', '2026-12-22');
    await verifyOperation(
        'cancel',
        {new: [newCard], issued: [], done: []},
        {new: [], issued: [], done: [{...newCard, status: 'cancelled'}]},
        'enplus:booking.BookingController.cancel'
    );
});

test('action errors preserve the card, release the lock and skip refresh', async () => {
    const requests = mockRequests();
    const value = context();
    const card = item(1, 'new', '2026-12-19', '2026-12-22');
    value.columns = {new: [card], issued: [], done: []};

    const pending = value.performOperation('issue', card);
    requests[0].reject({errors: [{message: 'WRONG_STATUS'}]});
    await pending;

    assert.equal(value.operationId, null);
    assert.equal(value.error, 'WRONG_STATUS');
    assert.equal(requests.length, 1);
    assert.deepEqual(value.columns.new, [card]);
});

test('refresh errors are visible and do not leave an operation locked', async () => {
    const requests = mockRequests();
    const value = context();
    value.columns = {new: [item(1, 'new', '2026-12-19', '2026-12-22')], issued: [], done: []};

    const pending = value.performOperation('issue', value.columns.new[0]);
    requests[0].resolve({data: {}});
    await flush();
    requests[1].reject({errors: [{message: 'LIST_FAILED'}]});
    await pending;

    assert.equal(value.operationId, null);
    assert.equal(value.error, 'LIST_FAILED');
    assert.equal(value.success, '');
});

test('initial adminList failures expose an error and stop loading', async () => {
    const requests = mockRequests();
    const value = context();
    const loading = value.loadBoard();
    requests[0].reject({errors: [{message: 'ACCESS_DENIED'}]});

    await assert.rejects(loading);
    assert.equal(value.loading, false);
    assert.equal(value.error, 'ACCESS_DENIED');
});

test('template is custom three-column UI with locked actions and no out-of-scope controls', () => {
    const source = fs.readFileSync(scriptPath, 'utf8');
    assert.match(component.template, /class="a-card board-col"/);
    assert.match(component.template, /:data-status="column.status"/);
    assert.match(component.template, /runOperation\('issue', item\)/);
    assert.match(component.template, /runOperation\('close', item\)/);
    assert.match(component.template, /runOperation\('cancel', item\)/);
    assert.match(component.template, /:disabled="loading \|\| operationId !== null"/);
    assert.equal(source.includes('BX' + 'Kanban'), false);
    assert.equal(component.template.includes('booking_for_employee'), false);
    assert.equal(component.template.includes('is_sla'), false);
});
