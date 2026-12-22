// Practice without internet. The questions were kept on this device without their answers, so nobody can look them up here.
// The answers given wait on the device; the portal marks them when it is connected, and then shows the right answers.
(function () {
  'use strict';
  var O = window.Offline, list = document.getElementById('pr-list'), stage = document.getElementById('pr-stage'), note = document.getElementById('pr-note');
  if (!list || !O) return;
  var el = O.el, LETTERS = 'ABCDEFGHIJ';
  function state(t) { return 'ns-practice-' + O.user + '-' + t.id; }
  function icon(n) { var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), u = document.createElementNS('http://www.w3.org/2000/svg', 'use'); s.setAttribute('class', 'icon'); s.setAttribute('aria-hidden', 'true'); u.setAttribute('href', '/vendor/lucide/icons.svg#' + n); s.appendChild(u); return s; }
  function say(text) { note.textContent = text; note.hidden = !text; }
  function mix(a) { a = a.slice(); for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)), x = a[i]; a[i] = a[j]; a[j] = x; } return a; }
  function queued(t) { return O.waiting().filter(function (w) { return w.test === t.id; }).length; }
  function left(t) { return t.left === null ? null : Math.max(0, t.left - queued(t)); }

  function menu(pack) {
    stage.textContent = ''; stage.hidden = true; list.hidden = false; list.textContent = ''; document.documentElement.classList.remove('cbt-on');
    if (!pack.practice.length) { say('There is no practice for your class on this device. Connect, open "Use without internet" and press "Update now".'); return; }
    var by = {};
    pack.practice.forEach(function (t) { (by[t.subject] = by[t.subject] || []).push(t); });
    Object.keys(by).forEach(function (s) {
      list.appendChild(el('h2', 'lh-h', s));
      var box = el('div', 'lh-tests'); list.appendChild(box);
      by[s].forEach(function (t) {
        var c = el('section', 'card lh-test'), n = left(t), going = O.read(state(t)), wait = queued(t);
        c.appendChild(el('h3', '', t.title));
        c.appendChild(el('p', 'muted', [t.term + (t.week ? ', week ' + t.week : ''), O.words(t.draw || t.questions.length, 'question'), t.minutes ? O.words(t.minutes, 'minute') : ''].filter(Boolean).join(' · ')));
        if (wait) c.appendChild(el('p', 'of-wait', O.words(wait, 'try', 'tries') + ' waiting to be marked'));
        if (n === 0 && !going) c.appendChild(el('p', 'muted', 'You have used all your attempts.'));
        else { var b = el('button', 'btn'); b.type = 'button'; b.appendChild(icon('play')); b.appendChild(document.createTextNode(going ? 'Continue' : wait ? 'Try again' : 'Start')); b.addEventListener('click', function () { take(pack, t); }); var f = el('div', 'page-actions'); f.appendChild(b); c.appendChild(f); }
        box.appendChild(c);
      });
    });
  }

  function begin(t) {
    var order = t.questions.map(function (q, i) { return i; });
    if (t.random || t.shuffle) order = mix(order);
    if (t.random) { order = order.slice(0, t.draw); if (!t.shuffle) order.sort(function (a, b) { return a - b; }); }
    var s = { v: t.v, started: Date.now(), ends: t.minutes ? Date.now() + t.minutes * 60000 : null, order: order.map(function (i) { var q = t.questions[i], k = q.options.map(function (o) { return o.key; }); return { i: i, options: t.mix && (q.type === 'single' || q.type === 'multiple') ? mix(k) : k }; }) };
    O.store(state(t), s);
    return s;
  }
  function picture(id, alt) { var p = el('img', 'qz-pic'); p.src = '/learn/file/' + id; p.alt = alt || ''; return p; }

  // The same page as a test online, built here so that cbt.js can run it.
  function take(pack, t) {
    var s = O.read(state(t));
    if (s && s.v !== t.v) s = null;
    s = s || begin(t);
    say(''); list.hidden = true; stage.hidden = false; stage.textContent = '';
    var box = document.getElementById('pr-frame').content.firstElementChild.cloneNode(true);
    box.id = 'cbt'; box.dataset.attempt = 'local-' + O.user + '-' + t.id; box.dataset.kind = 'practice'; box.dataset.left = s.ends ? Math.max(0, Math.round((s.ends - Date.now()) / 1000)) : '';
    box.querySelector('[data-name]').textContent = t.title; box.querySelector('[data-subject]').textContent = t.subject; box.querySelector('[data-all]').textContent = s.order.length;
    if (!s.ends) box.querySelector('.cbt-time').remove();
    if (t.instructions) box.querySelector('[data-say]').textContent = t.instructions; else box.querySelector('[data-say]').remove();
    var main = box.querySelector('.cbt-main'), move = box.querySelector('.cbt-move'), grid = box.querySelector('.cbt-grid');
    s.order.forEach(function (x, k) {
      var q = t.questions[x.i], n = k + 1, c = el('section', 'card cbt-q'), top = el('div', 'cbt-top'), h = el('h2', '', 'Question ' + n + ' ');
      c.dataset.q = n; h.id = 'qh-' + n; h.tabIndex = -1; h.appendChild(el('small', '', 'of ' + s.order.length)); c.setAttribute('aria-labelledby', h.id); top.appendChild(h);
      var flag = el('button', 'btn btn-secondary btn-sm cbt-flag'); flag.type = 'button'; flag.setAttribute('data-flag', ''); flag.appendChild(icon('flag')); flag.appendChild(el('span', '', 'Flag')); top.appendChild(flag); c.appendChild(top);
      // The portal cleaned this text before it sent it; the page itself allows no scripts in it either.
      var text = el('div', 'rich cbt-text'); text.innerHTML = q.body; c.appendChild(text);
      if (q.image) c.appendChild(picture(q.image, pack.alts && pack.alts[q.image]));
      if (q.options.length) {
        var f = el('fieldset', 'cbt-options'); f.appendChild(el('legend', '', q.type === 'multiple' ? 'Choose all the correct answers' : 'Choose one answer'));
        x.options.forEach(function (key, j) {
          var o = q.options.filter(function (o) { return o.key === key; })[0], l = el('label', 'cbt-option'), i = el('input');
          i.type = q.type === 'multiple' ? 'checkbox' : 'radio'; i.name = 'answer[' + n + '][]'; i.value = key; i.setAttribute('data-choice', '');
          var w = el('span', 'rich'); w.innerHTML = o.text || ''; l.append(i, el('b', '', LETTERS[j]), w); if (o.image) l.appendChild(picture(o.image, pack.alts && pack.alts[o.image])); f.appendChild(l);
        });
        c.appendChild(f);
      } else {
        var wr = el('label', 'cbt-write', 'Your answer'), inp = el('input'); inp.setAttribute('data-text', ''); inp.maxLength = 100; inp.autocomplete = 'off'; if (q.type === 'numeric') inp.inputMode = 'decimal'; wr.appendChild(inp); c.appendChild(wr);
      }
      c.appendChild(el('small', 'muted', q.marks + (q.marks === 1 ? ' mark' : ' marks')));
      main.insertBefore(c, move);
      var g = el('button', 'cbt-n', n); g.type = 'button'; g.dataset.go = n; grid.appendChild(g);
    });
    stage.appendChild(box);
    if (window.PortalMath) box.querySelectorAll('.rich').forEach(window.PortalMath.render);
    window.CbtRun(box, { hand: function (given) { hand(pack, t, s, given); } });
  }

  function hand(pack, t, s, given) {
    var ended = Math.min(Date.now(), s.ends || Infinity);
    var ok = O.queue({ title: t.title, url: '/learn/offline/' + t.id, test: t.id, page: '/learn/practice', json: { v: s.v, started: new Date(s.started).toISOString(), ended: new Date(Math.max(ended, s.started)).toISOString(),
      questions: s.order.map(function (x, k) { var g = given[k + 1] || {}; return { i: x.i, options: x.options, answer: g.answer === undefined ? null : g.answer, flagged: !!g.flagged }; }) } });
    if (!ok) { say('There is no room on this device to keep your answers. Connect now and they are sent at once.'); }
    O.store(state(t), null);
    document.documentElement.classList.remove('cbt-on');
    stage.textContent = '';
    var d = el('section', 'lh-done is-pass'); d.appendChild(el('p', 'lh-over', t.subject)); d.appendChild(el('h1', '', t.title)); var big = el('p', 'lh-percent', 'Handed in'); d.appendChild(big);
    var p = el('p', '', 'Your answers are kept on this device. You see your score and the right answers when you are connected.'); d.appendChild(p);
    var a = el('div', 'page-actions'), m = el('button', 'btn', 'More practice'); m.type = 'button'; m.addEventListener('click', function () { menu(pack); }); a.appendChild(m); d.appendChild(a); stage.appendChild(d); window.scrollTo(0, 0);
    if (navigator.onLine) O.flush().then(function () { var last = O.sent()[0]; if (last && last.title === t.title && last.to && Date.now() - last.at < 15000) location.href = last.to; });
  }

  O.pack().then(function (pack) {
    if (!pack || !pack.practice) { say('No practice is kept on this device yet. Open "Use without internet" while you are connected and switch it on.'); return; }
    var want = +new URLSearchParams(location.search).get('test'), t = pack.practice.filter(function (x) { return x.id === want; })[0];
    if (t && (left(t) !== 0 || O.read(state(t)))) take(pack, t);
    else { menu(pack); if (want && !t) say('That practice is not on this device. Choose another one.'); }
  });
})();
