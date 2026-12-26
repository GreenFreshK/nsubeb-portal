// NSUBEB admin shell behaviour (Phase 3A). Presentation only: no permission logic lives here.
(function () {
  'use strict';
  var body = document.body;
  var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content;
  var desktop = window.matchMedia('(min-width: 1024px)');

  function save(data) {
    if (!csrf) return;
    var form = new FormData();
    Object.keys(data).forEach(function (k) { form.append(k, data[k]); });
    fetch('/preferences', { method: 'POST', body: form, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' });
  }

  // Hamburger: rail on desktop (remembered per user), drawer below 1024px.
  var toggle = document.getElementById('nav-toggle');
  function closeDrawer() { body.classList.remove('drawer-open'); if (toggle) toggle.setAttribute('aria-expanded', 'false'); }
  if (toggle) {
    toggle.setAttribute('aria-expanded', desktop.matches ? String(!body.classList.contains('rail')) : 'false');
    toggle.addEventListener('click', function () {
      if (desktop.matches) {
        var rail = body.classList.toggle('rail');
        toggle.setAttribute('aria-expanded', String(!rail));
        save({ sidebar: rail ? 'rail' : 'full' });
      } else {
        var open = body.classList.toggle('drawer-open');
        toggle.setAttribute('aria-expanded', String(open));
      }
    });
  }
  document.querySelectorAll('[data-drawer-close]').forEach(function (el) { el.addEventListener('click', closeDrawer); });
  document.querySelectorAll('[data-drawer-open]').forEach(function (el) {
    el.addEventListener('click', function () { body.classList.add('drawer-open'); el.setAttribute('aria-expanded', 'true'); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeDrawer();
      document.querySelectorAll('details[data-menu][open]').forEach(function (d) { d.removeAttribute('open'); });
      hideResults();
    }
  });
  // Swipe left on the drawer closes it.
  var sidebar = document.getElementById('sidebar'), startX = null;
  if (sidebar) {
    sidebar.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
    sidebar.addEventListener('touchend', function (e) {
      if (startX !== null && startX - e.changedTouches[0].clientX > 60) closeDrawer();
      startX = null;
    }, { passive: true });
  }
  desktop.addEventListener('change', closeDrawer);

  // Nested menu groups expand and collapse.
  document.querySelectorAll('[data-nav-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (desktop.matches && body.classList.contains('rail')) return;
      var item = btn.closest('.nav-item');
      var open = item.classList.toggle('open');
      btn.setAttribute('aria-expanded', String(open));
    });
  });

  // Only one dropdown open at a time; clicking outside closes it.
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details[data-menu][open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    if (!e.target.closest('.search')) hideResults();
  });

  // Theme: apply at once, then save on the server.
  var themeForm = document.querySelector('[data-theme-form]');
  if (themeForm) {
    themeForm.addEventListener('click', function (e) {
      var btn = e.target.closest('button[name=theme]');
      if (!btn) return;
      e.preventDefault();
      document.documentElement.setAttribute('data-theme', btn.value);
      themeForm.querySelectorAll('button').forEach(function (b) { b.classList.toggle('current', b === btn); b.setAttribute('aria-pressed', String(b === btn)); });
      save({ theme: btn.value });
      var menu = themeForm.closest('details'); if (menu) menu.removeAttribute('open');
    });
  }

  // Unit switcher submits on change.
  // A tick box that saves at once (for example a week of the scheme completed).
  document.querySelectorAll('input[type=checkbox][data-autosubmit]').forEach(function (c) { c.addEventListener('change', function () { c.disabled = true; c.form.requestSubmit ? c.form.requestSubmit() : c.form.submit(); }); });
  document.querySelectorAll('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () {
    // Another local government has other zones and schools, so those choices are cleared.
    (s.getAttribute('data-clears') || '').split(',').forEach(function (n) { if (n && s.form.elements[n]) s.form.elements[n].value = ''; });
    s.form.submit();
  }); });

  // Menu search over the links already rendered for this user.
  var search = document.getElementById('menu-search'), results = document.getElementById('menu-search-results');
  function hideResults() { if (results) results.hidden = true; }
  if (search && results) {
    var links = Array.prototype.map.call(document.querySelectorAll('.sidebar a.nav-link[href]'), function (a) {
      return { href: a.getAttribute('href'), label: a.textContent.trim(), section: a.getAttribute('data-search') || '' };
    });
    search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      results.innerHTML = '';
      if (!q) { hideResults(); return; }
      var seen = {};
      links.filter(function (l) { return (l.label + ' ' + l.section).toLowerCase().indexOf(q) !== -1; }).slice(0, 8).forEach(function (l) {
        if (seen[l.href + l.label]) return; seen[l.href + l.label] = 1;
        var li = document.createElement('li'), a = document.createElement('a'), s = document.createElement('small');
        a.href = l.href; a.textContent = l.label; s.textContent = l.section; a.appendChild(s); li.appendChild(a); results.appendChild(li);
      });
      if (!results.children.length) { var li = document.createElement('li'); li.className = 'muted'; li.textContent = 'No matching pages'; results.appendChild(li); }
      results.hidden = false;
    });
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { var first = results.querySelector('a'); if (first) { e.preventDefault(); window.location = first.href; } }
    });
  }

  // Tabs.
  document.querySelectorAll('[data-tabs]').forEach(function (list) {
    var tabs = list.querySelectorAll('[role=tab]');
    function show(tab) {
      tabs.forEach(function (t) {
        var on = t === tab; t.setAttribute('aria-selected', String(on));
        var panel = document.getElementById(t.getAttribute('aria-controls')); if (panel) panel.hidden = !on;
      });
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { show(t); }); });
    if (tabs.length) show(tabs[0]);
  });

  // Toasts dismiss themselves.
  document.querySelectorAll('[data-toast]').forEach(function (t) {
    var close = function () { t.remove(); };
    var btn = t.querySelector('[data-dismiss]'); if (btn) btn.addEventListener('click', close);
    setTimeout(close, 7000);
  });

  // Modals and the shared confirm dialog.
  document.querySelectorAll('[data-open]').forEach(function (b) {
    b.addEventListener('click', function () { var d = document.getElementById(b.getAttribute('data-open')); if (d && d.showModal) d.showModal(); });
  });
  document.querySelectorAll('dialog [data-close]').forEach(function (b) { b.addEventListener('click', function () { b.closest('dialog').close(); }); });
  // After a refused save, the modal with the form opens again.
  var autoOpen = function () { document.querySelectorAll('dialog[data-auto-open]').forEach(function (d) { if (!d.open && d.showModal) d.showModal(); }); };
  autoOpen(); window.addEventListener('load', autoOpen);
  var confirmDialog = document.getElementById('confirm-dialog'), pending = null;
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-confirm]');
    if (!btn || !confirmDialog || !confirmDialog.showModal || btn.dataset.confirmed) return;
    e.preventDefault();
    pending = btn;
    confirmDialog.querySelector('[data-confirm-text]').textContent = btn.getAttribute('data-confirm');
    confirmDialog.querySelector('h2').textContent = btn.dataset.title || 'Please confirm';
    confirmDialog.querySelector('[data-confirm-yes]').textContent = btn.dataset.yes || 'Confirm';
    confirmDialog.querySelector('[data-close]').textContent = btn.dataset.no || 'Cancel';
    confirmDialog.showModal();
  });
  if (confirmDialog) {
    confirmDialog.querySelector('[data-confirm-yes]').addEventListener('click', function () {
      confirmDialog.close();
      if (pending) { pending.dataset.confirmed = '1'; pending.click(); }
    });
  }

  // A link ending in #register, #bulk or #edit opens the matching collapsible section.
  if (location.hash) {
    var target = document.getElementById(location.hash.slice(1));
    if (target && target.tagName === 'DETAILS') { target.open = true; target.scrollIntoView(); }
  }

  // Loading state on submit buttons.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.hasAttribute('data-theme-form')) return;
    var b = e.submitter || f.querySelector('button[type=submit],button:not([type])');
    if (b && !b.closest('.unit-switch')) { b.setAttribute('aria-busy', 'true'); setTimeout(function () { b.removeAttribute('aria-busy'); }, 8000); }
  });

  // Repeating rows (class subjects): [data-rows=templateId] holds [data-row] items. [data-row-add=containerId] adds a
  // row (after its own row when inside one), [data-row-remove] removes one (never the last), [data-row-fill='[ids]']
  // adds a row for each subject id not already chosen. Rows are numbered and counted.
  function rowsBox(id) { return document.getElementById(id); }
  function renumber(box) {
    box.querySelectorAll('[data-row]').forEach(function (r, i) { var n = r.querySelector('[data-row-number]'); if (n) n.textContent = i + 1; });
    document.querySelectorAll('[data-row-count="' + box.id + '"]').forEach(function (c) { c.textContent = box.querySelectorAll('[data-row]').length; });
  }
  function addRow(box, after) {
    var tpl = document.getElementById(box.getAttribute('data-rows'));
    if (!tpl) return null;
    var frag = tpl.content.cloneNode(true), row = frag.querySelector('[data-row]');
    if (after && after.parentNode === box) after.after(frag); else box.appendChild(frag);
    renumber(box);
    return row;
  }
  document.querySelectorAll('[data-rows]').forEach(renumber);
  document.addEventListener('click', function (e) {
    var add = e.target.closest('[data-row-add]'), rem = e.target.closest('[data-row-remove]'), fill = e.target.closest('[data-row-fill]');
    if (add) {
      var box = rowsBox(add.getAttribute('data-row-add'));
      if (box) { e.preventDefault(); var row = addRow(box, add.closest('[data-row]')); if (row) { setTimeout(function () { var s = row.querySelector('.ss-toggle') || row.querySelector('select') || row.querySelector('input'); if (s) s.focus(); }, 0); } }
    } else if (rem) {
      var r = rem.closest('[data-row]'), parent = r && r.parentNode;
      e.preventDefault();
      if (parent && parent.querySelectorAll('[data-row]').length > 1) { r.remove(); renumber(parent); }
      else if (r) { r.querySelectorAll('input,textarea').forEach(function (i) { i.value = ''; }); r.querySelectorAll('select').forEach(function (s) { s.value = ''; s.dispatchEvent(new Event('change', { bubbles: true })); }); }
    } else if (fill) {
      var target = rowsBox(fill.getAttribute('data-row-target')), ids = [];
      try { ids = JSON.parse(fill.getAttribute('data-row-fill')) || []; } catch (err) { ids = []; }
      if (!target) return;
      e.preventDefault();
      var chosen = Array.prototype.map.call(target.querySelectorAll('select[name="subject[]"]'), function (s) { return s.value; });
      ids.forEach(function (id) {
        id = String(id);
        if (chosen.indexOf(id) !== -1) return;
        var empty = Array.prototype.find.call(target.querySelectorAll('select[name="subject[]"]'), function (s) { return s.value === ''; });
        var select = empty || addRow(target).querySelector('select[name="subject[]"]');
        select.value = id; select.dispatchEvent(new Event('change', { bubbles: true })); chosen.push(id);
      });
      renumber(target);
    }
  });
})();

