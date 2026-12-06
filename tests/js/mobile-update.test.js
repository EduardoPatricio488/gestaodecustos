import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/mobile-update.js', import.meta.url), 'utf8');

function setup({ version = 'old', online = true, latest = 'old', pageVersion = latest, confirm = true, storage = new Map(), seenVersions = new Map(), failPage = false, failLocalStorage = false, stallVersion = false } = {}) {
    const listeners = {};
    const calls = [];
    const warnings = [];
    const timers = [];
    const timerDelays = [];
    let destination;
    const elements = {};
    for (const name of ['title', 'message', 'progress', 'percent', 'bar', 'fill', 'reload']) {
        elements[name] = {
            hidden: name === 'progress',
            style: {},
            setAttribute(key, value) { this[key] = value; },
            addEventListener(event, callback) { listeners[event] = callback; },
        };
    }
    const banner = {
        dataset: { version, versionUrl: '/build/version.txt', updatesUrl: '/mobile/novidades' },
        hidden: true,
        querySelector: selector => elements[selector.match(/data-mobile-update-(.+)\]/)[1]],
    };
    const document = {
        readyState: 'loading',
        visibilityState: 'visible',
        querySelector: () => banner,
        addEventListener: (event, callback) => { listeners[event] = callback; },
    };
    const navigator = { onLine: online };
    const window = {
        addEventListener: (event, callback) => { listeners[event] = callback; },
        confirm: () => confirm,
        location: {
            href: 'https://example.test/mobile?existing=1',
            replace: url => { destination = url; },
            assign: url => { destination = url; },
        },
        history: { state: null, replaceState: (state, title, url) => { listeners.cleanedUrl = url; } },
    };
    const sessionStorage = {
        getItem: key => storage.get(key) || null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: key => storage.delete(key),
    };
    const localStorage = {
        getItem(key) {
            if (failLocalStorage) throw new Error('storage unavailable');
            return seenVersions.get(key) || null;
        },
        setItem(key, value) {
            if (failLocalStorage) throw new Error('storage unavailable');
            seenVersions.set(key, value);
        },
    };
    const fetch = async (url, options) => {
        calls.push({ url, options });
        if (url === '/build/version.txt' && stallVersion) {
            return new Promise((resolve, reject) => {
                options.signal.addEventListener('abort', () => reject(new Error('timeout')));
            });
        }
        if (latest instanceof Error) throw latest;
        if (url !== '/build/version.txt' && failPage) throw new Error('network');
        return { ok: true, text: async () => url === '/build/version.txt' ? latest : pageVersion };
    };
    class DOMParser {
        parseFromString(html) {
            return { querySelector: () => html ? { dataset: { version: html } } : null };
        }
    }
    vm.runInNewContext(source, {
        document, navigator, window, sessionStorage, localStorage, fetch, DOMParser, URL, AbortController,
        setTimeout: (callback, delay) => { timers.push(callback); timerDelays.push(delay); return timers.length; },
        clearTimeout() {},
        setInterval: (callback, delay) => { listeners.interval = callback; listeners.intervalDelay = delay; },
        console: { warn: (...args) => warnings.push(args) },
    });
    return {
        banner, document, elements, navigator, listeners, calls, storage, timers, timerDelays, warnings,
        destination: () => destination,
        setLatest: value => { latest = value; },
    };
}

const flush = () => new Promise(resolve => setImmediate(resolve));

test('a new version can be confirmed and progress reaches 100 only after the new page loads', async () => {
    const same = setup();
    await flush();
    assert.equal(same.banner.hidden, true);

    const cancelled = setup({ latest: 'new', confirm: false });
    await flush();
    assert.equal(cancelled.banner.hidden, false);
    await cancelled.listeners.click();
    assert.equal(cancelled.destination(), undefined);

    const oldPage = setup({ latest: 'new' });
    await flush();
    await oldPage.listeners.click();
    assert.equal(oldPage.elements.percent.textContent, '75%');
    assert.equal(oldPage.storage.get('finance-pro-mobile-update'), 'new');
    assert.match(oldPage.destination(), /existing=1&__app_update=new/);
    assert.equal(oldPage.calls[1].options.cache, 'no-store');
    assert.equal(oldPage.calls[2].options.credentials, 'same-origin');

    const newPage = setup({ version: 'new', latest: 'new', storage: oldPage.storage });
    newPage.listeners.load();
    assert.equal(newPage.elements.percent.textContent, '100%');
    assert.equal(newPage.elements.message.textContent, 'A nova versão está pronta.');
    assert.equal(newPage.storage.size, 0);
    assert.equal(newPage.listeners.cleanedUrl, 'https://example.test/mobile?existing=1');
    assert.equal(newPage.destination(), undefined);
    assert.equal(newPage.timerDelays.at(-1), 1500);
    newPage.timers.at(-1)();
    assert.equal(newPage.destination(), '/mobile/novidades');
});

