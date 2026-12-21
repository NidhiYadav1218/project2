/* sw.js — service worker: faster repeat visits + offline page. Never caches orders, payments, admin or logged-in pages. */
const V = 'smartmenu-v5';
const STATIC = ['offline.html', 'assets/css/style.css', 'assets/css/v2.css', 'assets/css/v3.css', 'assets/css/pay.css', 'assets/images/logo.svg', 'assets/js/app.js', 'assets/js/cart.js', 'assets/js/v3.js', 'assets/js/suggest.js'];
self.addEventListener('install', e => { e.waitUntil(caches.open(V).then(c => c.addAll(STATIC).catch(() => { })).then(() => self.skipWaiting())); });
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== V).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener('fetch', e => {
    const r = e.request; if (r.method !== 'GET') return;
    const u = new URL(r.url); if (u.origin !== location.origin) return;
    const p = u.pathname;
    if (/\/(admin|auth)\//.test(p) || /\/api\/(?!menu_api|media_api|suggest_api)/.test(p) || /install\.php|manifest\.php/.test(p)) return;   // never touch these
    if (r.mode === 'navigate') {   // pages: network first, offline page if the network is down
        e.respondWith(fetch(r).catch(() => caches.match(new URL('offline.html', self.registration.scope).href)));
        return;
    }
    if (/\/api\/(menu_api|media_api|suggest_api)/.test(p)) {   // public menu data: network first, cached copy when offline
        e.respondWith(fetch(r).then(res => { const c = res.clone(); caches.open(V).then(x => x.put(r, c)); return res; }).catch(() => caches.match(r)));
        return;
    }
    if (/\.(css|js|png|jpe?g|webp|svg|woff2?)$/.test(p)) {   // static files + dish photos: instantly from cache, refreshed in the background
        e.respondWith(caches.match(r).then(hit => { const net = fetch(r).then(res => { if (res.ok) { const c = res.clone(); caches.open(V).then(x => x.put(r, c)); } return res; }).catch(() => hit); return hit || net; }));
    }
});