// "All" checkboxes: [data-check-all=g] ticks or clears every [data-check-group=g]; it shows ticked when all are.
(function () {
  function group(g) { return document.querySelectorAll('[data-check-group="' + g + '"]'); }
  function sync(g) {
    var all = document.querySelector('[data-check-all="' + g + '"]'), items = group(g), on = 0;
    items.forEach(function (i) { if (i.checked) on++; });
    if (all) { all.checked = items.length > 0 && on === items.length; all.indeterminate = on > 0 && on < items.length; }
    document.querySelectorAll('[data-check-count="' + g + '"]').forEach(function (c) { c.textContent = on; });
    document.querySelectorAll('[data-check-bar="' + g + '"]').forEach(function (b) { b.hidden = on === 0; });
    document.querySelectorAll('[data-check-many="' + g + '"]').forEach(function (b) { b.hidden = on < 2; });
    // A line for each ticked learner, e.g. the reason of a dropout. Hidden lines are not sent.
    var lines = document.querySelectorAll('[data-check-for="' + g + '"]');
    if (lines.length) {
      var ticked = {};
      items.forEach(function (i) { if (i.checked) ticked[i.value] = true; });
      lines.forEach(function (l) {
        l.hidden = !ticked[l.getAttribute('data-check-value')];
        l.querySelectorAll('select, input').forEach(function (f) { f.disabled = l.hidden; });
      });
    }
  }
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t.hasAttribute && t.hasAttribute('data-check-all')) {
      // Rows hidden by a table search are left alone, so nothing unseen is selected.
      group(t.getAttribute('data-check-all')).forEach(function (i) { var row = i.closest('tr'); if (!row || !(row.hidden || row.hasAttribute('data-off'))) i.checked = t.checked; });
      sync(t.getAttribute('data-check-all'));
    } else if (t.hasAttribute && t.hasAttribute('data-check-group')) {
      sync(t.getAttribute('data-check-group'));
    } else if (t.hasAttribute && t.hasAttribute('data-fill') && t.value) {
      // One choice for all the lines shown; each can still be changed.
      document.querySelectorAll('[data-fill-group="' + t.getAttribute('data-fill') + '"]').forEach(function (f) { if (!f.disabled) { f.value = t.value; f.dispatchEvent(new Event('change', { bubbles: true })); } });
    } else if (t.hasAttribute && t.hasAttribute('data-fill-group') && t.value) {
      t.removeAttribute('aria-invalid');
    }
  });
  document.querySelectorAll('[data-check-all]').forEach(function (a) { sync(a.getAttribute('data-check-all')); });
})();

