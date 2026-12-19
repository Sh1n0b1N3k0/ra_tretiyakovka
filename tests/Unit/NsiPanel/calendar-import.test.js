'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');

const component = require(path.resolve(
    __dirname,
    '../../../local/components/enplus/nsi.panel/templates/.default/script.js'
)).component;

class MockFormData {
    constructor() {
        this.values = [];
    }

    append(name, value) {
        this.values.push([name, value]);
    }

    get(name) {
        const entry = this.values.find(item => item[0] === name);
        return entry ? entry[1] : null;
    }
}

class MockXHR {
    static instances = [];

    constructor() {
        this.upload = {};
        this.headers = {};
        MockXHR.instances.push(this);
    }

    open(method, url) {
        this.method = method;
        this.url = url;
    }

    setRequestHeader(name, value) {
        this.headers[name] = value;
    }

    send(formData) {
        this.formData = formData;
    }

    abort() {
        if (this.onabort) {
            this.onabort();
        }
    }

    respond(status, payload) {
        this.status = status;
        this.response = payload;
        this.responseText = JSON.stringify(payload);
        this.onload();
    }
}

function flush() {
    return new Promise(resolve => setImmediate(resolve));
}

function createContext(initialClosedDates = []) {
    const value = {
        initialItems: [],
        initialClosedDates,
        $refs: {calendarFileInput: {value: '', click() {}}},
        ...component.methods
    };
    Object.assign(value, component.data.call(value));
    Object.defineProperty(value, 'canApplyCalendar', {
        get() {
            return component.computed.canApplyCalendar.call(value);
        }
    });
    Object.defineProperty(value, 'calendarPreviewRows', {
        get() {
            return component.computed.calendarPreviewRows.call(value);
        }
    });

    return value;
}

function file(name = 'calendar.xml') {
    return {name};
}

function previewData() {
    return {
        dates: ['2027-01-08', '2027-01-01', '2027-01-02', '2027-01-03', '2027-01-07'],
        new_dates: ['2027-01-01', '2027-01-07', '2027-01-08'],
        existing_dates: ['2027-01-02', '2027-01-03'],
        found: 5,
        total: 5,
        new: 3,
        existing: 2,
        added: 0,
        applied: false
    };
}

function resetMocks() {
    MockXHR.instances = [];
    global.FormData = MockFormData;
    global.XMLHttpRequest = MockXHR;
    global.localStorage = {length: 0, key: () => null, removeItem() {}};
    global.BX = {bitrix_sessid: () => 'test-sessid'};
}

test('drop accepts XML and sends multipart preview without writing closed dates', async () => {
    resetMocks();
    const value = createContext();
    let prevented = false;
    value.onCalendarDragOver({preventDefault() { prevented = true; }});
    assert.equal(value.calendarDragActive, true);

    value.onCalendarDrop({
        preventDefault() {},
        dataTransfer: {files: [file()]}
    });
    await flush();

    assert.equal(prevented, true);
    assert.equal(value.calendarDragActive, false);
    assert.equal(MockXHR.instances.length, 1);
    assert.equal(MockXHR.instances[0].method, 'POST');
    assert.match(MockXHR.instances[0].url, /action=enplus:booking\.NsiController\.calendarUpload/);
    assert.equal(MockXHR.instances[0].formData.get('apply'), '0');
    assert.equal(MockXHR.instances[0].formData.get('sessid'), 'test-sessid');
    assert.equal(MockXHR.instances[0].formData.get('file').name, 'calendar.xml');
    assert.equal(value.canApplyCalendar, false);
    assert.equal(value.closedDates.length, 0);

    MockXHR.instances[0].respond(200, {status: 'success', data: previewData()});
    await flush();

    assert.equal(value.calendarUploadState, 'preview');
    assert.equal(value.canApplyCalendar, true);
    assert.equal(value.closedDates.length, 0, 'Preview must not write closed dates');
});

test('file input selection uses the same server preview request', async () => {
    resetMocks();
    const value = createContext();
    value.onCalendarFileChange({target: {files: [file('selected.ics')]}});
    await flush();

    assert.equal(MockXHR.instances.length, 1);
    assert.equal(MockXHR.instances[0].formData.get('file').name, 'selected.ics');
    assert.equal(MockXHR.instances[0].formData.get('apply'), '0');
});

test('JSON and ICS extensions are accepted and TXT is rejected before upload', async () => {
    resetMocks();

    for (const name of ['calendar.json', 'calendar.ics']) {
        const value = createContext();
        value.selectCalendarFile(file(name));
        await flush();
        assert.equal(value.calendarUploadState, 'uploading');
    }

    assert.equal(MockXHR.instances.length, 2);
    const value = createContext();
    value.selectCalendarFile(file('calendar.txt'));
    assert.equal(value.calendarUploadState, 'error');
    assert.equal(value.calendarError, 'Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal');
    assert.equal(value.canApplyCalendar, false);
    assert.equal(MockXHR.instances.length, 2);
});

