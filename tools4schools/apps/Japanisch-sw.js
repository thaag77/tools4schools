/* Service Worker für den Japanisch-Karteikasten:
   online immer die neueste Fassung vom Server, offline die zuletzt geladene. */
const CACHE = "jp-karteikasten-1";
const FILES = ["Japanisch-Karteikasten.html", "pwa/manifest.json",
               "pwa/icon-180.png", "pwa/icon-192.png", "pwa/icon-512.png"];
const base = new URL("./", self.location).href;
const isOurs = url => FILES.some(f => url.href.split("?")[0] === base + f);

self.addEventListener("install", e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(FILES)).then(() => self.skipWaiting()));
});
self.addEventListener("activate", e => {
  e.waitUntil(caches.keys()
    .then(keys => Promise.all(keys.filter(k => k.startsWith("jp-karteikasten-") && k !== CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});
self.addEventListener("fetch", e => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== "GET" || !isOurs(url)) return;   // sync.php und alles andere geht direkt ans Netz
  const key = url.origin + url.pathname;
  e.respondWith(
    fetch(req, {cache: "no-store"}).then(res => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(key, copy)); }
      return res;
    }).catch(() => caches.match(key))
  );
});