test('a stale page or failed request displays a retry instead of a false success', async () => {
    const stale = setup({ latest: 'new', pageVersion: 'old' });
    await flush();
    await stale.listeners.click();
    assert.equal(stale.destination(), undefined);
    assert.equal(stale.elements.title.textContent, 'Não foi possível atualizar');
    assert.equal(stale.elements.reload.textContent, 'Tentar novamente');
    assert.equal(stale.storage.size, 0);

    const failed = setup({ latest: 'new', failPage: true });
    await flush();
    await failed.listeners.click();
    assert.equal(failed.destination(), undefined);
    assert.equal(failed.elements.title.textContent, 'Não foi possível atualizar');
    assert.ok(failed.warnings.length);

    const wrongPage = setup({ version: 'old', latest: 'new', storage: new Map([['finance-pro-mobile-update', 'new']]) });
    wrongPage.listeners.load();
    assert.equal(wrongPage.elements.title.textContent, 'Não foi possível atualizar');
    assert.notEqual(wrongPage.elements.percent.textContent, '100%');
    assert.equal(wrongPage.destination(), undefined);
});

test('offline and failed version checks do not display a false update', async () => {
    const offline = setup({ online: false, latest: 'new' });
    assert.equal(offline.calls.length, 0);
    offline.navigator.onLine = true;
    await offline.listeners.online();
    assert.equal(offline.banner.hidden, false);

    const failed = setup({ latest: new Error('network') });
    await flush();
    assert.equal(failed.banner.hidden, true);
    assert.ok(failed.warnings.length);
    await failed.listeners.interval();
    assert.equal(failed.calls.length, 2);

    const missing = setup({ version: '' });
    assert.equal(missing.calls.length, 0);
    assert.ok(missing.warnings.length);
});

test('a new version is still announced when the app is reopened after deployment', async () => {
    const seenVersions = new Map();
    const first = setup({ seenVersions });
    await flush();
    assert.equal(first.banner.hidden, true);
    assert.equal(seenVersions.get('finance-pro-mobile-seen-version'), 'old');

    const reopened = setup({ version: 'new', latest: 'new', seenVersions });
    await flush();
    assert.equal(reopened.banner.hidden, false);
    assert.equal(reopened.elements.title.textContent, 'Nova versão disponível');
    await reopened.listeners.click();
    assert.equal(seenVersions.get('finance-pro-mobile-seen-version'), 'old');

    const updated = setup({ version: 'new', latest: 'new', seenVersions, storage: reopened.storage });
    updated.listeners.load();
    assert.equal(updated.elements.percent.textContent, '100%');
    assert.equal(seenVersions.get('finance-pro-mobile-seen-version'), 'new');
    await flush();
    updated.timers.at(-1)();
    assert.equal(updated.destination(), '/mobile/novidades');

    const nextVisit = setup({ version: 'new', latest: 'new', seenVersions });
    await flush();
    assert.equal(nextVisit.banner.hidden, true);
});

test('resume checks and polling still work if persistent storage is unavailable', async () => {
    const page = setup({ latest: 'old', failLocalStorage: true });
    await flush();
    assert.ok(page.warnings.length);
    assert.equal(page.listeners.intervalDelay, 3000);
    await page.listeners.pageshow();
    await page.listeners.focus();
    assert.equal(page.calls.length, 3);

    const newVersion = setup({ latest: 'new', failLocalStorage: true });
    await flush();
    assert.equal(newVersion.banner.hidden, false);
});

test('a running app detects a deployment when returning to the foreground', async () => {
    const page = setup();
    await flush();
    assert.equal(page.banner.hidden, true);

    page.setLatest('new');
    page.listeners.visibilitychange();
    await flush();
    assert.equal(page.banner.hidden, false);
    assert.equal(page.elements.title.textContent, 'Nova versão disponível');
});

test('a visible app detects a deployment on the next automatic check', async () => {
    const page = setup();
    await flush();
    page.setLatest('new');
    await page.listeners.interval();
    assert.equal(page.banner.hidden, false);
    assert.equal(page.elements.title.textContent, 'Nova versão disponível');
});

test('background checks pause and resume as soon as the app is visible', async () => {
    const page = setup();
    await flush();
    page.document.visibilityState = 'hidden';
    page.setLatest('new');
    await page.listeners.interval();
    assert.equal(page.calls.length, 1);
    assert.equal(page.banner.hidden, true);

    page.document.visibilityState = 'visible';
    page.listeners.visibilitychange();
    await flush();
    assert.equal(page.banner.hidden, false);
});

test('a stalled version check times out and can be retried', async () => {
    const page = setup({ stallVersion: true });
    assert.equal(page.timerDelays[0], 5000);
    page.timers[0]();
    await flush();
    assert.ok(page.warnings.length);
    page.listeners.interval();
    assert.equal(page.calls.length, 2);
});
