// Writing and sending messages to staff (App\StaffMail). The server checks and cleans everything again.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content;
  var form = document.getElementById('mail-form');

  function el(tag, text, cls) { var e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; }
  function post(url, data) { return fetch(url, { method: 'POST', body: data, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' }); }

  if (form) write();
  sending();

  function write() {
    var $ = window.jQuery, area = $('#ml-body'), dirty = false;

    // ---- The editor
    function upload(files) {
      Array.prototype.forEach.call(files, function (file) {
        var data = new FormData();
        data.append('image', file);
        note('Adding the picture…');
        post('/mail/image', data).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }).then(function (x) {
          if (!x.ok) { note(x.j.errors ? Object.values(x.j.errors)[0][0] : 'The picture could not be added.', true); return; }
          note('');
          area.summernote('insertImage', x.j.url, function ($img) { $img.attr('alt', file.name.replace(/\.\w+$/, '').replace(/[-_]+/g, ' ').slice(0, 100)); $img.css('width', '100%'); });
        }).catch(function () { note('The picture could not be added. Check your connection.', true); });
      });
    }
    var says = el('p', '', 'ml-note');
    says.setAttribute('role', 'status');
    area.after(says);
    function note(text, bad) { says.textContent = text; says.classList.toggle('bad', !!bad); }

    function button(label, tip, run) {
      return function () { return $.summernote.ui.button({ contents: '<b>' + label + '</b>', tooltip: tip, container: document.body, click: run }).render(); };
    }
    area.summernote({
      height: 460, minHeight: 260, lang: 'en-US', placeholder: 'Write your message here…', disableDragAndDrop: false, dialogsInBody: true, styleWithSpan: true,
      styleTags: ['p', { title: 'Heading', tag: 'h2', value: 'h2' }, { title: 'Small heading', tag: 'h3', value: 'h3' }, { title: 'Note', tag: 'blockquote', value: 'blockquote' }],
      fontSizes: ['12', '14', '16', '18', '22', '28'],
      toolbar: [['undo', ['undo', 'redo']], ['style', ['style']], ['font', ['bold', 'italic', 'underline', 'fontsize', 'color', 'clear']], ['para', ['ul', 'ol', 'paragraph']], ['insert', ['picture', 'link', 'table', 'hr']], ['board', ['action', 'person']]],
      buttons: {
        action: button('Button', 'Add a button with a link', function () {
          area.summernote('saveRange');
          AskText('Words on the button', 'Read more', { title: 'Add a button' }).then(function (text) {
            return text ? AskText('Where does it go? Paste the full address', 'https://', { title: 'Add a button' }).then(function (link) { return [text, link]; }) : null;
          }).then(function (r) {
            area.summernote('restoreRange');
            var text = r && r[0], link = r && r[1];
            if (!link || !/^https?:\/\/\S+\.\S+/i.test(link)) { if (link) note('The address must start with https://', true); return; }
            var a = el('a', text, 'mail-btn');
            a.href = link;
            area.summernote('insertNode', a);
          });
        }),
        person: button('Name', "Put in each person's own name", function () { area.summernote('insertText', '{name}'); })
      },
      popover: {
        image: [['size', ['resizeFull', 'resizeHalf', 'resizeQuarter']], ['float', ['floatLeft', 'floatRight', 'floatNone']], ['remove', ['removeMedia']]],
        link: [['link', ['linkDialogShow', 'unlink']]],
        table: [['add', ['addRowDown', 'addRowUp', 'addColLeft', 'addColRight']], ['delete', ['deleteRow', 'deleteCol', 'deleteTable']]]
      },
      callbacks: { onImageUpload: upload, onChange: function () { dirty = true; } }
    });
    document.querySelectorAll('.note-editable').forEach(function (e) { e.setAttribute('aria-label', 'Message'); });
    function sync() { if (area.summernote('codeview.isActivated')) area.summernote('codeview.deactivate'); area.val(area.summernote('isEmpty') ? '' : area.summernote('code')); }

    document.getElementById('ml-start').addEventListener('change', function () {
      var page = this.value;
      this.value = '';
      if (page) (area.summernote('isEmpty') ? Promise.resolve(true) : Ask('Replace what you have written?', { title: 'Start from a page', yes: 'Replace it' })).then(function (ok) { if (ok) area.summernote('code', page); });
    });

    // ---- Nothing typed is lost by accident
    form.addEventListener('input', function () { dirty = true; });
    Unsaved(function () { return dirty; });
    form.addEventListener('submit', function (e) {
      sync();
      if (!area.val()) { e.preventDefault(); note('Write the message.', true); area.summernote('focus'); return; }
      dirty = false;
    });

    // ---- Preview
    var look = document.getElementById('ml-look');
    document.getElementById('ml-preview').addEventListener('click', function () {
      sync();
      var f = el('form');
      f.method = 'post'; f.action = '/mail/preview'; f.target = 'ml-frame'; f.hidden = true;
      [['_token', csrf], ['subject', form.elements.subject.value], ['body', area.val()]].forEach(function (x) { var t = el('textarea'); t.name = x[0]; t.value = x[1]; f.appendChild(t); });
      document.body.appendChild(f);
      f.submit();
      f.remove();
      look.showModal();
    });

    // ---- Who gets it
    form.querySelectorAll('[name=to]').forEach(function (r) {
      r.addEventListener('change', function () { form.querySelectorAll('[data-to]').forEach(function (d) { d.hidden = d.getAttribute('data-to') !== r.value; }); });
    });
    var find = document.getElementById('ml-find'), found = document.getElementById('ml-found'), chosen = document.getElementById('ml-chosen'), wait, turn = 0;
    function drop(li) { li.querySelector('button').addEventListener('click', function () { li.remove(); dirty = true; }); }
    chosen.querySelectorAll('li').forEach(drop);
    function add(p) {
      found.hidden = true; find.value = ''; find.focus();
      if (chosen.querySelector('input[value="' + p.id + '"]')) return;
      var li = el('li'), i = el('input'), s = el('span'), b = el('button', '×', 'icon-btn');
      i.type = 'hidden'; i.name = 'people[]'; i.value = p.id;
      s.append(el('strong', p.name), el('small', p.about.replace(/^[^,]+, /, '')));
      b.type = 'button'; b.setAttribute('aria-label', 'Take ' + p.name + ' off');
      li.append(i, s, b); chosen.append(li); drop(li); dirty = true;
    }
    find.addEventListener('input', function () {
      clearTimeout(wait);
      var q = find.value.trim(), mine = ++turn;
      if (q.length < 2) { found.hidden = true; return; }
      wait = setTimeout(function () {
        fetch('/mail/people?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : []; }).then(function (list) {
          if (mine !== turn) return;
          found.replaceChildren.apply(found, list.length ? list.map(function (p) {
            var li = el('li'), b = el('button'); b.type = 'button'; b.append(el('strong', p.name), el('small', p.about)); b.addEventListener('click', function () { add(p); }); li.append(b); return li;
          }) : [el('li', 'Nobody found', 'muted')]);
          found.hidden = false;
        });
      }, 250);
    });
    find.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var b = found.querySelector('button'); if (!found.hidden && b) b.click(); } });
  }

  // Computer or phone width in a preview
  document.querySelectorAll('[data-size]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('.ml-frame').forEach(function (f) { f.classList.toggle('phone', b.getAttribute('data-size') === 'phone'); });
      document.querySelectorAll('[data-size]').forEach(function (x) { x.classList.toggle('btn-secondary', x !== b); });
    });
  });

  // A long list goes out in parts while the page is open. The server also continues by itself.
  function sending() {
    var bar = document.getElementById('ml-going');
    if (!bar) return;
    (function next() {
      var d = new FormData();
      d.append('action', 'more');
      post(bar.getAttribute('data-url'), d).then(function (r) { return r.ok ? r.json() : null; }).then(function (x) {
        if (!x) return;
        bar.querySelector('[data-left]').textContent = x.left.toLocaleString();
        bar.querySelector('progress').value = bar.querySelector('progress').max - x.left;
        if (x.why) { bar.querySelector('[data-why]').textContent = x.why; return; }
        if (x.left) next(); else window.location.reload();
      }).catch(function () { bar.querySelector('[data-why]').textContent = 'No connection. Sending goes on later.'; });
    })();
  }
})();
