{{-- Offline copy for the showroom tablet: the app and its pictures stay on the tablet, so a Wi-Fi outage does not stop
     the presentation. Content (date.json) is always asked from the server first and taken from the copy only offline. --}}
const VERSION = 'fp-kiosk-{{ substr(md5_file(public_path('build/manifest.json')) ?: 'dev', 0, 10) }}';
const SHELL = 'fp-kiosk-shell-' + VERSION;
const MEDIA = 'fp-kiosk-media';

self.addEventListener('install', (e) => { self.skipWaiting(); });
self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    for (const k of await caches.keys()) if (k.startsWith('fp-kiosk-shell-') && k !== SHELL) await caches.delete(k);
    await self.clients.claim();
  })());
});

const isMedia = (u) => u.pathname.startsWith('/media/') || u.pathname.startsWith('/images/') || u.pathname.startsWith('/fonts/');
const isShell = (u) => u.pathname.startsWith('/build/');

self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin) return;
  if (isMedia(u) || isShell(u)) {
    // pictures, fonts and the built app never change under the same address: the copy first
    e.respondWith((async () => {
      const cache = await caches.open(isShell(u) ? SHELL : MEDIA);
      const hit = await cache.match(e.request, { ignoreVary: true });
      if (hit) return hit;
      const res = await fetch(e.request);
      if (res.ok && res.type === 'basic' && !e.request.headers.has('range')) cache.put(e.request, res.clone());
      return res;
    })());
    return;
  }
  if (u.pathname.startsWith('/tableta/')) {
    // the page and its content: the server first, the copy when offline
    e.respondWith((async () => {
      const cache = await caches.open(SHELL);
      try {
        const res = await fetch(e.request);
        if (res.ok) cache.put(u.pathname, res.clone());
        return res;
      } catch (err) {
        const hit = await cache.match(u.pathname);
        if (hit) return hit;
        throw err;
      }
    })());
  }
});

// the app sends the pictures it will need (presentation and tiles) to be copied in the background
self.addEventListener('message', (e) => {
  if (!e.data || e.data.type !== 'precache') return;
  e.waitUntil((async () => {
    const cache = await caches.open(MEDIA);
    for (const url of e.data.urls || []) {
      try {
        if (await cache.match(url)) continue;
        const res = await fetch(url);
        if (res.ok) await cache.put(url, res);
      } catch (err) { /* offline: next time */ }
    }
  })());
});
