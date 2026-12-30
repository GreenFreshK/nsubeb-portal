// The lesson editor (Quill, BSD licence, served from this portal), the upload of a video file straight to the video
// storage (tus-js-client, MIT), and the record of what a learner watched (player.js, MIT).
(function () {
  'use strict';
  var csrf = document.querySelector('meta[name=csrf-token]').content;
  var send = function (url, body, json) { return fetch(url, { method: 'POST', credentials: 'same-origin', headers: json ? { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } : { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: json ? JSON.stringify(body) : body }); };

  var area = document.getElementById('lesson-body');
  if (area && window.Quill) {
    var host = document.getElementById('lesson-editor'), prev = document.getElementById('lesson-preview');
    var q = new window.Quill(host, { theme: 'snow', modules: { table: true, toolbar: '#lesson-tools' }, formats: ['bold', 'italic', 'underline', 'script', 'header', 'list', 'blockquote', 'link', 'image', 'table', 'code-block'] });
    q.clipboard.dangerouslyPasteHTML(area.value); area.hidden = true; host.hidden = false; document.getElementById('lesson-tools').hidden = false;
    var show = function () {
      area.value = q.getSemanticHTML().replace(/&nbsp;/g, ' ');
      prev.textContent = '';
      Array.prototype.slice.call(new DOMParser().parseFromString(area.value, 'text/html').body.childNodes).forEach(function (n) { prev.appendChild(document.importNode(n, true)); });
      window.PortalMath.render(prev);
    }, t;
    q.on('text-change', function () { clearTimeout(t); t = setTimeout(show, 300); });
    area.form.addEventListener('submit', show); show();
    document.getElementById('lesson-table').addEventListener('click', function () { q.focus(); q.getModule('table').insertTable(3, 3); });
    document.getElementById('lesson-maths').addEventListener('click', function () { var r = q.getSelection(true); q.insertText(r.index, '\\( \\frac{1}{2} \\)', 'user'); });
    var pic = document.getElementById('lesson-picture');
    document.getElementById('lesson-image').addEventListener('click', function () { pic.showModal(); });
    pic.querySelector('[data-put]').addEventListener('click', function () {
      var f = pic.querySelector('input[type=file]'), a = pic.querySelector('input[type=text]'), out = pic.querySelector('[role=alert]'), d = new FormData();
      if (!f.files.length || a.value.trim().length < 3) { out.textContent = 'Choose a picture and describe it in words.'; return; }
      d.append('image', f.files[0]); d.append('alt', a.value.trim()); out.textContent = 'Sending…';
      send('/content/picture', d).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'The picture was refused.'); return j; }); }).then(function (j) {
        var r = q.getSelection(true); q.insertEmbed(r.index, 'image', j.url, 'user');
        q.root.querySelectorAll('img[src="' + j.url + '"]').forEach(function (i) { i.alt = a.value.trim(); });
        out.textContent = ''; f.value = ''; a.value = ''; pic.close();
      }).catch(function (e) { out.textContent = e.message; });
    });
  }

  var up = document.getElementById('video-upload');
  if (up && window.tus) {
    var file = up.querySelector('input[type=file]'), bar = up.querySelector('progress'), words = up.querySelector('[role=status]');
    file.addEventListener('change', function () {
      var f = file.files[0]; if (!f) return;
      if (f.type.indexOf('video/') !== 0) { words.textContent = 'Choose a video file.'; return; }
      file.disabled = true; bar.hidden = false; words.textContent = 'Preparing…';
      send('/content/video/' + up.dataset.id + '/upload', {}, true).then(function (r) { if (!r.ok) throw new Error('The upload could not start.'); return r.json(); }).then(function (d) {
        var u = new window.tus.Upload(f, { endpoint: d.endpoint, retryDelays: [0, 3000, 5000, 10000, 20000], headers: d.headers, metadata: { filetype: f.type, title: up.dataset.title }, storeFingerprintForResuming: false,
          onProgress: function (a, b) { bar.max = b; bar.value = a; words.textContent = 'Uploading: ' + Math.round(a * 100 / b) + '%. Keep this page open.'; },
          onError: function () { file.disabled = false; words.textContent = 'The upload stopped. Check the network and choose the file again.'; },
          onSuccess: function () { words.textContent = 'Uploaded. It is now being prepared. Choose "Check again" in a few minutes.'; } });
        u.start();
      }).catch(function (e) { file.disabled = false; words.textContent = e.message; });
    });
  }

  // ---- The course player ---------------------------------------------------------------------------------------
  // Videos play one after another: when one ends it is marked as watched and the next starts at once, in the same
  // page (the part inside .cs is swapped), so the browser lets it play with sound. Lessons to read and PDFs have a tab
  // of their own. A video the learner downloaded is kept by the app (sw.js) for the days headquarters allows, and plays
  // from the device instead of the internet. What was watched without internet waits on the device and is sent later.
  var VIDEOS = 'ns-videos';
  var saved = function (url) {
    if (!url || !('caches' in window)) return Promise.resolve(null);
    return caches.match(url, { cacheName: VIDEOS }).then(function (r) { return r && +(r.headers.get('X-Until') || 0) > Date.now() ? r : null; }).catch(function () { return null; });
  };
  var size = function (n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; };
  var day = function (ms) { return new Date(ms).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }); };
  var stop = [];

  function course(fresh) {
    stop.splice(0).forEach(function (f) { f(); });
    var box = document.querySelector('.cs');
    if (!box) return;

    // Tabs of the side list: videos, reading and PDFs, practice.
    box.querySelectorAll('[data-tab]').forEach(function (b) {
      b.addEventListener('click', function () {
        box.querySelectorAll('[data-tab]').forEach(function (x) {
          var on = x === b; x.setAttribute('aria-selected', on ? 'true' : 'false');
          document.getElementById('pane-' + x.dataset.tab).hidden = !on;
        });
      });
    });

    var frame = document.getElementById('video-frame'), keep = document.querySelector('[data-video-keep]'), ended = false, early = null, finished = null;
    if (frame && frame.dataset.root) {
      var root = frame.dataset.root, seen = {}, parts = [], lastPart = -1, bar = document.getElementById('video-progress'), WAIT = 'ns-watch-' + document.body.getAttribute('data-user') + '-' + root;
      try { (JSON.parse(localStorage.getItem(WAIT)) || []).forEach(function (p) { if (!seen[p]) { seen[p] = 1; parts.push(p); } }); } catch (e) { /* nothing waiting */ }
      var hold = function () { try { parts.length ? localStorage.setItem(WAIT, JSON.stringify(parts)) : localStorage.removeItem(WAIT); } catch (e) { /* no room */ } };
      var show = function (d) {
        if (bar) { bar.querySelector('progress').value = d.percent; bar.querySelector('span').textContent = d.done ? 'Watched. Well done!' : d.percent + '% watched'; }
        var state = document.getElementById('video-state');
        if (state && d.done) state.innerHTML = '<span class="cs-badge is-done"><svg class="icon" aria-hidden="true"><use href="/vendor/lucide/icons.svg#circle-check"></use></svg>Watched</span>';
        else if (state) state.querySelector('.cs-badge').lastChild.textContent = d.percent + '% watched';
        if (d.done) finished = root;
        var item = document.querySelector('.cs-list a[data-root="' + root + '"]');
        if (item && d.done) { item.classList.add('is-done'); var u = item.querySelector('use'); if (u) u.setAttribute('href', '/vendor/lucide/icons.svg#circle-check'); }
      };
      // Sends what was played; the promise ends when the portal has it (or it waits on the device).
      var flush = function (last) {
        if (!parts.length && !last) return Promise.resolve();
        var some = parts.splice(0, 100);
        return (document.documentElement.getAttribute('data-saved') ? Promise.reject() : send('/learn/video/' + root + '/watched', { parts: some.length ? some : [Math.max(0, lastPart)], ended: !!last }, true)).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (d) {
          hold(); show(d);
          if (parts.length) return flush(last);
        }).catch(function () { some.forEach(function (p) { parts.push(p); }); hold(); });
      };
      var mark = function (p) {
        for (var i = lastPart >= 0 && p > lastPart && p - lastPart <= 3 ? lastPart + 1 : p; i <= p; i++) if (!seen[i]) { seen[i] = 1; parts.push(i); }
        lastPart = p;
      };
      // The end of a video, once: everything played is sent, then the next video starts.
      var finish = function () { if (ended) return; ended = true; flush(true).then(upNext); };
      var tick = function (now, length) {
        if (!length) return;
        mark(Math.min(99, Math.floor(now * 100 / length)));
        // Near the end the next video's page is fetched already, so it starts at once.
        if (!early && frame.dataset.next && (length - now < 25 || now / length > 0.85)) early = fetch(frame.dataset.next, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } }).then(function (r) { if (!r.ok) throw r; return r.text(); }).catch(function () { return null; });
        if (length - now < 0.6) finish();
      };
      saved(keep && keep.dataset.videoKeep).then(function (copy) {
        if (copy) {
          var v = document.createElement('video');
          v.controls = true; v.preload = 'auto'; v.playsInline = true; v.autoplay = fresh || /[?&]auto=1/.test(location.search);
          v.src = keep.dataset.videoKeep; v.title = frame.title; v.className = 'cs-local';
          v.addEventListener('timeupdate', function () { tick(v.currentTime, v.duration); });
          v.addEventListener('ended', finish);
          v.addEventListener('pause', function () { flush(); });
          frame.replaceWith(v);
        } else if (document.documentElement.getAttribute('data-saved')) {
          var note = document.createElement('p'); note.className = 'of-note';
          note.textContent = 'This video is not on this device. Connect to the internet to watch it, or to download it for later.';
          frame.replaceWith(note);
        } else if (frame.tagName === 'VIDEO') {
          // A demonstration video kept in Cloudinary (App\Bunny::direct): a plain player with the same rules.
          frame.autoplay = fresh || /[?&]auto=1/.test(location.search);
          if (frame.autoplay) frame.play().catch(function () {});
          frame.addEventListener('timeupdate', function () { tick(frame.currentTime, frame.duration); });
          frame.addEventListener('ended', finish);
          frame.addEventListener('pause', function () { flush(); });
        } else if (window.playerjs) {
          var player = new window.playerjs.Player(frame); frame.player = player;
          player.on('ready', function () {
            player.on('timeupdate', function (d) {
              if (typeof d === 'string') { try { d = JSON.parse(d); } catch (e) { return; } }
              if (d) tick(d.seconds, d.duration);
            });
            player.on('ended', finish);
            player.on('pause', function () { flush(); });
            if (fresh) { try { player.play(); } catch (e) { /* the learner presses play */ } }
          });
        }
      });
      var timer = setInterval(function () { flush(); }, 10000);
      var leave = function () { hold(); };
      window.addEventListener('pagehide', leave);
      stop.push(function () { clearInterval(timer); window.removeEventListener('pagehide', leave); hold(); });
    }

    // The next video, in place. If the page cannot be fetched (no internet), the browser opens it instead.
    function upNext() {
      if (!frame || !frame.dataset.next) { var end = document.getElementById('cs-upnext'); if (end) end.hidden = false; return; }
      var url = frame.dataset.next, title = frame.dataset.nextTitle, note = document.getElementById('cs-nowplaying');
      if (note) { note.textContent = 'Up next: ' + title; note.hidden = false; }
      (early || Promise.resolve(null)).then(function (html) {
        return html || fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } }).then(function (r) { if (!r.ok) throw r; return r.text(); });
      }).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html'), next = doc.querySelector('.cs');
        if (!next) throw new Error('no course');
        document.querySelector('.cs').replaceWith(document.importNode(next, true));
        document.title = doc.title;
        history.pushState({ course: 1 }, '', url.replace(/[?&]auto=1/, ''));
        window.scrollTo({ top: 0, behavior: 'smooth' });
        course(true);
        // The page was fetched before the last video ended: show that one as watched.
        var was = finished && document.querySelector('.cs-list a[data-root="' + finished + '"]');
        if (was && document.getElementById('video-progress')) { was.classList.add('is-done'); var u = was.querySelector('use'); if (u) u.setAttribute('href', '/vendor/lucide/icons.svg#circle-check'); }
        if (window.PortalMath) window.PortalMath.render(document.querySelector('.cs'));
      }).catch(function () { window.location.href = url; });
    }

    if (keep && 'caches' in window && 'serviceWorker' in navigator) {
      var url = keep.dataset.videoKeep, title = keep.dataset.title, days = +keep.dataset.days, getB = keep.querySelector('[data-keep-save]'), outB = keep.querySelector('[data-keep-remove]');
      var kbar = keep.querySelector('progress'), words = keep.querySelector('[data-keep-words]'), first = words.textContent;
      var state = function (r) {
        getB.hidden = !!r; outB.hidden = !r;
        words.textContent = r ? 'Saved on this device until ' + day(+r.headers.get('X-Until')) + '. It plays without internet.' : first;
      };
      saved(url).then(state);
      var fetchIt = function () {
        getB.disabled = true; kbar.hidden = false; kbar.value = 0; words.textContent = 'Downloading…';
        fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Offline-Save': '1' } }).then(function (r) {
          if (!r.ok) throw new Error(r.status === 403 ? 'Downloading videos is switched off for you.' : r.status === 503 ? 'The video storage cannot be reached now. Try again in a moment.' : 'The video could not be downloaded. Try again later.');
          var total = +r.headers.get('Content-Length') || 0, got = 0, reader = r.body.getReader(), chunks = [];
          var pump = function () {
            return reader.read().then(function (x) {
              if (x.done) return;
              chunks.push(x.value); got += x.value.length;
              if (total) kbar.value = Math.round(got * 100 / total);
              words.textContent = 'Downloading: ' + size(got) + (total ? ' of ' + size(total) : '') + '. Keep this page open.';
              return pump();
            });
          };
          return pump().then(function () {
            if (total && got < total) throw new Error('The download stopped. Try again.');
            var h = new Headers({ 'Content-Type': 'video/mp4', 'Content-Length': String(got), 'X-Until': r.headers.get('X-Until') || String(Date.now() + days * 86400000),
              'X-Title': encodeURIComponent(title), 'X-Saved': String(Date.now()), 'X-Page': location.pathname + location.search.replace(/[?&]auto=1/, '') });
            return caches.open(VIDEOS).then(function (c) { return c.put(url, new Response(new Blob(chunks, { type: 'video/mp4' }), { headers: h })); });
          });
        }).then(function () {
          kbar.hidden = true; getB.disabled = false;
          return saved(url).then(function (r) { state(r); if (window.Tell) window.Tell('"' + title + '" is on this device now. It plays here without internet until ' + day(+r.headers.get('X-Until')) + '.', { title: 'Video downloaded' }); });
        }).catch(function (e) {
          kbar.hidden = true; getB.disabled = false;
          words.textContent = e && e.name === 'QuotaExceededError' ? 'There is not enough room on this device. Remove other downloads and try again.' : (e && e.message) || 'The video could not be downloaded.';
        });
      };
      getB.addEventListener('click', function () {
        caches.match('/__owner', { cacheName: 'ns-pages' }).then(function (r) { return r ? r.json() : null; }).then(function (o) {
          if (!o || +o.user !== +document.body.getAttribute('data-user')) {
            return window.Ask('To keep videos, first switch on "Use without internet" on this device. Open that page now?', { title: 'Use without internet', yes: 'Open it' }).then(function (y) { if (y) location.href = '/offline'; });
          }
          return window.Ask('Download "' + title + '" to this device? It stays for up to ' + days + (days === 1 ? ' day' : ' days') + ', then it is removed by itself. Videos are large: use Wi-Fi if you can.', { title: 'Download video', yes: 'Download' }).then(function (y) { if (y) fetchIt(); });
        });
      });
      outB.addEventListener('click', function () {
        window.Ask('Remove "' + title + '" from this device? You can download it again later.', { title: 'Remove video', yes: 'Remove', danger: true }).then(function (y) {
          if (y) caches.open(VIDEOS).then(function (c) { return c.delete(url); }).then(function () { state(null); });
        });
      });
    }
  }

  course(false);
  // Back and forward after a video changed in place open that page again.
  window.addEventListener('popstate', function (e) { if (e.state && e.state.course || document.querySelector('.cs')) window.location.reload(); });
})();
