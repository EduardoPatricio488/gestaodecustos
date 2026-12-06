import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/mobile-update.js', import.meta.url), 'utf8');

function setup({ version = 'old', online = true, response = 'old', confirm = true } = {}) {
    const listeners = {};
    const calls = [];
    let reloads = 0;
    const button = { addEventListener: (event, callback) => { listeners.click = callback; } };
    const banner = {
        dataset: { version, versionUrl: '/build/version.txt' },
        hidden: true,
        querySelector: () => button,
    };
    const document = {
        visibilityState: 'visible',
        querySelector: () => banner,
        addEventListener: (event, callback) => { listeners[event] = callback; },
    };
    const navigator = { onLine: online };
    const window = {
        addEventListener: (event, callback) => { listeners[event] = callback; },
        confirm: () => confirm,
        location: { reload: () => { reloads++; } },
    };
    const fetch = async (url, options) => {
        calls.push({ url, options });
        if (response instanceof Error) throw response;
        return { ok: true, text: async () => response };
    };
    vm.runInNewContext(source, {
        document, navigator, window, fetch,
        setInterval: callback => { listeners.interval = callback; },
        console: { warn: (...args) => { listeners.warning = args; } },
    });
    return { banner, navigator, listeners, calls, reloads: () => reloads };
}

const flush = () => new Promise(resolve => setImmediate(resolve));

test('only a new version shows the notice and refresh requires confirmation', async () => {
    const same = setup();
    await flush();
    assert.equal(same.banner.hidden, true);
    assert.equal(same.calls[0].options.cache, 'no-store');

    const changed = setup({ response: 'new', confirm: false });
    await flush();
    assert.equal(changed.banner.hidden, false);
    changed.listeners.click();
    assert.equal(changed.reloads(), 0);

    const accepted = setup({ response: 'new' });
    await flush();
    accepted.listeners.click();
    assert.equal(accepted.reloads(), 1);
});

test('offline and failed checks retry without displaying a false update', async () => {
    const offline = setup({ online: false, response: 'new' });
    assert.equal(offline.calls.length, 0);
    offline.navigator.onLine = true;
    await offline.listeners.online();
    assert.equal(offline.banner.hidden, false);

    const failed = setup({ response: new Error('network') });
    await flush();
    assert.equal(failed.banner.hidden, true);
    assert.ok(failed.listeners.warning);
    await failed.listeners.interval();
    assert.equal(failed.calls.length, 2);

    const missing = setup({ version: '' });
    assert.equal(missing.calls.length, 0);
    assert.ok(missing.listeners.warning);
});
