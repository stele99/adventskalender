// Service Worker: App offline, Web Push, Klick auf Benachrichtigung.
// Wird von public/index.php mit „Cache-Control: no-store“ ausgeliefert, damit Updates sofort ankommen.
// JS/CSS liegen unter /v/<version>/… (siehe src/Assets.php) und werden beim ersten Laden mitgespeichert.
const CACHE = 'advent-v9';
const SHELL = ['/', '/manifest.webmanifest', '/favicon.svg', '/fonts/fraunces-var.woff2', '/fonts/inter-var.woff2', '/app-icons/icon-192.png'];

self.addEventListener('install', (e) => {
  // eine fehlende Datei darf die Installation nicht verhindern – ohne aktiven Worker kein Push
  e.waitUntil(caches.open(CACHE).then((c) => Promise.allSettled(SHELL.map((u) => c.add(u)))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin) return;
  if (/^\/(api|auth|join|cron|health|sw\.js)/.test(url.pathname)) return;
  // versionierte Dateien ändern sich nie: erst Cache, dann Netz
  if (url.pathname.startsWith('/v/')) {
    e.respondWith(caches.open(CACHE).then(async (c) => (await c.match(e.request)) || fetch(e.request).then((r) => { if (r.ok) c.put(e.request, r.clone()); return r; })));
    return;
  }
  // alles andere: Netz zuerst, offline aus dem Cache (Seiten fallen auf die App-Hülle zurück)
  e.respondWith(fetch(e.request, { cache: 'no-cache' }).then((r) => {
    if (r.ok) { const copy = r.clone(); caches.open(CACHE).then((c) => c.put(url.pathname === '/' || e.request.mode === 'navigate' ? '/' : e.request, copy)); }
    return r;
  }).catch(() => caches.match(e.request).then((r) => r || caches.match('/'))));
});

self.addEventListener('push', (e) => {
  let data = {};
  try { data = e.data ? e.data.json() : {}; } catch { data = { title: 'Adventskalender', body: e.data && e.data.text() }; }
  e.waitUntil(self.registration.showNotification(data.title || 'Adventskalender', {
    body: data.body || '',
    icon: '/app-icons/icon-192.png',
    badge: '/app-icons/icon-192.png',
    tag: data.tag || 'advent',
    renotify: true,
    data: { url: data.url || '/' },
  }));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const target = new URL(e.notification.data?.url || '/', self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    for (const c of list) {
      if (new URL(c.url).origin === self.location.origin) { c.navigate(target).catch(() => {}); return c.focus(); }
    }
    return self.clients.openWindow(target);
  }));
});
