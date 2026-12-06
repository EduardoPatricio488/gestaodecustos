/**
 * Service Worker: Finance Pro v5
 * Navegação sempre atualizada e instalação resiliente em iOS/PWA.
 */

const cacheName = 'finance-pro-v7';
const OFFLINE_URL = '/offline.html';
const STARTUP_PARAM = '__fp_opening';
const startupPage = `<!doctype html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#070b13">
    <title>A preparar a tua conta</title>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; background: #070b13; color: white; }
        body { min-height: 100vh; min-height: 100dvh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; font-family: system-ui, sans-serif; background: radial-gradient(circle at 50% 45%, rgba(16,185,129,.18), transparent 38%), #070b13; }
        main { display: flex; flex-direction: column; align-items: center; }
        .wheel { position: relative; display: grid; place-items: center; width: 112px; height: 112px; border: 1px solid rgba(52,211,153,.2); border-radius: 50%; }
        .wheel::before, .wheel::after { content: ''; position: absolute; border: 2px solid transparent; border-radius: 50%; animation: spin 1.2s linear infinite; }
        .wheel::before { inset: 7px; border-top-color: #6ee7b7; }
        .wheel::after { inset: 19px; border-bottom-color: #67e8f9; animation: spin 1.6s linear infinite reverse; }
        .icon { display: grid; place-items: center; width: 48px; height: 48px; border-radius: 16px; background: rgba(52,211,153,.15); color: #6ee7b7; }
        .brand { margin: 32px 0 0; color: #6ee7b7; font-size: 12px; font-weight: 900; letter-spacing: .35em; text-transform: uppercase; }
        h1 { margin: 12px 0 0; font-size: 24px; letter-spacing: -.025em; }
        p.copy { max-width: 320px; margin: 8px 0 0; color: #a1a1aa; font-size: 14px; line-height: 1.6; }
        .progress { width: 192px; height: 4px; overflow: hidden; margin-top: 32px; border-radius: 999px; background: rgba(255,255,255,.1); }
        .progress span { display: block; width: 33%; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #34d399, #67e8f9); animation: progress 1.2s ease-in-out infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @keyframes progress { from { transform: translateX(-110%); } to { transform: translateX(410%); } }
        @media (prefers-reduced-motion: reduce) { .wheel::before, .wheel::after, .progress span { animation: none; } }
    </style>
</head>
<body>
    <main role="status" aria-live="polite">
        <div class="wheel" aria-hidden="true"><div class="icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 18V9h4v9M10 18V5h4v13M16 18V2h4v16" stroke-linecap="round" stroke-linejoin="round"/></svg></div></div>
        <p class="brand">Finance Pro AI</p>
        <h1>A preparar a tua conta</h1>
        <p class="copy">Estamos a carregar os teus dados e a preparar o teu espaço de trabalho.</p>
        <div class="progress" aria-hidden="true"><span></span></div>
    </main>
    <script>
        const destination = new URL(window.location.href);
        destination.searchParams.set('${STARTUP_PARAM}', '1');
        requestAnimationFrame(() => requestAnimationFrame(() => window.location.replace(destination.href)));
    </script>
</body>
</html>`;

const staticAssets = [
    OFFLINE_URL,
    '/manifest.json',
    '/icon-192x192.png',
    '/icon-512x512.png',
];

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(cacheName);

        // Um recurso opcional em falta não pode impedir a instalação da PWA.
        await Promise.allSettled(
            staticAssets.map(async asset => {
                const response = await fetch(asset, { cache: 'reload' });
                if (response.ok) await cache.put(asset, response);
            })
        );

        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(keys => Promise.all(
                keys.filter(key => key.startsWith('finance-pro-') && key !== cacheName)
                    .map(key => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Nunca servir HTML antigo na abertura da aplicação instalada.
    if (request.mode === 'navigate') {
        if ((url.pathname === '/abrir-app' || url.pathname === '/mobile') && url.searchParams.get(STARTUP_PARAM) !== '1') {
            event.respondWith(new Response(startupPage, {
                headers: {
                    'Content-Type': 'text/html; charset=utf-8',
                    'Cache-Control': 'no-store',
                    'Content-Security-Policy': "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; base-uri 'none'",
                },
            }));
            return;
        }
        event.respondWith((async () => {
            try {
                return await fetch(new Request(request, { cache: 'no-store' }));
            } catch (error) {
                const offlinePage = await caches.match(OFFLINE_URL);
                if (offlinePage) return offlinePage;
                return new Response(
                    '<!doctype html><html lang="pt"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Finance Pro IA</title><body style="font-family:system-ui;padding:32px;background:#09090b;color:white"><h1>Sem ligação à Internet</h1><p>Verifica a ligação e volta a abrir o Finance Pro IA.</p></body></html>',
                    { headers: { 'Content-Type': 'text/html; charset=utf-8' }, status: 503 }
                );
            }
        })());
        return;
    }

    if (
        url.pathname.startsWith('/livewire') ||
        url.pathname.startsWith('/api') ||
        request.headers.get('X-Livewire')
    ) {
        event.respondWith(fetch(request));
        return;
    }

    if (staticAssets.includes(url.pathname)) {
        event.respondWith(
            caches.match(request).then(cached => cached || fetch(request))
        );
        return;
    }

    event.respondWith(fetch(request));
});

self.addEventListener('sync', event => {
    if (event.tag === 'sync-expenses') {
        event.waitUntil(notifyClientsToSync());
    }
});

async function notifyClientsToSync() {
    const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    clients.forEach(client => client.postMessage({ type: 'SYNC_OFFLINE_EXPENSES' }));
}

self.addEventListener('push', event => {
    const data = event.data ? event.data.json() : { title: 'Finance Pro', body: 'Nova atualização!' };
    event.waitUntil(self.registration.showNotification(data.title, {
        body: data.body,
        icon: '/icon-192x192.png',
        badge: '/icon-192x192.png',
        vibrate: [100, 50, 100],
        tag: data.tag,
        data: { url: data.data?.url || data.action_url || '/' },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(event.notification.data.url));
});

self.addEventListener('message', event => {
    if (event.data?.type === 'SKIP_WAITING') self.skipWaiting();
});
