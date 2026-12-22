// Staff record (/my-profile and /staff/{id}): one part at a time, and only the questions that apply. The server checks everything again.
(function () {
  'use strict';
  var root = document.getElementById('staff-record');
  if (!root) return;
  var all = function (s, r) { return Array.prototype.slice.call((r || root).querySelectorAll(s)); };
  var steps = all('[data-step]'), links = all('[data-step-link]', document), dirty = false;

  function open(name, scroll) {
    if (!steps.some(function (s) { return s.dataset.step === name; })) return;
    steps.forEach(function (s) { s.hidden = s.dataset.step !== name; });
    links.forEach(function (a) { if (a.dataset.stepLink === name) a.setAttribute('aria-current', 'step'); else a.removeAttribute('aria-current'); });
    if (scroll) document.querySelector('.sr-steps').scrollIntoView({ block: 'start' });
  }
  links.forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      var go = function () {
        if (dirty) { all('form').forEach(function (f) { f.reset(); }); apply(); dirty = false; }
        open(a.dataset.stepLink);
        history.replaceState(null, '', '#' + a.dataset.stepLink);
      };
      if (dirty) Ask('You have not saved this part. Leave it?', { title: 'Leave this part?', yes: 'Leave', no: 'Stay', danger: true }).then(function (ok) { if (ok) go(); }); else go();
    });
  });

  // Questions that only apply after another answer. Hidden ones are not sent.
  function show(name, on) {
    all('[data-if="' + name + '"]').forEach(function (box) {
      box.hidden = !on;
      all('input,select', box).forEach(function (el) { el.disabled = !on; });
    });
  }
  function apply() {
    var high = root.querySelector('[name=highest]:checked'), boss = root.querySelector('[name=employer]:checked'), work = root.querySelector('[name=work]:checked');
    show('higher', !!high && high.dataset.higher === '1');
    show('teaching', !!high && high.dataset.teaching === '1');
    show('paid', !boss || boss.dataset.paid === '1');
    if (work) show('teaches', work.dataset.teaches === '1');
  }
  root.addEventListener('change', function (e) { if (e.target.closest('#sv-dialog')) return; if (e.target.name) dirty = true; apply(); });

  // Earlier schools and offices: one window to add a place or change one.
  var sv = document.getElementById('sv-dialog');
  if (sv) {
    var svf = sv.querySelector('form'), svTitle = sv.querySelector('h2'), svKeys = ['place', 'role', 'starts', 'ends', 'reason'];
    var fill = function (d, edit) {
      svKeys.forEach(function (k) { svf.elements[k].value = d[k] || ''; svf.elements[k].classList.remove('is-invalid'); });
      all('.field-error, .alert', sv).forEach(function (x) { x.remove(); });
      svf.elements.do.value = edit ? 'edit' : 'add';
      svf.elements.entry.value = edit ? d.id : '';
      svTitle.textContent = edit ? 'Change this place' : 'Add an earlier school or office';
    };
    all('[data-sv-new]', document).forEach(function (b) { b.addEventListener('click', function () { fill({}, false); if (!sv.open) sv.showModal(); svf.elements.place.focus(); }); });
    all('[data-sv-edit]', document).forEach(function (b) { b.addEventListener('click', function () { fill(JSON.parse(b.dataset.svEdit), true); sv.showModal(); svf.elements.place.focus(); }); });
  }
  root.addEventListener('submit', function () { dirty = false; });
  Unsaved(function () { return dirty; });

  // The chosen passport is shown before it is saved. A canvas, because the page allows no outside or temporary images.
  var input = root.querySelector('[data-photo]');
  if (input) input.addEventListener('change', function () {
    var file = input.files[0], view = root.querySelector('[data-photo-view]');
    root.querySelector('[data-photo-name]').textContent = file ? file.name : 'Choose a passport photo';
    view.hidden = true;
    if (!file || !window.createImageBitmap) return;
    createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (img) {
      var k = Math.max(view.width / img.width, view.height / img.height), w = img.width * k, h = img.height * k;
      view.getContext('2d').drawImage(img, (view.width - w) / 2, (view.height - h) / 2, w, h);
      view.hidden = false;
    }).catch(function () { root.querySelector('[data-photo-name]').textContent = 'This file is not a photo. Choose another one.'; });
  });

  apply();
  open(root.dataset.open);
})();
