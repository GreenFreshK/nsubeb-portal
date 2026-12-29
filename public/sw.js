// The part of the app that answers when there is no internet. It keeps the look of the portal (styles, scripts, icons)
// for everybody. It keeps pages and books only for a person who switched on "Use without internet" on this device, and
// only for the days headquarters allows. It keeps a video only when the learner downloads it (lesson.js), for at most a
// week (owner request, 22 December 2026). It never keeps assessed tests, forms or anything about other people's
// accounts, and it never changes what is sent to the server.
'use strict';
// Keep this name: a new name throws away the scripts a downloaded page needs (cbt.js, practice.js) until it is downloaded again.
var STATIC = 'ns-static-2', PAGES = 'ns-pages', BOOKS = 'ns-books', VIDEOS = 'ns-videos', OWNER = '/__owner';
var SHELL = ['/offline.html', '/offline-list.js', '/ask.js', '/admin.css', '/offline.js', '/admin.js', '/registry.js', '/select-search.js', '/cbt.js', '/practice.js', '/lesson.js', '/book.js', '/math.js', '/offline-hub.js', '/vendor/lucide/icons.svg',
  '/vendor/poppins/poppins-latin-400-normal.woff2', '/vendor/poppins/poppins-latin-500-normal.woff2', '/vendor/poppins/poppins-latin-600-normal.woff2', '/vendor/poppins/poppins-latin-700-normal.woff2'];
// Pages that are kept when they are opened, for a person who uses the portal without internet.
var KEEP = /^\/(dashboard|offline|lessons|teach(\/\d+\/\d+)?|shared-notes(\/\d+)?|marks|attendance|curriculum|cbt|library|elibrary(\/\d+(\/book)?)?|elearning(\/course\/\d+)?|results\/mine|my-record|cards\/mine|learn(\/offline|\/practice|\/lessons|\/progress|\/lesson\/\d+|\/course\/\d+\/\d+|\/attempt\/\d+\/result)?)$/;
var LOOK = /^\/(vendor|site)\/|^\/[\w-]+\.(css|js)$|^\/(brand\/asset|app-icon)\/|^\/app\.webmanifest$/;
var VIDEO = /^\/learn\/video\/\d+\/offline$/;
var FILE = /^\/(learn\/file\/[\w-]+|elibrary\/\d+\/read)$/;

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(STATIC).then(function (c) { return c.addAll(SHELL.map(function (u) { return new Request(u, { cache: 'reload' }); })); }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (names) { return Promise.all(names.filter(function (n) { return n.indexOf('ns-static-') === 0 && n !== STATIC; }).map(function (n) { return caches.delete(n); })); }).then(expired).then(function () { return self.clients.claim(); }));
});
// Downloaded videos whose days are over are removed.
async function expired() {
  var c = await caches.open(VIDEOS), now = Date.now();
  for (var r of await c.keys()) { var v = await c.match(r); if (!v || +(v.headers.get('X-Until') || 0) < now) await c.delete(r); }
}

// The same address for the same page, whatever the order of its choices. offline.js has the same function.
// Practice without internet chooses its test from ?test= by itself, so that page is kept once.
function key(u) {
  var p = Array.from(u.searchParams).filter(function (x) { return x[1] !== '' && x[0] !== 'auto' && !(u.pathname === '/learn/offline' && x[0] === 'test'); }).sort(function (a, b) { return a[0] < b[0] ? -1 : a[0] > b[0] ? 1 : 0; });
  return u.pathname + (p.length ? '?' + new URLSearchParams(p) : '');
}
// Who uses this device without internet, or null when nobody does or the days are over.
async function owner() {
  var r = await caches.match(OWNER, { cacheName: PAGES });
  if (!r) return null;
  var o = await r.json();
  return Date.now() - o.at > o.days * 86400000 ? null : o;
}
function inTime(request, ms) {
  return new Promise(function (yes, no) { var t = setTimeout(function () { no(new Error('slow')); }, ms); fetch(request).then(function (r) { clearTimeout(t); yes(r); }, function (x) { clearTimeout(t); no(x); }); });
}

async function look(req, u) {
  var c = await caches.open(STATIC), fixed = /^\/vendor\/|\/app-icon\//.test(u.pathname), hit = await c.match(req);
  if (fixed && hit) return hit;
  try {
    var r = await fetch(req);
    if (r.status === 200) c.put(req, r.clone());
    return r;
  } catch (x) {
    hit = hit || await c.match(req, { ignoreSearch: true });
    if (hit) return hit;
    throw x;
  }
}

