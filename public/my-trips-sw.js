/*
 * Offline copy of the tour leader's trip pages (/admin/my-trips…), CRM §11.
 * Pages: network first; the last good copy is used only when there is no connection.
 * CSS/JS/fonts/images those pages load (own files and the CDN libraries: Bootstrap, jQuery plugins, fonts)
 * are kept the same way so the copy looks and works right.
 * Nothing else is touched. Signing out (the login page) deletes the copies and this worker.
 * Check-in marks themselves are queued by assets/js/admin-checkin.js, not here.
 */
var CACHE = 'dt-trips-v2';
var CDN = ['cdn.jsdelivr.net', 'cdnjs.cloudflare.com', 'fonts.googleapis.com', 'fonts.gstatic.com', 'cdn.ckeditor.com', 'code.jquery.com'];
var PAGE = /^\/admin\/my-trips(\/\d+)?\/?$/;
var ASSET = /\.(css|js|woff2?|ttf|eot|svg|png|jpe?g|webp|gif|ico)$/i;

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf('dt-trips-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (e) {
    var req = e.request;
    if (req.method !== 'GET') return;
    var url = new URL(req.url);
    var own = url.origin === self.location.origin;
    if (!own && CDN.indexOf(url.hostname) === -1) return;
    var isPage = own && PAGE.test(url.pathname) && !url.searchParams.has('export');
    var isAsset = !isPage && (own ? ASSET.test(url.pathname) && url.pathname.indexOf('/admin/') !== 0 : true);
    if (!isPage && !isAsset) return;
    e.respondWith(fetch(req).then(function (res) {
        // Only real pages: not a redirect to the login page, not an error.
        if ((res.ok && !res.redirected && (res.type === 'basic' || res.type === 'cors')) || (!own && res.type === 'opaque')) {
            var copy = res.clone();
            caches.open(CACHE).then(function (c) { c.put(req, copy); });
        }
        return res;
    }, function () {
        return caches.open(CACHE).then(function (c) {
            return c.match(req).then(function (hit) { return hit || (isPage ? c.match(req, { ignoreSearch: true }) : undefined); });
        }).then(function (hit) {
            return hit || new Response(isPage ? '<!doctype html><meta name="viewport" content="width=device-width"><title>Offline</title><body style="font-family:sans-serif;padding:24px"><h1 style="font-size:20px">No connection</h1><p>This trip page was not opened on this phone yet, so there is no copy to show. Open it once while you have signal.</p></body>' : '', { status: 503, headers: { 'Content-Type': isPage ? 'text/html; charset=utf-8' : 'text/plain' } });
        });
    }));
});
