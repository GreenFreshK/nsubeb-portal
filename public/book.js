// Reads a PDF book inside the portal, online or from this device. Only the pages near the one on the screen are drawn, so
// a long book also opens on a small phone. The page where a reader stopped is remembered on their own device.
import * as pdf from '/vendor/pdfjs/pdf.min.js';

const box = document.getElementById('book'), pages = document.getElementById('book-pages'), at = document.getElementById('book-at'), all = document.getElementById('book-all'), say = document.getElementById('book-say');
const place = 'ns-book-' + document.body.dataset.user + '-' + box.dataset.id;
pdf.GlobalWorkerOptions.workerSrc = '/vendor/pdfjs/pdf.worker.min.js';

let book, zoom = 1, shape = 1.4142, tasks = new Map(), now = 1;

async function draw(slot) {
  const n = +slot.dataset.n;
  if (tasks.has(n) || slot.querySelector('canvas')) return;
  tasks.set(n, null);
  const page = await book.getPage(n), wide = slot.clientWidth, base = page.getViewport({ scale: 1 }), sharp = Math.min(window.devicePixelRatio || 1, 2);
  const view = page.getViewport({ scale: wide / base.width * sharp }), c = document.createElement('canvas');
  c.width = Math.floor(view.width); c.height = Math.floor(view.height);
  slot.style.aspectRatio = base.width + ' / ' + base.height;
  const task = page.render({ canvasContext: c.getContext('2d'), viewport: view });
  tasks.set(n, task);
  try {
    await task.promise;
    const words = (await page.getTextContent()).items.map((i) => i.str).join(' ').trim();
    c.setAttribute('role', 'img'); c.setAttribute('aria-label', 'Page ' + n + (words ? ': ' + words : ''));
    slot.replaceChildren(c);
  } catch (e) { /* the reader went on before the page was ready */ }
  tasks.delete(n);
}
function clear(slot) { const t = tasks.get(+slot.dataset.n); if (t) t.cancel(); slot.replaceChildren(); }

const near = new IntersectionObserver((list) => list.forEach((x) => x.isIntersecting ? draw(x.target) : clear(x.target)), { rootMargin: '120% 0px' });
const seen = new IntersectionObserver((list) => list.forEach((x) => { if (x.isIntersecting) { now = +x.target.dataset.n; at.value = now; try { localStorage.setItem(place, now); } catch (e) { /* not remembered */ } } }), { rootMargin: '-45% 0px -45% 0px' });

function go(n) { const s = pages.children[Math.min(Math.max(1, n), book.numPages) - 1]; if (s) s.scrollIntoView(); }
function size(step) {
  zoom = Math.min(3, Math.max(0.6, zoom + step)); const keep = now;
  pages.style.width = Math.round(zoom * 100) + '%'; [...pages.children].forEach((s) => { near.unobserve(s); clear(s); near.observe(s); }); go(keep);
}

try {
  const r = await fetch(box.dataset.file, { credentials: 'same-origin', headers: { 'X-Reader': '1' } });
  if (!r.ok) throw new Error(r.status === 403 ? 'You cannot read this book now.' : 'The book did not open.');
  book = await pdf.getDocument({ data: await r.arrayBuffer(), isEvalSupported: false, standardFontDataUrl: '/vendor/pdfjs/standard_fonts/', useSystemFonts: false }).promise;
  const first = (await book.getPage(1)).getViewport({ scale: 1 }); shape = first.width + ' / ' + first.height;
  all.textContent = book.numPages; at.max = book.numPages;
  for (let n = 1; n <= book.numPages; n++) { const s = document.createElement('div'); s.className = 'bk-page'; s.dataset.n = n; s.style.aspectRatio = shape; pages.appendChild(s); near.observe(s); seen.observe(s); }
  say.hidden = true;
  let last = 1; try { last = +localStorage.getItem(place) || 1; } catch (e) { /* from the first page */ }
  if (last > 1 && last <= book.numPages) go(last);
} catch (e) {
  say.textContent = box.hasAttribute('data-reader') && !navigator.onLine ? 'This file is not on this device yet. Connect, then download for offline use on the page "Use without internet".' : navigator.onLine && !(window.Offline && window.Offline.saved) ? (e.message || 'The book did not open.') + ' Try again.' : 'This book is not on this device. Connect, open the book and press "Keep to read without internet".';
}
// A lesson file stays inside the portal: no menu to save the drawn pages.
if (box.hasAttribute('data-reader')) pages.addEventListener('contextmenu', (e) => e.preventDefault());
at.addEventListener('change', () => book && go(+at.value));
box.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => book && size(+b.dataset.zoom)));
box.querySelectorAll('[data-turn]').forEach((b) => b.addEventListener('click', () => book && go(now + +b.dataset.turn)));
