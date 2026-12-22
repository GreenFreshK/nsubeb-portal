// Draws the maths inside every element with class "rich" using KaTeX from this server, and the live previews of the
// editors. A mistake in the maths is shown in place and never stops the page. Nothing typed is run as HTML: a preview
// keeps only the plain formatting tags the server keeps too.
(function () {
  'use strict';
  var MATH = /\$\$([\s\S]+?)\$\$|\\\[([\s\S]+?)\\\]|\\\(([\s\S]+?)\\\)|(^|[^\\$\w])\$(?=[^\s$])([^$\n]*?[^\s$\\])\$(?![\d$])/g;
  var OK = /^(B|STRONG|I|EM|U|S|SUB|SUP|BR|P|UL|OL|LI|TABLE|THEAD|TBODY|TR|TH|TD|CODE)$/;

  function draw(text, into) {
    var last = 0, m;
    MATH.lastIndex = 0;
    while ((m = MATH.exec(text))) {
      var lead = m[4] || '';
      into.appendChild(document.createTextNode(text.slice(last, m.index) + lead));
      var tex = m[1] || m[2] || m[3] || m[5], span = document.createElement('span');
      try { window.katex.render(tex, span, { displayMode: !!(m[1] || m[2]), throwOnError: true, trust: false, maxSize: 20, maxExpand: 500 }); }
      catch (e) { span.className = 'math-bad'; span.setAttribute('role', 'note'); span.textContent = m[0].slice(lead.length) + ' (the maths is not correct: ' + String(e.message).replace(/^KaTeX parse error: /, '').slice(0, 90) + ')'; }
      into.appendChild(span);
      last = m.index + m[0].length;
    }
    into.appendChild(document.createTextNode(text.slice(last)));
  }
  function render(root) {
    if (!window.katex) return;
    var walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null), nodes = [], n;
    while ((n = walk.nextNode())) if (/[$\\]/.test(n.nodeValue) && !n.parentNode.closest('.katex,code,textarea,.math-bad')) nodes.push(n);
    nodes.forEach(function (t) { var f = document.createDocumentFragment(); draw(t.nodeValue, f); t.parentNode.replaceChild(f, t); });
  }
  function copy(from, to) {
    Array.prototype.forEach.call(from.childNodes, function (n) {
      if (n.nodeType === 3) return to.appendChild(document.createTextNode(n.nodeValue));
      if (n.nodeType !== 1) return;
      if (!OK.test(n.tagName)) return copy(n, to);
      copy(n, to.appendChild(document.createElement(n.tagName)));
    });
  }
  function preview(text, box) {
    // "<" that does not start a known tag is a sign in the text or the maths, as on the server.
    var keep = [];
    var safe = text.replace(MATH, function (all, a, b, c, lead) { keep.push(all.slice((lead || '').length)); return (lead || '') + '\uE000' + (keep.length - 1) + '\uE001'; })
      .replace(/<(?!\/?(b|strong|i|em|u|s|sub|sup|br|p|ul|ol|li|table|thead|tbody|tr|th|td|code)\b[^<>]*>)/gi, '&lt;').replace(/\n/g, '<br>');
    var doc = new DOMParser().parseFromString(safe, 'text/html');
    box.textContent = '';
    copy(doc.body, box);
    var walk = document.createTreeWalker(box, NodeFilter.SHOW_TEXT, null), n, all = [];
    while ((n = walk.nextNode())) all.push(n);
    all.forEach(function (t) { t.nodeValue = t.nodeValue.replace(/\uE000(\d+)\uE001/g, function (x, i) { return keep[+i]; }); });
    render(box);
  }
  window.PortalMath = { render: render, preview: preview };

  function start() {
    document.querySelectorAll('.rich').forEach(render);
    document.querySelectorAll('[data-preview]').forEach(function (t) {
      var box = document.getElementById(t.getAttribute('data-preview')), timer;
      if (!box) return;
      function show() { preview(t.value, box); box.parentNode.hidden = !t.value.trim(); }
      t.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(show, 200); });
      show();
    });
    document.querySelectorAll('[data-insert]').forEach(function (b) {
      b.addEventListener('click', function () {
        var t = document.getElementById(b.getAttribute('data-for')), p = b.getAttribute('data-insert').split('|'), s = t.selectionStart, e = t.selectionEnd;
        t.setRangeText(p[0] + (t.value.slice(s, e) || p[2] || '') + p[1], s, e, 'end');
        t.focus(); t.dispatchEvent(new Event('input'));
      });
    });
    // The question form shows only the boxes its type needs.
    document.querySelectorAll('[data-question-type]').forEach(function (s) {
      function set() {
        document.querySelectorAll('[data-types]').forEach(function (x) { x.hidden = x.getAttribute('data-types').split(' ').indexOf(s.value) < 0; });
        document.querySelectorAll('[data-correct]').forEach(function (c) { c.type = s.value === 'multiple' ? 'checkbox' : 'radio'; });
      }
      s.addEventListener('change', set); set();
    });
    document.querySelectorAll('[data-reload]').forEach(function (s) {
      s.addEventListener('change', function () {
        var u = new URL(location.href); document.querySelectorAll('[data-reload]').forEach(function (x) { u.searchParams.set(x.name, x.value); }); u.searchParams.delete('item'); location.href = u;
      });
    });
    document.querySelectorAll('[data-all]').forEach(function (a) {
      var boxes = function () { return a.closest('form').querySelectorAll('input[name="' + a.getAttribute('data-all') + '"]:not(:disabled)'); }, out = a.closest('form').querySelector('[data-ticked]');
      function count() { if (out) out.textContent = Array.prototype.filter.call(boxes(), function (b) { return b.checked; }).length; }
      a.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = a.checked; }); count(); });
      a.closest('form').addEventListener('change', count); count();
    });
    var pick = document.querySelector('[data-pick-all]');
    if (pick) pick.addEventListener('change', function () { document.querySelectorAll('input[name="take[]"]:not(:disabled)').forEach(function (b) { b.checked = pick.checked; }); });
    document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  }
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
