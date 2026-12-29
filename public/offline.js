// The app and its use without internet: installing it, keeping pages and books on this device, and sending later what was
// done without internet. Nothing is kept until the person switches it on. Signing out removes the pages and the books.
// Work that is not sent yet stays on the device for its owner, and only that person's account can send it.
(function () {
  'use strict';
  var root = document.documentElement, body = document.body, me = body.getAttribute('data-user'), days = +(body.getAttribute('data-offline-days') || 0);
  var here = new URL(location.href), savedAt = root.getAttribute('data-saved'), able = 'serviceWorker' in navigator && 'caches' in window && window.isSecureContext;
  var PAGES = 'ns-pages', BOOKS = 'ns-books', VIDEOS = 'ns-videos', OWNER = '/__owner', OUT = 'ns-out-' + me + '-', sending = null;

  function $(s, b) { return Array.prototype.slice.call((b || document).querySelectorAll(s)); }
  function key(a) {
    var u = new URL(a, location.origin), p = Array.from(u.searchParams).filter(function (x) { return x[1] !== '' && x[0] !== 'auto' && !(u.pathname === '/learn/offline' && x[0] === 'test'); }).sort(function (a, b) { return a[0] < b[0] ? -1 : a[0] > b[0] ? 1 : 0; });
    return u.pathname + (p.length ? '?' + new URLSearchParams(p) : '');
  }
  function store(k, v) { try { v === null ? localStorage.removeItem(k) : localStorage.setItem(k, JSON.stringify(v)); return true; } catch (e) { return false; } }
  function read(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } }
  function keys(start) { var out = []; try { for (var i = 0; i < localStorage.length; i++) if (localStorage.key(i).indexOf(start) === 0) out.push(localStorage.key(i)); } catch (e) { /* storage is off */ } return out.sort(); }
  function id() {
    if (window.crypto.randomUUID) return crypto.randomUUID();
    var b = crypto.getRandomValues(new Uint8Array(16)); b[6] = b[6] & 15 | 64; b[8] = b[8] & 63 | 128;
    return Array.from(b, function (x) { return (x + 256).toString(16).slice(1); }).join('').replace(/^(.{8})(.{4})(.{4})(.{4})/, '$1-$2-$3-$4-');
  }
  function words(n, one, more) { return n + ' ' + (n === 1 ? one : more || one + 's'); }
  function size(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
  function when(ms) { return new Date(+ms).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); }
  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text !== undefined) x.textContent = text; return x; }

  function toast(text, kind, link) {
    var t = el('div', 'toast of-toast' + (kind ? ' toast-' + kind : '')); t.setAttribute('role', 'status');
    t.appendChild(el('span', '', text));
    if (link) { var a = el('a', '', link[0]); a.href = link[1]; t.appendChild(a); }
    var box = document.querySelector('.toasts');
    if (!box) { box = el('div', 'toasts'); (document.getElementById('content') || body).prepend(box); }
    box.appendChild(t); setTimeout(function () { t.remove(); }, 9000);
  }

  // ---- Is there a connection, and is this person still signed in? ------------------------------------------------
  // Gives { user, csrf }, or { out: true } when signed out. Fails when there is no connection.
  function hello() {
    var stop = new AbortController(), t = setTimeout(function () { stop.abort(); }, 7000);
    return fetch('/offline/hello', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: stop.signal }).then(function (r) {
      clearTimeout(t);
      if (r.status === 401) return { out: true };
      if (!r.ok) throw r;
      return r.json();
    }).then(function (j) { if (j.csrf) { var m = document.querySelector('meta[name=csrf-token]'); if (m) m.content = j.csrf; } return j; });
  }

  // ---- What this device keeps --------------------------------------------------------------------------------------
  function owner() { return able ? caches.match(OWNER, { cacheName: PAGES }).then(function (r) { return r ? r.json() : null; }) : Promise.resolve(null); }
  function wipe() { return Promise.all([caches.delete(PAGES), caches.delete(BOOKS), caches.delete('ns-videos')]); }
  function json(v) { return new Response(JSON.stringify(v), { headers: { 'Content-Type': 'application/json' } }); }
  function get(url) {
    return fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Offline-Save': '1' } }).then(function (r) {
      // The server asks us to slow down: wait as long as it says.
      if (r.status === 429) return new Promise(function (ok) { setTimeout(ok, (+r.headers.get('Retry-After') || 20) * 1000 + 500); }).then(function () { return get(url); });
      return r;
    });
  }
  function hold(cache, url, r, text) {
    var h = new Headers(r.headers), t = /<title>([^<]*)/.exec(text);
    h.set('X-Saved', String(Date.now())); h.set('X-Title', encodeURIComponent(t ? new DOMParser().parseFromString(t[1], 'text/html').body.textContent.replace(/ \| [^|]*$/, '') : ''));
    return cache.put(key(url), new Response(text, { status: 200, headers: h }));
  }
  // Letters and signs of mathematics. The style sheet names them, but a page that is only kept never asks for them.
  var MATHS = ['Main-Regular', 'Main-Bold', 'Main-Italic', 'Math-Italic', 'AMS-Regular', 'Size1-Regular', 'Size2-Regular', 'Size3-Regular', 'Size4-Regular'].map(function (x) { return '/vendor/katex/fonts/KaTeX_' + x + '.woff2'; });
  var READER = ['/book.js', '/vendor/pdfjs/pdf.min.js', '/vendor/pdfjs/pdf.worker.min.js'].concat(['Regular', 'Bold', 'Italic', 'BoldItalic'].map(function (x) { return '/vendor/pdfjs/standard_fonts/LiberationSans-' + x + '.ttf'; }));
  // Keeps one page with its pictures, its files and its scripts.
  function keep(url, name) {
    return caches.open(name || PAGES).then(function (c) {
      return get(url).then(function (r) {
        if (!r.ok || r.redirected) { if (r.status === 403 || r.status === 404) c.delete(key(url)); return false; }
        return r.text().then(function (text) {
          var doc = new DOMParser().parseFromString(text, 'text/html'), more = [];
          $('img[src]', doc).concat($('script[src]', doc)).forEach(function (x) { more.push(x.getAttribute('src')); });
          $('link[rel=stylesheet],a[href^="/learn/file/"]', doc).forEach(function (x) { more.push(x.getAttribute('href')); });
          if (more.some(function (u) { return /^\/vendor\/katex\//.test(u || ''); })) more = more.concat(MATHS);
          // A PDF of a lesson is read inside the portal: its reader page, the reader and the file itself stay in the app.
          var box = doc.querySelector('#book[data-reader]');
          if (box) more = more.concat([box.getAttribute('data-file')], READER);
          var reads = name ? [] : $('a[href^="/learn/read/"]', doc).map(function (a) { return a.getAttribute('href'); });
          return hold(c, url, r, text).then(function () { return parts(more); }).then(function () {
            return reads.filter(function (u, i) { return reads.indexOf(u) === i; }).reduce(function (p, u) { return p.then(function () { return caches.match(key(u), { cacheName: PAGES }); }).then(function (have) { return have || keep(u, PAGES); }); }, Promise.resolve());
          });
        });
      });
    });
  }
  // Files of a page. A file does not change under its address, so one that is here already is not fetched again.
  function parts(list) {
    var seen = {};
    return list.reduce(function (p, u) {
      if (!u || u[0] !== '/' || seen[u]) return p;
      seen[u] = 1;
      if (!/^\/learn\/file\//.test(u)) return p.then(function () { return fetch(u).catch(function () { /* the look only */ }); });
      return p.then(function () { return caches.match(u, { cacheName: PAGES }); }).then(function (have) {
        return have || get(u).then(function (r) { return r.ok && caches.open(PAGES).then(function (c) { return c.put(u, r); }); });
      });
    }, Promise.resolve());
  }

  // Fetches the list of what this person may keep, then every page of it. tell(done, all, words) follows the progress.
  // Videos of the courses: one by one, each kept for the days the portal gives it (X-Until). A video that still has more
  // than two days is not fetched again. Only the person's own download asks for videos, never the update in the background.
  function saveVideo(v) {
    return caches.open(VIDEOS).then(function (c) {
      return c.match(v.url).then(function (have) {
        if (have && +(have.headers.get('X-Until') || 0) - Date.now() > 2 * 86400000) return 'kept';
        return get(v.url).then(function (r) {
          if (!r.ok) return 'failed';
          return r.blob().then(function (b) {
            var h = new Headers({ 'Content-Type': 'video/mp4', 'Content-Length': String(b.size), 'X-Until': r.headers.get('X-Until') || String(Date.now() + days * 86400000), 'X-Title': encodeURIComponent(v.title), 'X-Saved': String(Date.now()), 'X-Page': v.page });
            return c.put(v.url, new Response(b, { headers: h })).then(function () { return 'saved'; });
          });
        });
      });
    }).catch(function (e) { if (e && e.name === 'QuotaExceededError') throw new Error('There is not enough room on this device for all the videos. Free some space and download again.'); return 'failed'; });
  }
  function update(tell, withVideos) {
    tell = tell || function () {};
    if (!able || !days) return Promise.reject(new Error('This device or browser cannot do this.'));
    return get('/offline/pack').then(function (r) { if (!r.ok) throw new Error('The portal did not answer. Try again.'); return r.json(); }).then(function (pack) {
      var videos = withVideos ? pack.videos || [] : [], pics = {}, n = 0, all = pack.pages.length + 1 + videos.length;
      (JSON.stringify(pack.practice).match(/\/learn\/file\/[\w-]{36}/g) || []).forEach(function (u) { pics[u] = 1; });
      pack.practice.forEach(function (t) { t.questions.forEach(function (q) { [q].concat(q.options).forEach(function (x) { if (x.image) pics['/learn/file/' + x.image] = 1; }); }); });
      return caches.open(PAGES).then(function (c) {
        var old = c.match(OWNER).then(function (r) { return r ? r.json() : {}; });
        return old.then(function (o) { return c.put(OWNER, json({ user: +me, days: pack.days, home: pack.home, at: Date.now(), since: o.since || Date.now() })); })
          .then(function () { return c.put('/offline/pack', json(pack)); }).then(function () { tell(++n, all, 'Practice questions'); return parts(Object.keys(pics)); })
          .then(function () { return pack.pages.reduce(function (p, url) { return p.then(function () { return keep(url); }).then(function () { tell(++n, all, 'Pages'); }); }, Promise.resolve()); })
          .then(function () { return videos.reduce(function (p, v, i) { return p.then(function () { tell(n, all, 'Video ' + (i + 1) + ' of ' + videos.length + ': ' + v.title); return saveVideo(v).then(function (x) { return x === 'failed' ? saveVideo(v) : x; }); }).then(function (x) { if (x === 'failed') pack.failed = (pack.failed || 0) + 1; tell(++n, all, 'Videos'); }); }, Promise.resolve()); })
          .then(function () { return tidy(pack); }).then(function () { return pack; });
      });
    });
  }
  // Books that are no longer offered leave the device.
  function tidy(pack) {
    var open = {}; pack.books.forEach(function (b) { open[b.id] = 1; });
    return books().then(function (have) { return Promise.all(have.filter(function (b) { return !open[b.id]; }).map(function (b) { return drop(b.id); })); });
  }
  function books() {
    return !able ? Promise.resolve([]) : caches.open(BOOKS).then(function (c) { return c.keys().then(function (k) { return Promise.all(k.filter(function (r) { return /\/__book\//.test(r.url); }).map(function (r) { return c.match(r).then(function (x) { return x.json(); }); })); }); });
  }
  function drop(b) { return caches.open(BOOKS).then(function (c) { return Promise.all(['/__book/' + b, '/elibrary/' + b, '/elibrary/' + b + '/book', '/elibrary/' + b + '/read'].map(function (u) { return c.delete(u); })); }); }
  function saveBook(b) {
    return keep('/elibrary/' + b.id, BOOKS).then(function (ok) {
      if (ok === false) throw new Error('This book cannot be kept now.');
      if (b.format !== 'pdf') return;
      return keep('/elibrary/' + b.id + '/book', BOOKS).then(function () { return parts(['/book.js', '/vendor/pdfjs/pdf.min.js', '/vendor/pdfjs/pdf.worker.min.js'].concat(['Regular', 'Bold', 'Italic', 'BoldItalic'].map(function (x) { return '/vendor/pdfjs/standard_fonts/LiberationSans-' + x + '.ttf'; }))); })
        .then(function () { return get('/elibrary/' + b.id + '/read'); }).then(function (r) { if (!r.ok) throw new Error('This book cannot be kept now.'); return caches.open(BOOKS).then(function (c) { return c.put('/elibrary/' + b.id + '/read', r); }); });
    }).then(function () { return caches.open(BOOKS).then(function (c) { return c.put('/__book/' + b.id, json({ id: b.id, title: b.title, size: b.size, until: b.until, at: Date.now() })); }); });
  }

  // ---- Work done without internet ----------------------------------------------------------------------------------
  // Puts one piece of work in the waiting list: { title, url, fields or json }.
  // The same register or note saved again before it was sent takes the place of the earlier one.
  function same(w) { return w.fields ? w.url.split('?')[0] + '|' + ['action', 'id', 'unit', 'kind', 'class', 'subject', 'term', 'week', 'day', 'period'].map(function (n) { return (w.fields.filter(function (f) { return f[0] === n; })[0] || [])[1] || ''; }).join('|') : null; }
  function queue(work) { if (work.fields) waiting().forEach(function (w) { if (same(w) === same(work)) store(w.key, null); }); work.id = id(); work.at = Date.now(); var ok = store(OUT + work.at + '-' + work.id, work); badge(); return ok; }
  function waiting() { return keys(OUT).map(function (k) { var w = read(k); if (w) w.key = k; return w; }).filter(Boolean); }
  function marks() { return keys('marks-' + me + '-').map(function (k) { var w = read(k); if (w) w.key = k; return w && w.cells ? w : null; }).filter(Boolean); }
  function count(w) { return Object.keys(w.cells).reduce(function (n, p) { return n + Object.keys(w.cells[p]).length; }, 0); }
  function badge() {
    var n = me ? waiting().length + marks().length : 0;
    $('[data-outbox]').forEach(function (a) { a.hidden = !n; a.querySelector('.dot').textContent = n; a.setAttribute('aria-label', words(n, 'piece') + ' of work waiting to be sent'); });
    document.dispatchEvent(new CustomEvent('offline:changed'));
  }
  function post(url, data, csrf, key) {
    var h = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Offline-User': me }; if (key) h['X-Offline-Key'] = key;
    if (!(data instanceof FormData)) { h['Content-Type'] = 'application/json'; data = JSON.stringify(data); }
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: h, body: data });
  }
  function reason(r) {
    return r.json().catch(function () { return {}; }).then(function (j) {
      return Object.values(j.errors || {}).flat()[0] || (r.status === 404 ? 'This was changed or closed after you saved it, so it cannot be taken any more.' : j.message || 'The portal did not accept this.');
    });
  }
  // Sends one piece. Gives true to go on, false to stop because there is no connection or no session.
  function one(w, csrf) {
    var data = w.json;
    if (!data) { data = new FormData(); w.fields.forEach(function (f) { if (f[0] !== '_token') data.append(f[0], f[1]); }); }
    return post(w.url, data, csrf, w.id).then(function (r) {
      if (r.ok) return r.json().then(function (j) {
        store(w.key, null); log(w.title, j.message, j.to);
        toast(w.title + ': ' + (j.message || 'sent.'), 'success', j.to && w.json ? ['See the answers', j.to] : null);
        return w.page ? again(w.page).then(function () { return true; }) : true;
      });
      if (r.status === 401 || r.status === 419 || r.status === 429 || r.status >= 500) return false;
      return reason(r).then(function (why) { w.problem = why; store(w.key, w); return true; });
    });
  }
  // Sends the marks of one list. Marks that are refused stay here with the reason, so that none is lost without a word.
  function oneList(w, csrf) {
    var d = w.key.split('-').map(Number);
    return post('/marks/cells', { 'class': d[2], term: d[3], subject: d[4], cells: w.cells, was: w.was || {} }, csrf).then(function (r) {
      if (r.status === 401 || r.status === 419 || r.status === 429 || r.status >= 500) return false;
      if (!r.ok) return reason(r).then(function (why) { w.problem = why; store(w.key, w); return true; });
      return r.json().then(function (j) {
        var left = {}, why = [], n = count(w);
        Object.keys(j.errors || {}).forEach(function (p) { left[p] = {}; Object.keys(w.cells[p] || {}).forEach(function (c) { var x = j.errors[p][c] || j.errors[p]['*']; if (x) { left[p][c] = w.cells[p][c]; why.push(((w.names || {})[p] || '') + ': ' + x); } }); if (!Object.keys(left[p]).length) delete left[p]; });
        if (Object.keys(left).length) { w.cells = left; w.problem = why.join(' '); store(w.key, w); n -= count(w); } else store(w.key, null);
        if (n) { log(w.title, words(n, 'mark') + ' saved.', null); toast(w.title + ': ' + words(n, 'mark') + ' saved.', 'success'); }
        return again('/marks?class=' + d[2] + '&term=' + d[3] + '&subject=' + d[4]).then(function () { return true; });
      });
    });
  }
  function log(title, message, to) { var l = read('ns-sent-' + me) || []; l.unshift({ title: title, message: message || 'Sent.', to: to || null, at: Date.now() }); store('ns-sent-' + me, l.slice(0, 20)); }
  // The kept copy of a page follows what was just sent.
  function again(url) { return owner().then(function (o) { return o && +o.user === +me ? keep(url).catch(function () {}) : null; }); }

  // What was watched of a downloaded video without internet (lesson.js keeps it). It is sent when the connection is
  // back, whichever page is open. Parts the portal refuses are not kept: they could never be accepted.
  function watches(csrf) {
    return keys('ns-watch-' + me + '-').reduce(function (p, k) {
      return p.then(function (go) {
        var parts = read(k), root = k.split('-').pop();
        if (!go) return false;
        if (!Array.isArray(parts) || !parts.length) { store(k, null); return true; }
        return fetch('/learn/video/' + root + '/watched', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Offline-Watch': '1' }, body: JSON.stringify({ parts: parts.slice(0, 100) }) }).then(function (r) {
          if (r.status === 401 || r.status === 419 || r.status === 429 || r.status >= 500) return false;
          store(k, r.ok && parts.length > 100 ? parts.slice(100) : null);
          return true;
        });
      });
    }, Promise.resolve(true));
  }

  function flush(retry) {
    var here = document.getElementById('marks'), mine = here && here.hasAttribute('data-open') ? ['marks', me, here.dataset.class, here.dataset.term, here.dataset.subject].join('-') : null;
    var work = waiting().filter(function (w) { return retry || !w.problem; }), lists = marks().filter(function (w) { return w.key !== mine && (retry || !w.problem); });
    if (!me || (!work.length && !lists.length && !keys('ns-watch-' + me + '-').length)) return Promise.resolve(true);
    if (sending) return sending;
    var run = function () {
      return hello().then(function (h) {
        if (h.out || +h.user !== +me) return false;
        return work.map(function (w) { return function () { return read(w.key) ? one(w, h.csrf) : true; }; }).concat(lists.map(function (w) { return function () { return read(w.key) ? oneList(w, h.csrf) : true; }; }))
          .reduce(function (p, f) { return p.then(function (go) { return go ? f() : false; }); }, Promise.resolve(true))
          .then(function (go) { return go ? watches(h.csrf) : false; });
      });
    };
    sending = (navigator.locks ? navigator.locks.request('ns-send', run) : run()).catch(function () { return false; }).then(function (ok) { sending = null; badge(); return ok; });
    return sending;
  }

  window.Offline = { able: able, days: days, user: me, saved: !!savedAt, hello: hello, owner: owner, update: update, wipe: wipe, books: books, saveBook: saveBook, dropBook: drop, queue: queue, waiting: waiting, marks: marks, count: count,
    remove: function (k) { store(k, null); badge(); }, flush: flush, again: again, sent: function () { return read('ns-sent-' + me) || []; }, pack: function () { return caches.match('/offline/pack', { cacheName: PAGES }).then(function (r) { return r ? r.json() : null; }); },
    store: store, read: read, toast: toast, words: words, size: size, when: when, el: el };

  // ---- On every page -------------------------------------------------------------------------------------------------
  if (able) navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).catch(function () { /* the portal works as before */ });

  // Signing out without internet: the device forgets its pages at once, and the session ends when the connection is back.
  if (read('ns-leave')) {
    if (!me) store('ns-leave', null);
    else { hello().then(function (h) { return h.out ? null : post('/logout', {}, h.csrf); }).then(function () { store('ns-leave', null); location.href = '/login'; }).catch(function () {}); }
  }
  $('form[action="/logout"]').forEach(function (f) {
    var n = waiting().length + marks().length, b = f.querySelector('[data-confirm]');
    if (n && b) b.setAttribute('data-confirm', 'Do you really want to sign out? ' + words(n, 'piece') + ' of your work ' + (n === 1 ? 'is' : 'are') + ' not sent yet. It stays on this device until you sign in here again.');
    f.addEventListener('submit', function (e) {
      if (!able) return;
      e.preventDefault();
      Promise.all([wipe(), hello().catch(function () { return null; })]).then(function (x) {
        if (x[1] && x[1].csrf) { var t = f.querySelector('[name=_token]'); if (t) t.value = x[1].csrf; f.submit(); }
        else if (x[1]) location.href = '/login';
        else { store('ns-leave', 1); location.href = '/offline.html?out=1'; }
      });
    });
  });

  // Installing the app.
  var ask = null;
  function shown(on) { $('[data-install]').forEach(function (b) { b.hidden = !on; }); }
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); ask = e; shown(true); document.dispatchEvent(new CustomEvent('offline:install')); });
  window.addEventListener('appinstalled', function () { ask = null; shown(false); });
  $('[data-install]').forEach(function (b) { b.addEventListener('click', function () { if (ask) { ask.prompt(); ask = null; shown(false); } }); });

  if (!me) return;

  // Another person signed in on this device, or headquarters switched this off: the kept pages go.
  owner().then(function (o) {
    if (!o) return;
    if (+o.user !== +me || !days && !body.classList.contains('impersonating')) return wipe();
    // New lessons, tests and marks lists are fetched again once in twelve hours, when the connection is not a costly one.
    var net = navigator.connection || {};
    if (days && !savedAt && navigator.onLine && Date.now() - o.at > 43200000 && !net.saveData) setTimeout(function () { update().catch(function () {}); }, 8000);
  });

  var bar = null;
  function line(text, button, act) {
    if (!bar) { bar = el('div', 'of-bar'); bar.setAttribute('role', 'status'); body.prepend(bar); }
    bar.textContent = ''; bar.appendChild(el('span', '', text));
    if (button) { var b = el('button', 'btn btn-sm btn-secondary', button); b.type = 'button'; b.addEventListener('click', act); bar.appendChild(b); }
    bar.hidden = false;
  }
  function offline() { line(savedAt ? 'No internet. You see this page as it was on ' + when(savedAt) + '. Your work is kept on this device and sent later.' : 'No internet. Your work is kept on this device and sent when you are connected.'); }
  function back() {
    hello().then(function (h) {
      if (h.out) return line('You are connected, but signed out. Sign in to send your work.', 'Sign in', function () { location.href = '/login'; });
      if (bar) savedAt ? line('You are connected again.', 'Load the page again', function () { location.reload(); }) : bar.hidden = true;
      return flush();
    }).catch(function () {});
  }
  if (savedAt || !navigator.onLine) offline();
  window.addEventListener('offline', offline);
  window.addEventListener('online', function () { setTimeout(back, 600); });
  if (savedAt) setInterval(function () { if (!document.hidden) back(); }, 45000);
  else if (navigator.onLine) flush();
  setInterval(function () { if (!document.hidden && navigator.onLine && waiting().some(function (w) { return !w.problem; })) flush(); }, 60000);
  badge();

  // A course video may be on the device (lesson.js decides); every other video needs internet.
  if (savedAt) $('iframe,video,audio').forEach(function (v) { if (v.id === 'video-frame' && document.querySelector('[data-video-keep]')) return; v.replaceWith(el('p', 'of-note', 'Videos need internet. You can watch this when you are connected.')); });

  // Forms. A form with data-offline can wait on the device; every other form needs internet.
  $('form').forEach(function (f) {
    if ((f.getAttribute('method') || 'get').toLowerCase() !== 'post' || f.getAttribute('action') === '/logout') return;
    var title = f.getAttribute('data-offline'), start = /^\/learn\/test\/(\d+)\/start$/.exec(f.getAttribute('action') || ''), sure = false;
    f.addEventListener('submit', function (e) {
      if (sure || e.defaultPrevented) return;
      if (!title && !start) { if (savedAt || !navigator.onLine) { e.preventDefault(); toast('This needs internet. Try again when you are connected.', 'danger'); } return; }
      e.preventDefault();
      var by = e.submitter;
      (navigator.onLine ? hello() : Promise.reject()).then(function (h) {
        if (h.out) throw 0;
        var t = f.querySelector('[name=_token]'); if (t) t.value = h.csrf;
        sure = true;
        if (by && by.name) { var x = el('input'); x.type = 'hidden'; x.name = by.name; x.value = by.value; f.appendChild(x); }
        f.submit();
      }).catch(function () {
        if (start) { if (f.getAttribute('data-kind') === 'assessed') return toast('This test needs internet. Only practice works without it.', 'danger'); location.href = '/learn/offline?test=' + start[1]; return; }
        var data = new FormData(f), fields = [], files = false;
        if (by && by.name) data.append(by.name, by.value);
        data.forEach(function (v, k) { if (typeof v === 'string') fields.push([k, v]); else if (v.size) files = true; });
        if (files) return toast('A file can only be sent with internet. Take the file away, or send the form when you are connected.', 'danger');
        var day = data.get('day');
        if (!queue({ title: title + (day ? ', ' + day : ''), url: f.getAttribute('action') || here.pathname + here.search, fields: fields, page: here.pathname + here.search })) return toast('There is no room on this device. Your work is still on the page.', 'danger');
        toast('Kept on this device. It is sent when you are connected.', 'success', ['See what is waiting', '/offline']);
      });
    });
  });

  // A register opened from this device: choose the day, and begin with a clean list for a new one.
  $('[data-offline-day]').forEach(function (h) {
    if (!savedAt) return;
    // Nigeria is one hour ahead of UTC. Sunday to Saturday; the school's working weekdays come from the portal.
    var first = h.value, at = Date.now() + 3600000, days = +h.getAttribute('data-offline-day') || 31;
    function iso(ms) { return new Date(ms).toISOString().slice(0, 10); }
    function works(day) { return days & 1 << (new Date(day + 'T12:00:00Z').getUTCDay() + 6) % 7; }
    var today = iso(at), now = today; for (var i = 1; i < 7 && !works(now); i++) now = iso(at - i * 86400000);
    var l = el('label', 'of-day', 'Day of this register'), d = el('input');
    d.type = 'date'; d.max = today; d.value = now; l.appendChild(d); h.form.prepend(l);
    function set() {
      h.value = d.value || now; d.setCustomValidity(works(h.value) ? '' : 'The school does not work on this day. Choose another one.');
      if (h.value !== first) { first = h.value; $('select[name^="status"]', h.form).forEach(function (s) { s.selectedIndex = 0; s.dispatchEvent(new Event('change', { bubbles: true })); }); $('input[name^="note"]', h.form).forEach(function (n) { n.value = ''; }); }
    }
    d.addEventListener('change', set); set();
  });

  // "Keep on this device" on the page of a book.
  $('[data-save-book]').forEach(function (b) {
    var book = JSON.parse(b.getAttribute('data-save-book')), text = b.querySelector('span');
    if (!able || !days) return;
    function paint() { return books().then(function (l) { var have = l.some(function (x) { return x.id === book.id; }); b.dataset.have = have ? 1 : ''; text.textContent = have ? 'Kept on this device' : 'Keep to read without internet'; b.hidden = savedAt && !have; }); }
    paint();
    b.addEventListener('click', function () {
      if (b.disabled) return;
      if (b.dataset.have) return drop(book.id).then(paint).then(function () { toast('The book was taken off this device.'); });
      b.disabled = true; text.textContent = 'Saving…';
      owner().then(function (o) { return o && +o.user === +me ? null : update(); }).then(function () { return saveBook(book); }).then(function () { toast('You can read this book without internet now.', 'success'); })
        .catch(function (x) { toast(x.message || 'The book was not saved. Try again.', 'danger'); }).then(function () { b.disabled = false; return paint(); });
    });
  });
})();
