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
