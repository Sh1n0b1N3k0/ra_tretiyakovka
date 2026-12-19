'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const component = require('../../../local/components/enplus/admin.board/templates/.default/script.js').component;

function createVm() {
    const vm = {};
    Object.assign(vm, component.methods);
    Object.assign(vm, component.data.call(vm));
    vm.loadBoard = function () {
        return Promise.resolve();
    };

    return vm;
}

test('employee search uses exactly 400 ms debounce and sends production action', async function (t) {
    const originalSetTimeout = global.setTimeout;
    const originalClearTimeout = global.clearTimeout;
    let scheduled;
    t.after(function () {
        global.setTimeout = originalSetTimeout;
        global.clearTimeout = originalClearTimeout;
    });
    global.setTimeout = function (callback, delay) {
        scheduled = {callback, delay};
        return 1;
    };
    global.clearTimeout = function () {};
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return Promise.resolve({data: {items: [{id: 200, label: 'Тест Иванов', name: 'Тест Иванов'}]}});
    }}};
    const vm = createVm();
    vm.employeeQuery = 'Тест';

    vm.onEmployeeQueryInput();
    assert.equal(scheduled.delay, 400);
    assert.equal(calls.length, 0);
    scheduled.callback();
    await Promise.resolve();
    await Promise.resolve();
    assert.equal(calls[0].action, 'enplus:booking.UserController.search');
    assert.deepEqual(calls[0].options.data, {q: 'Тест'});
    assert.equal(vm.employeeResults.length, 1);
});

test('timeout and 5xx enable manual fallback but empty results and 403 do not', async function () {
    const vm = createVm();
    assert.equal(vm.isEmployeeSearchUnavailable({timeout: true}), true);
    assert.equal(vm.isEmployeeSearchUnavailable({status: 500}), true);
    assert.equal(vm.isEmployeeSearchUnavailable({xhr: {status: 503}}), true);
    assert.equal(vm.isEmployeeSearchUnavailable({status: 403}), false);

    global.BX = {ajax: {runAction: function () {
        return Promise.reject({status: 503, errors: [{message: 'Org unavailable'}]});
    }}};
    await vm.searchEmployees('Несуществующий Пользователь');
    assert.equal(vm.employeeFallback, true);

    global.BX = {ajax: {runAction: function () {
        return Promise.resolve({data: {items: []}});
    }}};
    vm.employeeFallback = false;
    await vm.searchEmployees('Несуществующий Пользователь');
    assert.equal(vm.employeeSearchState, 'empty');
    assert.equal(vm.employeeFallback, false);
});

test('selected employee is submitted as numeric owner_id with distinct initiator context', async function () {
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return Promise.resolve({data: {bookingId: 777}});
    }}};
    const vm = createVm();
    vm.selectEmployee({id: 200, name: 'Тест Иванов', label: 'Тест Иванов (owner@example.com)'});
    vm.employeeDateFrom = '2026-12-17';
    vm.employeeDateTo = '2026-12-18';
    vm.employeeCardQty = 4;

    await vm.createForEmployee();
    assert.equal(calls[0].action, 'enplus:booking.BookingController.create');
    assert.equal(calls[0].options.data.owner_id, 200);
    assert.equal(calls[0].options.data.card_qty, 4);
    assert.equal(vm.employeeCreateState, 'success');
});

test('template exposes autocomplete, manual fallback and distinct owner/initiator labels', function () {
    assert.match(component.template, /Забронировать за сотрудника/);
    assert.match(component.template, /admin-board__employee-results/);
    assert.match(component.template, /admin-board__manual-name/);
    assert.match(component.template, /admin-board__manual-email/);
    assert.match(component.template, /Владелец:/);
    assert.match(component.template, /Инициатор:/);
});
