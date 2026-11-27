// Service Worker: App-Hülle offline, Web Push, Klick auf Benachrichtigung.
const CACHE = 'advent-v6';
const SHELL = ['/', '/css/app.css', '/icons.svg', '/favicon.svg', '/manifest.webmanifest', '/fonts/fraunces-var.woff2', '/fonts/inter-var.woff2',
  '/js/app.js', '/js/api.js', '/js/ui.js', '/js/push.js', '/js/install.js',
  '/js/views/login.js', '/js/views/home.js', '/js/views/create.js', '/js/views/join.js', '/js/views/invite.js', '/js/views/calendar.js',
  '/js/views/fill.js', '/js/views/editor.js', '/js/views/door.js', '/js/views/appreciation.js', '/js/views/vouchers.js', '/js/views/more.js',
  '/js/games/common.js', '/js/games/howto.js', '/js/games/reaction.js', '/js/games/math.js', '/js/games/memory.js', '/js/games/match3.js', '/js/games/connect4.js', '/js/games/anagram.js', '/js/games/zoom.js', '/js/games/estimate.js', '/js/games/thisorthat.js',
  '/js/games/sync.js', '/js/games/draw.js', '/js/games/escape.js', '/js/games/lock.js', '/js/games/hideout.js', '/js/games/capsule.js', '/js/games/quiz.js', '/js/games/hints.js', '/js/games/know.js',
  '/js/games/riddle.js', '/js/games/proof.js', '/js/games/voucher.js', '/js/games/appreciation.js', '/js/games/finale.js',
  '/app-icons/icon-192.png'];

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
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/auth/') || url.pathname.startsWith('/join/') || url.pathname === '/cron' || url.pathname === '/health') return;
  // Netz zuerst, damit Änderungen sofort ankommen; offline aus dem Cache
  e.respondWith(fetch(e.request, { cache: 'no-cache' }).then((r) => {
    if (r.ok) { const copy = r.clone(); caches.open(CACHE).then((c) => c.put(e.request, copy)); }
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
