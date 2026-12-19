'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const component = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/eventlog/templates/.default/script.js'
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
    Object.defineProperty(value, 'pageCount', {
        get: () => component.computed.pageCount.call(value)
    });
    Object.defineProperty(value, 'paginationPages', {
        get: () => component.computed.paginationPages.call(value)
    });
    return value;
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

function event(id = 1) {
    return {
        id,
        timestamp: '2026-12-17T08:30:00+03:00',
        operation: 'restore',
        entity_type: 'booking',
        entity_id: 12,
        actor_id: 100,
        actor_role: 'R2',
        old_data: {STATUS: 'archived'},
        new_data: {STATUS: 'new'}
    };
}

test('MSK formatting is timezone-independent and actor, role, operation and entity labels are readable', () => {
    const previousTz = process.env.TZ;
    process.env.TZ = 'America/New_York';
    try {
        const value = context();
        assert.equal(value.formatTimestamp('2026-12-17T08:30:00+03:00'), '17.12.2026 08:30:00');
        assert.equal(value.formatTimestamp('2026-12-16T20:59:59Z'), '16.12.2026 23:59:59');
        assert.equal(value.formatTimestamp(''), '—');
        assert.equal(value.actorLabel({actor_id: 0}), 'Система');
        assert.equal(value.actorLabel({actor_id: 100}), '#100');
        assert.equal(value.roleLabel('R2'), 'Администратор (R2)');
        assert.equal(value.roleLabel('system'), 'Система');
        assert.equal(value.operationLabel('stock_edit'), 'Изменение остатков');
        assert.equal(value.entityLabel({entity_type: 'booking', entity_id: 12}), 'Бронь #12');
        assert.equal(value.entityLabel({entity_type: 'stock', entity_id: 20}), 'Остаток #20');
    } finally {
        if (previousTz === undefined) {
            delete process.env.TZ;
        } else {
            process.env.TZ = previousTz;
        }
    }
});

test('JSON rendering recursively redacts secrets and uses Vue text interpolation, never v-html', () => {
    const value = context();
    const formatted = value.formatJson({
        STATUS: 'new',
        password: 'plain-secret',
        nested: {api_token: 'token-secret', Authorization: 'bearer-secret'},
        safe: '<img src=x onerror=alert(1)>'
    });

    assert.ok(!formatted.includes('plain-secret'));
    assert.ok(!formatted.includes('token-secret'));
    assert.ok(!formatted.includes('bearer-secret'));
    assert.equal((formatted.match(/\[redacted\]/g) || []).length, 3);
    assert.ok(formatted.includes('<img src=x onerror=alert(1)>'));
    assert.equal(value.formatJson(null), '—');
    assert.equal(value.formatJson('[redacted]'), '[redacted]');
    assert.equal(component.template.includes('v-html'), false);
    assert.match(component.template, /\{\{ formatJson\(item.old_data\) \}\}/);
    assert.match(component.template, /\{\{ formatJson\(item.new_data\) \}\}/);
});

test('initial load uses production eventlog.list with pagination and blocks duplicate requests', async () => {
    const requests = requestsMock();
    const value = context();
    const pending = value.loadEvents(1);

    assert.equal(requests.length, 1);
    assert.equal(requests[0].action, 'enplus:booking.EventLogController.list');
    assert.deepEqual(requests[0].options, {data: {filters: {}, page: 1, limit: 20}});
    assert.equal(value.loading, true);
    assert.equal(value.loadEvents(2), undefined);
    assert.equal(requests.length, 1);

    requests[0].resolve({data: {items: [event()], total: 45, page: 1, limit: 20}});
    await pending;
    assert.equal(value.loaded, true);
    assert.equal(value.loading, false);
    assert.equal(value.items.length, 1);
    assert.equal(value.total, 45);
    assert.equal(value.pageCount, 3);
});

