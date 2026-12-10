const CACHE_NAME = 'stokpedia-pwa-v5';
const PRECACHE_URLS = [
    '/offline.html',
    '/manifest.webmanifest',
    '/assets/css/stoq.css',
    '/assets/css/landing.css',
    '/assets/icons/logo-stokpedia.svg',
    '/assets/icons/icon-192.png',
    '/assets/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Never intercept auth, API, or export downloads
    if (
        url.pathname.startsWith('/api/') ||
        url.pathname.startsWith('/auth/') ||
        url.pathname.startsWith('/impersonate/') ||
        url.searchParams.has('export')
    ) {
        return;
    }

    // Navigation requests: network-first with offline fallback (never cache HTML to avoid stale CSRF)
    if (req.mode === 'navigate') {
        event.respondWith(
            fetch(req).catch(() => caches.match('/offline.html'))
        );
        return;
    }

    // Static assets: stale-while-revalidate
    if (url.pathname.startsWith('/assets/')) {
        event.respondWith(
            caches.match(req).then((cached) => {
                const fetchPromise = fetch(req).then((networkRes) => {
                    if (networkRes && networkRes.status === 200) {
                        const clone = networkRes.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(req, clone));
                    }
                    return networkRes;
                }).catch(() => cached);
                return cached || fetchPromise;
            })
        );
    }
});