// Table search: <input data-table-search="tableId"> shows only the rows that contain the typed words and unticks the
// rows it hides.
document.querySelectorAll('[data-table-search]').forEach(function (input) {
  input.addEventListener('input', function () {
    var table = document.getElementById(input.getAttribute('data-table-search')), q = input.value.trim().toLowerCase();
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(function (row) {
      row.hidden = q !== '' && Array.prototype.map.call(row.cells, function (c, i) { return i === row.cells.length - 1 ? '' : c.textContent; }).join(' ').toLowerCase().indexOf(q) === -1;
      var box = row.querySelector('[data-check-group]');
      if (row.hidden && box && box.checked) { box.checked = false; box.dispatchEvent(new Event('change', { bubbles: true })); }
    });
  });
});

// Row filter: <select data-row-filter="tableId"> shows only the rows whose data-filter words hold the chosen value
// (all rows for an empty value). Rows it hides are unticked, so nothing unseen is changed. Works beside table search.
document.querySelectorAll('select[data-row-filter]').forEach(function (select) {
  function apply() {
    var table = document.getElementById(select.getAttribute('data-row-filter')), v = select.value;
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(function (row) {
      var off = v !== '' && (' ' + (row.getAttribute('data-filter') || '') + ' ').indexOf(' ' + v + ' ') === -1;
      row.toggleAttribute('data-off', off);
      var box = row.querySelector('[data-check-group]');
      if (off && box && box.checked) { box.checked = false; box.dispatchEvent(new Event('change', { bubbles: true })); }
    });
  }
  select.addEventListener('change', apply);
  apply();
});

