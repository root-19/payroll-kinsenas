/*
 * Shows a short page when the portal is opened without internet.
 *
 * Portal pages and data are never stored: they hold pay, and a phone can be
 * shared or lost.
 */
const CACHE = 'portal-offline-1';
const OFFLINE = '/portal-offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE)
            .then((cache) =>
                cache.add(new Request(OFFLINE, { cache: 'reload' })),
            )
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter(
                            (key) =>
                                key.startsWith('portal-offline-') &&
                                key !== CACHE,
                        )
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode === 'navigate' && event.request.method === 'GET') {
        event.respondWith(
            fetch(event.request).catch(() => caches.match(OFFLINE)),
        );
    }
});
