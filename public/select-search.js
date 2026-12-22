// Searchable dropdowns (owner request, 18 December 2026: "use a drop2search", i.e. Select2 style). Our own code,
// no library, CSP-safe. Every <select> with 10 or more options, or marked data-searchable, gets a button that shows
// the choice and opens a panel with a search box and the options (optgroups kept as headings). The native select
// stays in the form underneath, so values, required checks and change events work as before. data-plain opts out.
// Selects added later (repeating rows, modals) are picked up automatically. Scripts that set a value should
// dispatch a "change" event so the button text follows.
(function () {
  var MIN = 10, LIMIT = 300, openClose = null;

  function enhance(sel) {
    if (sel.dataset.ssReady || sel.multiple || sel.size > 1 || sel.hasAttribute('data-plain') || sel.closest('template')) return;
    if (!sel.hasAttribute('data-searchable') && sel.options.length < MIN) return;
    sel.dataset.ssReady = '1';
    var wrap = document.createElement('div');
    wrap.className = 'ss';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('ss-native');
    sel.tabIndex = -1;

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ss-toggle';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    var label = sel.getAttribute('aria-label') || (sel.closest('label') && sel.closest('label').firstChild && sel.closest('label').firstChild.nodeType === 3 ? sel.closest('label').firstChild.textContent.trim() : '');
    if (label) btn.setAttribute('aria-label', label);
    var text = document.createElement('span');
    text.className = 'ss-text';
    btn.appendChild(text);
    wrap.appendChild(btn);

    var panel = document.createElement('div');
    panel.className = 'ss-panel';
    panel.hidden = true;
    var search = document.createElement('input');
    search.type = 'search';
    search.className = 'ss-search';
    search.placeholder = 'Type to search';
    search.autocomplete = 'off';
    search.setAttribute('aria-label', 'Search ' + (label || 'options'));
    var list = document.createElement('ul');
    list.className = 'ss-list';
    list.setAttribute('role', 'listbox');
    panel.appendChild(search);
    panel.appendChild(list);
    wrap.appendChild(panel);

    function sync() {
      var o = sel.options[sel.selectedIndex];
      text.textContent = o ? o.textContent : '';
      btn.classList.toggle('is-placeholder', !sel.value);
      btn.disabled = sel.disabled;
    }

    function setActive(li, scroll) {
      var cur = list.querySelector('.is-active');
      if (cur) cur.classList.remove('is-active');
      if (li) {
        li.classList.add('is-active');
        if (scroll) li.scrollIntoView({ block: 'nearest' });
      }
    }

    function build() {
      while (list.firstChild) list.removeChild(list.firstChild);
      var q = search.value.trim().toLowerCase(), shown = 0;
      Array.prototype.forEach.call(sel.children, function (node) {
        var group = node.tagName === 'OPTGROUP', head = null;
        Array.prototype.forEach.call(group ? node.children : [node], function (o) {
          if (o.tagName !== 'OPTION' || o.hidden || shown >= LIMIT) return;
          if (q && o.textContent.toLowerCase().indexOf(q) === -1) return;
          if (group && !head) {
            head = document.createElement('li');
            head.className = 'ss-group';
            head.setAttribute('role', 'presentation');
            head.textContent = node.label;
            list.appendChild(head);
          }
          var li = document.createElement('li');
          li.className = 'ss-option' + (group ? ' in-group' : '') + (o.value === '' ? ' is-blank' : '');
          li.setAttribute('role', 'option');
          li.dataset.value = o.value;
          li.textContent = o.textContent;
          if (o.disabled) li.setAttribute('aria-disabled', 'true');
          if (o.value === sel.value) { li.classList.add('is-selected'); li.setAttribute('aria-selected', 'true'); }
          list.appendChild(li);
          shown++;
        });
      });
      if (!shown) {
        var none = document.createElement('li');
        none.className = 'ss-empty';
        none.textContent = 'No match for "' + search.value.trim() + '"';
        list.appendChild(none);
      } else if (shown >= LIMIT) {
        var more = document.createElement('li');
        more.className = 'ss-empty';
        more.textContent = 'Type more letters to narrow the list';
        list.appendChild(more);
      }
      setActive(list.querySelector('.is-selected') || list.querySelector('.ss-option:not([aria-disabled])'), true);
    }

    function close() {
      panel.hidden = true;
      wrap.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
      if (openClose === close) openClose = null;
    }

    function open(initial) {
      if (openClose) openClose();
      panel.hidden = false;
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      search.value = initial || '';
      build();
      search.focus();
      if (wrap.closest('dialog')) panel.scrollIntoView({ block: 'nearest' }); // not behind the buttons of the window
      openClose = close;
    }

    function choose(li) {
      if (!li || li.getAttribute('aria-disabled')) return;
      sel.value = li.dataset.value;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      close();
      btn.focus();
    }

    btn.addEventListener('click', function () { if (panel.hidden) open(); else close(); });
    btn.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
      else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); open(e.key); }
    });
    search.addEventListener('input', build);
    search.addEventListener('keydown', function (e) {
      var items = Array.prototype.slice.call(list.querySelectorAll('.ss-option:not([aria-disabled])')), cur = list.querySelector('.is-active'), i = items.indexOf(cur);
      if (e.key === 'ArrowDown') { e.preventDefault(); setActive(items[Math.min(i + 1, items.length - 1)], true); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(items[Math.max(i - 1, 0)], true); }
      else if (e.key === 'Enter') { e.preventDefault(); choose(cur); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); btn.focus(); }
      else if (e.key === 'Tab') { close(); }
    });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); });
    list.addEventListener('click', function (e) { choose(e.target.closest('.ss-option')); });
    list.addEventListener('mousemove', function (e) { var li = e.target.closest('.ss-option'); if (li && !li.classList.contains('is-active')) setActive(li, false); });
    sel.addEventListener('change', function () { wrap.classList.remove('is-invalid'); sync(); });
    sel.addEventListener('invalid', function () { wrap.classList.add('is-invalid'); });
    if (sel.form) sel.form.addEventListener('reset', function () { setTimeout(sync, 0); });
    if (sel.getAttribute('aria-invalid') === 'true') wrap.classList.add('is-invalid');
    // The button follows a list that is switched on or off by another script.
    new MutationObserver(sync).observe(sel, { attributes: true, attributeFilter: ['disabled'] });
    sync();
  }

  function scan(root) {
    if (root.tagName === 'SELECT') enhance(root);
    else if (root.querySelectorAll) root.querySelectorAll('select').forEach(enhance);
  }

  document.addEventListener('mousedown', function (e) { if (openClose && !e.target.closest('.ss.is-open')) openClose(); });
  scan(document);
  new MutationObserver(function (records) {
    records.forEach(function (r) { r.addedNodes.forEach(function (n) { if (n.nodeType === 1) scan(n); }); });
  }).observe(document.body, { childList: true, subtree: true });
})();
