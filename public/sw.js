/* A network-first worker: installable without caching private discussions.
   Navigations bypass the HTTP cache, because the anonymous feed is served with
   `max-age=120, stale-while-revalidate=600` and no validator — without this a reload can hand
   back a pre-deploy page for several minutes. */
const CACHE_PREFIX = 'imusepub-pwa-';
const CACHE_VERSION = 'imusepub-pwa-v3';

self.addEventListener('install', (event) => {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys
        .filter((key) => (key.startsWith(CACHE_PREFIX) && key !== CACHE_VERSION) || key.startsWith('dark-quora-pwa-'))
        .map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  if (new URL(event.request.url).origin !== self.location.origin) return;
  // `no-cache` means "revalidate", not "do not store": private discussions are still never held
  // in a Cache Storage bucket, and a reload always reflects the current deploy.
  const options = event.request.mode === 'navigate' ? { cache: 'no-cache' } : undefined;
  event.respondWith(fetch(event.request, options));
});
