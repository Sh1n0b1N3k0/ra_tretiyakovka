'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const component = require('../../../local/components/enplus/nsi.panel/templates/.default/script.js').component;

function createVm(settings) {
    const vm = {
        initialItems: [],
        initialClosedDates: [],
        initialSettings: settings || {}
    };
    Object.assign(vm, component.methods);
    Object.assign(vm, component.data.call(vm));

    return vm;
}

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise(function (res, rej) {
        resolve = res;
        reject = rej;
    });

    return {promise, resolve, reject};
}

test('backup email save sends settings update and exposes pending/success states', async function () {
    const request = deferred();
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return request.promise;
    }}};
    const vm = createVm({backup_email: ''});
    vm.backupEmail = 'admin@example.com';

    const pending = vm.saveBackupEmail();
    assert.equal(vm.emailState, 'saving');
    assert.equal(vm.emailBusy, true);
    assert.equal(calls[0].action, 'enplus:booking.NsiController.settingsUpdate');
    assert.deepEqual(calls[0].options.data.settings, {backup_email: 'admin@example.com'});

    request.resolve({data: {backup_email: 'admin@example.com'}});
    await pending;
    assert.equal(vm.emailState, 'saved');
    assert.equal(vm.savedBackupEmail, 'admin@example.com');
    assert.equal(vm.emailBusy, false);
    assert.match(vm.emailMessage, /сохранён/i);
});

test('invalid backup email is rejected without AJAX', function () {
    let called = false;
    global.BX = {ajax: {runAction: function () {
        called = true;
    }}};
    const vm = createVm();
    vm.backupEmail = 'not-an-email';

    vm.saveBackupEmail();
    assert.equal(called, false);
    assert.equal(vm.emailState, 'error');
    assert.match(vm.emailMessage, /корректный/i);
});

test('test email action reports queued success', async function () {
    const request = deferred();
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return request.promise;
    }}};
    const vm = createVm({backup_email: 'admin@example.com'});

    const pending = vm.sendTestEmail();
    assert.equal(vm.emailState, 'sending');
    assert.equal(calls[0].action, 'enplus:booking.NsiController.testEmail');
    request.resolve({data: {message: 'Тестовое письмо поставлено в очередь'}});
    await pending;
    assert.equal(vm.emailState, 'success');
    assert.equal(vm.emailBusy, false);
    assert.match(vm.emailMessage, /очередь/i);
});

test('test email requires saved unchanged address', function () {
    let calls = 0;
    global.BX = {ajax: {runAction: function () {
        calls++;
    }}};
    const empty = createVm({backup_email: ''});
    empty.sendTestEmail();
    assert.equal(empty.emailState, 'error');
    assert.equal(calls, 0);

    const dirty = createVm({backup_email: 'admin@example.com'});
    dirty.backupEmail = 'other@example.com';
    dirty.sendTestEmail();
    assert.equal(dirty.emailState, 'error');
    assert.match(dirty.emailMessage, /Сохраните/);
    assert.equal(calls, 0);
});

test('transport failure exposes a readable error state', async function () {
    global.BX = {ajax: {runAction: function () {
        return Promise.reject({errors: [{message: 'SMTP unavailable'}]});
    }}};
    const vm = createVm({backup_email: 'admin@example.com'});

    await vm.sendTestEmail();
    assert.equal(vm.emailState, 'error');
    assert.equal(vm.emailBusy, false);
    assert.equal(vm.emailMessage, 'SMTP unavailable');
});

test('archive days saves through NSI settings and rejects negative/non-numeric values', async function () {
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return Promise.resolve({data: {archive_days: 3}});
    }}};
    const vm = createVm({archive_days: 7});
    vm.archiveDays = '3';

    await vm.saveArchiveDays();
    assert.equal(calls[0].action, 'enplus:booking.NsiController.settingsUpdate');
    assert.deepEqual(calls[0].options.data.settings, {archive_days: 3});
    assert.equal(vm.archiveState, 'saved');
    assert.equal(vm.savedArchiveDays, '3');

    vm.archiveDays = '-1';
    await vm.saveArchiveDays();
    assert.equal(vm.archiveState, 'error');
    assert.equal(calls.length, 1);
});

test('template exposes backup email controls and test mailing button', function () {
    assert.match(component.template, /Резервный email администратора/);
    assert.match(component.template, /Тестовая рассылка/);
    assert.match(component.template, /saveBackupEmail/);
    assert.match(component.template, /sendTestEmail/);
    assert.match(component.template, /nsi-panel__backup-email-status/);
    assert.match(component.template, /nsi-panel__archive-days/);
    assert.match(component.template, /saveArchiveDays/);
});
