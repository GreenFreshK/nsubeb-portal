// The page "Use without internet": switch on, update, remove, what waits to be sent, and the books on this device.
(function () {
  'use strict';
  var O = window.Offline, box = document.getElementById('of');
  if (!O || !box || !O.days) return;
  function $(id) { return document.getElementById(id); }
  if (!O.able) { $('of-cannot').hidden = false; return; }
  var el = O.el, busy = false, pack = null, bar = $('of-bar');
  function list(id, rows) { var s = $(id), ul = s.querySelector('ul'); ul.textContent = ''; rows.forEach(function (r) { ul.appendChild(r); }); s.hidden = !rows.length; }
  function button(text, kind, act) { var b = el('button', 'btn btn-sm ' + kind, text); b.type = 'button'; b.addEventListener('click', function () { act(b); }); return b; }
  function row(title, about, buttons, problem) {
    var li = el('li', problem ? 'is-bad' : ''), w = el('div'); w.appendChild(el('strong', '', title)); if (about) w.appendChild(el('small', 'muted', about)); if (problem) w.appendChild(el('p', 'of-problem', problem));
    li.appendChild(w); var a = el('div', 'page-actions'); buttons.forEach(function (b) { a.appendChild(b); }); li.appendChild(a); return li;
  }

  function status() {
    return Promise.all([O.owner(), O.pack(), caches.open('ns-pages').then(function (c) { return c.keys(); })]).then(function (x) {
      var o = x[0] && +x[0].user === +O.user ? x[0] : null; pack = o ? x[1] : null;
      var n = x[2].filter(function (r) { return !/\/__|\/offline\/pack|\/learn\/file\//.test(r.url); }).length;
      $('of-on').hidden = !!o || busy; $('of-update').hidden = $('of-off').hidden = !o || busy;
      if (o) {
        var until = new Date(o.at + o.days * 86400000).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
        $('of-title').textContent = 'Everything is on this device';
        $('of-state').textContent = [pack && pack.practice.length ? O.words(pack.practice.length, 'practice test') : '', O.words(n, 'page'), pack && pack.videos && pack.videos.length ? O.words(pack.videos.length, 'video') : ''].filter(Boolean).join(', ') + '. Downloaded ' + O.when(o.since || o.at) + ', updated ' + O.when(o.at) + '.';
        $('of-now').hidden = false; $('of-now').textContent = 'You can use it without internet until ' + until + '. Then press "Download again".';
      } else if (!busy) { $('of-title').textContent = 'Nothing is on this device yet'; $('of-now').hidden = true; }
    });
  }
  function books() {
    var s = $('of-books'); if (!s) return Promise.resolve();
    return O.books().then(function (have) {
      var kept = {}; have.forEach(function (b) { kept[b.id] = b; });
      var all = pack ? pack.books : [], miss = all.filter(function (b) { return !kept[b.id] && b.mine; }), total = miss.reduce(function (n, b) { return n + b.size; }, 0);
      list('of-books', all.map(function (b) {
        return row(b.title, b.about + ' · ' + O.size(b.size) + (kept[b.id] ? ' · kept on this device' : ''), kept[b.id]
          ? [(function () { var a = el('a', 'btn btn-sm', 'Read'); a.href = '/elibrary/' + b.id + (b.format === 'pdf' ? '/book' : ''); return a; })(), button('Remove', 'btn-secondary', function () { O.dropBook(b.id).then(books); })]
          : [button('Keep', 'btn-secondary', function (x) { x.disabled = true; x.textContent = 'Saving…'; O.saveBook(b).catch(function (e) { O.toast(e.message || 'The book was not saved.', 'danger'); }).then(books); })]);
      }));
      var b = $('of-all'); b.hidden = miss.length < 2 || O.saved; b.textContent = 'Keep all ' + miss.length + ' for me (' + O.size(total) + ')';
      b.onclick = function () { b.disabled = true; miss.reduce(function (p, x, i) { return p.then(function () { b.textContent = 'Saving ' + (i + 1) + ' of ' + miss.length + '…'; return O.saveBook(x).catch(function () {}); }); }, Promise.resolve()).then(function () { b.disabled = false; return books(); }); };
    });
  }
  // Videos the learner downloaded from a course (lesson.js). They go by themselves when their days are over.
  function videos() {
    if (!$('of-videos')) return Promise.resolve();
    return caches.open('ns-videos').then(function (c) {
      return c.keys().then(function (keys) { return Promise.all(keys.map(function (k) { return c.match(k).then(function (r) { return [k, r]; }); })); }).then(function (all) {
        list('of-videos', all.filter(function (x) { return x[1] && +(x[1].headers.get('X-Until') || 0) > Date.now(); }).map(function (x) {
          var h = x[1].headers, a = el('a', 'btn btn-sm', 'Watch'); a.href = h.get('X-Page') || '/learn/lessons';
          var until = new Date(+h.get('X-Until')).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
          return row(decodeURIComponent(h.get('X-Title') || 'Video'), O.size(+h.get('Content-Length') || 0) + ' · on this device until ' + until, [a, button('Remove', 'btn-secondary', function () {
            Ask('Remove this video from this device? You can download it again later.', { title: 'Remove video', yes: 'Remove', danger: true }).then(function (y) { if (y) c.delete(x[0]).then(videos); });
          })]);
        }));
      });
    }).catch(function () { /* the browser keeps nothing */ });
  }
  function work() {
    var forms = O.waiting(), marks = O.marks();
    function gone(w) { return button('Delete', 'btn-secondary', function () { Ask('Delete this work? It was not sent, and it cannot be brought back.', { title: 'Delete this work', yes: 'Delete', danger: true }).then(function (ok) { if (ok) O.remove(w.key); }); }); }
    list('of-waiting', forms.map(function (w) { return row(w.title, 'Done ' + O.when(w.at), [gone(w)], w.problem); }).concat(marks.map(function (w) {
      var p = w.key.split('-'), a = el('a', 'btn btn-sm btn-secondary', 'Open the list'); a.href = '/marks?class=' + p[2] + '&term=' + p[3] + '&subject=' + p[4];
      return row(w.title || 'Marks', O.words(O.count(w), 'mark'), [a, gone(w)], w.problem);
    })));
    list('of-sent', O.sent().slice(0, 10).map(function (w) { var b = []; if (w.to && /^\/learn\/attempt\//.test(w.to)) { var a = el('a', 'btn btn-sm btn-secondary', 'See the answers'); a.href = w.to; b.push(a); } return row(w.title, w.message + ' · ' + O.when(w.at), b); }));
  }
  function fetchAll() {
    busy = true; bar.hidden = false; bar.value = 0; $('of-title').textContent = 'Saving to this device…'; $('of-state').textContent = 'Stay on this page until it is done.'; $('of-on').hidden = $('of-update').hidden = $('of-off').hidden = true;
    return O.update(function (n, all, what) { bar.max = all; bar.value = n; $('of-state').textContent = what + ' · ' + Math.round(n * 100 / Math.max(1, all)) + '% done. Stay on this page until it is done.'; }, !!box.querySelector('[data-videos="1"]'))
      .then(function (p) { O.toast(p && p.failed ? 'Ready, but ' + O.words(p.failed, 'video') + ' could not be downloaded. Press "Download again" later.' : 'Everything is on this device. You can use it without internet now.', p && p.failed ? 'warning' : 'success'); }).catch(function (e) { O.toast(O.saved || !navigator.onLine ? 'Connect first, then try again.' : e.message || 'It was not finished. Try again.', 'danger'); })
      .then(function () { busy = false; bar.hidden = true; return status(); }).then(books).then(videos);
  }
  function ask() {
    var vids = box.querySelector('[data-videos="1"]');
    Ask('Download everything to this device for ' + O.words(O.days, 'day') + '? ' + (vids ? 'It includes all the videos of your courses, which are large: use Wi-Fi if you can. ' : '') + 'Keep this page open until it is done.', { title: 'Download everything', yes: 'Download' }).then(function (y) { if (y) fetchAll(); });
  }
  $('of-on').addEventListener('click', ask); $('of-update').addEventListener('click', ask);
  $('of-off').addEventListener('click', function () { O.wipe().then(status).then(books).then(videos).then(function () { O.toast('The pages, books and videos were removed from this device.'); }); });
  $('of-send').addEventListener('click', function () { var b = this; b.disabled = true; O.flush(true).then(function (ok) { b.disabled = false; if (!ok) O.toast('There is no connection, or you are signed out. Your work is still here.', 'danger'); }); });
  document.addEventListener('offline:changed', work);
  status().then(books).then(videos); work();
})();
