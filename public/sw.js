// يحفظ ملفات الشكل، وشاشة العمل دون اتصال إن جهّزها الموظف. لا تُحفظ في الجهاز أي صفحة أخرى فيها بيانات الشركة.
const CACHE = 'erp-v3', OFFLINE = '/offline.html';
self.addEventListener('install', (e) => { self.skipWaiting(); e.waitUntil(caches.open(CACHE).then((c) => c.addAll([OFFLINE, '/brand/wordmark.png']))); });
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x.startsWith('erp-') && x !== CACHE).map((x) => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== location.origin) return;
    if (e.request.mode === 'navigate') return e.respondWith(fetch(e.request).catch(async () => (await caches.match(url.pathname)) || caches.match(OFFLINE)));
    if (/^\/(css|fonts|icons|js|vendor|brand)\//.test(url.pathname) || /^\/c\/[^/]+\/icon\//.test(url.pathname)) e.respondWith(fetch(e.request).then((r) => { if (r.ok) { const copy = r.clone(); caches.open(CACHE).then((c) => c.put(e.request, copy)); } return r; }).catch(() => caches.match(e.request)));
});
