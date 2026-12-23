'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const scriptPath = path.resolve(
    __dirname,
    '../../../local/components/enplus/booking.form/templates/.default/script.js'
);
const api = require(scriptPath);
const component = api.component;

function entries() {
    return [
        {date: '2026-12-21', weekday: 'Пн', available: 6, status: 'available'},
        {date: '2026-12-22', weekday: 'Вт', available: 5, status: 'available'},
        {date: '2026-12-23', weekday: 'Ср', available: 0, status: 'closed', reason: 'V04'},
        {date: '2026-12-24', weekday: 'Чт', available: 2, status: 'insufficient', reason: 'V03'},
        {date: '2026-12-25', weekday: 'Пт', available: 4, status: 'available'},
        {date: '2026-12-26', weekday: 'Сб', available: 0, status: 'closed', reason: 'V02'},
        {date: '2026-12-27', weekday: 'Вс', available: 0, status: 'closed', reason: 'V02'},
        {date: '2026-12-28', weekday: 'Пн', available: 8, status: 'available'}
    ];
}

function config(overrides = {}) {
    return {
        qty: 3,
        maxQuantity: 6,
        dates: entries(),
        returnDatePreview: '2026-12-22',
        debounceDelay: 300,
        ...overrides
    };
}

function createContext(overrides = {}) {
    const context = {
        initialConfig: config(),
        ...component.methods
    };
    Object.assign(context, component.data.call(context), overrides);

    return context;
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

function wait(milliseconds) {
    return new Promise((resolve) => setTimeout(resolve, milliseconds));
}

function input(context, value) {
    component.methods.onQtyInput.call(context, {target: {value: String(value)}});
}

test('initial configuration maps all eight cells and preserves stock and closed states', () => {
    const context = createContext();

    assert.equal(api.DEFAULT_DEBOUNCE_DELAY, 300);
    assert.equal(context.dates.length, 8);
    assert.equal(context.dates[0].displayDate, '21.12.2026');
    assert.equal(context.dates[0].available, 6);
    assert.equal(context.dates[2].status, 'closed');
    assert.equal(context.dates[2].available, 0);
    assert.equal(context.maxQuantity, 6);
});

test('quantity recolors the entire matrix immediately and sends only the trailing request after 300 ms', async () => {
    const request = deferred();
    const calls = [];
    global.BX = {
        ajax: {
            runAction: (action, options) => {
                calls.push({action, options});
                return request.promise;
            }
        }
    };
    const context = createContext();

    input(context, 6);

    assert.equal(context.dates[0].status, 'available');
    assert.equal(context.dates[1].status, 'insufficient');
    assert.equal(context.dates[2].status, 'closed');
    assert.equal(context.dates[4].status, 'insufficient');
    assert.equal(context.dates[7].status, 'available');
    assert.equal(calls.length, 0);

    input(context, 3);
    input(context, 2);
    assert.equal(context.dates[1].status, 'available');
    assert.equal(context.dates[3].status, 'available');
    assert.equal(context.dates[4].status, 'available');
    assert.equal(calls.length, 0);

    await wait(320);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].action, 'enplus:booking.AvailabilityController.get');
    assert.deepEqual(calls[0].options, {data: {qty: 2}});

    request.resolve({data: {dates: entries(), return_date_preview: '2026-12-23'}});
    await wait(0);
    assert.equal(context.loading, false);
    assert.equal(context.returnDatePreview, '2026-12-23');
});

test('visual recalculation stays below the 300 ms UI budget in the Node benchmark', () => {
    const context = createContext();
    const samples = [];

    for (let quantity = 1; quantity <= 6; quantity++) {
        context.qty = quantity;
        const started = performance.now();
        context.recalculateLocal();
        samples.push(performance.now() - started);
    }

    const maximum = Math.max(...samples);
    assert.ok(maximum < 300, `visual recalculation took ${maximum} ms`);
});

