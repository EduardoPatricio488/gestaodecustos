import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');

test('a daily balance push displays the payload and opens the mobile app', async () => {
    const listeners = {};
    let shown;
    let opened;
    let pending;
    const self = {
        addEventListener: (event, callback) => { listeners[event] = callback; },
        registration: { showNotification: async (title, options) => { shown = { title, options }; } },
        clients: { openWindow: async url => { opened = url; } },
    };
    vm.runInNewContext(source, { self });
    listeners.push({
        data: { json: () => ({ title: 'Balanço de hoje', body: 'Receitas: 10,00 EUR', tag: 'daily-balance', data: { url: '/mobile' } }) },
        waitUntil: promise => { pending = promise; },
    });
    await pending;
    assert.equal(shown.title, 'Balanço de hoje');
    assert.equal(shown.options.body, 'Receitas: 10,00 EUR');
    assert.equal(shown.options.tag, 'daily-balance');
    let closed = false;
    listeners.notificationclick({
        notification: { data: shown.options.data, close: () => { closed = true; } },
        waitUntil: promise => { pending = promise; },
    });
    await pending;
    assert.equal(opened, '/mobile');
    assert.equal(closed, true);
});
