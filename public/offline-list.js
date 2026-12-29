// Shown when a page is not on this device: the pages and books that are.
(function () {
  'use strict';
  var again = document.getElementById('of-again');
  if (/[?&]out=1/.test(location.search)) {
    document.getElementById('of-h').textContent = 'You are signed out';
    document.getElementById('of-p').textContent = 'Your pages were removed from this device. The portal ends your session as soon as this device is connected.';
    return;
  }
  again.href = location.pathname === '/offline.html' ? '/dashboard' : location.href;
  if (!('caches' in window)) return;
  function add(ul, href, text) { var li = document.createElement('li'), a = document.createElement('a'); a.href = href; a.textContent = text; li.appendChild(a); ul.appendChild(li); }
  caches.match('/__owner', { cacheName: 'ns-pages' }).then(function (r) { return r && r.json(); }).then(function (o) {
    if (!o || Date.now() - o.at > o.days * 86400000) return;
    var ul = document.querySelector('#of-kept ul');
    return caches.open('ns-pages').then(function (c) {
      return c.keys().then(function (all) { return Promise.all(all.map(function (q) { return c.match(q).then(function (r) { var u = new URL(q.url); return { href: u.pathname + u.search, title: decodeURIComponent(r.headers.get('X-Title') || '') }; }); })); });
    }).then(function (pages) {
      // One line for each title: a lesson kept both on its own and inside its course is shown once, with the shorter address.
      var seen = {};
      pages.filter(function (p) { return p.title && !/^\/(teach|learn\/lesson)\/\d|^\/marks\?.*subject=/.test(p.href); }).sort(function (a, b) { return a.title < b.title ? -1 : a.title > b.title ? 1 : a.href.length - b.href.length; })
        .filter(function (p) { var k = p.title.toLowerCase(); if (seen[k]) return false; seen[k] = 1; return true; }).slice(0, 40).forEach(function (p) { add(ul, p.href, p.title); });
      document.getElementById('of-kept').hidden = !ul.children.length;
    });
  }).catch(function () {});
})();