test('invalid quantities do not call AJAX and expose the configured maximum', async () => {
    let calls = 0;
    global.BX = {ajax: {runAction: () => { calls++; }}};
    const context = createContext();

    for (const value of ['', 0, 7, '2.5', 'abc']) {
        input(context, value);
        assert.match(context.validationError, /от 1 до 6/);
    }

    await wait(310);
    assert.equal(calls, 0);
});

test('AJAX success replaces every cell with authoritative server data', async () => {
    const request = deferred();
    global.BX = {ajax: {runAction: () => request.promise}};
    const context = createContext();

    const loading = context.loadAvailability(6, context.requestId);
    assert.equal(context.loading, true);

    const responseDates = entries().map((entry) => ({
        ...entry,
        available: entry.status === 'closed' ? 0 : 8,
        status: entry.status === 'closed' ? 'closed' : 'available'
    }));
    request.resolve({data: {dates: responseDates, return_date_preview: '2026-12-29'}});
    await loading;

    assert.equal(context.dates.length, 8);
    assert.equal(context.dates[3].available, 8);
    assert.equal(context.dates[3].status, 'available');
    assert.equal(context.dates[2].status, 'closed');
    assert.equal(context.returnDatePreview, '2026-12-29');
    assert.equal(context.loading, false);
});

test('stale AJAX responses cannot overwrite the latest quantity state', async () => {
    const first = deferred();
    const second = deferred();
    const requests = [first, second];
    global.BX = {ajax: {runAction: () => requests.shift().promise}};
    const context = createContext({requestId: 2});

    const firstLoading = context.loadAvailability(2, 1);
    const secondLoading = context.loadAvailability(6, 2);
    const staleDates = entries().map((entry) => ({...entry, available: 99}));
    first.resolve({data: {dates: staleDates, return_date_preview: 'stale'}});
    await firstLoading;
    assert.notEqual(context.dates[0].available, 99);

    second.resolve({data: {dates: entries(), return_date_preview: 'latest'}});
    await secondLoading;
    assert.equal(context.returnDatePreview, 'latest');
});

test('AJAX errors keep the optimistic matrix and expose a visible error', async () => {
    const request = deferred();
    global.BX = {ajax: {runAction: () => request.promise}};
    const context = createContext();

    const loading = context.loadAvailability(3, context.requestId);
    request.reject({errors: [{message: 'INVALID_QTY'}]});
    await loading;

    assert.equal(context.loading, false);
    assert.equal(context.requestError, 'INVALID_QTY');
    assert.match(context.statusText(), /INVALID_QTY/);
    assert.equal(context.dates.length, 8);
});

test('two clicks select an inclusive range, support reverse order and start a new range on the third click', () => {
    const context = createContext();

    context.onCellClick(context.dates[1]);
    assert.equal(context.dateFrom, '2026-12-22');
    assert.equal(context.dateTo, '');
    assert.equal(context.isSelected(context.dates[1]), true);

    context.onCellClick(context.dates[0]);
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-22');
    assert.equal(context.isSelected(context.dates[0]), true);
    assert.equal(context.isSelected(context.dates[1]), true);

    context.onCellClick(context.dates[4]);
    assert.equal(context.dateFrom, '2026-12-25');
    assert.equal(context.dateTo, '');
});

test('closed and insufficient cells cannot be selected directly or inside a range', () => {
    const context = createContext();

    context.onCellClick(context.dates[2]);
    assert.equal(context.dateFrom, '');
    assert.match(context.selectionError, /недоступна/);

    context.onCellClick(context.dates[3]);
    assert.equal(context.dateFrom, '');

    context.onCellClick(context.dates[0]);
    assert.equal(context.commitRange('2026-12-21', '2026-12-25'), false);
    assert.equal(context.dateTo, '');
    assert.match(context.selectionError, /недоступные даты/);
});

