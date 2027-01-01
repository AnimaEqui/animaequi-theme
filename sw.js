// Service Worker: macht die Seite als App installierbar und offline lesbar.
// Bei Änderungen an Dateien die Versionsnummer erhöhen.
var CACHE = 'animaequi-v19';
var DATEIEN = [
  './', 'index.html', 'biotensegrales-training.html', 'termin.html', 'admin.html', 'kunde.html', 'impressum.html', 'datenschutz.html',
  'css/style.css', 'js/main.js', 'js/statistik.js', 'js/plz-daten.js', 'js/buchung-config.js',
  'js/termin-engine.js', 'js/termin-api.js', 'js/termin.js', 'js/admin.js', 'js/kunden-api.js', 'js/felder.js', 'js/push.js', 'js/kunde-berichte.js', 'js/kunde.js', 'js/admin-kunden.js', 'js/admin-berichte.js', 'assets/img/formulare/pferd-links.jpg', 'assets/img/formulare/pferd-rechts.jpg',
  'assets/img/logo.png', 'assets/img/icon-192.png', 'assets/img/apple-touch-icon-180.png',
  'assets/fonts/lora-normal-500.woff2', 'assets/fonts/lora-italic-500.woff2', 'assets/fonts/sourcesans3-normal-400.woff2'
];
// Ersatzseite, wenn ohne Verbindung eine Seite aufgerufen wird, die noch nicht gespeichert ist
var OFFLINE = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' +
  '<title>Keine Verbindung – AnimaEqui</title><meta name="theme-color" content="#0d0b09"></head>' +
  '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0d0b09;color:#f3ebdf;font:18px/1.6 system-ui,sans-serif;text-align:center;padding:24px">' +
  '<div><h1 style="font-weight:500">Keine Internetverbindung</h1><p>Diese Seite ist noch nicht auf deinem Gerät gespeichert.<br>Bitte versuch es gleich noch einmal.</p>' +
  '<p><a href="" style="color:#b89470">Neu laden</a></p></div></body></html>';

self.addEventListener('install', function (e) {
  // Einzelne fehlende Dateien sollen die Installation nicht verhindern
  e.waitUntil(caches.open(CACHE).then(function (c) {
    return Promise.all(DATEIEN.map(function (d) { return c.add(d).catch(function () {}); }));
  }));
  self.skipWaiting();
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }));
  self.clients.claim();
});
// Erst Netz, bei fehlender Verbindung aus dem Speicher (Termine sollen aktuell sein).
// Die Termin-API (/api/) wird nie zwischengespeichert.
self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET' || req.url.indexOf('/api/') !== -1) return;
  if (/[?&](zugang|einladung|passwort)=/.test(req.url)) return; // Einmal-Links nicht speichern
  if (new URL(req.url).origin !== self.location.origin) return;
  e.respondWith(
    fetch(req).then(function (res) {
      if (res.ok && res.type === 'basic') {
        var copy = res.clone();
        caches.open(CACHE).then(function (c) { c.put(req, copy); });
      }
      return res;
    }).catch(function () {
      return caches.match(req, { ignoreSearch: true }).then(function (treffer) {
        if (treffer) return treffer;
        if (req.mode === 'navigate') {
          return new Response(OFFLINE, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
        }
        return Response.error();
      });
    })
  );
});

// Benachrichtigungen (Web Push). Inhalt: { titel, text, url }, siehe api/lib/push.php
self.addEventListener('push', function (e) {
  var d = {};
  try { d = e.data.json(); } catch (x) {}
  var bild = (DATEIEN.filter(function (f) { return f.indexOf('icon-192.png') !== -1; })[0]) || undefined;
  e.waitUntil(self.registration.showNotification(d.titel || 'AnimaEqui', { body: d.text || '', icon: bild, lang: 'de', data: { url: d.url || '/kunde/' } }));
});
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var ziel = new URL(e.notification.data.url, self.location.origin);
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (fenster) {
    var offen = fenster.filter(function (f) { return new URL(f.url).pathname === ziel.pathname; })[0];
    if (!offen) return self.clients.openWindow(ziel.href);
    offen.postMessage({ oeffnen: ziel.href });
    return offen.focus();
  }));
});
