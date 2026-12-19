'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const components = ['booking.form', 'booking.my', 'admin.board', 'nsi.panel', 'eventlog'];

function source(component) {
    return fs.readFileSync(path.join(
        root,
        'local/components/enplus',
        component,
        'templates/.default/script.js'
    ), 'utf8');
}

test('all five components use shared token scope and required real atom classes', () => {
    const required = {
        'booking.form': ['a-button', 'a-input', 'a-control', 'a-tag', 'a-card'],
        'booking.my': ['a-button', 'a-tag', 'a-card'],
        'admin.board': ['a-button', 'a-input', 'a-control', 'a-tag', 'a-card'],
        'nsi.panel': ['a-button', 'a-input', 'a-control', 'a-tag', 'a-card'],
        eventlog: ['a-button', 'a-input', 'a-control', 'a-tag', 'a-card']
    };
    for (const component of components) {
        const text = source(component);
        assert.ok(text.includes('enplus-ui'), component + ' token scope');
        for (const atom of required[component]) {
            assert.ok(text.includes(atom), component + ' missing ' + atom);
        }
    }
});

test('basic buttons and visible inputs use atom markup while matrix cells remain documented card composites', () => {
    for (const component of ['booking.my', 'admin.board', 'nsi.panel', 'eventlog']) {
        const text = source(component);
        for (const match of text.matchAll(/<button\b[\s\S]*?>/g)) {
            assert.ok(match[0].includes('a-button'), component + ' button: ' + match[0]);
        }
    }
    for (const component of components) {
        const text = source(component);
        for (const match of text.matchAll(/<input\b[\s\S]*?>/g)) {
            if (match[0].includes('type="file"')) {
                continue;
            }
            assert.ok(match[0].includes('a-input__target'), component + ' input: ' + match[0]);
        }
    }
    const form = source('booking.form');
    assert.ok(form.includes("'a-card': true"));
    assert.ok(form.includes("'a-card--main-page': true"));
    assert.ok(form.includes('data-booking-create'));
});

test('local component CSS contains no legacy base hex palette; source values live only in central mapping', () => {
    for (const component of components) {
        const css = fs.readFileSync(path.join(
            root,
            'local/components/enplus',
            component,
            'templates/.default/layout.css'
        ), 'utf8');
        assert.doesNotMatch(css, /#[0-9a-fA-F]{3,8}/, component + ' has local hex colors');
        assert.ok(css.includes('--enplus-'), component + ' does not consume source tokens');
    }
    const domain = fs.readFileSync(path.join(root, 'local/modules/enplus.booking/assets/domain-status.css'), 'utf8');
    for (const token of ['#F04923', '#F87759', '#393330', '#0A504E', '#D00000', 'Geologica']) {
        assert.ok(domain.includes(token), 'Missing source token ' + token);
    }
    for (const status of ['new', 'issued', 'overdue', 'closed', 'cancelled', 'archived', 'return-today', 'selected', 'success', 'error', 'warning']) {
        assert.ok(domain.includes('enplus-status--' + status) || domain.includes('enplus-state--' + status), status);
    }
});
