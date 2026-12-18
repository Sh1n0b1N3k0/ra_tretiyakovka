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

function booking(id, returnDate, status = 'issued') {
    return {id, status, return_date: returnDate};
}

test('TC-1202 sorting, today-only highlighting and midnight repaint', (t) => {
    const start = Date.parse('2026-12-16T23:59:59+03:00');
    t.mock.timers.enable({apis: ['Date', 'setTimeout'], now: start});
    const value = context();
    const today = booking(930110, '2026-12-16');
    const later = booking(930111, '2026-12-21');
    const next = booking(930112, '2026-12-18');
    value.columns.issued = [later, next, today];
    value.syncServerTime('2026-12-16T23:59:59+03:00');

    assert.deepEqual(value.columnItems('issued').map(item => item.id), [930110, 930112, 930111]);
    assert.equal(value.returnToday, '2026-12-16');
    assert.equal(value.isReturnToday(today), true);
    assert.equal(value.isReturnToday(next), false);
    assert.equal(value.isReturnToday(later), false);
    assert.equal(value.millisecondsToMoscowMidnight(value.serverNow()), 1000);

    value.startReturnTodayTimer();
    const timer = value._returnTodayTimer;
    value.startReturnTodayTimer();
    assert.equal(value._returnTodayTimer, timer, 'Midnight timer registered twice');

    t.mock.timers.tick(999);
    assert.equal(value.returnToday, '2026-12-16');
    t.mock.timers.tick(1);

    assert.equal(value.returnToday, '2026-12-17');
    assert.equal(value.isReturnToday(today), false);
    assert.equal(value.isReturnToday(next), false);
    assert.equal(value.isReturnToday(later), false);
    assert.deepEqual(value.columnItems('issued').map(item => item.id), [930110, 930112, 930111]);

    value.stopReturnTodayTimer();
    assert.equal(value._returnTodayTimer, null);
});

test('tomorrow becomes today only at Moscow midnight, independent of client timezone', (t) => {
    const previousTz = process.env.TZ;
    process.env.TZ = 'America/New_York';

    try {
        const start = Date.parse('2026-12-16T23:59:50+03:00');
        t.mock.timers.enable({apis: ['Date', 'setTimeout'], now: start});
        const value = context();
        const yesterday = booking(1, '2026-12-15');
        const today = booking(2, '2026-12-16');
        const tomorrow = booking(3, '2026-12-17');
        value.syncServerTime('2026-12-16T23:59:50+03:00');

        assert.equal(value.returnToday, '2026-12-16');
        assert.equal(value.isReturnToday(yesterday), false);
        assert.equal(value.isReturnToday(today), true);
        assert.equal(value.isReturnToday(tomorrow), false);
        assert.equal(value.millisecondsToMoscowMidnight(value.serverNow()), 10000);

        value.startReturnTodayTimer();
        t.mock.timers.tick(10000);

        assert.equal(value.returnToday, '2026-12-17');
        assert.equal(value.isReturnToday(yesterday), false);
        assert.equal(value.isReturnToday(today), false);
        assert.equal(value.isReturnToday(tomorrow), true);
        value.stopReturnTodayTimer();
    } finally {
        if (previousTz === undefined) {
            delete process.env.TZ;
        } else {
            process.env.TZ = previousTz;
        }
    }
});

test('server offset, status isolation and strict ISO matching preserve SLA compatibility', (t) => {
    t.mock.timers.enable({apis: ['Date'], now: Date.parse('2026-12-16T12:00:00Z')});
    const value = context();
    value.syncServerTime('2026-12-16T23:59:59+03:00');

    assert.equal(value.returnToday, '2026-12-16');
    assert.equal(value.isReturnToday(booking(1, '2026-12-16', 'new')), false);
    assert.equal(value.isReturnToday(booking(2, '2026-12-16', 'closed')), false);
    assert.equal(value.isReturnToday(booking(3, '12/16/2026')), false);
    assert.equal(value.isReturnToday({status: 'issued', returnDate: '2026-12-16'}), true);

    const newCard = {status: 'new', created_at: '2026-12-15T23:59:58+03:00'};
    assert.equal(value.isSlaOverdue(newCard), true);
    assert.equal(value.isReturnToday(newCard), false);
});

test('return-today template and CSS expose the required red state and label', () => {
    assert.match(component.template, /return-today/);
    assert.match(component.template, /Возврат сегодня/);

    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/components/enplus/admin.board/templates/default/style.css'
    ), 'utf8');
    assert.match(css, /\.board-card\.return-today\s*\{/);
    assert.match(css, /border-left: 4px solid var\(--enplus-accent-hover\)/);
    assert.match(css, /background: var\(--enplus-accent-10\)/);
});
