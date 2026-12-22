/* Customer service chat. One message list and one writing box (Talk) used by both sides: the visitor's panel on the
   website and in the portal, and the desk of the KEMIS team. Messages are always put in as text, never as HTML. */
(() => {
  const SVG = 'http://www.w3.org/2000/svg';
  let inline = false;
  const icon = (name) => { const s = document.createElementNS(SVG, 'svg'), u = document.createElementNS(SVG, 'use'); s.setAttribute('class', 'wc-i'); s.setAttribute('aria-hidden', 'true'); u.setAttribute('href', (inline ? '#wc-' : '/vendor/lucide/icons.svg#') + name); s.append(u); return s; };
  // The pictures of the icons are put into the page once, so a new button never shows empty.
  fetch('/vendor/lucide/icons.svg').then((r) => r.text()).then((t) => { const all = new DOMParser().parseFromString(t, 'image/svg+xml'), box = document.createElementNS(SVG, 'svg'); box.setAttribute('hidden', ''); box.setAttribute('width', 0); box.setAttribute('height', 0); ['play', 'pause', 'send', 'mic', 'trash-2', 'x', 'check', 'check-check', 'clock', 'triangle-alert', 'star', 'image', 'smile', 'zap', 'arrow-down', 'arrow-left', 'sparkles', 'user', 'headset', 'log-out', 'info', 'hand', 'message-circle'].forEach((n) => { const s = all.getElementById(n); if (s) { s.id = 'wc-' + n; box.append(document.importNode(s, true)); } }); document.body.append(box); inline = true; document.querySelectorAll('.wc-i use').forEach((u) => u.setAttribute('href', '#wc-' + u.getAttribute('href').split('#').pop().replace(/^wc-/, ''))); }).catch(() => {});
  const el = (tag, cls, ...kids) => { const n = document.createElement(tag); if (cls) n.className = cls; n.append(...kids.filter((k) => k !== null && k !== undefined && k !== false)); return n; };
  const btn = (cls, label, name, fn) => { const b = el('button', cls, name ? icon(name) : label); b.type = 'button'; if (name) { b.setAttribute('aria-label', label); b.title = label; } b.addEventListener('click', fn); return b; };
  const pad = (n) => String(n).padStart(2, '0');
  const clock = (s) => Math.floor(s / 60) + ':' + pad(Math.floor(s % 60));
  const time = (ms) => new Date(ms).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
  const day = (ms) => { const d = new Date(ms), t = new Date(); const at = (x) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime(); const gap = Math.round((at(t) - at(d)) / 864e5); return gap === 0 ? 'Today' : gap === 1 ? 'Yesterday' : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }); };
  const uuid = () => { const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128; const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join(''); return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`; };
  let csrf = document.querySelector('meta[name=csrf-token]')?.content || '';

  async function call(url, body) {
    const o = { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
    if (body !== undefined) { o.method = 'POST'; o.headers['X-CSRF-TOKEN'] = csrf; if (body instanceof FormData) o.body = body; else { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); } }
    const r = await fetch(url, o).catch(() => { throw new Error('No network now. Your message is kept here. Try again.'); });
    const j = await r.json().catch(() => null);
    if (!r.ok || !j) {
      const first = j?.errors ? Object.values(j.errors)[0][0] : null;
      const e = new Error(r.status === 419 || r.status === 401 ? 'You were signed out. Load the page again.' : first || (r.status < 500 && j?.message) || 'This did not work. Try again.');
      e.status = r.status; throw e;
    }
    return j;
  }

  // A short soft sound for a new message. Browsers allow it only after the first click on the page.
  let audio;
  addEventListener('pointerdown', () => { try { audio ??= new AudioContext(); audio.resume(); } catch { /* no sound */ } }, { once: true });
  const ping = () => { if (!audio || audio.state !== 'running') return; [[660, 0], [880, .12]].forEach(([f, t]) => { const o = audio.createOscillator(), g = audio.createGain(), at = audio.currentTime + t; o.frequency.value = f; g.gain.setValueAtTime(.0001, at); g.gain.exponentialRampToValueAtTime(.12, at + .02); g.gain.exponentialRampToValueAtTime(.0001, at + .2); o.connect(g).connect(audio.destination); o.start(at); o.stop(at + .22); }); };

  // One voice note plays at a time.
  let playing = null;
  function player(src, seconds) {
    const a = new Audio(); a.preload = 'none'; a.src = src;
    const bar = el('input', 'wc-seek'); bar.type = 'range'; bar.min = 0; bar.max = 1000; bar.value = 0; bar.setAttribute('aria-label', 'Position in the voice note');
    const t = el('span', 'wc-dur', clock(seconds || 0));
    const total = () => (isFinite(a.duration) && a.duration > 0 ? a.duration : seconds || 1);
    const b = btn('wc-play', 'Play voice note', 'play', () => { if (a.paused) { if (playing && playing !== a) playing.pause(); playing = a; a.play().catch(() => { t.textContent = 'Cannot play here'; }); } else a.pause(); });
    const face = (on) => { b.replaceChildren(icon(on ? 'pause' : 'play')); b.setAttribute('aria-label', on ? 'Pause voice note' : 'Play voice note'); };
    a.addEventListener('play', () => face(true)); a.addEventListener('pause', () => face(false));
    a.addEventListener('timeupdate', () => { bar.value = Math.min(1000, a.currentTime / total() * 1000); t.textContent = clock(a.currentTime); });
    a.addEventListener('ended', () => { face(false); bar.value = 0; t.textContent = clock(seconds || 0); });
    bar.addEventListener('input', () => { try { a.currentTime = bar.value / 1000 * total(); } catch { /* not loaded yet */ } });
    return el('div', 'wc-voice', b, bar, t);
  }

  function words(text) {
    const p = el('span', 'wc-text');
    text.split(/(https?:\/\/[^\s<>"']+)/).forEach((x, i) => { if (i % 2) { const a = el('a', '', x); a.href = x; a.target = '_blank'; a.rel = 'noopener noreferrer nofollow'; p.append(a); } else if (x) p.append(x); });
    return p;
  }

  function zoom(src) {
    const d = el('dialog', 'wc wc-zoom'); const im = el('img'); im.src = src; im.alt = 'Picture in the chat';
    d.append(im, btn('wc-ib wc-zoom-x', 'Close picture', 'x', () => d.close())); d.addEventListener('click', (e) => { if (e.target === d) d.close(); }); d.addEventListener('close', () => d.remove());
    document.body.append(d); d.showModal();
  }

  // Large photos are made smaller on the device first, so they also go out on a slow network.
  async function shrink(file) {
    try {
      const b = await createImageBitmap(file); const k = Math.min(1, 1600 / Math.max(b.width, b.height));
      if (k === 1 && file.size < 400000 && /jpeg|png|webp/.test(file.type)) return file;
      const c = el('canvas'); c.width = Math.round(b.width * k); c.height = Math.round(b.height * k); const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height);
      return await new Promise((ok) => c.toBlob((o) => ok(o || file), 'image/jpeg', .85));
    } catch { return file; }
  }

  const EMOJI = '😀 😊 😂 😍 🙏 👍 👎 👏 🙌 💪 🤝 👋 ❤️ 🎉 ✅ ❌ ⭐ 🔥 😢 😟 😡 🤔 😴 🤒 📚 ✏️ 🏫 🎓 📞 📷 🕒 📍'.split(' ');

  class Talk {
    // o: me, send(FormData) => message, older(before) => {messages, more}, typing(), voice, replies
    constructor(o) {
      Object.assign(this, o); this.seen = new Map(); this.rows = []; this.got = this.read = 0; this.moreLeft = false;
      this.log = el('div', 'wc-log'); this.log.setAttribute('role', 'log'); this.log.setAttribute('aria-label', 'Messages'); this.log.tabIndex = 0;
      this.up = btn('wc-more', 'Show earlier messages', null, () => this.earlier()); this.up.hidden = true;
      this.intro = el('div', 'wc-intro'); this.list = el('div', 'wc-list');
      this.wait = el('div', 'wc-b theirs wc-typing', el('i'), el('i'), el('i')); this.wait.hidden = true; this.wait.setAttribute('aria-label', 'Typing');
      this.log.append(this.up, this.intro, this.list, this.wait);
      this.down = btn('wc-down', 'Newest messages', 'arrow-down', () => this.bottom()); this.down.hidden = true;
      this.log.addEventListener('scroll', () => { this.down.hidden = this.atEnd(); if (this.atEnd()) this.down.classList.remove('new'); });
      this.note = el('p', 'wc-err'); this.note.setAttribute('role', 'alert'); this.note.hidden = true;
      this.foot = el('div', 'wc-foot'); this.writer();
      this.body = el('div', 'wc-body', this.log, this.down);
    }
    atEnd() { return this.log.scrollHeight - this.log.scrollTop - this.log.clientHeight < 90; }
    bottom() { this.log.scrollTop = this.log.scrollHeight; }
    error(t) { this.note.textContent = t || ''; this.note.hidden = !t; clearTimeout(this.noteT); if (t) this.noteT = setTimeout(() => this.error(''), 7000); }
    clear() { this.seen.clear(); this.rows = []; this.list.replaceChildren(); this.up.hidden = true; this.got = this.read = 0; this.error(''); this.wait.hidden = true; }

    bubble(m) {
      if (m.side === 'system') { const n = el('p', 'wc-sys', m.text); return n; }
      const mine = m.side === this.me, b = el('div', 'wc-b ' + (mine ? 'mine' : 'theirs') + ' is-' + m.kind);
      if (m.by && (this.me === 'agent' || !mine)) b.append(el('span', 'wc-by', m.by));
      if (m.kind === 'image') { const im = el('img'); im.src = m.url; im.alt = 'Picture' + (m.text ? ': ' + m.text : ''); im.addEventListener('load', () => { if (this.stick) this.bottom(); }); const k = el('button', 'wc-pic', im); k.type = 'button'; k.setAttribute('aria-label', 'Open picture'); k.addEventListener('click', () => zoom(m.url)); b.append(k); }
      if (m.kind === 'voice') b.append(player(m.url, m.seconds));
      if (m.text) b.append(words(m.text));
      if (m.more?.length && !mine && this.me === 'visitor') b.append(el('div', 'wc-chips wc-sug', ...m.more.map((t) => btn('', t, null, () => this.push({ kind: 'text', text: t })))));
      const meta = el('span', 'wc-meta', time(m.at)); if (mine) { m.tick = el('span', 'wc-tick'); meta.append(m.tick); } b.append(meta);
      return b;
    }
    tick(m) {
      if (!m.tick) return;
      const s = m.state || (this.read >= m.id ? 'read' : this.got >= m.id ? 'got' : 'sent');
      if (m.shown === s) return; m.shown = s;
      const t = { sending: ['clock', 'Sending'], failed: ['triangle-alert', 'Not sent'], sent: ['check', 'Sent'], got: ['check-check', 'Delivered'], read: ['check-check', 'Read'] }[s];
      m.tick.className = 'wc-tick ' + s; m.tick.replaceChildren(icon(t[0]), el('span', 'wc-sr', t[1])); m.tick.title = t[1];
    }
    ticks(got, read) { this.got = Math.max(got, read); this.read = read; this.rows.forEach((m) => this.tick(m)); }
    // Puts each message once, in order of its number; a message still being sent stays last.
    add(list) {
      const end = this.atEnd(); let fresh = 0;
      list.forEach((m) => {
        const old = this.seen.get(m.id) || (m.key && this.seen.get(m.key));
        if (old) { if (!old.id) { old.id = m.id; old.at = m.at; old.state = null; this.seen.set(m.id, old); this.tick(old); this.sort(old); } return; }
        m.node = this.bubble(m); this.seen.set(m.id, m); if (m.key) this.seen.set(m.key, m); this.rows.push(m); this.tick(m); this.sort(m); if (m.side !== this.me) fresh++;
      });
      this.days(); this.stick = end; if (end) this.bottom(); else if (fresh) { this.down.hidden = false; this.down.classList.add('new'); }
      return fresh;
    }
    sort(m) { this.rows = this.rows.filter((x) => x !== m); let i = this.rows.length; while (i && m.id && (this.rows[i - 1].id || Infinity) > m.id) i--; const next = this.rows[i]; this.rows.splice(i, 0, m); if (next) this.list.insertBefore(m.node, next.node); else this.list.append(m.node); }
    days() { this.list.querySelectorAll('.wc-day').forEach((x) => x.remove()); let last = ''; this.rows.forEach((m) => { const d = day(m.at); if (d !== last) this.list.insertBefore(el('p', 'wc-day', d), m.node); last = d; }); }
    async earlier() { const first = this.rows.find((m) => m.id); if (!first) return; this.up.disabled = true; try { const r = await this.older(first.id), h = this.log.scrollHeight, top = this.log.scrollTop; this.add(r.messages); this.log.scrollTop = top + this.log.scrollHeight - h; this.up.hidden = !r.more; } catch (e) { this.error(e.message); } this.up.disabled = false; }
    typing(on) { if (this.wait.hidden === !on) return; const end = this.atEnd(); this.wait.hidden = !on; if (on && end) this.bottom(); }

    // ---- Writing ----
    writer() {
      this.box = el('textarea', 'wc-in'); this.box.rows = 1; this.box.maxLength = 4000; this.box.placeholder = 'Write a message'; this.box.setAttribute('aria-label', 'Message');
      const grow = () => { this.box.style.height = 'auto'; this.box.style.height = Math.min(this.box.scrollHeight, 120) + 'px'; const has = this.box.value.trim() !== ''; this.sendB.hidden = !has; this.micB.hidden = has; };
      this.grow = grow;
      this.box.addEventListener('input', () => { grow(); if (this.box.value && Date.now() - (this.typedAt || 0) > 2500) { this.typedAt = Date.now(); this.typing_?.(); } if (this.me === 'agent') this.quick(); });
      this.box.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer:fine)').matches) { e.preventDefault(); this.text(); } });
      this.box.addEventListener('paste', (e) => { const f = [...(e.clipboardData?.files || [])].find((x) => x.type.startsWith('image/')); if (f) { e.preventDefault(); this.picture(f); } });
      const file = el('input'); file.type = 'file'; file.accept = 'image/*'; file.hidden = true; file.addEventListener('change', () => { if (file.files[0]) this.picture(file.files[0]); file.value = ''; });
      this.emoji = el('div', 'wc-emoji'); this.emoji.hidden = true; EMOJI.forEach((x) => { const b = btn('', x, null, () => { const s = this.box.selectionStart; this.box.setRangeText(x, s, this.box.selectionEnd, 'end'); grow(); this.box.focus(); }); this.emoji.append(b); });
      this.pop = el('div', 'wc-quick'); this.pop.hidden = true;
      this.sendB = btn('wc-send', 'Send', 'send', () => this.text()); this.sendB.hidden = true;
      this.micB = btn('wc-send', 'Record a voice note', 'mic', () => this.record());
      this.bar = el('div', 'wc-bar', btn('wc-ib', 'Emoji', 'smile', () => { this.emoji.hidden = !this.emoji.hidden; this.pop.hidden = true; }), btn('wc-ib', 'Send a picture', 'image', () => file.click()), this.replies?.length ? btn('wc-ib', 'Ready answers', 'zap', () => { this.emoji.hidden = true; if (this.pop.hidden) this.quick(true); else this.pop.hidden = true; }) : null, this.box, this.sendB, this.micB, file);
      this.foot.append(this.note, this.emoji, this.pop, this.bar);
    }
    // Ready answers: the button shows all; "/" and a word finds one.
    quick(all) {
      const v = this.box.value, find = v.startsWith('/') ? v.slice(1).toLowerCase() : null;
      if (!all && find === null) { this.pop.hidden = true; return; }
      const hits = (this.replies || []).filter((r) => !find || r.toLowerCase().includes(find));
      this.pop.replaceChildren(...hits.map((r) => btn('', r, null, () => { this.box.value = r; this.pop.hidden = true; this.grow(); this.box.focus(); }))); this.pop.hidden = !hits.length;
    }
    text() { const t = this.box.value.trim(); if (!t) return; this.box.value = ''; this.typedAt = 0; this.grow(); this.emoji.hidden = this.pop.hidden = true; this.push({ kind: 'text', text: t }); this.box.focus(); }
    async picture(f) {
      if (!f.type.startsWith('image/')) return this.error('Choose a picture.');
      const blob = await shrink(f), url = URL.createObjectURL(blob), im = el('img'); im.src = url; im.alt = 'The picture you chose';
      const cap = el('input', 'wc-in'); cap.maxLength = 1000; cap.placeholder = 'Add words (optional)'; cap.setAttribute('aria-label', 'Words with the picture'); cap.value = this.box.value.trim();
      const done = () => { box.remove(); this.bar.hidden = false; };
      const go = () => { done(); this.box.value = ''; this.grow(); this.push({ kind: 'image', text: cap.value.trim() || null, url, blob }); };
      const box = el('div', 'wc-prev', im, el('div', 'wc-bar', btn('wc-ib', 'Remove picture', 'trash-2', () => { done(); URL.revokeObjectURL(url); }), cap, btn('wc-send', 'Send picture', 'send', go)));
      cap.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); go(); } });
      this.emoji.hidden = true; this.bar.hidden = true; this.foot.querySelector('.wc-prev')?.remove(); this.foot.append(box); cap.focus();
    }
    async record() {
      if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) return this.error('This browser cannot record. Write a message instead.');
      let stream; try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { return this.error('The microphone is blocked. Allow it in the browser, next to the address, and try again.'); }
      // MP4 sound plays on every phone, so it comes first.
      const type = ['audio/mp4;codecs=mp4a.40.2', 'audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4'].find((t) => MediaRecorder.isTypeSupported(t));
      const rec = new MediaRecorder(stream, { mimeType: type, audioBitsPerSecond: 32000 }), parts = [], t0 = Date.now(); let keep = false, secs = 0;
      const t = el('span', 'wc-rt', '0:00'), most = this.voice || 120;
      const close = (k) => { if (rec.state === 'inactive') return; keep = k; secs = Math.max(1, Math.min(most, Math.round((Date.now() - t0) / 1000))); clearInterval(tick); rec.stop(); };
      const box = el('div', 'wc-bar wc-rec', btn('wc-ib', 'Delete recording', 'trash-2', () => close(false)), el('i', 'wc-dot'), t, el('span', 'wc-rl', 'Recording…'), btn('wc-send', 'Send voice note', 'send', () => close(true)));
      const tick = setInterval(() => { const s = (Date.now() - t0) / 1000; t.textContent = clock(s); if (s >= most) close(true); }, 250);
      rec.addEventListener('dataavailable', (e) => e.data.size && parts.push(e.data));
      rec.addEventListener('stop', () => { stream.getTracks().forEach((x) => x.stop()); box.remove(); this.bar.hidden = false; if (keep && parts.length) { const blob = new Blob(parts, { type: rec.mimeType }); this.push({ kind: 'voice', seconds: secs, blob, url: URL.createObjectURL(blob) }); } });
      this.emoji.hidden = true; this.bar.hidden = true; this.foot.append(box); rec.start(); box.lastChild.focus(); this.stopRec = () => close(false);
    }
    // Shows the message at once, then sends it. A failed one stays with a "Try again" button; the key stops doubles.
    async push(d) {
      this.list.querySelectorAll('.wc-sug').forEach((x) => x.remove());
      const m = { ...d, side: this.me, key: uuid(), at: Date.now(), state: 'sending' };
      m.node = this.bubble(m); this.seen.set(m.key, m); this.rows.push(m); this.list.append(m.node); this.days(); this.tick(m); this.bottom(); this.queue = (this.queue || Promise.resolve()).then(() => this.out(m));
    }
    async out(m) {
      const f = new FormData(); f.append('kind', m.kind); f.append('key', m.key); if (m.text) f.append('text', m.text); if (m.seconds) f.append('seconds', m.seconds); if (m.blob) f.append('file', m.blob, m.kind === 'voice' ? 'voice' : 'picture.jpg');
      m.state = 'sending'; this.tick(m); m.node.querySelector('.wc-retry')?.remove();
      try { const r = await this.send(f, m); if (!m.id) { m.id = r.id; m.at = r.at; this.seen.set(m.id, m); } m.state = null; this.tick(m); this.sort(m); this.days(); } catch (e) { m.state = 'failed'; this.tick(m); m.node.append(btn('wc-retry', 'Try again', null, () => this.out(m))); this.error(e.message); }
    }
  }

  // Asks again a short time after each answer, never two requests at once. wait() gives the pause in ms, or null to stop.
  function loop(ask, wait) {
    let t = null, busy = false, again = false, dead = 0;
    const run = async () => { clearTimeout(t); if (busy) { again = true; return; } busy = true; try { await ask(); dead = 0; } catch (e) { dead++; if (e.status === 401 || e.status === 419) dead = 99; } busy = false; if (again) { again = false; return run(); } const w = wait(); if (w !== null && dead < 99) t = setTimeout(run, Math.min(30000, w * 2 ** Math.min(dead, 4))); };
    document.addEventListener('visibilitychange', () => { if (!document.hidden) run(); }); addEventListener('online', run);
    return run;
  }
  // Asks very often while two people are talking, and slower when nothing has happened for a while.
  const pace = () => { let last = Date.now(); return { hit: () => { last = Date.now(); }, ms: () => { const s = (Date.now() - last) / 1000; return s < 45 ? 500 : s < 180 ? 1200 : 2500; } }; };

  // ---- The visitor ------------------------------------------------------------------------------------------------
  function visitor(box) {
    const full = box.dataset.chat === 'page', title = document.title;
    let info = null, open = full, unread = 0, after = 0, wantsTyping = false, talk, run, guest = null, topic = null;
    const beat = pace(), launch = box.querySelector('.wc-launch'), dot = el('span', 'wc-count'); dot.hidden = true;
    const panel = el('section', 'wc wc-panel' + (full ? ' full' : '')); panel.setAttribute('aria-label', 'Customer service chat'); panel.hidden = !full;
    const state = el('span', 'wc-state', 'Connecting…'), name = el('strong', '', box.dataset.title);
    const menu = btn('wc-ib', 'End and clear this chat', 'log-out', async () => { if (!(await Ask('Clear this chat from this device? Do this on a shared computer. Our team keeps the messages.', { title: 'End this chat', yes: 'Clear it', danger: true }))) return; try { await call('/chat/leave', {}); location.reload(); } catch (e) { talk.error(e.message); } }); menu.hidden = true;
    const head = el('header', 'wc-head', el('span', 'wc-face', icon('headset')), el('div', 'wc-who', name, state), menu, full ? null : btn('wc-ib', 'Close chat', 'x', () => show(false)));
    panel.append(head); box.append(panel); launch?.append(dot);

    const draw = (s) => { state.textContent = s.chat?.agent ? s.chat.agent + ' is helping you' : s.chat?.state === 'bot' || (!s.chat && info.bot) ? info.bot + ' answers at once' : s.chat?.state === 'waiting' && s.online ? 'A person will answer soon' : s.words; state.classList.toggle('on', s.online || s.chat?.state === 'bot'); talk.ticks(s.chat?.got || 0, s.chat?.read || 0); talk.typing(!!s.chat?.typing || thinking > 0); helper(s.chat); rate(!!s.chat?.rate); menu.hidden = !(info.guest && s.chat); info.chat = s.chat; };
    const badge = () => { dot.hidden = !unread || open; dot.textContent = unread > 9 ? '9+' : unread; document.title = unread && (document.hidden || !open) ? `(${unread}) ${title}` : title; launch?.setAttribute('aria-label', unread ? `Customer service, ${unread} new` : box.dataset.title); };
    const looking = () => open && !document.hidden;
    const ask = async () => { const busy = wantsTyping; wantsTyping = false; const r = await call('/chat/sync', { after: info ? after : Number.MAX_SAFE_INTEGER, read: looking(), typing: busy }); if (r.gone) { info.chat = null; return; } if (!info) { if (r.unread > unread) ping(); unread = r.unread; badge(); return; } if (r.messages.length) after = r.messages.at(-1).id; const n = talk.add(r.messages); if (n) ping(); if (n || r.chat?.typing) beat.hit(); unread = looking() ? 0 : r.unread; badge(); draw(r); };
    const wait = () => { if (!info) return document.hidden ? 30000 : 12000; if (!info.chat && !after) return document.hidden ? null : 20000; return looking() ? beat.ms() : document.hidden ? 12000 : 8000; };

    async function boot() {
      info = null; const b = await call('/chat/boot'); csrf = b.csrf; info = b; name.textContent = b.title;
      talk = new Talk({ me: 'visitor', voice: b.voice, older: (n) => call('/chat/older?before=' + n), send: async (f, m) => { if (guest) { f.append('name', guest.name); if (guest.contact) f.append('contact', guest.contact); } if (topic) f.append('topic', topic); const r = await call('/chat/send', f); topic = null; talk.intro.querySelectorAll('.wc-chips,.wc-ask').forEach((x) => x.remove()); info.chat = r.chat; beat.hit(); menu.hidden = !info.guest; if (r.chat.state === 'bot') assist(); else run(); return r.message; } });
      talk.typing_ = () => { if (info.chat) { wantsTyping = true; beat.hit(); run(); } };
      if (!b.more) talk.intro.append(el('div', 'wc-b theirs', el('span', 'wc-by', b.team), words(b.greeting)));
      if (!b.messages.length && b.topics.length) { const c = el('div', 'wc-chips'); c.setAttribute('aria-label', 'What is it about?'); b.topics.forEach((t) => { const k = btn('', t, null, () => { topic = topic === t ? null : t; c.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x.textContent === topic))); if (!talk.foot.hidden) talk.box.focus(); else panel.querySelector('.wc-form input')?.focus(); }); k.setAttribute('aria-pressed', 'false'); c.append(k); }); talk.intro.append(el('p', 'wc-ask', 'What is it about?'), c); }
      panel.replaceChildren(head, talk.body, help, talk.foot, el('p', 'wc-safe', (b.bot ? (b.ai ? 'An automatic assistant answers first, with an AI service. ' : 'An automatic assistant answers first. ') : '') + 'Never send your password.'));
      talk.up.hidden = !b.more; talk.add(b.messages); after = b.messages.at(-1)?.id || 0; draw(b); talk.bottom();
      if (b.guest && !b.chat) form();
    }
    function form() {
      talk.foot.hidden = true; const n = el('input'), c = el('input'); n.required = true; n.minLength = 2; n.maxLength = 60; n.autocomplete = 'name'; c.maxLength = 120; c.autocomplete = 'off';
      const f = el('form', 'wc-form', el('label', '', 'Your name', n), el('label', '', 'Phone or email (optional)', c), el('button', 'wc-go', 'Start chat'));
      f.addEventListener('submit', (e) => { e.preventDefault(); if (n.value.trim().length < 2) return n.focus(); guest = { name: n.value.trim(), contact: c.value.trim() }; f.remove(); talk.foot.hidden = false; talk.box.focus(); });
      talk.foot.after(f); if (open && matchMedia('(pointer:fine)').matches) n.focus();
    }
    // The assistant: it thinks while the dots move, and a person is always one press away.
    let thinking = 0;
    const help = el('div', 'wc-help'); help.hidden = true;
    const one = (label, name, url) => { const b = btn('', label, null, async () => { b.disabled = true; try { await call(url, {}); run(); } catch (e) { talk.error(e.message); } b.disabled = false; }); b.prepend(icon(name)); return b; };
    const helped = one('That helped', 'check', '/chat/solved'), person = one('Talk to a person', 'user', '/chat/person'); help.append(helped, person);
    const helper = (c) => { const end = talk.atEnd(), was = help.hidden; help.hidden = c?.state !== 'bot'; const last = talk.rows.at(-1); helped.hidden = !(last?.side === 'bot' && last.ask); if (was && !help.hidden && end) talk.bottom(); };
    async function assist() { thinking++; talk.typing(true); try { await call('/chat/assist', {}); } catch { /* a person is called when no answer comes */ } thinking--; run(); }
    let stars = null;
    function rate(on) {
      if (!on) { stars?.remove(); stars = null; return; } if (stars) return;
      const row = el('div', 'wc-stars'); for (let i = 1; i <= 5; i++) { const b = btn('', `${i} of 5 stars`, 'star', async () => { try { await call('/chat/rate', { stars: i }); info.chat.rate = false; stars.replaceChildren(el('p', '', 'Thank you. Your answer helps us.')); } catch (e) { talk.error(e.message); } }); b.addEventListener('pointerenter', () => [...row.children].forEach((x, k) => x.classList.toggle('lit', k < i))); row.append(b); }
      stars = el('div', 'wc-rate', el('p', '', 'How was our help?'), row); talk.foot.before(stars); talk.bottom();
    }
    async function show(on) {
      open = on; panel.hidden = !on; launch?.setAttribute('aria-expanded', String(on)); box.classList.toggle('open', on);
      if (on) { if (!talk) { try { await boot(); } catch (e) { state.textContent = e.message; return; } } run(); if (talk.foot.hidden) return; if (matchMedia('(pointer:fine)').matches) talk.box.focus(); talk.bottom(); } else { talk?.stopRec?.(); launch?.focus(); }
      unread = 0; badge();
    }
    run = loop(() => (talk || !open ? ask() : Promise.resolve()), wait);
    launch?.addEventListener('click', (e) => { if (e.ctrlKey || e.metaKey) return; e.preventDefault(); show(panel.hidden); });
    panel.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !full) show(false); });
    if (full) show(true); else if (box.dataset.has) call('/chat/boot').then((b) => { csrf = b.csrf; run(); }).catch(() => {});
  }

  // ---- The desk of the team ---------------------------------------------------------------------------------------
  function desk(box) {
    const d = JSON.parse(box.dataset.desk), title = document.title, $ = (s) => box.querySelector(s);
    let tab = 'waiting', chat = null, after = 0, first = true, known = null, wantsTyping = false, about = null, state = null, filter = 0;
    const beat = pace(), list = $('.wd-list'), thread = $('.wd-thread'), find = $('.wd-find'), tabs = [...box.querySelectorAll('[data-tab]')], bell = document.getElementById('wd-bell');
    const talk = new Talk({ me: 'agent', voice: d.voice, replies: d.replies, older: (n) => call(`/support/${chat}/older?before=${n}`), send: async (f, m) => { const id = m.chat ??= chat; const r = await call(`/support/${id}/send`, f); beat.hit(); run(); return r.message; } });
    talk.typing_ = () => { wantsTyping = true; beat.hit(); run(); };
    const who = el('div', 'wc-who'), acts = el('div', 'wd-acts'), info = el('aside', 'wd-about'); info.hidden = !matchMedia('(min-width:1500px)').matches; info.setAttribute('aria-label', 'About the visitor');
    const pane = el('div', 'wd-pane', el('header', 'wc-head', btn('wc-ib wd-back', 'Back to the list', 'arrow-left', () => pick(null)), who, acts), talk.body, talk.foot); pane.hidden = true;
    const none = el('div', 'wd-none', icon('message-circle'), el('p', '', 'Choose a chat to read and answer it.')); thread.append(none, pane, info);
    const word = { image: 'Picture', voice: 'Voice note' }, kinds = { guest: 'Guest', learner: 'Learner', staff: 'Staff' };

    const rows = (xs) => { const focus = document.activeElement?.dataset?.id; list.replaceChildren(...(xs.length ? xs.map((c) => { const b = el('button', 'wd-row' + (c.id === chat ? ' on' : ''), el('span', 'wd-face k-' + c.kind, c.name.trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase()), el('span', 'wd-mid', el('strong', '', c.name), el('span', 'wd-last', c.mine ? icon('check') : c.bot ? icon('sparkles') : null, c.what === 'text' ? null : icon(c.what === 'image' ? 'image' : 'mic'), c.text || word[c.what] || ''), el('span', 'wd-tags', el('em', '', kinds[c.kind] || 'Staff'), c.topic ? el('em', '', c.topic) : null, c.agent && tab !== 'mine' ? el('em', 'who', c.agent) : null)), el('span', 'wd-end', day(c.at) === 'Today' ? time(c.at) : day(c.at) === 'Yesterday' ? 'Yesterday' : new Date(c.at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }), c.unread ? el('span', 'wc-count', c.unread > 99 ? '99+' : c.unread) : null)); b.type = 'button'; b.dataset.id = c.id; b.addEventListener('click', () => pick(c.id)); return b; }) : [el('p', 'wd-empty', find.value ? 'Nobody with this name.' : { waiting: 'Nobody is waiting. Well done.', mine: 'You have no open chats.', open: 'No open chats.', bot: 'The assistant is not talking to anybody now.', closed: 'No finished chats yet.' }[tab])])); if (focus) list.querySelector(`[data-id="${focus}"]`)?.focus(); };
    const act = (label, name, cls, fn) => { const b = btn(cls, label, null, fn); b.prepend(icon(name)); return b; };
    function header(c) {
      const key = JSON.stringify([chat, c.state, c.agent, c.typing, c.here]); if (key === state) return; state = key;
      who.replaceChildren(el('strong', '', about.name), el('span', 'wc-state' + (c.here ? ' on' : ''), c.typing ? 'typing…' : (c.here ? 'In the chat now' : 'Not in the chat now') + (c.state === 'bot' ? ' · with the assistant' : '') + (c.agent ? ' · ' + (c.agent.id === d.me ? 'with you' : 'with ' + c.agent.name) : '')));
      const pass = el('select', 'wd-pass'); pass.setAttribute('aria-label', 'Give this chat to'); pass.append(new Option('Give to…', '')); d.agents.filter((a) => a.id !== c.agent?.id && a.id !== d.me).forEach((a) => pass.append(new Option(a.name, a.id))); pass.addEventListener('change', () => pass.value && go('give', { agent: +pass.value }));
      acts.replaceChildren(...(c.state === 'closed' ? [] : [c.agent?.id === d.me ? null : act(c.agent ? 'Take over' : 'Take', 'hand', 'btn btn-secondary btn-sm', () => go('take')), pass.options.length > 1 ? pass : null, act('Finish', 'check', 'btn btn-sm', () => go('finish'))]).filter(Boolean), btn('wc-ib', 'About the visitor', 'info', () => { info.hidden = !info.hidden; }));
      talk.foot.hidden = c.state === 'closed'; info.replaceChildren(el('h2', '', about.name), el('dl', '', ...Object.entries(about.rows).flatMap(([k, v]) => [el('dt', '', k), el('dd', '', v)])));
    }
    async function go(action, body = {}) { try { await call(`/support/${chat}/${action}`, body); if (action === 'finish') pick(null); run(); } catch (e) { talk.error(e.message); } }
    function pick(id) { talk.stopRec?.(); talk.stopRec = null; chat = id; after = 0; about = null; state = null; beat.hit(); talk.clear(); talk.box.value = ''; talk.grow(); box.classList.toggle('reading', !!id); pane.hidden = !id; none.hidden = !!id; list.querySelectorAll('.wd-row').forEach((r) => r.classList.toggle('on', +r.dataset.id === id)); history.replaceState(null, '', id ? '#' + id : location.pathname); run(); }
    const ask = async () => {
      const mine = chat, mark = filter, busy = wantsTyping; wantsTyping = false; const r = await call('/support/sync', { tab, q: find.value, chat, after, read: !document.hidden, typing: busy });
      if (mark === filter) rows(r.list);
      tabs.forEach((t) => { const n = r.counts[t.dataset.tab]; const c = t.querySelector('.wc-count'); if (c) { c.hidden = !n; c.textContent = n; } });
      const w = r.counts.waiting; if (known !== null && w > known) { ping(); } known = w; document.title = w ? `(${w}) ${title}` : title;
      if (mine !== chat || !mine) return; if (!r.chat) return pick(null); const c = r.chat; const start = !about; if (c.about) about = c.about; if (!about) return;
      if (c.messages.length) after = c.messages.at(-1).id; const n = talk.add(c.messages); if (start) { talk.up.hidden = !c.more; talk.bottom(); if (matchMedia('(pointer:fine)').matches) talk.box.focus(); } else if (n) ping(); if (n || c.typing) beat.hit(); talk.ticks(c.got, c.read); talk.typing(c.typing); header(c);
    };
    const run = loop(ask, () => (document.hidden ? 5000 : chat ? beat.ms() : 1500));
    const choose = (t) => { tab = t; filter++; tabs.forEach((x) => x.setAttribute('aria-pressed', String(x.dataset.tab === t))); run(); };
    tabs.forEach((t) => t.addEventListener('click', () => choose(t.dataset.tab))); let ft; find.addEventListener('input', () => { clearTimeout(ft); ft = setTimeout(() => { filter++; run(); }, 250); });
    if (+location.hash.slice(1)) pick(+location.hash.slice(1)); else run();
  }

  document.querySelectorAll('[data-chat]').forEach(visitor);
  document.querySelectorAll('[data-desk]').forEach(desk);
})();
