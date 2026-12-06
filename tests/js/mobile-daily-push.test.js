import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/mobile-daily-push.js', import.meta.url), 'utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));

function setup({ configured = true, permission = 'granted', existing = false, enabled = false, failStore = false, stallWorker = false } = {}) {
    const calls = [];
    const warnings = [];
    const timers = [];
    let click;
    let prompts = 0;
    let currentSubscription = existing ? makeSubscription() : null;
    const button = {
        disabled: true,
        addEventListener(event, callback) { click = callback; },
    };
    const status = {};
    const card = {
        dataset: {
            publicKey: 'AQID',
            configured: configured ? '1' : '0',
            storeUrl: '/store',
            statusUrl: '/status',
            disableUrl: '/disable',
        },
        querySelector: selector => selector === '[data-daily-push-toggle]' ? button : status,
    };
    function makeSubscription() {
        return {
            endpoint: 'https://fcm.googleapis.com/fcm/send/test-device',
            options: { applicationServerKey: new Uint8Array([1, 2, 3]).buffer },
            toJSON() { return { endpoint: this.endpoint, keys: { p256dh: 'key', auth: 'token' } }; },
        };
    }
    const registration = {
        pushManager: {
            getSubscription: async () => currentSubscription,
            subscribe: async () => { currentSubscription = makeSubscription(); return currentSubscription; },
        },
    };
    const notification = { requestPermission: async () => { prompts++; return permission; } };
    const navigator = {
        serviceWorker: {
            register: async url => { calls.push({ registration: url }); return registration; },
            ready: stallWorker ? new Promise(() => {}) : Promise.resolve(registration),
        },
    };
    const window = {
        isSecureContext: true,
        PushManager: {},
        Notification: notification,
        atob: value => Buffer.from(value, 'base64').toString('binary'),
    };
    const document = {
        querySelector: selector => selector === '[data-daily-push]' ? card : { content: 'csrf-token' },
    };
    const fetch = async (url, options) => {
        calls.push({ url, options });
        if (url === '/status') return response(true, { enabled });
        if (url === '/disable') return response(true, { enabled: false });
        return failStore ? response(false, { message: 'Serviço indisponível.' }) : response(true, { success: true });
    };
    function response(ok, data) {
        return { ok, status: ok ? 200 : 503, headers: { get: () => 'application/json' }, json: async () => data };
    }

    vm.runInNewContext(source, {
        document, window, navigator, Notification: notification, fetch, Uint8Array, JSON,
        setTimeout: (callback, delay) => { timers.push({ callback, delay }); return timers.length; },
        clearTimeout() {},
        console: { warn: (...args) => warnings.push(args) },
    });
    return { button, status, calls, warnings, timers, click: () => click(), prompts: () => prompts };
}

test('activates and disables only this device after explicit notification permission', async () => {
    const page = setup();
    await flush();
    assert.equal(page.button.textContent, 'Ativar');
    assert.equal(page.prompts(), 0);

    await page.click();
    assert.equal(page.prompts(), 1);
    assert.equal(page.button.textContent, 'Desativar');
    assert.match(page.status.textContent, /18h de Lisboa/);
    const registration = page.calls.find(call => call.url === '/store');
    assert.equal(JSON.parse(registration.options.body).daily_balance, true);
    assert.equal(JSON.parse(registration.options.body).content_encoding, 'aes128gcm');

    await page.click();
    assert.equal(page.button.textContent, 'Ativar');
    assert.equal(page.prompts(), 1);
    assert.equal(JSON.parse(page.calls.find(call => call.url === '/disable').options.body).endpoint, 'https://fcm.googleapis.com/fcm/send/test-device');
});

test('existing subscriptions are checked without silently enabling the daily balance', async () => {
    const page = setup({ existing: true });
    await flush();
    assert.equal(page.button.textContent, 'Ativar');
    assert.ok(page.calls.some(call => call.url === '/status'));
    assert.ok(!page.calls.some(call => call.url === '/store'));
    assert.equal(page.prompts(), 0);
});

test('permission denial and server errors are shown without claiming activation', async () => {
    const denied = setup({ permission: 'denied' });
    await flush();
    await denied.click();
    assert.match(denied.status.textContent, /Autoriza/);
    assert.equal(denied.button.textContent, 'Ativar');
    assert.ok(!denied.calls.some(call => call.url === '/store'));

    const failed = setup({ failStore: true });
    await flush();
    await failed.click();
    assert.equal(failed.status.textContent, 'Serviço indisponível.');
    assert.equal(failed.button.textContent, 'Ativar');
    assert.ok(failed.warnings.length);
});

test('missing server configuration is reported and cannot be activated', async () => {
    const page = setup({ configured: false });
    await flush();
    assert.equal(page.button.disabled, true);
    assert.match(page.status.textContent, /configuradas no servidor/);
    assert.equal(page.calls.length, 0);
});

test('a worker that does not start is reported instead of leaving the button loading', async () => {
    const page = setup({ stallWorker: true });
    await flush();
    assert.equal(page.timers[0].delay, 15000);
    page.timers[0].callback();
    await flush();
    assert.equal(page.button.textContent, 'Indisponível');
    assert.match(page.status.textContent, /Recarrega/);
    assert.ok(page.warnings.length);
});
