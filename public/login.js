// Sign-in page: show or hide the password while typing it.
(function () {
  'use strict';
  document.querySelectorAll('[data-show-password]').forEach(function (b) {
    var input = b.parentNode.querySelector('input');
    b.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      b.setAttribute('aria-pressed', show ? 'true' : 'false');
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      b.classList.toggle('is-on', show);
      input.focus();
    });
  });
})();
