/* 全站浮動播放器（外殼頁用）。網站內容在 iframe 裡，這裡的播放器不會因站內換頁而中斷。
 * iframe 內的頁面用 postMessage 傳來播放指令（見 app.js 的 BGM 區塊）。 */
(function () {
  'use strict';
  var view = document.getElementById('view');
  var dock = document.getElementById('bgm'), panel = document.getElementById('bgmPanel');
  var elNow = document.getElementById('bgmNow'), elPlay = document.getElementById('bgmPlay'), elQ = document.getElementById('bgmQueue');
  var elShuffle = document.getElementById('bgmShuffle'), elRepeat = document.getElementById('bgmRepeat'), elVol = document.getElementById('bgmVol'), elToggle = document.getElementById('bgmToggle'), elStop = document.getElementById('bgmStop');

  var S = { queue: [], idx: -1, shuffle: false, repeat: 'all', vol: 70, open: false };   // repeat: off／all／one
  try { var sv = JSON.parse(localStorage.getItem('bgmState') || 'null'); if (sv && Array.isArray(sv.queue)) { S.queue = sv.queue.slice(0, 500); S.idx = Math.min(sv.idx | 0, S.queue.length - 1); S.shuffle = !!sv.shuffle; S.repeat = sv.repeat || 'all'; S.vol = sv.vol == null ? 70 : +sv.vol; S.open = !!sv.open; } } catch (e) { /* 忽略 */ }
  function save() { try { localStorage.setItem('bgmState', JSON.stringify(S)); } catch (e) { /* 忽略 */ } }

  /* ---------- 與 iframe 內頁面同步 ---------- */
  function syncView() {
    try {
      var d = view.contentDocument;
      if (!d) return;
      if (d.title) document.title = d.title;
      d.documentElement.style.setProperty('--dockpad', S.queue.length ? '70px' : '0px');
      var l = view.contentWindow.location;
      var path = l.pathname + l.search + l.hash;
      if (path !== location.pathname + location.search + location.hash) history.replaceState(null, '', path);
      var th = d.documentElement.getAttribute('data-theme');
      if (th) document.documentElement.setAttribute('data-theme', th);
      if (!view._mo) { view._mo = new MutationObserver(function () { var t2 = view.contentDocument.documentElement.getAttribute('data-theme'); if (t2) document.documentElement.setAttribute('data-theme', t2); }); }
      view._mo.disconnect();
      view._mo.observe(d.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    } catch (e) { /* 跨網域或尚未載入 */ }
    tellNow();
  }
  view.addEventListener('load', syncView);

  function tellNow() {
    var cur = S.queue[S.idx];
    try { view.contentWindow.postMessage({ src: 'bgm-now', yt: cur ? cur.yt : '', playing: playing }, location.origin); } catch (e) { /* 忽略 */ }
  }

  /* ---------- YouTube 播放器（第一次播放才載入） ---------- */
  var yt = null, ytReady = false, ytLoading = false, pendingPlay = false, playing = false;
  function loadYT(cb) {
    if (window.YT && YT.Player) return cb();
    if (ytLoading) return;
    ytLoading = true;
    var prev = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = function () { if (prev) prev(); cb(); };
    var s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; document.head.appendChild(s);
  }
  function makePlayer(then) {
    if (yt) return then && then();
    loadYT(function () {
      var cur = S.queue[S.idx];
      yt = new YT.Player('bgmYt', {
        width: 240, height: 135, videoId: cur ? cur.yt : '',
        playerVars: { playsinline: 1, rel: 0, modestbranding: 1, origin: location.origin },
        events: {
          onReady: function () { ytReady = true; yt.setVolume(S.vol); if (pendingPlay) { pendingPlay = false; yt.playVideo(); } if (then) then(); },
          onStateChange: function (e) {
            playing = e.data === 1 || e.data === 3;
            if (e.data === 0) advance(1, true);
            render();
          },
          onError: function (ev) {
            var c = ev && ev.data, why = { 2: '網址參數錯誤', 5: 'HTML5 播放器錯誤', 100: '影片已刪除或私人', 101: '擁有者禁止嵌入', 150: '擁有者禁止嵌入', 152: '擁有者禁止嵌入', 153: '缺少來源資訊（Referer）' };
            var cur = S.queue[S.idx];
            errMsg = '無法播放（錯誤 ' + c + '：' + (why[c] || '未知') + '）' + (cur ? '｜' + cur.title : ''); render();
            try { console.warn('[bgm] YouTube error', c, 'origin=' + location.origin, cur && cur.yt); } catch (e2) {}
            clearTimeout(errTimer);
            if (!holdErr) errTimer = setTimeout(function () { advance(1, true); }, 2500);
          }
        }
      });
    });
  }

  function playIndex(i) {
    errMsg = ''; holdErr = false; clearTimeout(errTimer);
    if (!S.queue.length) return;
    S.idx = ((i % S.queue.length) + S.queue.length) % S.queue.length;
    var cur = S.queue[S.idx];
    save(); render();
    if (!yt) { pendingPlay = true; makePlayer(); return; }
    if (!ytReady) { pendingPlay = true; return; }
    yt.loadVideoById(cur.yt);
  }
  var errTimer = 0;
  var holdErr = false;     // 剛因「播完就停」停下時，預先載入的下一首若出錯，只顯示訊息，不自動跳歌
  var stopAfter = false;   // 「播完這首就停止」：只生效一次，不存檔（重新整理後本來就要重新按播放）
  function advance(dir, auto) {
    if (!S.queue.length) return;
    if (!auto) stopAfter = false;   // 手動切歌 = 換了一首，原本的「播完就停」取消
    var n;
    if (auto && S.repeat === 'one') n = S.idx;
    else {
      n = S.idx + dir;
      if (S.shuffle && S.queue.length > 1) { do { n = Math.floor(Math.random() * S.queue.length); } while (n === S.idx); }
      else if (n >= S.queue.length || n < 0) {
        if (auto && S.repeat === 'off') { stopAfter = false; playing = false; render(); return; }
        n = (n + S.queue.length) % S.queue.length;
      }
    }
    if (auto && stopAfter) {
      // 停在這裡：換好下一首但不播放，按播放鍵會從下一首開始
      stopAfter = false; playing = false; holdErr = true; S.idx = n; save();
      try { if (yt && ytReady) yt.cueVideoById(S.queue[n].yt); } catch (e) { /* 忽略 */ }
      render(); return;
    }
    playIndex(n);
  }
  function toggle() {
    if (!S.queue.length) return;
    if (!yt || !ytReady) { if (S.idx < 0) S.idx = 0; playIndex(S.idx); return; }
    var st = yt.getPlayerState();
    if (st === 1 || st === 3) yt.pauseVideo(); else if (st === 5 || st === -1) playIndex(S.idx); else yt.playVideo();
  }

  /* ---------- 佇列與畫面 ---------- */
  function shuffleArr(a) { for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; } return a; }
  function clean(list) { return (list || []).filter(function (x) { return x && /^[A-Za-z0-9_-]{11}$/.test(x.yt || ''); }).map(function (x) { return { id: x.id | 0, yt: x.yt, title: String(x.title || '').slice(0, 200) }; }); }
  function handle(m) {
    var list = clean(m.list);
    if (!list.length) return;
    if (m.action === 'play') {
      if (m.shuffle) { list = shuffleArr(list.slice()); m.index = 0; }
      S.queue = list; if (m.shuffle) S.shuffle = true;
      playIndex(Math.max(0, Math.min(m.index | 0, list.length - 1)));
    } else if (m.action === 'queue') {
      var had = S.queue.length;
      list.forEach(function (x) { S.queue.push(x); });
      if (!had) { S.idx = 0; }
      save(); render();
    }
  }
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || e.source !== view.contentWindow || !e.data || e.data.src !== 'bgm') return;
    handle(e.data);
  });

  /* ---------- 圖片編輯器連動 ----------
   * 網站整個重新整理後，編輯器原本記著的「開啟它的頁面」已經不存在，
   * 所以編輯器會改找名為 trpg-shell 的這個外殼視窗，這裡再把圖片轉給 iframe 裡的頁面處理。 */
  window.name = 'trpg-shell';
  var edWin = null, edOrigin = '';
  window.addEventListener('message', function (e) {
    var d = e.data;
    if (!d || typeof d !== 'object' || typeof d.type !== 'string' || d.type.indexOf('trpg-') !== 0) return;
    if (e.source === view.contentWindow) {   // 頁面的回覆 → 轉給編輯器
      if (d.type === 'trpg-reply' && edWin) { try { edWin.postMessage(d.msg, edOrigin); } catch (x) { /* 忽略 */ } }
      return;
    }
    if ((d.type === 'trpg-result' || d.type === 'trpg-editor-ready') && e.origin !== location.origin) {   // 編輯器的訊息（就緒／送回的圖）→ 轉給頁面（頁面會檢查來源是不是設定的編輯器）
      edWin = e.source; edOrigin = e.origin;
      try { view.contentWindow.postMessage({ type: d.type, relay: 1, eo: e.origin, blob: d.blob, name: d.name, w: d.w, h: d.h }, location.origin); } catch (x) { /* 忽略 */ }
    }
  });

  var IC = {"play": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"currentColor\" aria-hidden=\"true\"><path d=\"M8 5v14l11-7z\"/></svg>", "pause": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"currentColor\" aria-hidden=\"true\"><path d=\"M6 5h4v14H6zM14 5h4v14h-4z\"/></svg>", "prev": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"currentColor\" aria-hidden=\"true\"><path d=\"M6 5h2v14H6zM20 5v14L9 12z\"/></svg>", "next": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"currentColor\" aria-hidden=\"true\"><path d=\"M16 5h2v14h-2zM4 5v14l11-7z\"/></svg>", "shuffle": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5\"/></svg>", "repeat": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3\"/></svg>", "repeat1": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3M11 10l1.5-1v6\"/></svg>", "trash": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14\"/></svg>", "up": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M6 15l6-6 6 6\"/></svg>", "down": "<svg class=\"ic\" viewBox=\"0 0 24 24\" width=\"1em\" height=\"1em\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M6 9l6 6 6-6\"/></svg>"};
  var errMsg = '';
  function render() {
    var has = S.queue.length > 0;
    dock.hidden = !has;
    var cur = S.queue[S.idx];
    elNow.textContent = errMsg || (cur ? cur.title : '—');
    elPlay.innerHTML = playing ? IC.pause : IC.play;
    elShuffle.setAttribute('aria-pressed', S.shuffle ? 'true' : 'false'); elShuffle.classList.toggle('on', S.shuffle);
    elRepeat.classList.toggle('on', S.repeat !== 'off'); elRepeat.innerHTML = S.repeat === 'one' ? IC.repeat1 : IC.repeat;
    elRepeat.title = S.repeat === 'one' ? '重複：單曲' : S.repeat === 'all' ? '重複：整個佇列' : '不重複';
    panel.hidden = !S.open || !has; elToggle.innerHTML = S.open ? IC.down : IC.up; elToggle.setAttribute('aria-expanded', S.open ? 'true' : 'false');
    elStop.classList.toggle('on', stopAfter); elStop.setAttribute('aria-pressed', stopAfter ? 'true' : 'false');
    elStop.title = stopAfter ? '播完這首就會停止（再按一次取消）' : '播完這首就停止';
    elVol.value = S.vol;
    elQ.innerHTML = '';
    S.queue.forEach(function (x, i) {
      var li = document.createElement('li'); li.className = i === S.idx ? 'on' : '';
      var b = document.createElement('button'); b.type = 'button'; b.textContent = x.title; b.addEventListener('click', function () { playIndex(i); });
      var d = document.createElement('button'); d.type = 'button'; d.className = 'x'; d.textContent = '×'; d.title = '從佇列移除'; d.setAttribute('aria-label', '從佇列移除');
      d.addEventListener('click', function () {
        S.queue.splice(i, 1);
        if (!S.queue.length) { S.idx = -1; if (yt && ytReady) yt.stopVideo(); playing = false; }
        else if (i < S.idx) S.idx--; else if (i === S.idx) { S.idx = Math.min(S.idx, S.queue.length - 1); playIndex(S.idx); }
        save(); render();
      });
      li.appendChild(b); li.appendChild(d); elQ.appendChild(li);
    });
    var onEl = elQ.querySelector('li.on'); if (onEl && S.open && onEl.scrollIntoView) onEl.scrollIntoView({ block: 'nearest' });
    if ('mediaSession' in navigator && cur) {
      try { navigator.mediaSession.metadata = new MediaMetadata({ title: cur.title, artist: document.title.split('｜')[0] || '', artwork: [{ src: 'https://i.ytimg.com/vi/' + cur.yt + '/hqdefault.jpg', sizes: '480x360', type: 'image/jpeg' }] }); navigator.mediaSession.playbackState = playing ? 'playing' : 'paused'; } catch (e) { /* 忽略 */ }
    }
    try { view.contentDocument.documentElement.style.setProperty('--dockpad', has ? '70px' : '0px'); } catch (e) { /* 忽略 */ }
    tellNow();
  }
  if ('mediaSession' in navigator) {
    try {
      navigator.mediaSession.setActionHandler('play', toggle); navigator.mediaSession.setActionHandler('pause', toggle);
      navigator.mediaSession.setActionHandler('previoustrack', function () { advance(-1); }); navigator.mediaSession.setActionHandler('nexttrack', function () { advance(1); });
    } catch (e) { /* 部分瀏覽器不支援 */ }
  }

  document.getElementById('bgmPlay').addEventListener('click', toggle);
  document.getElementById('bgmNext').addEventListener('click', function () { advance(1); });
  document.getElementById('bgmPrev').addEventListener('click', function () { advance(-1); });
  elToggle.addEventListener('click', function () { S.open = !S.open; save(); render(); });
  elShuffle.addEventListener('click', function () { S.shuffle = !S.shuffle; save(); render(); });
  elRepeat.addEventListener('click', function () { S.repeat = S.repeat === 'all' ? 'one' : S.repeat === 'one' ? 'off' : 'all'; save(); render(); });
  elStop.addEventListener('click', function () { stopAfter = !stopAfter; render(); });
  elVol.addEventListener('input', function () { S.vol = +elVol.value; if (yt && ytReady) yt.setVolume(S.vol); save(); });
  document.getElementById('bgmClear').addEventListener('click', function () {
    S.queue = []; S.idx = -1; S.open = false; playing = false; stopAfter = false; clearTimeout(errTimer); errMsg = '';
    if (yt && ytReady) yt.stopVideo();
    save(); render();
  });
  // 拖曳移動：按住左邊的 ⠿（或歌名）拖到任何地方；位置記在瀏覽器裡，雙擊 ⠿ 回到右下角
  (function () {
    var grip = document.getElementById('bgmGrip'), now = document.getElementById('bgmNow'), view = document.getElementById('view');
    var KEY = 'bgmPos', pos = null;
    try { pos = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { pos = null; }
    function narrow() { return window.innerWidth <= 520; }   // 手機寬度固定在下方，不拖曳
    function place() {
      if (!pos || narrow()) { dock.style.left = dock.style.top = ''; dock.style.right = dock.style.bottom = ''; return; }
      var w = dock.offsetWidth, h = dock.offsetHeight;
      var x = Math.max(4, Math.min(window.innerWidth - w - 4, pos.x * window.innerWidth));
      var y = Math.max(4, Math.min(window.innerHeight - h - 4, pos.y * window.innerHeight));
      dock.style.left = x + 'px'; dock.style.top = y + 'px'; dock.style.right = 'auto'; dock.style.bottom = 'auto';
    }
    var drag = null;
    function start(e) {
      if (narrow() || e.button !== 0) return;
      e.preventDefault();
      var r = dock.getBoundingClientRect();
      drag = { dx: e.clientX - r.left, dy: e.clientY - r.top };
      e.currentTarget.setPointerCapture(e.pointerId);
      view.style.pointerEvents = 'none';   // 拖過網站內容時不要被 iframe 吃掉滑鼠
      dock.classList.add('moving');
    }
    function move(e) {
      if (!drag) return;
      pos = { x: (e.clientX - drag.dx) / window.innerWidth, y: (e.clientY - drag.dy) / window.innerHeight };
      place();
    }
    function end() {
      if (!drag) return;
      drag = null; view.style.pointerEvents = ''; dock.classList.remove('moving');
      var r = dock.getBoundingClientRect();   // 存成畫面比例，視窗大小改變時位置也合理
      pos = { x: r.left / window.innerWidth, y: r.top / window.innerHeight };
      try { localStorage.setItem(KEY, JSON.stringify(pos)); } catch (e) {}
    }
    [grip, now].forEach(function (h) {
      h.addEventListener('pointerdown', start); h.addEventListener('pointermove', move);
      h.addEventListener('pointerup', end); h.addEventListener('pointercancel', end);
    });
    grip.addEventListener('dblclick', function () { pos = null; try { localStorage.removeItem(KEY); } catch (e) {} place(); });
    window.addEventListener('resize', place);
    // 展開／收合或換歌讓高度改變時，確保整個播放器還在畫面內
    new MutationObserver(function () { requestAnimationFrame(place); }).observe(dock, { attributes: true, childList: true, subtree: true, attributeFilter: ['hidden'] });
    place();
  })();
  render();   // 重新整理後還原佇列（瀏覽器不允許自動播放，要按播放才會出聲）
})();
