/*
 * Service worker Organizer (PWA).
 *
 * Hanya aset statis (CSS, JS, font, gambar di /assets/) dan halaman offline yang disimpan di
 * perangkat. Halaman dan data (tugas, rapat, keuangan, dokumen) selalu diambil dari server dan
 * tidak pernah disimpan, sehingga tidak ada data panitia yang tertinggal di HP. Saat tidak ada
 * koneksi, membuka halaman menampilkan offline.html. Saat logout, semua cache dihapus.
 *
 * Naikkan VERSION setiap kali isi berkas ini berubah.
 */
const VERSION = 'organizer-v2';
const STATIC_CACHE = VERSION + '-static';
const OFFLINE_URL = new URL('offline.html', self.registration.scope).href;
const PRECACHE = [
    OFFLINE_URL,
    new URL('assets/media/pwa/icon-192.png', self.registration.scope).href,
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== STATIC_CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

const isStaticAsset = (url) => url.origin === self.location.origin && url.pathname.includes('/assets/') && !url.search;

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Halaman: selalu dari server; tanpa koneksi tampilkan halaman offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    // Aset statis: tampilkan dari cache bila ada, sambil memperbarui di belakang.
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then((cache) => cache.match(request).then((cached) => {
                const network = fetch(request).then((response) => {
                    if (response.ok) {
                        cache.put(request, response.clone());
                    }

                    return response;
                }).catch(() => cached);

                return cached || network;
            })),
        );
    }

    // Selain itu (data JSON, dokumen, unduhan): langsung ke server, tidak disimpan.
});

// Dipanggil saat logout: hapus semua yang tersimpan di perangkat.
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'logout') {
        event.waitUntil(caches.keys().then((keys) => Promise.all(keys.map((key) => caches.delete(key)))));
    }
});
