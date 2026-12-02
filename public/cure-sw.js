const offlineUrl = new URL("app-offline.html", self.registration.scope);
const cachePrefix = "cure-storefront-offline-";
const cacheName = cachePrefix + "v1";
const publicPaths = /^(?:|about|products(?:\/[^/]+)?|categories|services|gallery|contact|faq|blog(?:\/[^/]+)?)\/?$/;

self.addEventListener("install", event => {
  event.waitUntil(caches.open(cacheName).then(cache => cache.add(new Request(offlineUrl, { cache: "reload" }))));
});

self.addEventListener("activate", event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys
    .filter(key => key.startsWith(cachePrefix) && key !== cacheName)
    .map(key => caches.delete(key)))));
});

self.addEventListener("fetch", event => {
  if (event.request.mode !== "navigate" || event.request.method !== "GET") return;
  const url = new URL(event.request.url);
  if (!url.href.startsWith(self.registration.scope)) return;
  const path = url.pathname.slice(new URL(self.registration.scope).pathname.length);
  if (!publicPaths.test(path)) return;
  event.respondWith(fetch(event.request).catch(async () => {
    const cache = await caches.open(cacheName);
    return (await cache.match(offlineUrl)) || Response.error();
  }));
});