test('apply sends all compact filters without reload and always returns to page one', async () => {
    const requests = requestsMock();
    const value = context();
    value.page = 3;
    value.filters = {
        operation: 'issue',
        entity_type: 'booking',
        entity_id: '10',
        date_from: '2026-12-16',
        date_to: '2026-12-17'
    };

    const pending = value.applyFilters();
    assert.deepEqual(requests[0].options.data, {
        filters: {
            operation: 'issue',
            entity_type: 'booking',
            entity_id: '10',
            date_from: '2026-12-16',
            date_to: '2026-12-17'
        },
        page: 1,
        limit: 20
    });
    requests[0].resolve({data: {items: [event()], total: 1, page: 1, limit: 20}});
    await pending;
    assert.equal(value.page, 1);
    assert.equal(value.total, 1);
    assert.equal(value.pageCount, 1);
});

test('reset clears filters and renders an authoritative empty state with zero total', async () => {
    const requests = requestsMock();
    const value = context();
    value.filters.operation = 'close';
    value.filters.entity_id = '12';
    value.loaded = true;

    const pending = value.resetFilters();
    assert.deepEqual(value.filters, {operation: '', entity_type: '', entity_id: '', date_from: '', date_to: ''});
    assert.deepEqual(requests[0].options.data.filters, {});
    requests[0].resolve({data: {items: [], total: 0, page: 1, limit: 20}});
    await pending;

    assert.equal(value.items.length, 0);
    assert.equal(value.total, 0);
    assert.equal(value.pageCount, 0);
    assert.deepEqual(value.paginationPages, []);
    assert.match(component.template, /События не найдены/);
});

test('page numbers, previous and next request valid pages and respect total boundaries', async () => {
    const requests = requestsMock();
    const value = context();
    value.items = [event()];
    value.total = 45;
    value.page = 1;
    value.loaded = true;
    assert.deepEqual(value.paginationPages, [1, 2, 3]);
    assert.equal(value.goToPage(0), undefined);
    assert.equal(value.goToPage(4), undefined);
    assert.equal(requests.length, 0);

    const second = value.goToPage(2);
    assert.equal(requests[0].options.data.page, 2);
    requests[0].resolve({data: {items: [event(2)], total: 45, page: 2, limit: 20}});
    await second;
    assert.equal(value.page, 2);
    assert.equal(value.goToPage(2), undefined);

    const third = value.goToPage(value.page + 1);
    requests[1].resolve({data: {items: [event(3)], total: 45, page: 3, limit: 20}});
    await third;
    assert.equal(value.page, 3);
    assert.equal(value.goToPage(4), undefined);

    const previous = value.goToPage(value.page - 1);
    assert.equal(requests[2].options.data.page, 2);
    requests[2].resolve({data: {items: [event(2)], total: 45, page: 2, limit: 20}});
    await previous;
    assert.equal(value.page, 2);
});

test('API errors clear stale rows, expose alert/retry and never show a misleading empty state', async () => {
    const requests = requestsMock();
    const value = context();
    value.items = [event()];
    value.total = 1;
    value.loaded = true;

    const pending = value.loadEvents(1);
    requests[0].reject({errors: [{message: 'ACCESS_DENIED'}]});
    await pending;

    assert.equal(value.error, 'ACCESS_DENIED');
    assert.equal(value.loading, false);
    assert.deepEqual(value.items, []);
    assert.equal(value.total, 0);
    assert.match(component.template, /class="[^"]*eventlog__error[^"]*" role="alert"/);
    assert.match(component.template, /eventlog__retry/);
    assert.match(component.template, /!error && items.length === 0/);
});

test('invalid entity ids and reversed date ranges fail locally without an API request', () => {
    const requests = requestsMock();
    const value = context();
    value.filters.entity_id = '0';
    assert.equal(value.applyFilters(), undefined);
    assert.equal(value.error, 'ID объекта должен быть положительным целым числом');

    value.filters.entity_id = '';
    value.filters.date_from = '2026-12-17';
    value.filters.date_to = '2026-12-16';
    value.error = '';
    assert.equal(value.applyFilters(), undefined);
    assert.equal(value.error, 'Дата начала не может быть позже даты окончания');
    assert.equal(requests.length, 0);
});
