// Enrolment charts: shows the figures of a bar or slice on hover, touch or keyboard focus. Every figure is also on the
// "See the numbers" page. A mark's data-tip is "value|name|details".
(function () {
  'use strict';
  var tip = document.getElementById('ch-tip');
  if (!tip) return;
  function show(mark, x, y) {
    tip.textContent = '';
    mark.getAttribute('data-tip').split('|').forEach(function (part, i) {
      var line = document.createElement(i ? 'span' : 'strong');
      line.textContent = part;
      tip.appendChild(line);
    });
    tip.hidden = false;
    var box = tip.getBoundingClientRect();
    tip.style.left = Math.max(8, Math.min(x + 14, window.innerWidth - box.width - 8)) + 'px';
    tip.style.top = Math.max(8, y - box.height - 12) + 'px';
  }
  function hide() { tip.hidden = true; }
  document.querySelectorAll('.ch-mark').forEach(function (m) {
    m.addEventListener('pointermove', function (e) { show(m, e.clientX, e.clientY); });
    m.addEventListener('pointerleave', hide);
    m.addEventListener('focus', function () { var b = m.getBoundingClientRect(); show(m, b.left + b.width / 2, b.top); });
    m.addEventListener('blur', hide);
  });
  window.addEventListener('scroll', hide, { passive: true });
})();
