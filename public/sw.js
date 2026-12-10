/* Rolling School — service worker: caché de recursos estáticos y página sin conexión.
   Las páginas siempre se piden a la red (datos al día); si no hay red, se muestra la última copia. */
var VERSION = 'rs-v3';
var STATIC = ['/assets/app.css', '/assets/school.css', '/assets/app.js', '/assets/monitor.js', '/assets/logo-school.svg',
  '/assets/fonts/antonio-latin-700-normal.woff2', '/assets/fonts/barlow-condensed-latin-500-normal.woff2', '/assets/fonts/barlow-condensed-latin-700-normal.woff2'];

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(VERSION).then(function (c) { return c.addAll(STATIC); }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== VERSION; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
  var req = e.request;
  var url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin || url.pathname.indexOf('/api/') !== -1) { return; }
  if (url.pathname.indexOf('/assets/') === 0) {
    // La URL lleva ?v=<versión>: si cambia el fichero, cambia la URL y se pide a la red.
    e.respondWith(caches.match(req).then(function (hit) {
      return hit || fetch(req).then(function (res) {
        if (res.ok) { var copy = res.clone(); caches.open(VERSION).then(function (c) { c.put(req, copy); }); }
        return res;
      });
    }));
    return;
  }
  if (req.mode === 'navigate' && (url.pathname.indexOf('/app') === 0 || url.pathname.indexOf('/monitor') === 0)) {
    e.respondWith(fetch(req).then(function (res) {
      if (res.ok) { var copy = res.clone(); caches.open(VERSION).then(function (c) { c.put(req, copy); }); }
      return res;
    }).catch(function () {
      return caches.match(req).then(function (hit) {
        return hit || new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><body style="font-family:sans-serif;background:#FDEFDA;padding:2rem;text-align:center"><h1>Sin conexión</h1><p>Vuelve a intentarlo cuando tengas internet.</p></body>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
      });
    }));
  }
});
