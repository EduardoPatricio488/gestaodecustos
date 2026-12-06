import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/modal-system.js', import.meta.url), 'utf8');

test('multiple modal mutations schedule only one synchronisation per frame', () => {
    let observer;
    let scans = 0;
    const frames = [];
    const document = {
        readyState: 'complete',
        body: {},
        documentElement: { classList: { toggle() {} } },
        querySelectorAll() { scans++; return []; },
        addEventListener() {},
    };
    const window = { addEventListener() {} };
    class MutationObserver {
        constructor(callback) { observer = callback; }
        observe() {}
    }

    vm.runInNewContext(source, {
        document, window, MutationObserver,
        requestAnimationFrame: callback => frames.push(callback),
    });
    assert.equal(scans, 1);
    observer();
    observer();
    observer();
    assert.equal(frames.length, 1);
    frames.shift()();
    assert.equal(scans, 2);
    observer();
    assert.equal(frames.length, 1);
});

test('a dialog without a close control gets one reusable, non-recursive fallback', () => {
    let observer;
    const frames = [];
    const events = [];
    const buttons = [];
    const style = { display: 'block', visibility: 'visible', opacity: '1', position: 'relative' };
    const dialog = {
        isConnected: true,
        id: '',
        getBoundingClientRect: () => ({ top: 0, right: 500, width: 500, height: 500 }),
        hasAttribute: name => ['role', 'aria-label'].includes(name),
        getAttribute: () => null,
        setAttribute() {},
        querySelector(selector) {
            if (selector === '[data-finance-modal-injected="1"]') return buttons.find(button => button.dataset.financeModalInjected === '1') || null;
            return null;
        },
        querySelectorAll: () => buttons,
        prepend: button => buttons.unshift(button),
    };
    const document = {
        readyState: 'complete',
        body: {},
        documentElement: { classList: { toggle() {} } },
        querySelectorAll: () => [dialog],
        addEventListener() {},
        createElement() {
            const attributes = {};
            const button = {
                dataset: {},
                classList: { contains: () => false, add() {} },
                setAttribute: (name, value) => { attributes[name] = value; },
                getAttribute: name => attributes[name],
                getBoundingClientRect: () => ({ top: 0, right: 500 }),
                querySelector: () => null,
                addEventListener: (name, callback) => { button.click = () => callback({ preventDefault() {} }); },
            };
            return button;
        },
    };
    const window = {
        addEventListener() {},
        getComputedStyle: () => style,
        dispatchEvent: event => events.push(event),
    };
    class MutationObserver {
        constructor(callback) { observer = callback; }
        observe() {}
    }
    class KeyboardEvent {
        constructor(type, options) { this.type = type; this.key = options.key; }
    }

    vm.runInNewContext(source, {
        document, window, MutationObserver, KeyboardEvent,
        HTMLElement: class {}, HTMLDialogElement: class {},
        getComputedStyle: () => style,
        requestAnimationFrame: callback => frames.push(callback),
    });
    assert.equal(buttons.length, 1);
    observer();
    frames.shift()();
    observer();
    frames.shift()();
    assert.equal(buttons.length, 1);
    buttons[0].click();
    assert.equal(events.length, 1);
    assert.equal(events[0].type, 'keydown');
    assert.equal(events[0].key, 'Escape');
});
