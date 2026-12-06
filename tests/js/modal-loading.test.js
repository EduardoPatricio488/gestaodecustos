import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/modal-loading.js', import.meta.url), 'utf8');

function setup() {
    const listeners = new Map();
    const timers = new Map();
    const nodes = [];
    let interceptor;
    let now = 10000;
    let nextTimer = 0;
    const document = {
        addEventListener(name, callback) { listeners.set(name, callback); },
        createElement() {
            return {
                children: [], attributes: {},
                setAttribute(name, value) { this.attributes[name] = value; },
                append(...children) { this.children.push(...children); this.lastElementChild = children.at(-1); },
                remove() { this.removed = true; },
            };
        },
        body: { appendChild(node) { nodes.push(node); } },
    };
    const window = {
        Livewire: { interceptAction(callback) { interceptor = callback; } },
        setTimeout(callback, delay) { const id = ++nextTimer; timers.set(id, { callback, delay }); return id; },
        clearTimeout(id) { timers.delete(id); },
    };
    vm.runInNewContext(source, { window, document, Date: { now: () => now } });
    const start = (action) => {
        let finish;
        interceptor({ action, onFinish(callback) { finish = callback; } });
        return () => finish?.();
    };
    const advance = () => {
        for (const [id, timer] of [...timers]) {
            assert.equal(timer.delay, 400);
            timers.delete(id);
            timer.callback();
        }
    };
    return { listeners, timers, nodes, start, advance, tick: () => { now += 2000; } };
}

test('fast modal actions do not flash a loading message', () => {
    const app = setup();
    const finish = app.start({ name: 'openExpenseModal' });
    finish();
    app.advance();
    assert.equal(app.nodes.length, 0);
});

test('slow modal actions show a status until all pending openings finish', () => {
    const app = setup();
    const first = app.start({ name: 'openIncomeSource' });
    const second = app.start({ name: '__dispatch', params: ['mobile-open-recent-goal'] });
    app.advance();
    const status = app.nodes[0];
    assert.equal(status.attributes.role, 'status');
    assert.equal(status.attributes['aria-live'], 'polite');
    assert.equal(status.lastElementChild.textContent, 'A abrir…');
    first();
    assert.notEqual(status.removed, true);
    second();
    assert.equal(status.removed, true);
});

test('interactive actions get neutral feedback and background polling is ignored', () => {
    const app = setup();
    app.start({ name: 'refreshPrices', metadata: { type: 'poll' } });
    app.start({ name: 'loadNews', origin: { directive: { value: 'init' } } });
    assert.equal(app.timers.size, 0);
    app.listeners.get('click')();
    const finish = app.start({ name: 'selectSource' });
    app.advance();
    assert.equal(app.nodes[0].lastElementChild.textContent, 'A processar…');
    finish();
    assert.equal(app.nodes[0].removed, true);
    app.tick();
    app.start({ name: 'refreshPrices' });
    assert.equal(app.timers.size, 0);
});

test('opening a bound dialog is tracked and navigation clears pending feedback', () => {
    const app = setup();
    const finish = app.start({ name: '$set', params: ['showGoalModal', true] });
    app.advance();
    assert.equal(app.nodes[0].lastElementChild.textContent, 'A abrir…');
    app.listeners.get('livewire:navigating')();
    assert.equal(app.nodes[0].removed, true);
    finish();
    assert.equal(app.timers.size, 0);
});