test('mousedown, mouseover and mouseup select a valid drag range and suppress its trailing click', () => {
    const context = createContext();
    let prevented = false;

    context.startDrag(context.dates[0], {preventDefault: () => { prevented = true; }});
    context.enterDrag(context.dates[1]);
    assert.equal(context.isPreviewed(context.dates[0]), true);
    assert.equal(context.isPreviewed(context.dates[1]), true);
    context.finishDrag(context.dates[1]);

    assert.equal(prevented, true);
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-22');
    assert.equal(context.suppressClick, true);

    context.onCellClick(context.dates[1]);
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-22');
    assert.equal(context.suppressClick, false);
});

test('a drag allows closed internal dates but still rejects insufficient dates', () => {
    const context = createContext({dateFrom: '2026-12-24', dateTo: '2026-12-24'});
    context.qty = 2;
    context.recalculateLocal();

    context.startDrag(context.dates[0]);
    context.enterDrag(context.dates[4]);
    assert.deepEqual(context.previewRange, ['2026-12-21', '2026-12-25']);
    context.finishDrag();
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-25');
    assert.equal(context.closedDatesInRange().length, 1);

    context.qty = 6;
    context.recalculateLocal();
    assert.equal(context.isRangeAvailable('2026-12-21', '2026-12-25'), false);
});

test('selection is cleared when a quantity update makes any selected date unavailable', () => {
    const context = createContext({dateFrom: '2026-12-24', dateTo: '2026-12-25'});
    context.qty = 2;
    context.recalculateLocal();

    context.qty = 6;
    context.recalculateLocal();
    context.ensureSelectionAvailable();

    assert.equal(context.dateFrom, '');
    assert.equal(context.dateTo, '');
    assert.match(context.selectionError, /Выбор сброшен/);
});

test('template exposes mouse, click, disabled and accessible status bindings', () => {
    assert.match(component.template, /@click="onCellClick\(cell\.date\)"/);
    assert.match(component.template, /@mousedown="startDrag\(cell\.date, \$event\)"/);
    assert.match(component.template, /@mouseover="enterDrag\(cell\.date\)"/);
    assert.match(component.template, /@mouseup="finishDrag\(cell\.date\)"/);
    assert.match(component.template, /:disabled="!isSelectable\(cell\.date\)"/);
    assert.match(component.template, /aria-live="polite"/);
});

test('CSS defines all required colors and not-allowed unavailable cursors', () => {
    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/components/enplus/booking.form/templates/.default/layout.css'
    ), 'utf8');

    for (const className of ['available', 'insufficient', 'closed', 'selected']) {
        assert.match(css, new RegExp('\\.' + className));
    }
    assert.match(css, /cursor:\s*not-allowed/);
    assert.match(css, /\.booking-form__cell\.selected/);
});

test('two touch taps use the normal range selection and synthetic clicks do not duplicate it', () => {
    const context = createContext();
    let prevented = 0;
    const event = () => ({
        touches: [{}],
        cancelable: true,
        preventDefault: () => { prevented++; }
    });

    context.startTouch(context.dates[0], event());
    context.finishTouch(context.dates[0], event());
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '');
    assert.equal(context.suppressTouchClick, true);

    context.onCellClick(context.dates[0]);
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '');

    context.startTouch(context.dates[1], event());
    context.finishTouch(context.dates[1], event());
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-22');

    context.onCellClick(context.dates[1]);
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-22');
    assert.equal(prevented, 2);
    clearTimeout(context.touchClickTimer);
});

test('touch scrolling and touchcancel never select a date or leak a synthetic click', () => {
    const context = createContext();
    const event = {touches: [{}], cancelable: true, preventDefault: () => {}};

    context.startTouch(context.dates[0], event);
    context.moveTouch();
    context.finishTouch(context.dates[0], event);
    assert.equal(context.dateFrom, '');
    context.onCellClick(context.dates[0]);
    assert.equal(context.dateFrom, '');

    context.startTouch(context.dates[1], event);
    context.cancelTouch();
    context.finishTouch(context.dates[1], event);
    assert.equal(context.dateFrom, '');
    clearTimeout(context.touchClickTimer);
});

