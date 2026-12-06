import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');

function setup({ offline = false } = {}) {
    const listeners = {};
    const requests = [];
    const self = {
        location: { origin: 'https://example.test' },
        addEventListener: (event, callback) => { listeners[event] = callback; },
    };
    const cachedOffline = new Response('Sem ligação', { status: 503 });
    const fetch = async request => {
        requests.push(request);
        if (offline) throw new Error('offline');
        return new Response('Página atualizada');
    };
    class Request {
        constructor(request, options) { Object.assign(this, request, options); }
    }
    vm.runInNewContext(source, {
        self, URL, Request, Response, fetch,
        caches: { match: async () => cachedOffline },
    });
    const navigate = async path => {
        let response;
        listeners.fetch({
            request: { url: `https://example.test${path}`, method: 'GET', mode: 'navigate' },
            respondWith: value => { response = value; },
        });
        return await response;
    };
    return { navigate, requests };
}

test('opening mobile and the installed app displays a local loader before navigation', async () => {
    const worker = setup();
    for (const path of ['/mobile?tab=summary', '/abrir-app?v=1']) {
        const response = await worker.navigate(path);
        const html = await response.text();
        assert.match(html, /A preparar a tua conta/);
        assert.match(html, /requestAnimationFrame/);
        assert.match(html, /__fp_opening/);
        assert.equal(response.headers.get('cache-control'), 'no-store');
    }
    assert.equal(worker.requests.length, 0);

    const response = await worker.navigate('/mobile?tab=summary&__fp_opening=1');
    assert.equal(await response.text(), 'Página atualizada');
    assert.equal(worker.requests[0].cache, 'no-store');
    assert.match(worker.requests[0].url, /tab=summary/);
});

test('other pages go to the server and an offline startup shows the offline page', async () => {
    const worker = setup();
    assert.equal(await (await worker.navigate('/login')).text(), 'Página atualizada');
    const offline = setup({ offline: true });
    assert.equal(await (await offline.navigate('/mobile?__fp_opening=1')).text(), 'Sem ligação');
});