test('upload progress is rendered as a number and preview separates new and existing dates', async () => {
    resetMocks();
    const value = createContext();
    value.selectCalendarFile(file());
    const request = MockXHR.instances[0];
    request.upload.onprogress({lengthComputable: true, loaded: 40, total: 100});
    assert.equal(value.calendarUploadProgress, 40);
    assert.equal(value.canApplyCalendar, false);

    request.respond(200, {status: 'success', data: previewData()});
    await flush();

    assert.deepEqual(value.calendarPreviewRows.map(row => row.date), [
        '2027-01-01', '2027-01-02', '2027-01-03', '2027-01-07', '2027-01-08'
    ]);
    assert.equal(value.calendarPreviewRows.filter(row => row.isNew).length, 3);
    assert.equal(value.calendarPreviewRows.filter(row => !row.isNew).length, 2);
    assert.equal(value.calendarPreview.new, 3);
    assert.equal(value.calendarPreview.existing, 2);
});

test('cancel after preview leaves closed dates untouched and sends no apply request', async () => {
    resetMocks();
    const value = createContext([{id: 1, date: '2027-01-02', display_date: '02.01.2027'}]);
    value.selectCalendarFile(file());
    MockXHR.instances[0].respond(200, {status: 'success', data: previewData()});
    await flush();

    value.cancelCalendarImport();

    assert.equal(value.calendarUploadState, 'idle');
    assert.equal(value.calendarFile, null);
    assert.equal(value.calendarPreview, null);
    assert.equal(value.closedDates.length, 1);
    assert.equal(MockXHR.instances.length, 1);
});

test('cancel during upload ignores the aborted promise and keeps state clean', async () => {
    resetMocks();
    const value = createContext();
    value.selectCalendarFile(file());
    value.cancelCalendarImport();
    await flush();

    assert.equal(value.calendarUploadState, 'idle');
    assert.equal(value.calendarError, '');
    assert.equal(value.calendarPreview, null);
    assert.equal(value.closedDates.length, 0);
});

test('apply updates closed dates without reload and repeated apply adds no duplicates', async () => {
    resetMocks();
    const value = createContext([
        {id: 1, date: '2027-01-02', display_date: '02.01.2027', source: 'manual'},
        {id: 2, date: '2027-01-03', display_date: '03.01.2027', source: 'manual'}
    ]);
    value.selectCalendarFile(file());
    MockXHR.instances[0].respond(200, {status: 'success', data: previewData()});
    await flush();
    assert.equal(value.closedDates.length, 2);

    const applying = value.applyCalendarImport();
    const applyRequest = MockXHR.instances[1];
    assert.equal(applyRequest.formData.get('apply'), '1');
    assert.equal(value.canApplyCalendar, false);
    applyRequest.upload.onprogress({lengthComputable: true, loaded: 1, total: 2});
    assert.equal(value.calendarUploadProgress, 50);

    applyRequest.respond(200, {status: 'success', data: {...previewData(), added: 3, applied: true}});
    await applying;

    assert.equal(value.closedDates.length, 5);
    assert.equal(value.closedDates.filter(item => item.source === 'manual').length, 2);
    assert.equal(value.closedDates.filter(item => item.source === 'import').length, 3);
    assert.match(value.calendarSuccess, /3/);
    assert.equal(value.canApplyCalendar, true);

    const repeating = value.applyCalendarImport();
    const repeatRequest = MockXHR.instances[2];
    repeatRequest.respond(200, {status: 'success', data: {
        ...previewData(),
        new_dates: [],
        existing_dates: previewData().dates,
        new: 0,
        existing: 5,
        added: 0,
        applied: false
    }});
    await repeating;

    assert.equal(value.closedDates.length, 5);
    assert.equal(new Set(value.closedDates.map(item => item.date)).size, 5);
    assert.match(value.calendarSuccess, /Новых дат нет/);
});

test('preview errors leave dates unchanged and disable Apply', async () => {
    resetMocks();
    const value = createContext();
    value.selectCalendarFile(file('broken.xml'));
    MockXHR.instances[0].respond(200, {status: 'error', errors: [{message: 'Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal'}]});
    await flush();

    assert.equal(value.calendarUploadState, 'error');
    assert.equal(value.calendarPreview, null);
    assert.equal(value.canApplyCalendar, false);
    assert.equal(value.closedDates.length, 0);
    assert.match(value.calendarError, /Неподдерживаемый формат/);
});

test('apply errors preserve preview for retry and do not partially update the list', async () => {
    resetMocks();
    const value = createContext();
    value.selectCalendarFile(file());
    MockXHR.instances[0].respond(200, {status: 'success', data: previewData()});
    await flush();

    value.applyCalendarImport();
    MockXHR.instances[1].respond(500, {status: 'error', errors: [{message: 'APPLY_FAILED'}]});
    await flush();

    assert.equal(value.calendarUploadState, 'preview');
    assert.equal(value.calendarError, 'APPLY_FAILED');
    assert.equal(value.canApplyCalendar, true);
    assert.equal(value.closedDates.length, 0);
});

test('template binds dropzone, progress, disabled Apply and Cancel', () => {
    assert.match(component.template, /@dragover="onCalendarDragOver"/);
    assert.match(component.template, /@drop="onCalendarDrop"/);
    assert.match(component.template, /accept="\.xml,\.json,\.ics/);
    assert.match(component.template, /role="progressbar"/);
    assert.match(component.template, /:disabled="!canApplyCalendar"/);
    assert.match(component.template, /@click="applyCalendarImport"/);
    assert.match(component.template, /@click="cancelCalendarImport"/);
});