test('mount and destroy remove every document mouse and touch listener and clear timers', () => {
    const added = [];
    const removed = [];
    global.document = {
        addEventListener: (type, listener, options) => added.push({type, listener, options}),
        removeEventListener: (type, listener) => removed.push({type, listener})
    };
    const context = createContext();

    component.mounted.call(context);
    assert.deepEqual(added.map((item) => item.type).sort(), [
        'mouseup', 'touchcancel', 'touchend', 'touchmove'
    ].sort());
    component.beforeDestroy.call(context);

    assert.deepEqual(removed.map((item) => item.type).sort(), ['mouseup', 'touchcancel', 'touchend', 'touchmove'].sort());
    for (const item of added) {
        const removal = removed.find((candidate) => candidate.type === item.type);
        assert.equal(removal.listener, item.listener);
    }
    assert.equal(context.touchStart, null);
    delete global.document;
});

test('template binds touch tap, cancel, numeric input and accessible native buttons', () => {
    assert.match(component.template, /@touchstart="startTouch\(cell\.date, \$event\)"/);
    assert.match(component.template, /@touchmove="moveTouch"/);
    assert.match(component.template, /@touchend="finishTouch\(cell\.date, \$event\)"/);
    assert.match(component.template, /@touchcancel="cancelTouch"/);
    assert.match(component.template, /inputmode="numeric"/);
    assert.match(component.template, /type="button"/);
    assert.match(component.template, /:aria-pressed=/);
});

test('mobile CSS provides a vertical form and matrix with 44px minimum targets at 767px', () => {
    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/components/enplus/booking.form/templates/.default/layout.css'
    ), 'utf8');

    assert.match(css, /@media \(max-width: 767px\)/);
    assert.match(css, /grid-template-columns: minmax\(0, 1fr\)/);
    assert.match(css, /min-height: 44px/);
    assert.match(css, /min-width: 44px/);
    assert.match(css, /cursor: default/);
    assert.match(css, /max-width: 100%/);
});

function createEditContext() {
    const editBooking = {
        id: 707,
        dateFrom: '2026-12-21',
        dateTo: '2026-12-21',
        cardQty: 2,
        returnDate: '2026-12-22',
        reservedDates: ['2026-12-21'],
        userId: 10,
        ownerId: 11
    };
    const context = {
        initialConfig: config({qty: 2, editBooking: editBooking}),
        ...component.methods
    };
    Object.assign(context, component.data.call(context));

    return context;
}

test('edit mode prepopulates current values and accounts for its own old reservation', () => {
    const context = createEditContext();

    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-21');
    assert.equal(context.qty, 2);
    assert.equal(context.dates[0].available, 8);
    assert.equal(context.editBooking.userId, 10);
    assert.equal(context.editBooking.ownerId, 11);
});

test('old/new confirmation saves the same booking without USER_ID or OWNER_ID payload', async () => {
    const request = deferred();
    let call;
    global.BX = {ajax: {runAction: (action, options) => {
        call = {action, options};
        return request.promise;
    }}};
    const context = createEditContext();
    context.dateFrom = '2026-12-22';
    context.dateTo = '2026-12-22';
    context.qty = 4;
    context.draftQty = '4';

    const saving = context.saveUpdate();
    assert.equal(call.action, 'enplus:booking.BookingController.update');
    assert.deepEqual(call.options, {data: {
        id: 707,
        date_from: '2026-12-22',
        date_to: '2026-12-22',
        card_qty: 4
    }});
    assert.equal('user_id' in call.options.data, false);
    assert.equal('owner_id' in call.options.data, false);

    request.resolve({data: {
        bookingId: 707,
        dateFrom: '2026-12-22',
        dateTo: '2026-12-22',
        cardQty: 4,
        returnDate: '2026-12-23',
        reservedDates: ['2026-12-22']
    }});
    await saving;

    assert.equal(context.saving, false);
    assert.equal(context.editBooking.id, 707);
    assert.equal(context.editBooking.dateFrom, '2026-12-22');
    assert.equal(context.editBooking.cardQty, 4);
    assert.equal(context.updateSuccess, 'Изменения сохранены');
});

