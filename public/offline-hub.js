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
        $('of-title').textContent = 'Ready to use without internet';
        $('of-state').textContent = (pack && pack.practice.length ? O.words(pack.practice.length, 'practice test') + ' and ' : '') + O.words(n, 'page') + ' kept. Last updated ' + O.when(o.at) + '. Connect at least once in ' + O.words(o.days, 'day') + ' to keep them.';
      } else if (!busy) { $('of-title').textContent = 'Not switched on'; }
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
    return O.update(function (n, all, what) { bar.max = all; bar.value = n; $('of-state').textContent = what + ': ' + n + ' of ' + all + '. Stay on this page until it is done.'; })
      .then(function () { O.toast('Ready. You can use the portal without internet now.', 'success'); }).catch(function (e) { O.toast(O.saved || !navigator.onLine ? 'Connect first, then try again.' : e.message || 'It was not finished. Try again.', 'danger'); })
      .then(function () { busy = false; bar.hidden = true; return status(); }).then(books);
  }
  $('of-on').addEventListener('click', fetchAll); $('of-update').addEventListener('click', fetchAll);
  $('of-off').addEventListener('click', function () { O.wipe().then(status).then(books).then(videos).then(function () { O.toast('The pages, books and videos were removed from this device.'); }); });
  $('of-send').addEventListener('click', function () { var b = this; b.disabled = true; O.flush(true).then(function (ok) { b.disabled = false; if (!ok) O.toast('There is no connection, or you are signed out. Your work is still here.', 'danger'); }); });
  document.addEventListener('offline:changed', work);
  status().then(books).then(videos); work();
})();
