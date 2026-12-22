// "Install app". Nothing is shown or asked until a visitor presses the button.
(() => {
  const buttons = document.querySelectorAll('[data-install]'), box = document.querySelector('#install');
  const show = on => buttons.forEach(b => { b.hidden = !on; });
  let ask = null;
  if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) return show(false);
  addEventListener('beforeinstallprompt', e => { e.preventDefault(); ask = e; });
  addEventListener('appinstalled', () => show(false));
  const kind = /iphone|ipad|ipod/i.test(navigator.userAgent) || (/mac/i.test(navigator.platform) && navigator.maxTouchPoints > 1) ? 'iphone' : /android/i.test(navigator.userAgent) ? 'android' : 'computer';
  box.querySelectorAll('[data-for]').forEach(p => { p.hidden = p.dataset.for !== kind; });
  box.querySelector('button').addEventListener('click', () => box.close());
  buttons.forEach(b => b.addEventListener('click', () => { if (ask) { ask.prompt(); ask = null; } else box.showModal(); }));
})();
