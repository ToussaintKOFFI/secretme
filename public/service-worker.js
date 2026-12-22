const CACHE = 'secretme-static-v22';
const STATIC = ['./manifest.json', './assets/css/app.css?v=29', './assets/js/app.js?v=12', './assets/js/realtime-client.js?v=4', './assets/js/social.js?v=7', './assets/js/profile-sharing.js?v=1', './assets/images/secretme-mark.svg', './assets/images/night-city.svg', './assets/images/auth-mobile-bg-love.jpg', './offline.html'];
self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(STATIC)));
  self.skipWaiting();
});
self.addEventListener('activate', (event) => {
  event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))));
  self.clients.claim();
});
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET' || new URL(request.url).origin !== self.location.origin) return;
  const url = new URL(request.url);
  const isStaticAsset = url.pathname.includes('/assets/') || url.pathname.endsWith('/manifest.json') || url.pathname.endsWith('/offline.html');
  if (!isStaticAsset) {
    event.respondWith(fetch(request, { cache: 'no-store' }).catch(() => request.mode === 'navigate' ? caches.match('./offline.html') : Response.error()));
    return;
  }
  event.respondWith(caches.match(request).then((cached) => cached || fetch(request).then((response) => {
    if (response.ok) {
      const responseToCache = response.clone();
      event.waitUntil(caches.open(CACHE).then((cache) => cache.put(request, responseToCache)));
    }
    return response;
  })));
});

self.addEventListener('push', (event) => {
  let payload = {};
  try { payload = event.data ? event.data.json() : {}; } catch { payload = { title: 'SecretMe', body: 'Une nouvelle notification t’attend.' }; }
  const notification = {
    id: Number(payload.id || 0),
    title: String(payload.title || 'SecretMe'),
    body: String(payload.body || 'Un nouveau message t’attend dans SecretMe.'),
    url: String(payload.url || './index.php?r=notifications'),
  };
  event.waitUntil((async () => {
    const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const visibleClient = clients.find((client) => client.visibilityState === 'visible');
    if (visibleClient) {
      visibleClient.postMessage({ type: 'SECRETME_NOTIFICATION', notification });
      return;
    }
    const target = new URL(notification.url, self.registration.scope);
    if (target.origin !== self.location.origin) target.href = self.registration.scope;
    const tag = `secretme-${notification.id || Date.now()}`;
    await self.registration.showNotification(notification.title, {
      body: notification.body,
      icon: `${self.registration.scope}assets/images/secretme-mark.svg`,
      badge: `${self.registration.scope}assets/images/secretme-mark.svg`,
      tag,
      renotify: true,
      vibrate: [120, 60, 120],
      data: { url: target.href },
    });
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const fallback = new URL('./index.php?r=notifications', self.registration.scope).href;
  const requested = new URL(event.notification.data?.url || fallback, self.registration.scope);
  const target = requested.origin === self.location.origin ? requested.href : fallback;
  event.waitUntil((async () => {
    const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const client of clients) {
      if (new URL(client.url).origin === self.location.origin) {
        if ('navigate' in client) await client.navigate(target);
        return client.focus();
      }
    }
    return self.clients.openWindow(target);
  })());
});
