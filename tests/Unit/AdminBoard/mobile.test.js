'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const scriptPath = path.resolve(
    __dirname,
    '../../../local/components/enplus/admin.board/templates/.default/script.js'
);
const component = require(scriptPath).component;

function context() {
    const value = {...component.methods};
    Object.assign(value, component.data.call(value));
    value.mobileBoard = true;
    value.$nextTick = callback => callback();
    return value;
}

function touchEvent(x, y, target) {
    return {
        target: target || {closest: () => null},
        touches: [{clientX: x, clientY: y}],
        changedTouches: [{clientX: x, clientY: y}]
    };
}

test('mobile template exposes accessible tabs, linked panels and every production operation', () => {
    assert.match(component.template, /role="tablist"/);
    assert.match(component.template, /role="tab"/);
    assert.match(component.template, /role="tabpanel"/);
    assert.match(component.template, /:aria-selected/);
    assert.match(component.template, /:aria-controls="boardPanelId\(column.status\)"/);
    assert.match(component.template, /:aria-labelledby="boardTabId\(column.status\)"/);
    assert.match(component.template, /@keydown="onBoardTabKeydown\(\$event, index\)"/);
    assert.match(component.template, /admin-board__employee-tab/);
    assert.match(component.template, /Владелец:/);
    assert.match(component.template, /Инициатор:/);

    for (const action of ['issue', 'close', 'cancel', 'unissue', 'unclose']) {
        assert.match(component.template, new RegExp("runOperation\\('" + action + "', item\\)"));
    }

    const source = fs.readFileSync(scriptPath, 'utf8');
    for (const action of [
        'enplus:booking.AdminController.issue',
        'enplus:booking.AdminController.close',
        'enplus:booking.BookingController.cancel',
        'enplus:booking.AdminController.unissue',
        'enplus:booking.AdminController.unclose',
        'enplus:booking.UserController.search',
        'enplus:booking.BookingController.create'
    ]) {
        assert.ok(source.includes(action), action + ' is missing');
    }
});

test('responsive CSS has mobile tabs, two tablet columns and 44px action targets', () => {
    const css = fs.readFileSync(path.resolve(
        __dirname,
        '../../../local/components/enplus/admin.board/templates/.default/layout.css'
    ), 'utf8');

    assert.match(css, /@media \(max-width: 767px\)/);
    assert.match(css, /@media \(min-width: 768px\) and \(max-width: 960px\)/);
    assert.match(css, /grid-template-columns: repeat\(2, minmax\(0, 1fr\)\)/);
    assert.match(css, /\.board-col--active\s*\{\s*display: block;/);
    assert.match(css, /\.admin-board__button\s*\{[^}]*min-height: 44px;/);
    assert.match(css, /touch-action: manipulation/);
    assert.match(css, /touch-action: pan-y/);
    assert.match(css, /overflow-wrap: anywhere/);
});

test('arrow, Home and End keys select and focus tabs with roving tabindex semantics', () => {
    const value = context();
    let prevented = 0;
    let focused = '';
    value.$el = {querySelector: selector => ({focus: () => { focused = selector; }})};
    const event = key => ({key, preventDefault: () => { prevented += 1; }});

    value.onBoardTabKeydown(event('ArrowRight'), 0);
    assert.equal(value.activeColumn, 'issued');
    assert.ok(focused.includes('data-board-tab="issued"'));
    value.onBoardTabKeydown(event('End'), 1);
    assert.equal(value.activeColumn, 'done');
    value.onBoardTabKeydown(event('ArrowRight'), 2);
    assert.equal(value.activeColumn, 'new');
    value.onBoardTabKeydown(event('ArrowLeft'), 0);
    assert.equal(value.activeColumn, 'done');
    value.onBoardTabKeydown(event('Home'), 2);
    assert.equal(value.activeColumn, 'new');
    value.onBoardTabKeydown(event('Enter'), 0);
    assert.equal(prevented, 5);
    value.selectColumn('unknown', false);
    assert.equal(value.activeColumn, 'new');
});

test('horizontal touch gestures switch columns without hijacking vertical or interactive gestures', () => {
    const value = context();
    const target = {closest: () => null};
    const start = touchEvent(300, 100, target);
    value.onBoardTouchStart(start);
    value.onBoardTouchEnd({...touchEvent(200, 110, target), touches: []});
    assert.equal(value.activeColumn, 'issued');

    value.onBoardTouchStart(touchEvent(200, 100, target));
    value.onBoardTouchEnd({...touchEvent(100, 180, target), touches: []});
    assert.equal(value.activeColumn, 'issued', 'Vertical scroll changed the active column');

    value.onBoardTouchStart(touchEvent(100, 100, target));
    value.onBoardTouchEnd({...touchEvent(250, 100, target), touches: []});
    assert.equal(value.activeColumn, 'new');

    value.onBoardTouchStart(touchEvent(100, 100, target));
    value.onBoardTouchEnd({...touchEvent(250, 100, target), touches: []});
    assert.equal(value.activeColumn, 'new', 'Swipe crossed the first column boundary');

    const interactive = {closest: () => ({tagName: 'BUTTON'})};
    value.onBoardTouchStart(touchEvent(300, 100, interactive));
    assert.equal(value._boardTouch, null);
    value.onBoardTouchCancel();
    assert.equal(value._boardTouch, null);
});

test('media query and touch listeners are registered once and completely removed', t => {
    const originalMatchMedia = global.matchMedia;
    t.after(() => {
        if (originalMatchMedia === undefined) {
            delete global.matchMedia;
        } else {
            global.matchMedia = originalMatchMedia;
        }
    });

    const mediaListeners = [];
    const removedMediaListeners = [];
    global.matchMedia = query => ({
        media: query,
        matches: true,
        addEventListener: (type, listener) => mediaListeners.push({type, listener}),
        removeEventListener: (type, listener) => removedMediaListeners.push({type, listener})
    });
    const added = [];
    const removed = [];
    const target = {
        addEventListener: (type, listener, options) => added.push({type, listener, options}),
        removeEventListener: (type, listener) => removed.push({type, listener})
    };
    const value = context();
    value.$el = {querySelector: () => target};

    value.bindBoardViewport();
    value.bindBoardTouchEvents();
    value.bindBoardTouchEvents();
    assert.equal(value.mobileBoard, true);
    assert.equal(mediaListeners.length, 1);
    assert.deepEqual(added.map(entry => entry.type), ['touchstart', 'touchend', 'touchcancel']);
    assert.ok(added.every(entry => entry.options.passive));

    mediaListeners[0].listener({matches: false});
    assert.equal(value.mobileBoard, false);
    value.unbindBoardViewport();
    value.unbindBoardTouchEvents();
    assert.equal(removedMediaListeners[0].listener, mediaListeners[0].listener);
    assert.deepEqual(removed.map(entry => entry.type), ['touchstart', 'touchend', 'touchcancel']);
    removed.forEach((entry, index) => assert.equal(entry.listener, added[index].listener));
    assert.equal(value._boardMediaQuery, null);
    assert.equal(value._boardTouchTarget, null);
});
