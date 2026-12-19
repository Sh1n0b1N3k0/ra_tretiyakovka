'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const component = require('../../../local/components/enplus/admin.board/templates/.default/script.js').component;

const r2Permissions = {
    admin_workspace: true,
    booking_create_for_other: true,
    booking_issue: true,
    booking_cancel: true,
    booking_close: true,
    booking_unissue: true,
    booking_unclose: true,
    booking_restore: true,
    nsi_view: true,
    eventlog_view: true
};

function context(initialAccess) {
    const value = {...component.methods};
    value.initialAccess = initialAccess;
    Object.assign(value, component.data.call(value));
    value.bindBoardViewport = () => { value.bound = true; };
    value.bindBoardTouchEvents = () => {};
    value.startSlaTimer = () => {};
    value.syncReturnToday = () => {};
    value.startReturnTodayTimer = () => {};
    value.loadBoard = () => {
        value.loads = (value.loads || 0) + 1;
        return Promise.resolve();
    };
    return value;
}

test('missing and R1 initial access are secure and never grant R2 capabilities', () => {
    const missing = context(undefined);
    assert.equal(missing.uiAccess.role, 'anonymous');
    assert.equal(missing.can('admin_workspace'), false);
    assert.equal(missing.can('booking_issue'), false);
    assert.equal(missing.can('booking_create'), false);

    const r1 = context({role: 'R1', userId: 200, permissions: {
        booking_create: true,
        booking_cancel_own: true,
        booking_update_own: true
    }});
    assert.equal(r1.can('booking_create'), true);
    for (const permission of Object.keys(r2Permissions)) {
        assert.equal(r1.can(permission), false, permission);
    }
});

test('R1 first mount does not fetch admin data or create timers while R2 loads normally', async () => {
    const r1 = context({role: 'R1', userId: 200, permissions: {booking_create: true}});
    component.mounted.call(r1);
    assert.equal(r1.loaded, true);
    assert.equal(r1.loads || 0, 0);
    assert.equal(r1.bound || false, false);

    const r2 = context({role: 'R2', userId: 100, permissions: r2Permissions});
    component.mounted.call(r2);
    await Promise.resolve();
    assert.equal(r2.loads, 1);
    assert.equal(r2.bound, true);
});

test('R2 controls are conditionally absent from VDOM and carry explicit role markers', () => {
    assert.match(component.template, /v-if="can\('admin_workspace'\)"/);
    for (const [selector, permission] of [
        ['admin-board__employee-tab', 'booking_create_for_other'],
        ['admin-board__issue', 'booking_issue'],
        ['admin-board__cancel', 'booking_cancel'],
        ['admin-board__close', 'booking_close'],
        ['admin-board__unissue', 'booking_unissue'],
        ['admin-board__unclose', 'booking_unclose']
    ]) {
        const start = component.template.indexOf(selector);
        assert.ok(start >= 0, selector);
        const fragment = component.template.slice(start, start + 260);
        assert.ok(fragment.includes('data-role-required="R2"'), selector);
        assert.ok(fragment.includes("v-if=\"can('" + permission + "')\""), selector);
    }
});

test('R2 capability map retains every board operation and create-for-other', () => {
    const r2 = context({role: 'R2', userId: 100, permissions: r2Permissions});
    for (const permission of Object.keys(r2Permissions)) {
        assert.equal(r2.can(permission), true, permission);
    }
});
