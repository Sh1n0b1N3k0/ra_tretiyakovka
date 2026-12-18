'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const component = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/admin.board/templates/default/script.js'
)).component;

function context() {
    const value = {...component.methods};
    Object.assign(value, component.data.call(value));
    return value;
}

function booking(id, createdAt, status = 'new') {
    return {id, status, created_at: createdAt};
}

test('strict >24h boundaries and five-minute fake timer match TC-1003', (t) => {
    const start = Date.parse('2026-12-16T10:00:00+03:00');
    t.mock.timers.enable({apis: ['Date', 'setInterval'], now: start});
    const value = context();
    const items = [
        booking(910210, '2026-12-15T09:59:59+03:00'),
        booking(910211, '2026-12-15T10:00:00+03:00'),
        booking(910212, '2026-12-16T09:55:00+03:00'),
        booking(910213, '2026-12-15T10:04:59+03:00')
    ];
    value.columns.new = items;
    value.syncServerTime('2026-12-16T10:00:00+03:00');

    assert.equal(value.isSlaOverdue(items[0]), true, '24:00:01 must be marked');
    assert.equal(value.isSlaOverdue(items[1]), false, 'Exactly 24h must not be marked');
    assert.equal(value.isSlaOverdue(items[2]), false);
    assert.equal(value.isSlaOverdue(items[3]), false, '23:55:01 must not be marked');
    assert.equal(value.isSlaOverdue(booking(1, '2026-12-15T09:00:00+03:00', 'issued')), false);
    assert.equal(value.isSlaOverdue(booking(2, '2026-12-15T09:00:00+03:00', 'closed')), false);

    value.startSlaTimer();
    const timer = value._slaTimer;
    value.startSlaTimer();
    assert.equal(value._slaTimer, timer, 'Timer must not be registered twice');

    t.mock.timers.tick(300000);

    assert.deepEqual(items.filter(item => value.isSlaOverdue(item)).map(item => item.id), [910210, 910211, 910213]);
    assert.equal(value.isSlaOverdue(items[2]), false);
    assert.equal(value.columns.new.length, 4, 'Timer must not duplicate cards');

    value.stopSlaTimer();
    assert.equal(value._slaTimer, null);
});

test('server_time offsets an incorrect browser clock without changing timezone semantics', (t) => {
    const browserNow = Date.parse('2026-12-16T05:00:00Z');
    t.mock.timers.enable({apis: ['Date'], now: browserNow});
    const value = context();
    const created = '2026-12-15T10:00:00+03:00';

    value.syncServerTime('2026-12-16T10:00:00+03:00');

    assert.equal(value.serverNow(), Date.parse('2026-12-16T10:00:00+03:00'));
    assert.equal(value.isSlaOverdue(booking(1, created)), false, 'Exactly 24h in server time');
    t.mock.timers.tick(1);
    value.slaNow = value.serverNow();
    assert.equal(value.isSlaOverdue(booking(1, created)), true, '24h + 1ms in server time');
});

test('createdAt alias is accepted and invalid dates are never marked', () => {
    const value = context();
    value.slaNow = Date.parse('2026-12-16T10:00:00+03:00');

    assert.equal(value.isSlaOverdue({status: 'new', createdAt: '2026-12-15T09:00:00+03:00'}), true);
    assert.equal(value.isSlaOverdue({status: 'new', created_at: 'invalid'}), false);
    assert.equal(value.isSlaOverdue({status: 'new'}), false);
});

test('SLA template and CSS expose accessible text, clock and exact orange border', () => {
    assert.match(component.template, /sla-overdue/);
    assert.match(component.template, /class="a-tag__icon sla-icon"/);
    assert.match(component.template, /aria-label="Заявка ожидает обработки больше 24 часов"/);
    assert.match(component.template, /&gt;24 ч/);
    assert.match(component.template, /startSlaTimer|sla-overdue/);

    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/components/enplus/admin.board/templates/default/style.css'
    ), 'utf8');
    assert.match(css, /\.board-card\.sla-overdue\s*\{\s*border: 2px solid var\(--enplus-accent-hover\);/);
});
