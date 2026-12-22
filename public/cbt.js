// Sitting a test: one question at a time, each answer saved by itself, the server's clock, and the keyboard (A to E,
// arrows). The page never holds a correct answer. If the line drops, answers wait on this device and are sent again.
// For practice without internet, practice.js builds the same page and passes "local": nothing is sent then, every answer
// stays in "waiting" on this device, and local.hand() gets all of them.
window.CbtRun = function (box, local) {
  'use strict';
  document.documentElement.classList.add('cbt-on');
  var form = box.querySelector('form'), qs = Array.prototype.slice.call(box.querySelectorAll('[data-q]')), nav = box.querySelectorAll('[data-go]');
  var id = box.dataset.attempt, csrf = document.querySelector('meta[name=csrf-token]').content, state = document.getElementById('cbt-state'), clock = document.getElementById('cbt-clock');
  var key = 'cbt-' + id, waiting = {}, sending = false, at = 0, done = false, retry = null;
  try { waiting = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) { waiting = {}; }

  function post(url, body) { return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) }); }
  function value(q) {
    var t = q.querySelector('[data-text]'); if (t) return t.value.trim();
    var on = Array.prototype.filter.call(q.querySelectorAll('input[data-choice]'), function (i) { return i.checked; }).map(function (i) { return +i.value; });
    return on.length ? on : null;
  }
  function has(q) { var v = value(q); return v !== null && v !== ''; }
  function paint() {
    var n = 0;
    qs.forEach(function (q, i) {
      var f = q.hasAttribute('data-flagged'), a = has(q); n += a ? 1 : 0;
      nav[i].className = 'cbt-n' + (a ? ' is-done' : '') + (f ? ' is-flag' : '') + (i === at ? ' is-now' : '');
      nav[i].setAttribute('aria-label', 'Question ' + (i + 1) + (a ? ', answered' : ', not answered') + (f ? ', flagged' : ''));
      i === at ? nav[i].setAttribute('aria-current', 'step') : nav[i].removeAttribute('aria-current');
    });
    document.getElementById('cbt-done').textContent = n;
    box.querySelector('[data-prev]').disabled = at === 0;
    box.querySelector('[data-next]').hidden = at === qs.length - 1;
  }
  function go(i, quiet) { if (i < 0 || i >= qs.length) return; at = i; qs.forEach(function (q, k) { q.hidden = k !== i; }); paint(); if (!quiet) qs[i].querySelector('h2').focus(); }
  function keep() { try { Object.keys(waiting).length ? localStorage.setItem(key, JSON.stringify(waiting)) : localStorage.removeItem(key); } catch (e) { /* still on the page */ } }
  function say(t, bad) { state.textContent = t; state.classList.toggle('is-bad', !!bad); }
  function queue(q) { waiting[q.dataset.q] = { answer: value(q), flagged: q.hasAttribute('data-flagged') }; keep(); paint(); send(); }
  function send() {
    if (local) { say(Object.keys(waiting).length ? 'Kept on this device' : ''); return Promise.resolve(); }
    var n = Object.keys(waiting)[0];
    if (sending || done || !n) return Promise.resolve();
    sending = true; say('Saving…'); clearTimeout(retry);
    var x = waiting[n], text = JSON.stringify(x);
    return post('/learn/attempt/' + id + '/answer', { n: +n, answer: x.answer, flagged: x.flagged }).then(function (r) {
      if (r.status === 409) { over(); return; }
      if (!r.ok) throw r;
      return r.json().then(function (d) {
        if (JSON.stringify(waiting[n]) === text) delete waiting[n];
        keep(); set(d.left); sending = false; say(Object.keys(waiting).length ? 'Saving…' : 'Saved'); return send();
      });
    }).catch(function () { sending = false; say('Not saved yet. Trying again…', true); retry = setTimeout(send, 4000); });
  }
  function over() { done = true; localStorage.removeItem(key); location.href = '/learn/attempt/' + id + '/result'; }
  function hand() {
    if (done) return; done = true; say('Handing in…');
    try { localStorage.removeItem(key); } catch (e) { /* nothing kept */ }
    if (local) { clearInterval(beat); document.removeEventListener('keydown', press); return local.hand(waiting); }
    form.submit();
  }

  // The clock follows the server: every reply brings the true time left.
  var ends = null, warned = false, beat = null;
  function set(left) { if (left === null || left === undefined) return; ends = Date.now() + left * 1000; }
  if (box.dataset.left !== '') { set(+box.dataset.left); tick(); beat = setInterval(tick, 1000); }
  function tick() {
    var s = Math.max(0, Math.round((ends - Date.now()) / 1000)), h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), p = function (v) { return (v < 10 ? '0' : '') + v; };
    clock.textContent = (h ? h + ':' : '') + p(m) + ':' + p(s % 60);
    clock.parentNode.classList.toggle('is-low', s <= 60);
    if (s <= 60 && !warned) { warned = true; say('One minute left.'); }
    if (s === 0) hand();
  }

  qs.forEach(function (q, i) {
    var w = waiting[q.dataset.q];
    if (w) {
      w.flagged ? q.setAttribute('data-flagged', '') : q.removeAttribute('data-flagged');
      var t = q.querySelector('[data-text]');
      if (t) t.value = w.answer || ''; else q.querySelectorAll('input[data-choice]').forEach(function (c) { c.checked = (w.answer || []).indexOf(+c.value) >= 0; });
    }
    var timer;
    q.addEventListener('change', function () { clearTimeout(timer); queue(q); });
    q.addEventListener('input', function (e) { if (!e.target.hasAttribute('data-text')) return; clearTimeout(timer); timer = setTimeout(function () { queue(q); }, 700); });
    var flag = q.querySelector('[data-flag]');
    function label() { flag.setAttribute('aria-pressed', q.hasAttribute('data-flagged')); flag.querySelector('span').textContent = q.hasAttribute('data-flagged') ? 'Flagged' : 'Flag'; }
    flag.addEventListener('click', function () { q.toggleAttribute('data-flagged'); label(); queue(q); }); label();
    nav[i].addEventListener('click', function () { go(i); });
  });
  box.querySelector('[data-prev]').addEventListener('click', function () { go(at - 1); });
  box.querySelector('[data-next]').addEventListener('click', function () { go(at + 1); });
  document.addEventListener('keydown', press);
  function press(e) {
    if (e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
    if (e.target.hasAttribute && e.target.hasAttribute('data-text')) return;
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); go(at + (e.key === 'ArrowRight' ? 1 : -1)); return; }
    var i = 'abcde'.indexOf(e.key.toLowerCase()); if (e.key.length !== 1 || i < 0) return;
    var c = qs[at].querySelectorAll('input[data-choice]')[i]; if (!c) return;
    e.preventDefault(); c.checked = c.type === 'radio' ? true : !c.checked; queue(qs[at]);
  }
  var ask = document.getElementById('cbt-hand');
  box.querySelector('[data-hand]').addEventListener('click', function (e) {
    e.preventDefault();
    var left = qs.length - qs.filter(has).length, flags = qs.filter(function (q) { return q.hasAttribute('data-flagged'); }).length;
    ask.querySelector('[data-words]').textContent = (left ? left + ' question' + (left > 1 ? 's have' : ' has') + ' no answer. ' : 'You answered every question. ') + (flags ? flags + ' flagged. ' : '') + 'You cannot change answers after handing in.';
    ask.showModal();
  });
  if (local) ask.querySelector('[data-close]').addEventListener('click', function () { ask.close(); });
  ask.querySelector('[data-yes]').addEventListener('click', function () { ask.close(); hand(); });

  if (box.dataset.kind === 'assessed') {
    var last = 0, left = function (w) { if (done || Date.now() - last < 1500) return; last = Date.now(); post('/learn/attempt/' + id + '/left', { event: w }).catch(function () { /* the test goes on */ }); };
    document.addEventListener('visibilitychange', function () { if (document.hidden) left('hidden'); });
    window.addEventListener('blur', function () { left('blur'); });
    var full = box.querySelector('[data-full]'), was = false;
    if (full && box.requestFullscreen) { full.hidden = false; full.addEventListener('click', function () { box.requestFullscreen().catch(function () { /* not allowed here */ }); }); }
    document.addEventListener('fullscreenchange', function () { if (document.fullscreenElement) was = true; else if (was) left('fullscreen'); });
  }
  window.addEventListener('online', send);
  go(0, true); send();
};
(function () { var box = document.getElementById('cbt'); if (box) window.CbtRun(box); })();
