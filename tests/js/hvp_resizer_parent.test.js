'use strict';

// Run with: node --test tests/js/
// Loads amd/src/hvp_resizer_parent.js with a fake window and document.

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const SOURCE = fs.readFileSync(path.join(__dirname, '../../amd/src/hvp_resizer_parent.js'), 'utf8')
    .replace('export const init =', 'globalThis.init =');

/**
 * Load the module and run init() with the given page elements.
 *
 * @param {object} elements Elements of the page, keyed by id.
 * @param {object[]} frames H5P iframes of the page.
 * @return {object} A send() helper to post a message to the page.
 */
const setup = (elements = {}, frames = []) => {
    let listener;
    const sandbox = {
        window: {
            addEventListener: (name, callback) => {
                assert.equal(name, 'message');
                listener = callback;
            },
            location: {origin: 'https://moodle.example.com'},
        },
        document: {
            getElementById: (id) => elements[id] || null,
            querySelectorAll: (selector) => (selector === 'iframe.h5p-iframe' ? frames : []),
        },
    };
    vm.runInNewContext(SOURCE, sandbox);
    sandbox.init();
    return {send: (data) => listener({data})};
};

const progressElements = () => ({
    'oc-progress-7': {style: {}},
    'oc-progress-text-7': {textContent: ''},
});

const progress = (percentage) => ({
    progressDiv: 'oc-progress-7',
    textDiv: 'oc-progress-text-7',
    percentage,
});

test('a progress message sets the width and the text of the bar', () => {
    const elements = progressElements();
    setup(elements).send(progress('60%'));

    assert.equal(elements['oc-progress-7'].style.width, '60%');
    assert.equal(elements['oc-progress-text-7'].textContent, '60%');
});

test('a progress of 0% does not reset the bar', () => {
    const elements = progressElements();
    const page = setup(elements);
    page.send(progress('60%'));

    page.send(progress('0%'));

    assert.equal(elements['oc-progress-7'].style.width, '60%');
    assert.equal(elements['oc-progress-text-7'].textContent, '60%');
});

test('a progress message without target ids is ignored', () => {
    const elements = progressElements();

    setup(elements).send({progressDiv: null, textDiv: null, percentage: '50%'});

    assert.equal(elements['oc-progress-7'].style.width, undefined);
});

test('a progress message for a missing bar is ignored', () => {
    const elements = {'oc-progress-text-7': {textContent: ''}};

    assert.doesNotThrow(() => setup(elements).send(progress('50%')));
    assert.equal(elements['oc-progress-text-7'].textContent, '');
});

test('a height message resizes the iframe', () => {
    const elements = {'h5p-iframe-12': {style: {}}};

    setup(elements).send({frameHeight: 480, frameId: 'h5p-iframe-12'});

    assert.equal(elements['h5p-iframe-12'].style.height, '480px');
});

test('a height message for an unknown iframe is ignored', () => {
    assert.doesNotThrow(() => setup().send({frameHeight: 480, frameId: 'h5p-iframe-99'}));
});

test('other messages are ignored', () => {
    const elements = progressElements();
    const page = setup(elements);

    page.send(null);
    page.send('text');
    page.send({action: 'resize'});
    page.send({progressDiv: 'oc-progress-7', percentage: '50%'});

    assert.equal(elements['oc-progress-7'].style.width, undefined);
});

test('init asks the existing H5P iframes for their height', () => {
    const asked = [];
    const frame = {contentWindow: {postMessage: (message, origin) => asked.push([message.action, origin])}};

    setup({}, [frame, frame]);

    assert.deepEqual(asked, [
        ['ocmooc:requestHeight', 'https://moodle.example.com'],
        ['ocmooc:requestHeight', 'https://moodle.example.com'],
    ]);
});
