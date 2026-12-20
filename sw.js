// Service Worker: macht die Seite als App installierbar und offline lesbar.
// Bei Änderungen an Dateien die Versionsnummer erhöhen.
var CACHE = 'animaequi-v12';
var DATEIEN = [
  './', 'index.html', 'biotensegrales-training.html', 'termin.html', 'admin.html', 'impressum.html', 'datenschutz.html',
  'css/style.css', 'js/main.js', 'js/plz-daten.js', 'js/buchung-config.js',
  'js/termin-engine.js', 'js/termin-api.js', 'js/termin.js', 'js/admin.js',
  'assets/img/logo.png', 'assets/img/icon-192.png',
  'assets/fonts/lora-normal-500.woff2', 'assets/fonts/lora-italic-500.woff2', 'assets/fonts/sourcesans3-normal-400.woff2'
];
self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(DATEIEN); }));
  self.skipWaiting();
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }));
  self.clients.claim();
});
// Erst Netz, bei fehlender Verbindung aus dem Speicher (Termine sollen aktuell sein)
self.addEventListener('fetch', function (e) {
  if (e.request.method !== 'GET') return;
  e.respondWith(
    fetch(e.request).then(function (res) {
      var copy = res.clone();
      caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
      return res;
    }).catch(function () { return caches.match(e.request, { ignoreSearch: true }); })
  );
});
