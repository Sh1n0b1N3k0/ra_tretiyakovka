'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const scriptPath = path.resolve(
    __dirname,
    '../../../local/components/enplus/nsi.panel/templates/.default/script.js'
);
const component = require(scriptPath).component;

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

test('add validates, trims and lowercases; duplicates are rejected and remove edits only the draft list', function () {
    const vm = createVm({vk_emails: '["old@example.test"]'});
    assert.deepEqual(vm.vkEmails, ['old@example.test']);
    assert.deepEqual(vm.savedVkEmails, ['old@example.test']);

    vm.newVkEmail = ' First@Example.Test ';
    vm.addVkEmail();
    assert.deepEqual(vm.vkEmails, ['old@example.test', 'first@example.test']);
    assert.equal(vm.newVkEmail, '');
    assert.deepEqual(vm.savedVkEmails, ['old@example.test']);

    vm.newVkEmail = 'FIRST@example.test';
    vm.addVkEmail();
    assert.equal(vm.vkEmails.length, 2);
    assert.match(vm.vkEmailMessage, /уже/);

    vm.newVkEmail = 'not-an-email';
    vm.addVkEmail();
    assert.equal(vm.vkEmails.length, 2);
    assert.equal(vm.vkEmailState, 'error');
    assert.match(vm.vkEmailMessage, /корректный/);

    vm.removeVkEmail('old@example.test');
    assert.deepEqual(vm.vkEmails, ['first@example.test']);
    assert.deepEqual(vm.savedVkEmails, ['old@example.test']);
});

test('save uses production vkemail.update with pending, canonical success and anti-double', async function () {
    const request = deferred();
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return request.promise;
    }}};
    const vm = createVm({vk_emails: ['old@example.test']});
    vm.newVkEmail = 'Second@Example.Test';
    vm.addVkEmail();
    vm.removeVkEmail('old@example.test');
    vm.newVkEmail = 'first@example.test';
    vm.addVkEmail();

    const pending = vm.saveVkEmails();
    assert.equal(vm.vkEmailState, 'saving');
    assert.equal(vm.vkEmailBusy, true);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].action, 'enplus:booking.NsiController.vkemailUpdate');
    assert.deepEqual(calls[0].options.data, {
        emails: ['second@example.test', 'first@example.test']
    });
    assert.equal(vm.saveVkEmails(), undefined);
    assert.equal(calls.length, 1);

    request.resolve({data: {emails: ['second@example.test', 'first@example.test']}});
    await pending;
    assert.equal(vm.vkEmailState, 'saved');
    assert.equal(vm.vkEmailBusy, false);
    assert.deepEqual(vm.vkEmails, ['second@example.test', 'first@example.test']);
    assert.deepEqual(vm.savedVkEmails, ['second@example.test', 'first@example.test']);
    assert.match(vm.vkEmailMessage, /сохранён/i);
});

test('server errors keep the attempted list editable and preserve the last saved snapshot for retry', async function () {
    global.BX = {ajax: {runAction: function () {
        return Promise.reject({errors: [{message: 'INVALID_VK_EMAILS'}]});
    }}};
    const vm = createVm({vk_emails: ['old@example.test']});
    vm.newVkEmail = 'new@example.test';
    vm.addVkEmail();

    await vm.saveVkEmails();
    assert.equal(vm.vkEmailState, 'error');
    assert.equal(vm.vkEmailMessage, 'INVALID_VK_EMAILS');
    assert.equal(vm.vkEmailBusy, false);
    assert.deepEqual(vm.vkEmails, ['old@example.test', 'new@example.test']);
    assert.deepEqual(vm.savedVkEmails, ['old@example.test']);

    global.BX = {ajax: {runAction: function (action, options) {
        assert.equal(action, 'enplus:booking.NsiController.vkemailUpdate');
        return Promise.resolve({data: {emails: options.data.emails}});
    }}};
    await vm.saveVkEmails();
    assert.equal(vm.vkEmailState, 'saved');
    assert.deepEqual(vm.savedVkEmails, ['old@example.test', 'new@example.test']);
});

test('template exposes accessible add/remove list and empty state without textarea duplication or v-html', function () {
    assert.match(component.template, /Группа уведомлений/);
    assert.match(component.template, /v-for="email in vkEmails"/);
    assert.match(component.template, /removeVkEmail\(email\)/);
    assert.match(component.template, /addVkEmail/);
    assert.match(component.template, /Адреса не добавлены/);
    assert.match(component.template, /vkEmailMessage/);
    assert.doesNotMatch(component.template, /textarea/);
    assert.doesNotMatch(component.template, /v-html/);
    assert.ok(fs.readFileSync(scriptPath, 'utf8').includes('enplus:booking.NsiController.vkemailUpdate'));
});
