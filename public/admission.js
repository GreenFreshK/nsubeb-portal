// Bulk learner admission (/learners/bulk) and staff onboarding (/staff/bulk, /office-staff/bulk): the entry table, paste, templates and photo reading. The server checks everything again.
(function () {
  'use strict';
  var form = document.getElementById('bulk-admission');
  if (!form) return;
  var body = document.getElementById('ba-rows'), tpl = document.getElementById('ba-row'), entry = document.getElementById('ba-entry');
  var session = document.getElementById('ba-session'), klass = document.getElementById('ba-class'), arm = document.getElementById('ba-arm'), full = document.getElementById('ba-full'), size = document.getElementById('ba-size');
  var FIELDS = (form.dataset.fields || 'first_name,middle_name,surname,gender,religion').split(','), PEOPLE = form.dataset.people || 'learners', SAVE = form.dataset.save || 'Admit learners', LIMIT = Number(form.dataset.limit), START = 20, leaving = false;
  var $ = function (s, root) { return (root || form).querySelector(s); }, all = function (s, root) { return Array.prototype.slice.call((root || form).querySelectorAll(s)); };
  var rows = function () { return all('tr', body); };
  var cell = function (row, f) { return $('[data-f="' + f + '"]', row); };
  var used = function (row) { return FIELDS.some(function (f) { return cell(row, f).value.trim() !== ''; }); };

  function add(n) { for (var i = 0; i < n && rows().length < LIMIT; i++) body.appendChild(tpl.content.cloneNode(true)); refresh(); }
  function refresh() {
    var list = rows(), filled = list.filter(used).length, check = all('.ba-unsure', body).length;
    list.forEach(function (r, i) { $('.ba-no', r).textContent = i + 1; r.classList.toggle('ba-used', used(r)); });
    [['filled', filled], ['empty', list.length - filled], ['total', list.length], ['check', check]].forEach(function (c) { all('[data-count="' + c[0] + '"]').forEach(function (el) { el.textContent = c[1]; }); });
    $('[data-check-note]').hidden = !check;
    $('[data-admit]').disabled = !filled;
    all('[data-add-rows]').forEach(function (b) { b.disabled = list.length >= LIMIT; });
  }
  // "F", "female" and "Female" all choose Female; words that match nothing leave the list empty and marked.
  function pick(select, text) {
    var t = String(text || '').trim().toLowerCase().replace(/^(muslim|moslem)$/, 'islam');
    if (!t) { select.value = ''; return true; }
    var hit = Array.prototype.filter.call(select.options, function (o) { return o.value && (o.value === t || o.text.toLowerCase() === t); });
    if (!hit.length) hit = Array.prototype.filter.call(select.options, function (o) { return o.value && o.text.toLowerCase().indexOf(t) === 0; });
    select.value = hit.length === 1 ? hit[0].value : '';
    return hit.length === 1;
  }
  // Dates of birth are day/month/year. 1984-11-05, 5-11-1984, 5.11.1984 and 05111984 are written as 05/11/1984.
  function day(v) {
    var t = String(v || '').trim(), m = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(t);
    if (m) t = m[3] + '/' + m[2] + '/' + m[1]; else if (/^\d{8}$/.test(t)) t = t.slice(0, 2) + '/' + t.slice(2, 4) + '/' + t.slice(4);
    m = /^(\d{1,2})[\/.\- ]+(\d{1,2})[\/.\- ]+(\d{4})$/.exec(t);
    return m ? ('0' + m[1]).slice(-2) + '/' + ('0' + m[2]).slice(-2) + '/' + m[3] : t.slice(0, 20);
  }
  function whole(t) {
    var m = /^(\d\d)\/(\d\d)\/(\d{4})$/.exec(t), d = m && new Date(Number(m[3]), m[2] - 1, Number(m[1]));
    return !!m && d.getDate() === Number(m[1]) && d.getMonth() === m[2] - 1 && d < new Date();
  }
  function put(row, f, v) {
    var el = cell(row, f), ok = true;
    if (el.tagName === 'SELECT') ok = pick(el, v); else if (f === 'birth') { el.value = day(v); ok = !el.value || whole(el.value); } else el.value = String(v || '').replace(/\s+/g, ' ').trim().slice(0, 60);
    el.classList.toggle('ba-unsure', !ok);
  }
  function fill(data) {
    var free = rows().filter(function (r) { return !used(r); }), left = 0;
    data.forEach(function (d) {
      if (!free.length) { if (rows().length >= LIMIT) { left++; return; } add(1); free = [rows().pop()]; }
      var row = free.shift();
      FIELDS.forEach(function (f) { put(row, f, d[f]); });
      (d.unsure || []).forEach(function (f) { if (FIELDS.indexOf(f) >= 0) cell(row, f).classList.add('ba-unsure'); });
    });
    refresh();
    return left;
  }

  body.addEventListener('input', function (e) { e.target.classList.remove('ba-unsure', 'ba-bad'); refresh(); });
  body.addEventListener('focusout', function (e) { if (e.target.dataset.f === 'birth' && e.target.value) { put(e.target.closest('tr'), 'birth', e.target.value); refresh(); } });
  body.addEventListener('click', function (e) {
    var b = e.target.closest('[data-remove-row]');
    if (b) { b.closest('tr').remove(); if (!rows().length) add(1); refresh(); }
  });
  body.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !e.target.dataset.f) return;
    e.preventDefault();
    var row = e.target.closest('tr');
    if (!row.nextElementSibling) add(1);
    if (row.nextElementSibling) cell(row.nextElementSibling, e.target.dataset.f).focus();
  });
  body.addEventListener('paste', function (e) {
    var text = (e.clipboardData || window.clipboardData).getData('text');
    if (!/[\t\n]/.test(text.trim()) || !e.target.dataset.f) return;
    e.preventDefault();
    var lines = text.replace(/\r/g, '').split('\n'), row = e.target.closest('tr'), from = FIELDS.indexOf(e.target.dataset.f), left = 0;
    while (lines.length && !lines[lines.length - 1].trim()) lines.pop();
    if (/^\s*(no\.?\s*\t\s*)?first\s*name/i.test(lines[0])) lines.shift();
    lines.forEach(function (line) {
      if (!row) { if (rows().length >= LIMIT) { left++; return; } add(1); row = rows().pop(); }
      var cells = line.split('\t');
      if (from === 0 && /^\d+$/.test(cells[0].trim()) && cells.length > 2) cells.shift(); // the template's own No. column
      cells.forEach(function (v, i) { if (FIELDS[from + i]) put(row, FIELDS[from + i], v); });
      row = row.nextElementSibling;
    });
    refresh();
    if (left) Tell(left + ' lines were left out. One list can have ' + LIMIT + ' ' + PEOPLE + '.', { title: 'Some lines were left out' });
  });
  all('[data-add-rows]').forEach(function (b) { b.addEventListener('click', function () { add(Number(b.dataset.addRows)); }); });
  $('[data-clear-empty]').addEventListener('click', function () { rows().forEach(function (r) { if (!used(r) && rows().length > 1) r.remove(); }); refresh(); });
  $('[data-reset-rows]').addEventListener('click', function (e) {
    var reset = function () { body.textContent = ''; form.elements.scanned.value = 0; add(START); };
    if (rows().some(used)) Ask(e.currentTarget.dataset.message, { title: 'Start again', yes: 'Clear the list', danger: true }).then(function (ok) { if (ok) reset(); }); else reset();
  });

  // Class: list its registered arms when it has any, and close Excel and photos when the chosen class has learners.
  var armBox = form.elements.arm, work = all('[name="work"]'), dept = form.elements.department, noArms = document.getElementById('ba-no-arms');
  function listArms() {
    if (!klass) return;
    var o = klass.selectedOptions[0], list = o && o.dataset.arms ? JSON.parse(o.dataset.arms) : [], old = armBox.dataset.old;
    armBox.dataset.old = '';
    while (armBox.options.length > 1) armBox.remove(1);
    list.forEach(function (a) {
      var opt = new Option(a.name + (a.learners ? ' (' + a.learners + (a.learners === 1 ? ' learner)' : ' learners)') : ' (empty)'), a.id);
      opt.dataset.name = a.name; opt.dataset.learners = a.learners; armBox.add(opt);
    });
    armBox.value = old && list.some(function (a) { return String(a.id) === old; }) ? old : '';
    arm.hidden = !list.length; armBox.disabled = !list.length; armBox.required = list.length > 0;
    noArms.hidden = !klass.value || list.length > 0;
    if (!noArms.hidden) $('strong', noArms).textContent = o.dataset.name;
  }
  function chosen() {
    var q = new URLSearchParams({ school: form.elements.school.value });
    work.forEach(function (w) { if (w.checked) q.set('work', w.value); });
    if (dept && dept.value) q.set('department', dept.value);
    if (!klass) { links(q); return; }
    var o = armBox.disabled ? klass.selectedOptions[0] : armBox.selectedOptions[0], learners = o ? Number(o.dataset.learners || 0) : 0;
    full.hidden = !learners;
    if (learners) $('strong', full).textContent = o.dataset.name;
    all('[data-way="excel"],[data-way="scan"]').forEach(function (b) { b.disabled = learners > 0; });
    if (learners) way('typed');
    if (klass.value && (armBox.disabled || armBox.value)) { q.set('session', session.value); q.set('class', klass.value); if (armBox.value) q.set('arm', armBox.value); }
    links(q);
  }
  function links(q) { all('[data-template]').forEach(function (a) { if (a.pathname.slice(-6) === '/sheet') q.set('learners', size.value); a.href = a.pathname + '?' + q; }); }
  [session, klass, armBox, size, dept].concat(work).filter(Boolean).forEach(function (el) { el.addEventListener('change', function () { setTimeout(function () { if (el === session || el === klass) listArms(); chosen(); }, 0); }); });
  function way(name) {
    all('[data-way]').forEach(function (b) { var on = b.dataset.way === name; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); });
    all('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== name; });
    entry.hidden = name === 'excel' || (name === 'scan' && !rows().some(used));
  }
  all('[data-way]').forEach(function (b) { b.addEventListener('click', function () { way(b.dataset.way); }); });

  all('.ba-drop input').forEach(function (input) {
    var label = $('[data-file-name]', input.parentNode), words = label.textContent;
    input.addEventListener('change', function () {
      var n = input.files.length;
      label.textContent = !n ? words : n === 1 ? input.files[0].name : n + ' photos chosen';
      var b = $(input.name === 'file' ? '[data-needs-file]' : '[data-scan]');
      if (b) b.disabled = !n;
    });
  });

  // Photos are made smaller on the device first, so they upload quickly on a weak network.
  function shrink(file) {
    if (!window.createImageBitmap) return Promise.resolve(file);
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (img) {
      var k = Math.min(1, 2200 / Math.max(img.width, img.height)), c = document.createElement('canvas');
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      return new Promise(function (done) { c.toBlob(function (b) { done(b || file); }, 'image/jpeg', 0.88); });
    }).catch(function () { return file; });
  }
  function readPage(file) {
    return shrink(file).then(function (photo) {
      var d = new FormData();
      ['school', 'session', 'class', 'arm'].forEach(function (k) { if (form.elements[k]) d.append(k, form.elements[k].value); });
      d.append('photo', photo, photo === file ? file.name : 'page.jpg');
      return fetch(form.getAttribute('action') + '/scan', { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': form.elements._token.value, Accept: 'application/json' } });
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.ok && j.rows) return j.rows;
        throw new Error((j.errors && Object.values(j.errors)[0][0]) || (r.status === 419 ? 'You have been signed out. Reload the page.' : r.status === 429 ? 'Too many photos at once. Wait a minute and try again.' : 'The photo could not be read. Try again.'));
      });
    }, function () { throw new Error('The connection failed. Check the internet and try again.'); });
  }
  var scan = $('[data-scan]');
  if (scan) scan.addEventListener('click', function () {
    if (klass && (!klass.reportValidity() || !armBox.reportValidity())) return;
    var files = Array.prototype.slice.call($('[data-photos]').files, 0, Number(form.dataset.pages)), out = $('[data-scan-status]'), found = 0, left = 0, problems = [];
    scan.disabled = true; out.hidden = false; out.classList.add('busy');
    files.reduce(function (p, file, i) {
      return p.then(function () {
        out.textContent = 'Reading page ' + (i + 1) + ' of ' + files.length + '. This can take up to a minute.';
        return readPage(file).then(function (list) { found += list.length; left += fill(list); form.elements.scanned.value = 1; way('scan'); }, function (e) { problems.push('Page ' + (i + 1) + ': ' + e.message); });
      });
    }, Promise.resolve()).then(function () {
      out.classList.remove('busy'); scan.disabled = problems.length === 0;
      out.textContent = (found ? found + ' ' + PEOPLE + ' read. Check the names below against the paper, above all the yellow boxes, then choose ' + SAVE + '. ' : '') + (left ? left + ' were left out because the table is full. ' : '') + problems.join(' ');
      if (found) { $('[data-photos]').value = ''; entry.scrollIntoView({ behavior: 'smooth' }); }
    });
  });

  form.addEventListener('submit', function (e) {
    var excel = e.submitter && e.submitter.value === 'excel';
    if (!excel) {
      form.elements.rows.value = JSON.stringify(rows().map(function (r, i) {
        var d = { line: i + 1 }; FIELDS.forEach(function (f) { d[f] = cell(r, f).value.trim(); }); return used(r) ? d : null;
      }).filter(Boolean));
      form.elements.file.value = '';
    } else { form.elements.rows.value = ''; form.elements.scanned.value = 0; }
    leaving = true;
  });
  Unsaved(function () { return !leaving && rows().some(used); });

  // Start: put back what was typed when a save was refused, and mark the lines to correct.
  var before = [], bad = JSON.parse(entry.dataset.bad || '[]');
  try { before = JSON.parse(form.elements.rows.value || '[]') || []; } catch (err) { before = []; }
  add(Math.min(LIMIT, Math.max(START, before.reduce(function (m, d) { return Math.max(m, d.line || 0); }, 0))));
  before.forEach(function (d) { var row = rows()[d.line - 1]; if (row) { FIELDS.forEach(function (f) { put(row, f, d[f]); }); row.classList.toggle('ba-line-bad', bad.indexOf(d.line) >= 0); } });
  refresh(); way('typed');
  setTimeout(function () { listArms(); chosen(); }, 0);
})();
