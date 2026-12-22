// Marks grid: moving between boxes, pasting a block, checking the range, and saving by itself. Totals and grades are
// never worked out here; they come back from the server. Marks that cannot be sent stay on this device and are sent
// again when the connection returns.
(function () {
  'use strict';
  document.querySelectorAll('[data-send]').forEach(function (f) {
    f.addEventListener('change', function () {
      if (!f.files.length) return;
      var label = f.closest('label'), words = f.getAttribute('data-send');
      label.classList.add('is-busy');
      if (words) { var p = document.createElement('p'); p.className = 'ba-progress busy'; p.setAttribute('role', 'status'); p.textContent = words; f.form.parentNode.appendChild(p); }
      f.form.submit();
    });
  });

  var box = document.getElementById('marks');
  if (!box || !box.hasAttribute('data-open')) return;
  var rows = Array.prototype.slice.call(box.querySelectorAll('tr[data-row]'));
  var grid = rows.map(function (r) { return Array.prototype.slice.call(r.querySelectorAll('[data-c]')); });
  var cells = [].concat.apply([], grid);
  var state = document.getElementById('mk-state'), csrf = document.querySelector('meta[name=csrf-token]').content;
  var key = 'marks-' + [box.dataset.user, box.dataset.class, box.dataset.term, box.dataset.subject].join('-');
  var decimals = box.dataset.decimals === '1', waiting = {}, sending = false, timer = null, wait = 2000;

  // What a box showed when the page was made. The server compares it, so a mark somebody changed meanwhile is not lost.
  cells.forEach(function (c) { c.dataset.was = c.tagName === 'SELECT' ? (c.querySelector('option[selected]') || { value: '' }).value : c.defaultValue; });

  function person(c) { return c.closest('tr').getAttribute('data-row'); }
  function say(words, kind) { state.textContent = words; state.className = 'mk-state' + (kind ? ' is-' + kind : ''); }
  function problem(c) {
    if (c.hasAttribute('data-text')) return '';
    var v = c.value.trim().toUpperCase();
    if (v === '' || /^(A|ABS|X|EX)$/.test(v)) return '';
    if (!/^\d{1,4}(\.\d)?$/.test(v)) return /^\d+\.\d+$/.test(v) ? 'Use at most one decimal place' : 'Type a number, A or X';
    if (!decimals && /\./.test(v) && !/\.0$/.test(v)) return 'Use a whole number';
    return parseFloat(v) > parseFloat(c.dataset.max) ? 'The highest mark is ' + c.dataset.max : '';
  }
  function mark(c, words) {
    c.classList.toggle('is-bad', !!words);
    words ? c.setAttribute('aria-invalid', 'true') : c.removeAttribute('aria-invalid');
    c.title = words || '';
  }
  function count() {
    var n = { complete: 0, incomplete: 0, invalid: 0 };
    rows.forEach(function (r) { r.querySelector('.is-bad') ? n.invalid++ : n[r.dataset.state]++; });
    Object.keys(n).forEach(function (k) { var b = box.querySelector('[data-n="' + k + '"]'); b.textContent = n[k]; if (k === 'invalid') b.parentNode.hidden = !n[k]; });
  }
  function keep() {
    var all = Object.keys(waiting), names = {}, title = document.querySelector('.page-header h1'), sub = document.querySelector('.page-header p');
    all.forEach(function (p) { var n = box.querySelector('tr[data-row="' + p + '"] strong'); names[p] = n ? n.textContent : ''; });
    try { all.length ? localStorage.setItem(key, JSON.stringify({ cells: waiting, was: before(waiting), names: names, title: (title ? title.textContent : 'Marks') + (sub ? ', ' + sub.textContent : '') })) : localStorage.removeItem(key); } catch (e) { /* storage is full or off: the marks stay on the page */ }
  }
  function before(q) { var out = {}; Object.keys(q).forEach(function (p) { out[p] = {}; Object.keys(q[p]).forEach(function (code) { var c = box.querySelector('tr[data-row="' + p + '"] [data-c="' + code + '"]'); if (c) out[p][code] = c.dataset.was; }); }); return out; }
  function size(q) { return Object.keys(q).reduce(function (n, p) { return n + Object.keys(q[p]).length; }, 0); }

  function changed(c) {
    var words = problem(c);
    mark(c, words);
    var p = person(c), code = c.dataset.c;
    if (words) { if (waiting[p]) { delete waiting[p][code]; if (!Object.keys(waiting[p]).length) delete waiting[p]; } }
    else { (waiting[p] = waiting[p] || {})[code] = c.value.trim(); c.classList.remove('is-saved'); }
    keep(); count();
    if (size(waiting)) { say('Saving…'); later(700); }
  }
  function later(ms) { clearTimeout(timer); timer = setTimeout(send, ms); }

  function send() {
    if (sending || !size(waiting)) return;
    sending = true;
    var out = waiting; waiting = {};
    var net = window.Offline, saved = net && net.saved;
    // A page from this device may hold an old form token, so it asks for a new one first.
    (saved ? net.hello().then(function (h) { if (h.out || +h.user !== +box.dataset.user) throw { stop: 'You are signed out. Sign in, then open this list again. Your marks are kept on this device.', hold: true }; csrf = h.csrf; }) : Promise.resolve()).then(function () { return fetch(box.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({ class: +box.dataset.class, term: +box.dataset.term, subject: +box.dataset.subject, cells: out, was: before(out) }) }); }).then(function (r) {
      if (r.status === 401 || r.status === 419) throw { stop: 'You have been signed out. Sign in again in another tab, then reload this page. Your marks are kept on this device.', hold: true };
      if (r.status === 422 || r.status === 403) return r.json().then(function (j) { throw { stop: Object.values(j.errors || {}).flat()[0] || j.message || 'These marks cannot be saved.' }; });
      if (!r.ok) throw {};
      return r.json();
    }).then(function (j) {
      sending = false; wait = 2000;
      Object.keys(out).forEach(function (p) {
        var r = box.querySelector('tr[data-row="' + p + '"]'), wrong = (j.errors || {})[p] || {};
        if (!r) return;
        Object.keys(out[p]).forEach(function (code) {
          var c = r.querySelector('[data-c="' + code + '"]'), words = wrong[code] || wrong['*'] || (code === 'note' && wrong.comment);
          if (!c) return;
          var now = ((j.now || {})[p] || {})[code];
          if (now !== undefined) c.dataset.was = now; else if (!words) c.dataset.was = out[p][code];
          if (words) mark(c, words); else { c.classList.add('is-saved'); }
        });
        var line = (j.lines || {})[p];
        if (line) { r.dataset.state = line.state; r.querySelectorAll('[data-l]').forEach(function (t) { t.textContent = line[t.dataset.l]; }); }
      });
      keep(); count();
      if (size(waiting)) later(300);
      else say(box.querySelector('.is-bad') ? 'Saved at ' + j.at + '. Boxes in red are not saved.' : 'All marks saved at ' + j.at, box.querySelector('.is-bad') ? 'bad' : 'good');
      if (net && !size(waiting)) { clearTimeout(box.again); box.again = setTimeout(function () { net.again(location.pathname + location.search); }, 4000); }
    }).catch(function (x) {
      sending = false;
      Object.keys(out).forEach(function (p) { waiting[p] = Object.assign({}, out[p], waiting[p] || {}); });
      if (x && x.stop) { if (!x.hold) waiting = {}; keep(); say(x.stop, 'bad'); return; }
      keep();
      var n = size(waiting);
      say('No connection. ' + n + (n === 1 ? ' mark is' : ' marks are') + ' kept on this device and sent when you are connected.', 'bad');
      wait = Math.min(wait * 2, 30000); later(wait);
    });
  }
  window.addEventListener('online', function () { later(100); });
  // What waits is also kept on the device, so without a connection the teacher may leave the page.
  Unsaved(function () { return (size(waiting) && navigator.onLine && !(window.Offline && window.Offline.saved)) || sending; });

  function go(r, c) { var t = grid[r] && grid[r][c]; if (t) { t.focus(); if (t.select) t.select(); } return !!t; }
  cells.forEach(function (c) {
    c.addEventListener('input', function () { if (c.hasAttribute('data-text')) { clearTimeout(c.t); c.t = setTimeout(function () { changed(c); }, 900); } else changed(c); });
    c.addEventListener('blur', function () { if (!c.hasAttribute('data-text')) c.value = c.value.trim().toUpperCase(); });
    c.addEventListener('focus', function () { if (c.select && !c.hasAttribute('data-text')) c.select(); });
    c.addEventListener('keydown', function (e) {
      if (c.tagName === 'TEXTAREA' || c.tagName === 'SELECT') return;
      var r = rows.indexOf(c.closest('tr')), i = grid[r].indexOf(c), all = c.selectionStart === 0 && c.selectionEnd === c.value.length;
      var to = { Enter: [e.shiftKey ? -1 : 1, 0], ArrowDown: [1, 0], ArrowUp: [-1, 0], ArrowLeft: all || c.selectionEnd === 0 ? [0, -1] : null, ArrowRight: all || c.selectionStart === c.value.length ? [0, 1] : null }[e.key];
      if (!to) return;
      e.preventDefault();
      if (!go(r + to[0], i + to[1]) && e.key === 'Enter') go(0, i + 1);
    });
    c.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text');
      if (c.hasAttribute('data-text') || !/[\t\n]/.test(text.trim())) return;
      e.preventDefault();
      var r = rows.indexOf(c.closest('tr')), i = grid[r].indexOf(c);
      text.replace(/\r/g, '').replace(/\n$/, '').split('\n').forEach(function (line, y) {
        line.split('\t').forEach(function (v, x) { var t = grid[r + y] && grid[r + y][i + x]; if (t && t.tagName === 'INPUT') { t.value = v.trim(); changed(t); } });
      });
    });
  });

  // Marks left from a lost connection.
  try { var left = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) { left = {}; }
  var was = left && left.was || {}; left = left && left.cells || {};
  Object.keys(left).forEach(function (p) {
    Object.keys(left[p]).forEach(function (code) { var c = box.querySelector('tr[data-row="' + p + '"] [data-c="' + code + '"]'); if (c) { if ((was[p] || {})[code] !== undefined) c.dataset.was = was[p][code]; c.value = left[p][code]; changed(c); } });
  });
})();
