// Service worker Sakuria: hanya menyediakan halaman offline.
// Halaman berisi data keuangan sengaja TIDAK di-cache, agar data tidak tertinggal di perangkat.
const CACHE = 'sakuria-offline-v2'; // naikkan versinya bila offline.html atau style.css berubah
const ASSETS = ['/offline.html', '/css/style.css', '/icons/icon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
        return;
    }

    // Aset halaman offline: selalu ambil versi terbaru, pakai cache hanya saat offline
    const path = new URL(req.url).pathname;
    if (ASSETS.includes(path)) {
        event.respondWith(fetch(req).catch(() => caches.match(path)));
    }
});
