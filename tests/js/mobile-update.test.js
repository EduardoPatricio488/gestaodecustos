import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/mobile-update.js', import.meta.url), 'utf8');

function setup({ version = 'old', online = true, latest = 'old', pageVersion = latest, confirm = true, storage = new Map(), seenVersions = new Map(), failPage = false, failLocalStorage = false, stallVersion = false, hasDialog = true, reducedMotion = true, waitForPage = false } = {}) {
    const listeners = {};
    const calls = [];
    const warnings = [];
    const timers = [];
    const timerDelays = [];
    const frames = [];
    const dialogListeners = {};
    const closeUpdates = {
        addEventListener(event, callback) { dialogListeners.buttonClick = callback; },
    };
    const dialog = {
        open: false,
        querySelector: () => closeUpdates,
        addEventListener(event, callback) { dialogListeners[event] = callback; },
        showModal() { this.open = true; },
        close() { this.open = false; dialogListeners.close(); },
    };
    let destination;
    let resumePage;
    const elements = {};
    for (const name of ['title', 'message', 'progress', 'percent', 'bar', 'fill', 'reload', 'spinner']) {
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
        querySelector: selector => selector === '[data-mobile-update]' ? banner : (hasDialog ? dialog : null),
        addEventListener: (event, callback) => { listeners[event] = callback; },
    };
    const navigator = { onLine: online };
    const window = {
        addEventListener: (event, callback) => { listeners[event] = callback; },
        matchMedia: () => ({ matches: reducedMotion }),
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
        if (url !== '/build/version.txt' && waitForPage) {
            return new Promise(resolve => { resumePage = () => resolve({ ok: true, text: async () => pageVersion }); });
        }
        return { ok: true, text: async () => url === '/build/version.txt' ? latest : pageVersion };
    };
    class DOMParser {
        parseFromString(html) {
            return { querySelector: () => html ? { dataset: { version: html } } : null };
        }
    }
    vm.runInNewContext(source, {
        document, navigator, window, sessionStorage, localStorage, fetch, DOMParser, URL, AbortController,
        requestAnimationFrame: callback => { frames.push(callback); return callback; },
        cancelAnimationFrame: callback => { const index = frames.indexOf(callback); if (index >= 0) frames.splice(index, 1); },
        setTimeout: (callback, delay) => { timers.push(callback); timerDelays.push(delay); return timers.length; },
        clearTimeout() {},
        setInterval: (callback, delay) => { listeners.interval = callback; listeners.intervalDelay = delay; },
        console: { warn: (...args) => warnings.push(args) },
    });
    return {
        banner, document, elements, navigator, listeners, calls, storage, timers, timerDelays, warnings,
        dialog, dialogListeners, closeUpdates, frames,
        destination: () => destination,
        setLatest: value => { latest = value; },
        resumePage: () => resumePage(),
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
    await flush();
    assert.equal(newPage.elements.percent.textContent, '100%');
    assert.equal(newPage.elements.message.textContent, 'A nova versão está pronta.');
    assert.equal(newPage.storage.size, 0);
    assert.equal(newPage.listeners.cleanedUrl, 'https://example.test/mobile?existing=1');
    assert.equal(newPage.destination(), undefined);
    assert.equal(newPage.timerDelays.at(-1), 1500);
    newPage.timers.at(-1)();
    assert.equal(newPage.dialog.open, true);
    assert.equal(newPage.destination(), undefined);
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
    await flush();
    assert.equal(updated.elements.percent.textContent, '100%');
    assert.equal(seenVersions.get('finance-pro-mobile-seen-version'), 'new');
    await flush();
    updated.timers.at(-1)();
    assert.equal(updated.dialog.open, true);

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

test('continuing from the news returns instantly without fetching the application again', async () => {
    const page = setup({ version: 'new', latest: 'new', storage: new Map([['finance-pro-mobile-update', 'new']]) });
    page.listeners.load();
    await flush();
    page.timers.at(-1)();
    const callsBeforeReturn = page.calls.length;

    page.dialogListeners.buttonClick();
    assert.equal(page.closeUpdates.textContent, 'A voltar à aplicação…');
    assert.equal(page.closeUpdates.disabled, true);
    page.frames.shift()();
    page.frames.shift()();
    assert.equal(page.dialog.open, false);
    assert.equal(page.calls.length, callsBeforeReturn);
    assert.equal(page.destination(), undefined);
    assert.equal(page.elements.title.textContent, 'Já estás na aplicação');
    assert.equal(page.banner.hidden, false);
    page.timers.at(-1)();
    assert.equal(page.banner.hidden, true);
});

test('the standalone news page remains a fallback when the dialog is unavailable', async () => {
    const page = setup({ version: 'new', latest: 'new', storage: new Map([['finance-pro-mobile-update', 'new']]), hasDialog: false });
    page.listeners.load();
    await flush();
    page.timers.at(-1)();
    assert.equal(page.destination(), '/mobile/novidades');
    assert.ok(page.warnings.length);
});

test('the progress bar and number animate together without showing uncompleted progress', async () => {
    const oldPage = setup({ latest: 'new', reducedMotion: false });
    await flush();
    const update = oldPage.listeners.click();
    await flush();
    assert.equal(oldPage.destination(), undefined);
    for (const time of [0, 300, 600]) {
        oldPage.frames.shift()(time);
        assert.equal(oldPage.elements.fill.style.width, oldPage.elements.percent.textContent);
        assert.equal(oldPage.elements.bar['aria-valuenow'], oldPage.elements.percent.textContent.replace('%', ''));
        assert.ok(parseInt(oldPage.elements.percent.textContent, 10) <= 75);
    }
    await update;
    assert.equal(oldPage.elements.percent.textContent, '75%');
    assert.ok(oldPage.destination());

    const newPage = setup({ version: 'new', latest: 'new', storage: oldPage.storage, reducedMotion: false });
    newPage.listeners.load();
    assert.equal(newPage.elements.percent.textContent, '75%');
    for (const time of [0, 100, 200]) {
        newPage.frames.shift()(time);
        assert.equal(newPage.elements.fill.style.width, newPage.elements.percent.textContent);
    }
    assert.equal(newPage.elements.percent.textContent, '100%');
    assert.equal(newPage.elements.spinner.hidden, true);
    await flush();
    newPage.timers.at(-1)();
    assert.equal(newPage.dialog.open, true);
});

test('backgrounding an update finishes the earned progress without waiting for animation frames', async () => {
    const page = setup({ latest: 'new', reducedMotion: false });
    await flush();
    const update = page.listeners.click();
    await flush();
    page.document.visibilityState = 'hidden';
    page.listeners.visibilitychange();
    await update;
    assert.equal(page.elements.percent.textContent, '75%');
    assert.ok(page.destination());
    assert.equal(page.frames.length, 0);
});

test('progress waits at the completed stage while the page is still loading', async () => {
    const page = setup({ latest: 'new', reducedMotion: false, waitForPage: true });
    await flush();
    const update = page.listeners.click();
    await flush();
    page.frames.shift()(0);
    page.frames.shift()(200);
    assert.equal(page.elements.percent.textContent, '25%');
    assert.equal(page.elements.fill.style.width, '25%');
    assert.equal(page.elements.spinner.hidden, false);
    assert.equal(page.frames.length, 0);
    assert.equal(page.destination(), undefined);

    page.resumePage();
    await flush();
    page.frames.shift()(0);
    page.frames.shift()(400);
    await update;
    assert.equal(page.elements.percent.textContent, '75%');
});