// Dependent lists: <select data-filter-by="sourceId"> shows only options whose data-parent equals the source's value
// (all options when the source is empty). A choice that falls outside is cleared. Works with select-search.js,
// which lists only options that are not hidden.
(function () {
  function apply(target) {
    var source = document.getElementById(target.getAttribute('data-filter-by'));
    if (!source) return;
    var parent = source.value, changed = false;
    Array.prototype.forEach.call(target.options, function (o) {
      if (!o.hasAttribute('data-parent')) return;
      var hide = parent !== '' && o.getAttribute('data-parent') !== parent;
      o.hidden = hide;
      o.disabled = hide;
      if (hide && o.selected) { target.value = ''; changed = true; }
    });
    Array.prototype.forEach.call(target.querySelectorAll('optgroup'), function (g) {
      g.hidden = !Array.prototype.some.call(g.children, function (o) { return !o.hidden; });
    });
    if (changed) target.dispatchEvent(new Event('change', { bubbles: true }));
  }
  document.querySelectorAll('select[data-filter-by]').forEach(function (target) {
    var source = document.getElementById(target.getAttribute('data-filter-by'));
    if (!source) return;
    source.addEventListener('change', function () { apply(target); });
    apply(target);
  });
})();

// Result format: shows one marks box per CA, keeps the total in view and can share the CA marks equally. The server
// checks the same rules.
document.querySelectorAll('[data-format-form]').forEach(function (form) {
  var count = form.querySelector('[data-ca-count]'), rows = form.querySelectorAll('[data-ca-row]'), exam = form.querySelector('[name=exam]');
  var total = form.querySelector('[data-format-total]'), share = form.querySelector('[data-share-marks]');
  function tenths(i) { return Math.round((parseFloat(i.value) || 0) * 10); }
  function sync() {
    var type = form.querySelector('[name=type]:checked'), byMarks = !type || type.value === 'marks';
    var n = byMarks ? parseInt(count.value, 10) : 0, sum = tenths(exam);
    form.querySelectorAll('[data-for-marks]').forEach(function (r) { r.hidden = !byMarks; });
    count.disabled = !byMarks;
    rows.forEach(function (r) {
      var on = parseInt(r.getAttribute('data-ca-row'), 10) <= n, input = r.querySelector('input');
      r.hidden = !on; input.disabled = !on; input.required = on;
      if (on) sum += tenths(input);
    });
    exam.disabled = n === 0; exam.required = n > 0;
    total.textContent = sum === 1000 ? 'Total 100. Ready to save.' : 'Total ' + sum / 10 + '. It must be 100.';
    total.classList.toggle('pill-open', sum === 1000);
    total.classList.toggle('pill-danger', sum !== 1000);
  }
  form.addEventListener('change', sync);
  form.addEventListener('input', sync);
  share.addEventListener('click', function () {
    var n = parseInt(count.value, 10), left = 1000 - tenths(exam), each = Math.floor(left / n);
    if (n < 1 || each < 1) return;
    // Whole marks when they fit; the last CA takes what is left over.
    if (each >= 10) each -= each % 10;
    rows.forEach(function (r, i) { if (i < n) r.querySelector('input').value = (i === n - 1 ? left - each * (n - 1) : each) / 10; });
    sync();
  });
  sync();
});

// Comment results: choosing a grade fills in its usual comment, unless the teacher has written their own words.
document.querySelectorAll('[data-auto-comment]').forEach(function (grade) {
  var box = grade.closest('tr').querySelector('textarea');
  grade.addEventListener('change', function () {
    var usual = Array.prototype.map.call(grade.options, function (o) { return o.getAttribute('data-words') || ''; });
    if (box.value.trim() === '' || usual.indexOf(box.value.trim()) > 0) box.value = grade.selectedOptions[0].getAttribute('data-words') || '';
  });
});

// Comment bank: choosing a ready comment puts it in the box beside it, where the teacher can change it.
document.addEventListener('change', function (e) {
  if (!e.target.matches || !e.target.matches('[data-ready-comment]') || !e.target.value) return;
  var box = e.target.closest('.suggest').querySelector('input');
  box.value = e.target.value; e.target.value = ''; box.focus();
});
