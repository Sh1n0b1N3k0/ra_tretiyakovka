'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const component = require('../../../local/components/enplus/nsi.panel/templates/default/script.js').component;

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

test('VK email editor trims and deduplicates through existing settings update with pending and saved states', async function () {
    const request = deferred();
    const calls = [];
    global.BX = {ajax: {runAction: function (action, options) {
        calls.push({action, options});
        return request.promise;
    }}};
    const vm = createVm({vk_emails: '["old@example.test"]'});
    assert.equal(vm.vkEmails, 'old@example.test');
    vm.vkEmails = ' First@Example.Test \nsecond@example.test;FIRST@example.test';

    const pending = vm.saveVkEmails();
    assert.equal(vm.vkEmailState, 'saving');
    assert.equal(vm.vkEmailBusy, true);
    assert.equal(calls[0].action, 'enplus:nsi.settings.update');
    assert.deepEqual(calls[0].options.data.settings, {
        vk_emails: ['first@example.test', 'second@example.test']
    });

    request.resolve({data: {vk_emails: '["first@example.test","second@example.test"]'}});
    await pending;
    assert.equal(vm.vkEmailState, 'saved');
    assert.equal(vm.vkEmailBusy, false);
    assert.equal(vm.savedVkEmails, 'first@example.test\nsecond@example.test');
    assert.match(vm.vkEmailMessage, /сохранён/i);
});

test('invalid VK emails are rejected locally and server errors remain editable and readable', async function () {
    let calls = 0;
    global.BX = {ajax: {runAction: function () {
        calls++;
        return Promise.reject({errors: [{message: 'INVALID_VK_EMAILS'}]});
    }}};
    const vm = createVm();
    vm.vkEmails = 'not-an-email';
    await vm.saveVkEmails();
    assert.equal(calls, 0);
    assert.equal(vm.vkEmailState, 'error');
    assert.match(vm.vkEmailMessage, /корректные/i);

    vm.vkEmails = 'valid@example.test';
    await vm.saveVkEmails();
    assert.equal(calls, 1);
    assert.equal(vm.vkEmailState, 'error');
    assert.equal(vm.vkEmailMessage, 'INVALID_VK_EMAILS');
    assert.equal(vm.vkEmailBusy, false);
    assert.equal(vm.vkEmails, 'valid@example.test');
});

test('template exposes a simple safe textarea editor without task-131 special action or v-html', function () {
    assert.match(component.template, /Группа уведомлений/);
    assert.match(component.template, /textarea/);
    assert.match(component.template, /v-model="vkEmails"/);
    assert.match(component.template, /saveVkEmails/);
    assert.match(component.template, /vkEmailMessage/);
    assert.doesNotMatch(component.template, /v-html/);
    assert.doesNotMatch(component.template, /vkemail\.update/);
});
