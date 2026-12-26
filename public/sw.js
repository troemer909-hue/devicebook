/* Service Worker DeviceBook (DB-092): nur App-Hülle (statische Dateien) wird zwischengespeichert.
   Antworten der API und alle Anfragen mit Anmeldebezug werden NIE gespeichert, damit keine vertraulichen Daten offline liegen. */
const SHELL = 'devicebook-shell-v1';
const SHELL_FILES = ['/manifest.webmanifest', '/icons/icon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(SHELL).then((c) => c.addAll(SHELL_FILES)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== SHELL).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('message', (event) => {
    if (event.data === 'skip-waiting') self.skipWaiting();
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;
    // Nie zwischenspeichern: API, Sanctum, Downloads, Seitenaufrufe (enthalten ggf. Sitzungsbezug)
    if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/sanctum/') || event.request.mode === 'navigate') return;
    if (url.pathname.startsWith('/build/assets/') || SHELL_FILES.includes(url.pathname)) {
        event.respondWith(caches.match(event.request).then((hit) => hit || fetch(event.request).then((res) => {
            if (res.ok) { const copy = res.clone(); caches.open(SHELL).then((c) => c.put(event.request, copy)); }
            return res;
        })));
    }
});