async function keep(u, r) {
  var text = await r.text();
  // A message shown once, and a page seen as somebody else, are not kept.
  // On a day without school the register has no form. The copy with one stays.
  if (u.pathname === '/attendance' && u.searchParams.get('class') && text.indexOf('data-offline-day') < 0) return;
  if (/class="toasts"|class="impersonation-banner"|data-left="/.test(text)) return;
  var h = new Headers(r.headers), t = /<title>([^<]*)/.exec(text);
  h.set('X-Saved', String(Date.now()));
  h.set('X-Title', encodeURIComponent((t ? t[1] : '').replace(/ \| [^|]*$/, '')));
  await (await caches.open(PAGES)).put(key(u), new Response(text, { status: 200, headers: h }));
}
async function saved(u) {
  var o = await owner();
  if (!o) return null;
  var k = key(u), r = await caches.match(k, { cacheName: PAGES }) || await book(u);
  if (!r) return k === '/dashboard' && o.home !== k ? Response.redirect(o.home) : null;
  var text = await r.text();
  return new Response(text.replace('<html ', '<html data-saved="' + (r.headers.get('X-Saved') || '') + '" '), { status: 200, headers: r.headers });
}
// A book may be read only until its permission ends.
async function book(u) {
  var m = /^\/elibrary\/(\d+)(\/book|\/read)?$/.exec(u.pathname);
  if (!m) return null;
  var about = await caches.match('/__book/' + m[1], { cacheName: BOOKS });
  if (!about) return null;
  var b = await about.json();
  if (b.until && new Date(b.until + 'T23:59:59') < new Date()) return null;
  return caches.match(u.pathname, { cacheName: BOOKS });
}

async function page(e, u) {
  var may = KEEP.test(u.pathname);
  try {
    var have = may && await caches.match(key(u), { cacheName: PAGES });
    var r = await (have ? inTime(e.request, 12000) : fetch(e.request));
    if (may && r.status === 200 && !r.redirected && r.type === 'basic' && /text\/html/.test(r.headers.get('Content-Type') || '') && await owner()) e.waitUntil(keep(u, r.clone()).catch(function () { /* no room left */ }));
    return r;
  } catch (x) {
    return await saved(u) || await caches.match('/offline.html', { cacheName: STATIC }) || Response.error();
  }
}
// A downloaded video, for its owner and its days only. A player asks for parts of it (Range), which are cut here.
async function video(req, u) {
  if (req.headers.has('X-Offline-Save')) return fetch(req);
  var o = await owner(), r = o && await caches.match(u.pathname, { cacheName: VIDEOS });
  if (r && +(r.headers.get('X-Until') || 0) < Date.now()) { await (await caches.open(VIDEOS)).delete(u.pathname); r = null; }
  if (!r) return fetch(req);
  var range = /bytes=(\d*)-(\d*)/.exec(req.headers.get('Range') || '');
  if (!range) return r;
  var b = await r.blob(), start = range[1] ? +range[1] : Math.max(0, b.size - +range[2]), end = range[1] && range[2] ? Math.min(+range[2], b.size - 1) : b.size - 1;
  if (start >= b.size) return new Response(null, { status: 416, headers: { 'Content-Range': 'bytes */' + b.size } });
  return new Response(b.slice(start, end + 1), { status: 206, headers: { 'Content-Type': 'video/mp4', 'Content-Range': 'bytes ' + start + '-' + end + '/' + b.size, 'Content-Length': String(end - start + 1), 'Accept-Ranges': 'bytes' } });
}
async function file(req, u) {
  try { return await fetch(req); } catch (x) {
    var r = await owner() && (await caches.match(u.pathname, { cacheName: PAGES }) || await book(u));
    if (r) return r;
    throw x;
  }
}

self.addEventListener('fetch', function (e) {
  var u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin) return;
  if (LOOK.test(u.pathname) && u.pathname !== '/sw.js') return e.respondWith(look(e.request, u));
  if (VIDEO.test(u.pathname)) return e.respondWith(video(e.request, u));
  if (FILE.test(u.pathname)) return e.respondWith(file(e.request, u));
  if (e.request.mode === 'navigate') return e.respondWith(page(e, u));
  // The next video of a course is fetched by the page itself (lesson.js), so that it starts in place. Without internet
  // the kept copy of that page answers.
  if (KEEP.test(u.pathname) && /text\/html/.test(e.request.headers.get('Accept') || '') && !e.request.headers.has('X-Offline-Save')) e.respondWith(fetch(e.request).catch(function () { return saved(u).then(function (r) { return r || Response.error(); }); }));
});
