const CACHE_NAME = 'pos-pwa-v1';
const STATIC_ASSETS = [
  './offline.html',
  './manifest.json',
  './pwa.js',
  './icons/icon.svg',
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => cache.addAll(STATIC_ASSETS))
  );
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(
        keys
          .filter(key => key !== CACHE_NAME)
          .map(key => caches.delete(key))
      )
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', event => {
  const req = event.request;

  // Jangan intercept request non-GET atau cross-origin.
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Navigasi halaman: network-first, fallback ke offline.html saat offline/gagal.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => caches.match('./offline.html'))
    );
    return;
  }

  // Aset statis PWA: cache-first dengan pembaruan di latar belakang.
  const isStatic =
    url.pathname.endsWith('/offline.html') ||
    url.pathname.endsWith('/manifest.json') ||
    url.pathname.endsWith('/pwa.js') ||
    url.pathname.includes('/icons/');

  if (isStatic) {
    event.respondWith(
      caches.match(req).then(cached => {
        const networkFetch = fetch(req)
          .then(res => {
            if (res && res.ok) {
              const copy = res.clone();
              caches.open(CACHE_NAME).then(cache => cache.put(req, copy));
            }
            return res;
          })
          .catch(() => cached);
        return cached || networkFetch;
      })
    );
  }
});