test('update errors keep the draft and expose the server message', async () => {
    const request = deferred();
    global.BX = {ajax: {runAction: () => request.promise}};
    const context = createEditContext();

    const saving = context.saveUpdate();
    request.reject({errors: [{message: 'VALIDATION_V03'}]});
    await saving;

    assert.equal(context.saving, false);
    assert.equal(context.updateError, 'VALIDATION_V03');
    assert.equal(context.editBooking.dateFrom, '2026-12-21');
    assert.match(context.statusText(), /VALIDATION_V03/);
});

test('edit template exposes old/new values and an accessible save control', () => {
    assert.match(component.template, /data-booking-old-new/);
    assert.match(component.template, /data-old-from/);
    assert.match(component.template, /data-new-from/);
    assert.match(component.template, /data-booking-save/);
    assert.match(component.template, /@click="saveUpdate"/);
});

test('production calcDeadline runs before confirmation and V04 closed internal dates do not block submit', async () => {
    const request = deferred();
    let call;
    global.BX = {ajax: {runAction: (action, options) => {
        call = {action, options};
        return request.promise;
    }}};
    const context = createContext({qty: 2, draftQty: '2'});
    context.recalculateLocal();

    assert.equal(context.commitRange('2026-12-21', '2026-12-25'), true);
    assert.equal(call.action, 'enplus:booking.BookingController.calcDeadline');
    assert.deepEqual(call.options, {data: {date_from: '2026-12-21', date_to: '2026-12-25'}});
    assert.equal(context.closedDatesInRange().length, 1);
    assert.equal(context.submitDisabled(), false);

    request.resolve({data: {return_date: '2026-12-28'}});
    await wait(0);
    assert.equal(context.returnDatePreview, '2026-12-28');
});

test('closed boundaries and insufficient internal dates remain blocking', () => {
    const context = createContext({qty: 2, draftQty: '2'});
    context.recalculateLocal();
    assert.equal(context.isRangeAvailable('2026-12-23', '2026-12-25'), false);
    assert.equal(context.isRangeAvailable('2026-12-21', '2026-12-25'), true);
    context.qty = 6;
    context.draftQty = '6';
    context.recalculateLocal();
    assert.equal(context.isRangeAvailable('2026-12-21', '2026-12-25'), false);
    context.dateFrom = '2026-12-21';
    context.dateTo = '2026-12-25';
    assert.equal(context.submitDisabled(), true);
});

test('active booking, invalid qty and T+7 disable create without changing server API', () => {
    const context = createContext({
        qty: 2, draftQty: '2', dateFrom: '2026-12-21', dateTo: '2026-12-22', maxDate: '2026-12-25'
    });
    context.recalculateLocal();
    assert.equal(context.submitDisabled(), false);
    context.hasActiveBooking = true;
    assert.equal(context.submitDisabled(), true);
    context.hasActiveBooking = false;
    context.draftQty = '7';
    assert.equal(context.submitDisabled(), true);
    context.draftQty = '2';
    context.dateTo = '2026-12-28';
    assert.equal(context.submitDisabled(), true);
});

test('countdown uses configured timeout, isolated localStorage and production reset without booking id', async () => {
    const values = {};
    const storage = {
        getItem: (key) => values[key] || null,
        setItem: (key, value) => { values[key] = value; },
        removeItem: (key) => { delete values[key]; }
    };
    Object.defineProperty(globalThis, 'localStorage', {value: storage, configurable: true});
    const realNow = Date.now;
    let now = 1000000;
    Date.now = () => now;
    const calls = [];
    global.BX = {ajax: {runAction: (action, options) => {
        calls.push({action, options});
        return Promise.resolve({data: {reset: true}});
    }}};
    const context = createContext({formTimeout: 2, remainingSeconds: 2, userId: 42, formKey: 'form-A'});

    context.startCountdown();
    assert.equal(context.countdownText(), '00:02');
    assert.equal(Object.keys(values)[0], 'enplus.booking.form.42.form-A');
    now += 2000;
    context.updateCountdown();
    await wait(0);

    assert.equal(calls[0].action, 'enplus:booking.BookingController.reset');
    assert.deepEqual(calls[0].options, {data: {form_key: 'form-A'}});
    assert.equal('id' in calls[0].options.data, false);
    assert.equal(context.dateFrom, '');
    assert.equal(context.expired, true);
    assert.equal(values[context.storageKey()], undefined);
    clearInterval(context.countdownTimer);
    Date.now = realNow;
});

