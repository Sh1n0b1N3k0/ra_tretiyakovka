'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const component = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/admin.board/templates/.default/script.js'
)).component;

function context() {
    const value = {...component.methods};
    Object.assign(value, component.data.call(value));
    value.loaded = true;
    return value;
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

function flush() {
    return new Promise(resolve => setImmediate(resolve));
}

test('overdue is exposed only for issued with Y or boolean true', () => {
    const value = context();

    assert.equal(value.isOverdue({status: 'issued', is_overdue: true}), true);
    assert.equal(value.isOverdue({status: 'issued', isOverdue: 'Y'}), true);
    assert.equal(value.isOverdue({status: 'issued', is_overdue: false}), false);
    assert.equal(value.isOverdue({status: 'issued', is_overdue: 'N'}), false);
    assert.equal(value.isOverdue({status: 'new', is_overdue: true}), false);
    assert.equal(value.isOverdue({status: 'closed', is_overdue: true}), false);
});

test('return-today and overdue coexist while SLA remains independent', () => {
    const value = context();
    value.returnToday = '2026-12-16';
    value.slaNow = Date.parse('2026-12-16T12:00:00+03:00');
    const issued = {status: 'issued', return_date: '2026-12-16', is_overdue: true};
    const newCard = {
        status: 'new',
        return_date: '2026-12-16',
        is_overdue: true,
        created_at: '2026-12-15T10:00:00+03:00'
    };

    assert.equal(value.isReturnToday(issued), true);
    assert.equal(value.isOverdue(issued), true);
    assert.equal(value.isSlaOverdue(issued), false);
    assert.equal(value.isSlaOverdue(newCard), true);
    assert.equal(value.isOverdue(newCard), false);
    assert.equal(value.isReturnToday(newCard), false);
});

test('close refresh moves an overdue card to done and removes the badge condition', async () => {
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
    const value = context();
    const overdue = {id: 150101, status: 'issued', return_date: '2026-12-15', is_overdue: true};
    value.columns = {new: [], issued: [overdue], done: []};

    const pending = value.performOperation('close', overdue);
    requests[0].resolve({data: {bookingId: 150101, status: 'closed'}});
    await flush();
    assert.equal(requests[1].action, 'enplus:booking.BookingController.adminList');

    const closed = {...overdue, status: 'closed', returned_at: '2026-12-16T12:00:00+03:00'};
    requests[1].resolve({data: {new: [], issued: [], done: [closed], server_time: '2026-12-16T12:00:00+03:00'}});
    await pending;

    assert.equal(requests[0].action, 'enplus:booking.AdminController.close');
    assert.equal(value.columns.issued.length, 0);
    assert.equal(value.columns.done[0].status, 'closed');
    assert.equal(value.isOverdue(value.columns.done[0]), false);
});

test('template exposes accessible red badge with return date and no duplicate state logic', () => {
    assert.match(component.template, /class="[^"]*overdue-badge"/);
    assert.match(component.template, /Просрочена · \{\{ formatDate\(item.return_date\) \}\}/);
    assert.match(component.template, /aria-label/);
    assert.match(component.template, /column.status === 'issued' && isOverdue\(item\)/);

    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/modules/enplus.booking/assets/domain-status.css'
    ), 'utf8');
    assert.match(css, /\.enplus-status--overdue/);
    assert.match(css, /--enplus-error-bg: #fdeceb/);
    assert.match(css, /--enplus-error-border: #e0a9a4/);
});
