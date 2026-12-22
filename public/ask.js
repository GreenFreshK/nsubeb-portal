// Our own windows instead of the browser's (owner request, 21 December 2026): no alert, confirm, prompt,
// "Leave site?" or form bubble of the browser anywhere. Ask, AskText and Tell give a promise.
(function () {
  var box, done = null;
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }
  function make() {
    if (box) return box;
    box = el('dialog', 'ask-dialog');
    box.setAttribute('aria-labelledby', 'ask-title');
    var head = el('div', 'modal-head'), body = el('div', 'modal-body'), foot = el('div', 'modal-foot'), h = el('h2');
    h.id = 'ask-title';
    head.append(h);
    var label = el('label', 'ask-field'), input = el('input');
    label.append(el('span'), input);
    body.append(el('p', 'ask-text'), label);
    var no = el('button', 'btn btn-secondary'), yes = el('button', 'btn');
    no.type = yes.type = 'button';
    foot.append(no, yes);
    box.append(head, body, foot);
    document.body.append(box);
    function finish(v) { var f = done; done = null; if (box.open) box.close(); if (f) f(v); }
    no.addEventListener('click', function () { finish(null); });
    yes.addEventListener('click', function () { finish(label.hidden ? true : input.value); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); yes.click(); } });
    box.addEventListener('cancel', function (e) { e.preventDefault(); finish(null); });
    box.addEventListener('click', function (e) { if (e.target === box) finish(null); });
    return box;
  }
  function open(o) {
    var d = make(), label = d.querySelector('.ask-field'), input = label.querySelector('input'), yes = d.querySelector('.modal-foot .btn:last-child'), no = d.querySelector('.modal-foot .btn-secondary');
    if (done) done(null);
    d.querySelector('h2').textContent = o.title;
    d.querySelector('.ask-text').textContent = o.text || '';
    d.querySelector('.ask-text').hidden = !o.text;
    label.hidden = !o.input;
    label.querySelector('span').textContent = o.label || '';
    input.value = o.value || '';
    yes.textContent = o.yes;
    yes.className = o.danger ? 'btn btn-danger' : 'btn';
    no.textContent = o.no || '';
    no.hidden = !o.no;
    return new Promise(function (resolve) {
      done = resolve;
      d.showModal();
      (o.input ? input : yes).focus();
      if (o.input) input.select();
    });
  }
  window.Ask = function (text, o) { o = o || {}; return open({ text: text, title: o.title || 'Please confirm', yes: o.yes || 'Yes', no: o.no || 'Cancel', danger: o.danger }).then(function (v) { return v === true; }); };
  window.AskText = function (label, value, o) { o = o || {}; return open({ text: o.text, title: o.title || label, label: label, value: value, input: true, yes: o.yes || 'OK', no: o.no || 'Cancel' }).then(function (v) { return v === null ? null : String(v); }); };
  window.Tell = function (text, o) { o = o || {}; return open({ text: text, title: o.title || 'Please note', yes: o.yes || 'OK' }).then(function () {}); };

  // A file is never put on a device without a question in our window (owner request, 21 December 2026): PDF,
  // Excel, CSV, templates. Uploads are left alone. Licensed books are read in the page (/elibrary/…/read).
  var FILES = [[/\.pdf$/i, 'pdf'], [/\.xlsx?$/i, 'xlsx'], [/\.csv$/i, 'csv'], [/^\/certificates\/pdf$/, 'pdf'], [/^\/cards\/print$/, 'pdf'], [/^\/marks\/sheet$/, 'pdf'],
    [/^\/(learners|staff)\/logins\/cards$/, 'pdf'], [/\/bulk\/sheet$/, 'pdf'], [/\/poster$/, 'pdf'], [/^\/results\/card$/, 'pdf'], [/\/template$/, 'xlsx'], [/^\/marks\/excel$/, 'xlsx'], [/^\/elibrary\/\d+\/download$/, 'file']];
  var KINDS = { pdf: 'pdf', xlsx: 'xlsx', xls: 'xlsx', csv: 'csv' };
  function kindOf(u, q) {
    if (/^\/elibrary\/\d+\/download$/.test(u.pathname)) return 'file';
    if (/^\/e?library(\/|$)/.test(u.pathname)) return null;
    var v = q.get('export') || q.get('format');
    if (v) return KINDS[v] || null;
    for (var i = 0; i < FILES.length; i++) if (FILES[i][0].test(u.pathname)) return FILES[i][1];
    return null;
  }
  var WORDS = { pdf: 'this PDF', xlsx: 'this Excel file', csv: 'this CSV file', file: 'this file' };
  function fetchFile(href) { var a = el('a'); a.href = href; a.download = ''; a.hidden = true; a.setAttribute('data-no-file', ''); document.body.append(a); a.click(); a.remove(); }
  function askFile(kind) { return Ask('It is saved in the downloads of this device.', { title: 'Download ' + (WORDS[kind] || WORDS.file) + '?', yes: 'Download', no: 'Cancel' }); }
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.hasAttribute('data-no-file')) return;
    var u = new URL(a.href, location.href);
    if (u.origin !== location.origin) return;
    var kind = a.getAttribute('data-file') || (a.hasAttribute('data-pdf') ? 'pdf' : null) || kindOf(u, u.searchParams) || (a.hasAttribute('download') ? 'file' : null);
    if (!kind) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    askFile(kind).then(function (ok) { if (ok) fetchFile(u.href); });
  }, true);
  document.addEventListener('submit', function (e) {
    var f = e.target, b = e.submitter;
    if (e.defaultPrevented || f.dataset.fileOk || f.querySelector('input[type=file]')) return;
    var u = new URL(f.getAttribute('action') || location.href, location.href), method = (f.getAttribute('method') || 'get').toLowerCase();
    var named = b && (b.name === 'export' || b.name === 'format') ? KINDS[b.value] || null : null;
    var kind = (b && b.getAttribute('data-file')) || f.getAttribute('data-file') || ((f.hasAttribute('data-pdf') || (b && b.hasAttribute('data-pdf'))) ? 'pdf' : null) || named || (method === 'get' ? null : kindOf(u, new URLSearchParams()));
    if (!kind && method === 'get') kind = kindOf(u, new URLSearchParams(new FormData(f, b)));
    if (!kind) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    askFile(kind).then(function (ok) {
      if (!ok) return;
      if (method === 'get') { u.search = new URLSearchParams(new FormData(f, b)).toString(); fetchFile(u.href); return; }
      // A file made from a posted form (several cards, certificates): the answer is a download, the page stays.
      f.dataset.fileOk = '1';
      var t = f.getAttribute('target');
      f.removeAttribute('target');
      f.requestSubmit(b || undefined);
      setTimeout(function () { delete f.dataset.fileOk; if (t) f.setAttribute('target', t); }, 1500);
    });
  }, true);

  // Work not saved yet: a page gives a check; a link inside the site then asks in our window first.
  // Closing the tab is not asked: only the browser's own window could do that.
  var checks = [];
  window.Unsaved = function (check) { checks.push(check); };
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || !checks.length) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
    var u = new URL(a.href, location.href);
    if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search)) return;
    if (!checks.some(function (c) { try { return c(); } catch (x) { return false; } })) return;
    e.preventDefault();
    Ask('What you changed on this page is not saved yet.', { title: 'Leave without saving?', yes: 'Leave', no: 'Stay', danger: true }).then(function (ok) { if (ok) { checks = []; location.href = a.href; } });
  });

  // The checks of a form: the words go under the field, in the page, not in a bubble of the browser.
  var last = 0;
  function slot(at) { var n = at.tagName === 'LABEL' || at.tagName === 'FIELDSET' ? at.querySelector(':scope > .field-error') : at.nextElementSibling; return n && n.classList.contains('field-error') ? n : null; }
  function place(f) { return (f.type === 'radio' || f.type === 'checkbox' ? f.closest('fieldset, .choices, [role=radiogroup]') : null) || f.closest('label') || f; }
  document.addEventListener('invalid', function (e) {
    var f = e.target, at = place(f);
    e.preventDefault();
    f.classList.add('is-invalid');
    f.setAttribute('aria-invalid', 'true');
    var note = slot(at);
    if (!note) { note = el('span', 'field-error'); note.setAttribute('role', 'alert'); if (at.tagName === 'LABEL' || at.tagName === 'FIELDSET') at.append(note); else at.after(note); }
    note.textContent = f.validationMessage;
    var now = Date.now();
    if (now - last > 300) { last = now; var d = f.closest('details'); if (d) d.open = true; f.focus({ preventScroll: true }); (f.type === 'hidden' || !f.offsetParent ? at : f).scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  }, true);
  function clear(e) {
    var f = e.target;
    if (!f.classList || !f.classList.contains('is-invalid') || !f.validity.valid) return;
    f.classList.remove('is-invalid');
    f.removeAttribute('aria-invalid');
    var note = slot(place(f));
    if (note) note.remove();
    if (f.name && (f.type === 'radio' || f.type === 'checkbox')) document.querySelectorAll('[name="' + f.name + '"]').forEach(function (x) { x.classList.remove('is-invalid'); x.removeAttribute('aria-invalid'); });
  }
  document.addEventListener('input', clear, true);
  document.addEventListener('change', clear, true);
})();