test('create action is sent only for a valid form and active limit disables subsequent submits', async () => {
    const request = deferred();
    let call;
    global.BX = {ajax: {runAction: (action, options) => {
        call = {action, options};
        return request.promise;
    }}};
    const context = createContext({dateFrom: '2026-12-21', dateTo: '2026-12-22', qty: 2, draftQty: '2'});
    context.recalculateLocal();

    const saving = context.submitBooking();
    assert.equal(call.action, 'enplus:booking.BookingController.create');
    request.resolve({data: {bookingId: 900}});
    await saving;
    assert.equal(context.hasActiveBooking, true);
    assert.match(context.createSuccess, /900/);
    assert.equal(context.submitDisabled(), true);
});

function monthContext(overrides = {}) {
    return createContext({
        initialConfig: config({today: '2026-12-21', maxDate: '2026-12-28'}),
        today: '2026-12-21',
        maxDate: '2026-12-28',
        ...overrides
    });
}

test('month grid starts on Monday, pads to full weeks and marks past and horizon days (US-01 AC-1, AC-4)', () => {
    const context = monthContext();
    const cells = context.calendarCells();
    const days = cells.filter((cell) => !cell.blank);

    assert.equal(context.monthTitle(), 'Декабрь 2026');
    assert.deepEqual(Array.from(context.weekdayHeaders()), ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']);
    assert.equal(cells.length % 7, 0);
    assert.equal(cells.findIndex((cell) => !cell.blank), 1, '1 декабря 2026 — вторник');
    assert.equal(days.length, 31);
    assert.equal(days[19].date.status, 'past');
    assert.equal(days[20].date, context.dates[0], 'даты горизонта берутся из матрицы остатков');
    assert.equal(days[27].date, context.dates[7]);
    assert.equal(days[28].date.status, 'horizon');
    assert.equal(context.isSelectable(days[28].date), false);
    assert.equal(context.isSelectable(days[19].date), false);
    assert.match(context.cellTitle(days[28].date), /не далее 7 календарных дней от сегодня \(до 28\.12\.2026\)/);
});

test('month navigation is limited to months that contain today and the horizon end', () => {
    const context = monthContext({
        today: '2026-12-28',
        maxDate: '2027-01-04',
        initialConfig: config({today: '2026-12-28', maxDate: '2027-01-04'})
    });

    assert.equal(context.canShiftMonth(-1), false);
    assert.equal(context.canShiftMonth(1), true);
    context.shiftMonth(1);
    assert.equal(context.monthTitle(), 'Январь 2027');
    assert.equal(context.canShiftMonth(1), false);
    context.shiftMonth(1);
    assert.equal(context.monthTitle(), 'Январь 2027');
    context.shiftMonth(-1);
    assert.equal(context.monthTitle(), 'Декабрь 2026');
});

test('cells say «Осталось карт» and Mondays carry the gallery notice (US-02 AC-1, ответ заказчика №2)', () => {
    const context = monthContext();

    assert.equal(context.availabilityText(context.dates[0]), 'Осталось карт: 6');
    assert.equal(context.availabilityText(context.dates[3]), 'Осталось карт: 2');
    assert.equal(context.availabilityText(context.dates[2]), 'Закрыто');
    assert.equal(context.isMonday('2026-12-21'), true);
    assert.equal(context.isMonday('2026-12-22'), false);
    assert.equal(context.cellClass(context.dates[0])['booking-form__cell--monday'], true);
    assert.equal(context.cellClass(context.dates[0])['booking-form__cell--today'], true);
    assert.match(context.cellTitle(context.dates[7]), /не работает по понедельникам/);
    assert.match(component.template, /Осталось карт: /);
    assert.doesNotMatch(component.template, /Доступно: /);
    assert.match(component.template, /data-booking-monday-notice[^>]*>\{\{ mondayNotice \}\}/);
    assert.ok(
        component.template.indexOf('data-booking-monday-notice') < component.template.indexOf('data-booking-create'),
        'надпись про понедельники стоит перед кнопкой «Забронировать»'
    );
    assert.equal(context.mondayNotice, 'Обратите внимание! Третьяковская галерея не работает по понедельникам.');
});

test('date fields sit beside the calendar and accept typed dates (US-01 AC-2)', async () => {
    const calls = [];
    global.BX = {ajax: {runAction: (action, request) => {
        calls.push([action, request]);
        return Promise.resolve({data: {return_date: '2026-12-28'}});
    }}};
    const context = monthContext();
    const calendar = component.template.indexOf('booking-form__calendar"');
    const side = component.template.indexOf('booking-form__side"');

    assert.ok(calendar > 0 && side > calendar, 'поля дат — во второй колонке справа от календаря');
    assert.match(component.template, /data-booking-date-from[^>]*@change="applyDateTexts"/);
    assert.doesNotMatch(component.template, /name="date_from"[^>]*readonly/);

    context.fromText = '21.12.2026';
    context.toText = '2026-12-22';
    assert.equal(context.applyDateTexts(), true);
    assert.equal(context.dateFrom, '2026-12-21');
    assert.equal(context.dateTo, '2026-12-22');
    assert.equal(context.toText, '22.12.2026');
    assert.equal(context.visibleMonth, '2026-12');
    await wait(0);
    assert.equal(calls.length, 1);
    delete global.BX;
});

test('typed dates outside the horizon, in the past or malformed are rejected with a message (US-01 AC-4)', () => {
    const context = monthContext();

    context.fromText = '22.12.2026';
    context.toText = '29.12.2026';
    assert.equal(context.applyDateTexts(), false);
    assert.match(context.dateInputError, /^Дата окончания превышает горизонт\. Бронирование не далее 7 календарных дней от сегодня \(до 28\.12\.2026\)$/);
    assert.equal(context.dateFrom, '');
    assert.equal(context.submitDisabled(), true);
    assert.equal(context.statusText(), context.dateInputError);

    context.fromText = '20.12.2026';
    context.toText = '';
    assert.equal(context.applyDateTexts(), false);
    assert.match(context.dateInputError, /дата уже прошла/);

    context.fromText = '31.02.2026';
    assert.equal(context.applyDateTexts(), false);
    assert.match(context.dateInputError, /ДД\.ММ\.ГГГГ/);

    context.fromText = '26.12.2026';
    context.toText = '27.12.2026';
    assert.equal(context.applyDateTexts(), false, 'граница диапазона на закрытой дате');
    assert.equal(context.dateFrom, '');

    context.fromText = '25.12.2026';
    context.toText = '22.12.2026';
    assert.equal(context.applyDateTexts(), false);
    assert.match(context.dateInputError, /раньше даты начала/);
});

test('clicking cells keeps the typed fields in sync', () => {
    global.BX = {ajax: {runAction: () => Promise.resolve({data: {return_date: '2026-12-26'}})}};
    const context = monthContext();

    context.onCellClick(context.dates[0]);
    assert.equal(context.fromText, '21.12.2026');
    assert.equal(context.toText, '');
    context.onCellClick(context.dates[1]);
    assert.equal(context.toText, '22.12.2026');
    assert.equal(context.formatDateLong('2026-12-28'), '28.12.2026 (понедельник)');
    delete global.BX;
});
