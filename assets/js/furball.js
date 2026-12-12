/* 毛球：每一頁角落的小光點。
   拖圖片給它 → 觸手把圖卷進去；點它 → 展開成視窗；視窗右下「排出↓」→ 抖三下掉出一個 ZIP 包裹，點包裹下載。
   肚子裡的東西存在這個瀏覽器的 IndexedDB，換頁不會不見。 */
(function () {
  'use strict';
  if (window.__furball || !document.body) return;
  window.__furball = true;
  var TAU = Math.PI * 2;
  var reduce = false;   // 這顆光點的飄浮是刻意要看到的，不跟系統「減少動態」走
  var MAX_TOTAL = 1.8 * 1024 * 1024 * 1024;
  var BOX = 84;

  var css = [
    '.fb{position:fixed;z-index:700;width:' + BOX + 'px;height:' + BOX + 'px;cursor:grab;touch-action:none;-webkit-tap-highlight-color:transparent;outline:none}',
    '.fb .core{position:absolute;left:50%;top:50%;width:128px;height:128px;margin:-64px 0 0 -64px;pointer-events:none;overflow:visible;transition:scale .25s cubic-bezier(.3,1.6,.5,1)}',
    '.fb .core canvas{display:block;width:100%;height:100%}',
    '.fb.drag{cursor:grabbing}',
    '.fb.hot .core{scale:1.4}',
    '.fb-panel{position:fixed;z-index:702;cursor:grab;touch-action:none;width:min(340px,calc(100vw - 20px));box-sizing:border-box;padding:11px 12px 10px;opacity:0;pointer-events:none}',
    '.fb-panel.on{transform:none;opacity:1;pointer-events:auto;transition:none}',
    '.fb-panel .bg{position:absolute;left:-28px;top:-28px;pointer-events:none;z-index:-1}',
    '.fb-panel .mid{padding:9px 8px 8px}',
    '.fb-panel .dark{background:transparent;padding:11px;min-height:150px;max-height:min(52vh,320px);overflow:auto;display:grid;grid-template-columns:repeat(4,1fr);gap:6px;align-content:start}',
    '.fb-panel .dark{scrollbar-width:thin;scrollbar-color:rgba(255,226,140,.35) transparent}',
    '.fb-panel .it{position:relative;aspect-ratio:1;border-radius:12px;overflow:visible;background:var(--fb-cell,#1d1a12);display:flex;align-items:center;justify-content:center;animation:fbBob 3.6s ease-in-out infinite;box-shadow:0 0 10px rgba(255,220,120,.18)}',
    '@keyframes fbBob{0%,100%{transform:translateY(0) rotate(var(--r,0deg))}50%{transform:translateY(-3px) rotate(calc(var(--r,0deg) * -1))}}',
    '.fb-panel .it img{width:100%;height:100%;object-fit:cover;display:block;border-radius:12px}',
    '.fb-panel .it i{width:36%;height:46%;border:2px solid rgba(255,226,140,.4);border-radius:4px}',
    '.fb-panel .it button{position:absolute;right:-4px;top:-4px;width:18px;height:18px;border:0;border-radius:50%;background:rgba(20,17,10,.85);color:#ffe9a8;font-size:12px;line-height:18px;padding:0;cursor:pointer;box-shadow:0 0 6px rgba(255,226,140,.6);opacity:0;transition:opacity .15s}',
    '.fb-panel .it:hover button,.fb-panel .it button:focus{opacity:1}',
    '@media (hover:none){.fb-panel .it button{opacity:.85}}',
    '.fb-panel .add{aspect-ratio:1;border:0;border-radius:50%;background:radial-gradient(circle,rgba(255,236,160,.28),rgba(255,236,160,0) 70%);color:rgba(255,236,160,.75);font-size:22px;line-height:1;cursor:pointer;padding:0;transition:background .2s}',
    '.fb-panel .add:hover{background:radial-gradient(circle,rgba(255,236,160,.45),rgba(255,236,160,0) 72%)}',
    '.fb-panel .foot{display:flex;justify-content:flex-end;padding:6px 8px 2px}',
    '.fb-panel .go{border:0;border-radius:999px;padding:6px 16px;background:radial-gradient(ellipse at 50% 40%,#fff,rgba(255,255,255,.55) 70%);color:#8a6200;font:600 14px/1 system-ui,sans-serif;cursor:pointer;box-shadow:0 0 14px 4px rgba(255,255,255,.75);transition:transform .15s}',
    '.fb-panel .go:hover{transform:translateY(1px) scale(1.04)}',
    '.fb-panel .go:disabled{opacity:.5;cursor:default}',
    '.fb-svg{position:fixed;inset:0;width:100%;height:100%;z-index:703;pointer-events:none}',
    '.fb-svg.over{z-index:705}',
    '.fb-fly{position:fixed;z-index:704;pointer-events:none;border-radius:8px;object-fit:cover;background:#ddd}',
    '.fb-pkg{position:fixed;z-index:704;width:40px;height:36px;padding:0;border:0;background:none;cursor:grab;touch-action:none;filter:drop-shadow(0 0 6px rgba(255,226,110,.9))}',
    '.fb-pkg svg{display:block;width:100%;height:100%}',
    '.fb-tuckhot{box-shadow:0 0 0 3px rgba(255,226,110,.7),0 0 16px 4px rgba(255,226,110,.8)!important;border-radius:50%}',
    '.fb-star{position:absolute;left:50%;top:50%;font-size:14px;line-height:1;color:#ffd75e;text-shadow:0 0 4px rgba(255,220,100,.9);pointer-events:none}',
    '@media print{.fb,.fb-panel,.fb-svg,.fb-fly,.fb-pkg{display:none!important}}'
  ].join('\n');
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function clamp(v, a, b) { return v < a ? a : (v > b ? b : v); }
  /* ---------- 外觀設定（後台可改）：內色、外色、毛量 0～100 ---------- */
  function hexRgb(h) { h = String(h || '').replace('#', ''); if (h.length === 3) h = h.replace(/./g, '$&$&'); var n = parseInt(h, 16); return isNaN(n) || h.length !== 6 ? null : [n >> 16 & 255, n >> 8 & 255, n & 255]; }
  function mixc(a, b, t) { return [Math.round(a[0] + (b[0] - a[0]) * t), Math.round(a[1] + (b[1] - a[1]) * t), Math.round(a[2] + (b[2] - a[2]) * t)]; }
  function rgba(c, a) { return 'rgba(' + c[0] + ',' + c[1] + ',' + c[2] + ',' + a + ')'; }
  var CFG = { inner: '#ffffff', outer: '#ffe07a', belly: '#ffffff', fluff: 500, glow: 50, flen: 35, cover: 0 }, PAL = {};
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) {} return null; }

  /* ---------- 肚子裡的東西（IndexedDB，沒有的話只留在這一頁） ---------- */
  var items = [];
  var dbp = null, memId = 1;
  function openDb() {
    if (dbp) return dbp;
    dbp = new Promise(function (res) {
      try {
        var r = indexedDB.open('furball', 1);
        r.onupgradeneeded = function () { r.result.createObjectStore('items', { keyPath: 'id', autoIncrement: true }); };
        r.onsuccess = function () { res(r.result); };
        r.onerror = function () { res(null); };
      } catch (e) { res(null); }
    });
    return dbp;
  }
  function tx(mode, fn) {
    return openDb().then(function (db) {
      if (!db) return null;
      return new Promise(function (res) {
        var t = db.transaction('items', mode), s = t.objectStore('items'), out = fn(s);
        t.oncomplete = function () { res(out && out.result !== undefined ? out.result : null); };
        t.onerror = t.onabort = function () { res(null); };
      });
    });
  }
  function makeThumb(it) { if (!it.thumb && /^image\//.test(it.blob.type || '')) it.thumb = URL.createObjectURL(it.blob); return it; }
  function loadAll() {
    return tx('readonly', function (s) { return s.getAll(); }).then(function (rows) {
      items = (rows || []).map(function (r) { return makeThumb({ id: r.id, name: r.name, blob: r.blob }); });
      refreshAll();
    });
  }
  function addItem(name, blob) {
    var it = { id: 0, name: name, blob: blob };
    return tx('readwrite', function (s) { return s.add({ name: name, blob: blob }); }).then(function (id) {
      it.id = id || ('m' + memId++);
      items.push(makeThumb(it));
    });
  }
  function removeItem(id) {
    items = items.filter(function (it) { if (it.id === id && it.thumb) URL.revokeObjectURL(it.thumb); return it.id !== id; });
    if (typeof id === 'number') tx('readwrite', function (s) { return s.delete(id); });
  }
  function clearItems() {
    items.forEach(function (it) { if (it.thumb) URL.revokeObjectURL(it.thumb); });
    items = [];
    tx('readwrite', function (s) { return s.clear(); });
  }
  function totalSize() { return items.reduce(function (a, it) { return a + it.blob.size; }, 0); }

  /* ---------- DOM ---------- */
  var box = el('div', 'fb'); box.setAttribute('role', 'button'); box.tabIndex = 0; box.setAttribute('aria-label', 'furball');
  var core = el('div', 'core'); box.appendChild(core);
  var ocv = el('canvas'), odpr = Math.min(2, window.devicePixelRatio || 1); ocv.width = ocv.height = Math.round(128 * odpr); core.appendChild(ocv);
  var octx = ocv.getContext('2d');
  var panel = el('div', 'fb-panel'); panel.setAttribute('aria-hidden', 'true');
  var svgNS = 'http://www.w3.org/2000/svg';
  function gooSvg(cls, id) {
    var v = document.createElementNS(svgNS, 'svg'); v.setAttribute('class', cls); v.style.display = 'none';
    v.innerHTML = '<defs><filter id="' + id + '" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur in="SourceGraphic" stdDeviation="7"/><feColorMatrix values="1 0 0 0 0 0 1 0 0 0 0 0 1 0 0 0 0 0 24 -11"/></filter></defs>';
    return v;
  }
  var svg = gooSvg('fb-svg', 'fbgooA'), svgO = gooSvg('fb-svg over', 'fbgooB');
  var fileIn = el('input'); fileIn.type = 'file'; fileIn.multiple = true; fileIn.hidden = true;
  fileIn.addEventListener('change', function () { feedFiles([].slice.call(fileIn.files)); fileIn.value = ''; });
  document.body.appendChild(box); document.body.appendChild(panel);
  // 按在毛球、視窗上時，不要讓頁面的「拖曳框選」也跟著開始
  [box, panel].forEach(function (x) { x.addEventListener('mousedown', function (e) { e.stopPropagation(); }); }); document.body.appendChild(svg); document.body.appendChild(svgO); document.body.appendChild(fileIn);

  var cur = { x: 0, y: 0 }, home = { x: 0, y: 0 }, tgt = { x: 0, y: 0 }, vel = { x: 0, y: 0 }, nextPick = 0, homeRel = null;
  var pos = { x: 0, y: 0 };   // 方塊左上角
  try { homeRel = JSON.parse(ls('fbHome') || 'null'); } catch (e) {}
  function applyPos() {
    var W = window.innerWidth, H = window.innerHeight;
    if (homeRel) { home.x = homeRel.rx * W; home.y = homeRel.ry * H; } else { home.x = W - 200; home.y = H - 110; }
    home.x = clamp(home.x, BOX / 2 + 8, W - BOX / 2 - 8); home.y = clamp(home.y, BOX / 2 + 8, H - BOX / 2 - 8);
    if (!cur.x) {
      // 換頁時接著上一頁最後的位置，不要跳回原點
      var last = null; try { last = JSON.parse(ls('fbCur') || 'null'); } catch (e) {}
      if (last && Date.now() - last.at < 30 * 60 * 1000) { cur.x = last.rx * W; cur.y = last.ry * H; } else { cur.x = home.x; cur.y = home.y; }
      tgt.x = cur.x; tgt.y = cur.y;
    }
    cur.x = clamp(cur.x, BOX / 2, W - BOX / 2); cur.y = clamp(cur.y, BOX / 2, H - BOX / 2);
    place();
  }
  function place() { pos.x = cur.x - BOX / 2; pos.y = cur.y - BOX / 2; box.style.left = pos.x + 'px'; box.style.top = pos.y + 'px'; }
  applyPos();
  function saveCur() { ls('fbCur', JSON.stringify({ rx: cur.x / window.innerWidth, ry: cur.y / window.innerHeight, at: Date.now() })); }
  window.addEventListener('pagehide', saveCur);
  document.addEventListener('visibilitychange', function () { if (document.hidden) saveCur(); });
  setInterval(saveCur, 1500);
  window.addEventListener('resize', function () { applyPos(); if (panelOn) placePanel(); });
  function center() { return { x: cur.x, y: cur.y }; }

  /* ---------- 拖動光點 ---------- */
  var drag = null, skipClick = false;
  box.addEventListener('pointerdown', function (e) {
    if (e.button > 0) return;
    drag = { px: e.clientX, py: e.clientY, cx: cur.x, cy: cur.y, moved: 0, on: false };
    try { box.setPointerCapture(e.pointerId); } catch (er) {}
  });
  box.addEventListener('pointermove', function (e) {
    if (!drag) return;
    if (e.pointerType === 'mouse' && e.buttons === 0) { dragEnd(e); return; }
    var dx = e.clientX - drag.px, dy = e.clientY - drag.py; drag.moved = Math.max(drag.moved, Math.hypot(dx, dy));
    if (!drag.on && drag.moved > 5) { drag.on = true; box.classList.add('drag'); closePanel(); }
    if (drag.on) { cur.x = clamp(drag.cx + dx, BOX / 2, window.innerWidth - BOX / 2); cur.y = clamp(drag.cy + dy, BOX / 2, window.innerHeight - BOX / 2); vel.x = vel.y = 0; place(); }
    if (drag.on && themeBtn) themeBtn.classList.toggle('fb-tuckhot', overTheme(e.clientX, e.clientY));
  });
  function dragEnd(e) {
    if (!drag) return;
    var d = drag; drag = null; box.classList.remove('drag');
    try { box.releasePointerCapture(e.pointerId); } catch (er) {}
    if (d.on && themeBtn) themeBtn.classList.remove('fb-tuckhot');
    if (d.on && themeBtn && e && e.clientX != null && overTheme(e.clientX, e.clientY)) { skipClick = true; setTimeout(function () { skipClick = false; }, 50); tuck(); return; }
    if (d.on) {
      skipClick = true; setTimeout(function () { skipClick = false; }, 50);
      home.x = tgt.x = cur.x; home.y = tgt.y = cur.y; nextPick = performance.now() + 1800;
      homeRel = { rx: cur.x / window.innerWidth, ry: cur.y / window.innerHeight }; ls('fbHome', JSON.stringify(homeRel));
    }
  }
  box.addEventListener('pointerup', dragEnd); box.addEventListener('pointercancel', dragEnd); box.addEventListener('lostpointercapture', dragEnd);
  // 甩太快、在視窗外放開時，有時收不到放開的事件：補幾個保險，免得它以為還被抓著而停在原地
  window.addEventListener('pointerup', function (e) { dragEnd(e); pdragEnd(e); }, true);
  window.addEventListener('blur', function () { dragEnd({}); pdragEnd({}); });

  /* ---------- 摸頭：滑鼠在牠上面來回摸滿 3 秒 → 往左轉一圈、再往右轉一圈，開心 ---------- */
  var pat = { dir: 0, lastX: 0, turnX: 0, start: 0, at: 0, turns: 0 }, happyAt = -1e9, HAPPY = 3400;
  box.addEventListener('pointermove', function (e) {
    if (e.pointerType !== 'mouse' || e.buttons || panelOn) return;
    var x = e.clientX, step = x - pat.lastX, now = performance.now(); pat.lastX = x;
    if (now - pat.at > 700) { pat.start = now; pat.turns = 0; pat.dir = 0; }   // 停太久就重新算
    pat.at = now;
    if (Math.abs(step) < 1) return;
    var d = step > 0 ? 1 : -1;
    if (pat.dir && d !== pat.dir) { if (Math.abs(x - pat.turnX) > 10) pat.turns++; pat.turnX = x; }
    pat.dir = d;
    if (now - pat.start >= 3000 && pat.turns >= 4 && now - happyAt > HAPPY + 500) { happyAt = now; pat.start = now; pat.turns = 0; }
  });
  function happySpin(now) {
    var k = now - happyAt, half = HAPPY / 2;
    if (k < 0 || k > HAPPY) return 0;
    function brake(x) { return 1 - Math.pow(1 - x, 3); }   // 一開始快，像煞車一樣慢下來
    return k < half ? -TAU * brake(k / half) : -TAU + TAU * brake((k - half) / half);
  }

  /* ---------- 軟軟、蓬蓬的光點 ---------- */
  var fluff = [], edgeFluff = [], PAL_G = 1, BEL = null, COVER = 0;
  function applyCfg(o) {
    o = o || {};
    var inn = hexRgb(o.inner) || hexRgb(CFG.inner), out = hexRgb(o.outer) || hexRgb(CFG.outer), v = o.fluff != null && !isNaN(+o.fluff) ? clamp(+o.fluff, 0, 500) : CFG.fluff;
    var gl = o.glow != null && !isNaN(+o.glow) ? clamp(+o.glow, 0, 100) : CFG.glow;
    var fl = o.flen != null && !isNaN(+o.flen) ? clamp(+o.flen, 0, 100) : CFG.flen;
    CFG = { inner: o.inner && hexRgb(o.inner) ? o.inner : CFG.inner, outer: o.outer && hexRgb(o.outer) ? o.outer : CFG.outer,
            belly: o.belly && hexRgb(o.belly) ? o.belly : CFG.belly, fluff: v, glow: gl, flen: fl,
            cover: o.cover != null && !isNaN(+o.cover) ? clamp(+o.cover, 0, 100) : CFG.cover };
    COVER = CFG.cover / 100;
    PAL_G = gl / 50;   // 發光程度：0 不發光，1 是原本，2 是兩倍
    // 視窗中間放圖的面板（和吞東西的黑液同一個顏色）
    var bel = hexRgb(CFG.belly), defB = CFG.belly.toLowerCase() === '#0b0b0e';
    BEL = defB ? { c: [11, 11, 14], b0: [22, 19, 12], b1: [11, 10, 8], b2: [42, 35, 18], cell: '#1d1a12' }
               : { c: bel, b0: mixc(bel, [255, 255, 255], 0.04), b1: bel, b2: mixc(bel, out, 0.15), cell: rgba(mixc(bel, [255, 255, 255], 0.08), 1) };
    if (typeof panel !== 'undefined' && panel) panel.style.setProperty('--fb-cell', BEL.cell);
    PAL = { inn: inn, out: out, glow: mixc(inn, out, 0.6), fur: mixc(inn, out, 0.3), mid: mixc(inn, out, 0.05), rim: mixc(inn, out, 0.6),
            p0: mixc(inn, out, 0.12), p1: mixc(inn, out, 0.5), efur: mixc(inn, out, 0.4) };
    // 內外色都是預設值時，用加入調整功能之前原本手調的那組顏色，和以前一模一樣
    if (CFG.inner.toLowerCase() === '#ffffff' && CFG.outer.toLowerCase() === '#ffe07a')
      PAL = { inn: [255, 255, 255], out: [255, 224, 122], glow: [255, 240, 160], fur: [255, 246, 196], mid: [255, 253, 242], rim: [255, 242, 160],
              p0: [255, 251, 230], p1: [255, 240, 168], efur: [255, 240, 170], glowOut: [255, 228, 120], bodyOut: [255, 232, 130], shadow: [255, 214, 90] };
    // 毛量：0 是光禿禿，50 是原本的樣子，500 是十倍密
    var n = Math.round(110 * v / 50), ls2 = fl / 50, i;   // 毛量改密度；毛長另外調（50 是原本，100 是兩倍長）
    fluff = []; for (i = 0; i < n; i++) fluff.push({ a: Math.random() * TAU, r0: 8 + Math.random() * 5, len: (4 + Math.random() * 8) * ls2, ph: Math.random() * TAU, al: 0.18 + Math.random() * 0.32, bend: (Math.random() - 0.5) * 0.9 });
    // 視窗邊上的毛：沿著邊均勻排，不要一叢一叢
    var m2 = Math.round(260 * Math.min(v, 200) / 50);   // 視窗邊上最多四倍，再多看不出差別、只會變慢
    edgeFluff = []; for (i = 0; i < m2; i++) edgeFluff.push({ u: (i + Math.random() * 0.8) / m2, len: (3 + Math.random() * 5) * ls2, ph: Math.random() * TAU, al: 0.16 + Math.random() * 0.26, b: (Math.random() - 0.5) * 0.5, dep: 2 + Math.random() * 4 });
  }
  applyCfg(window.FB_CFG);
  window.furballStyle = applyCfg;
  function drawOrb(t, glow, fat, spin, spinV) { paintOrb(octx, odpr, t, glow, fat, spin, spinV); }
  function paintOrb(c, dpr, t, glow, fat, spin, spinV) {
    c.setTransform(dpr, 0, 0, dpr, 0, 0); c.clearRect(0, 0, 128, 128); c.translate(64, 64); c.rotate(t * 0.12 + spin);
    var GR = Math.min(64, (32 + 16 * (fat - 1)) * (0.75 + 0.25 * PAL_G)), g = c.createRadialGradient(0, 0, 6 * fat, 0, 0, GR); glow *= PAL_G;
    g.addColorStop(0, rgba(PAL.glow, Math.min(1, 0.55 * glow))); g.addColorStop(0.5, rgba(PAL.glowOut || PAL.out, Math.min(1, 0.22 * glow))); g.addColorStop(1, rgba(PAL.glowOut || PAL.out, 0));
    c.fillStyle = g; c.fillRect(-GR, -GR, GR * 2, GR * 2);
    // 細絨毛：按透明度分成 4 組，每組一次畫完（一根一根畫、每根都做模糊，毛一多就卡）
    if (fluff.length) {
      c.lineCap = 'round'; c.lineWidth = 1.3; c.filter = 'blur(0.7px)';
      var rb = 12.5 * (fat - 1), drag = clamp(spinV * 0.08, -0.9, 0.9);
      for (var bk = 0; bk < 4; bk++) {
        c.beginPath();
        for (var i = bk; i < fluff.length; i += 4) {
          var f = fluff[i], sw = Math.sin(t * 1.4 + f.ph) * 0.25 - drag;   // 轉的時候毛往後拖
          var x0 = Math.cos(f.a) * (f.r0 + rb), y0 = Math.sin(f.a) * (f.r0 + rb), ad = f.a + sw + f.bend;
          c.moveTo(x0, y0);
          c.quadraticCurveTo(x0 + Math.cos(f.a + sw) * f.len * 0.6, y0 + Math.sin(f.a + sw) * f.len * 0.6, x0 + Math.cos(ad) * f.len, y0 + Math.sin(ad) * f.len);
        }
        c.strokeStyle = rgba(PAL.fur, 0.2 + bk * 0.09); c.stroke();
      }
    }
    // 軟軟的身體：邊緣會慢慢起伏
    c.filter = 'blur(1.2px)'; c.beginPath();
    for (var k = 0; k <= 28; k++) {
      var a = k / 28 * TAU, r = 12.5 * fat * (1 + 0.05 * Math.sin(3 * a + t * 2.1) + 0.035 * Math.sin(5 * a - t * 1.4));
      if (k) c.lineTo(Math.cos(a) * r, Math.sin(a) * r); else c.moveTo(Math.cos(a) * r, Math.sin(a) * r);
    }
    var bg = c.createRadialGradient(-1, -1, 0, 0, 0, 13.5 * fat);
    bg.addColorStop(0, rgba(PAL.inn, 1)); bg.addColorStop(0.5, rgba(PAL.mid, 1)); bg.addColorStop(0.82, rgba(PAL.rim, 1)); bg.addColorStop(1, rgba(PAL.bodyOut || PAL.out, 0.6));
    c.fillStyle = bg; c.fill(); c.filter = 'none';
    // 核心被毛蓋住：在身體上面再鋪一層毛，根部往中心長；蓋得越多，根越深、越不透明
    if (COVER > 0 && fluff.length) {
      c.lineCap = 'round'; c.lineWidth = 1.3; c.filter = 'blur(0.7px)';
      var br = 12.5 * fat, dragC = clamp(spinV * 0.08, -0.9, 0.9);
      for (var bk = 0; bk < 3; bk++) {
        c.beginPath();
        for (var i = bk; i < fluff.length; i += 3) {
          var f = fluff[i], r0 = br * (1 - COVER * (0.25 + 0.75 * ((f.ph * 7.3) % 1)));   // 每根毛的根埋多深，固定但各不相同
          var sw = Math.sin(t * 1.4 + f.ph) * 0.25 - dragC, ad = f.a + sw + f.bend, L = Math.max(f.len, br - r0 + f.len * 0.6);
          var x0 = Math.cos(f.a) * r0, y0 = Math.sin(f.a) * r0;
          c.moveTo(x0, y0);
          c.quadraticCurveTo(x0 + Math.cos(f.a + sw) * L * 0.6, y0 + Math.sin(f.a + sw) * L * 0.6, x0 + Math.cos(ad) * L, y0 + Math.sin(ad) * L);
        }
        c.strokeStyle = rgba(mixc(PAL.fur, PAL.out, 0.45), (0.22 + bk * 0.13) * (0.45 + 0.55 * COVER)); c.stroke();   // 比核心暗一點，才看得出蓋在上面
      }
      c.filter = 'none';
    }
  }

  // 後台調外觀時的預覽：畫一顆靜靜呼吸的光點到指定的 128×128 畫布
  window.furballPaintTo = function (canvas) {
    var d = canvas.width / 128, c = canvas.getContext('2d'), t = performance.now() / 1000;
    paintOrb(c, d, t, 1, 1 + Math.sin(t * 1.8) * 0.03, 0, 0);
  };

  /* ---------- 在一張角色卡寬的範圍裡隨意飄 ---------- */
  var lastPanel = 0, fat = 1, popS = 0, spin = 0, spinV = 0, pva = null, shakeUntil = 0, shakeStart = 0, last = 0, prev = { x: 0, y: 0 }, sq = { x: 0, y: 0 }, sv = { x: 0, y: 0 }, lastOrb = 0;
  function kick(x, y) { sv.x += x; sv.y += y; }
  function tick(now) {
    requestAnimationFrame(tick);
    if (document.hidden || now - last < 16) return;
    var dt = Math.min(0.05, (now - last) / 1000 || 0.016); last = now; var t = now / 1000;
    var still = (drag && drag.on) || panelOn || pa || tucked || now - dizzyAt < DIZZY || box.classList.contains('hot') || shakeUntil > now || (pkgDrag && pkgDrag.on);
    if (!still) {
      if (now > nextPick) {
        var rx = Math.min(340, window.innerWidth * 0.6), ry = Math.min(150, window.innerHeight * 0.3);
        tgt.x = clamp(home.x + (Math.random() - 0.5) * rx, BOX / 2 + 8, window.innerWidth - BOX / 2 - 8);
        tgt.y = clamp(home.y + (Math.random() - 0.5) * ry, BOX / 2 + 8, window.innerHeight - BOX / 2 - 8);
        nextPick = now + 2500 + Math.random() * 3000;
      }
      vel.x += ((tgt.x - cur.x) * 1.1 - vel.x * 1.5) * dt; vel.y += ((tgt.y - cur.y) * 1.1 - vel.y * 1.5) * dt;
      cur.x += vel.x * dt; cur.y += vel.y * dt;
    } else if (!(drag && drag.on)) { vel.x *= 0.9; vel.y *= 0.9; cur.x += vel.x * dt; cur.y += vel.y * dt; }
    place();
    // 軟：依移動速度被拉長，停下來會晃回去（彈簧）
    var mvx = (cur.x - prev.x) / dt, mvy = (cur.y - prev.y) / dt; prev.x = cur.x; prev.y = cur.y;
    if (!isFinite(mvx) || Math.abs(mvx) > 5000) mvx = mvy = 0;
    // 拖著繞圈甩：移動方向一直在轉，就把那個轉速加到身上；放開後慢慢停下來
    var dragging = (drag && drag.on) || (pdrag && pdrag.moved >= 4), spd = Math.hypot(mvx, mvy);
    if (dragging && spd > 260) {
      var va = Math.atan2(mvy, mvx);
      if (pva != null) { var dth = va - pva; while (dth > Math.PI) dth -= TAU; while (dth < -Math.PI) dth += TAU; var turn = dth / dt; if (Math.abs(turn) < 2.5) turn = 0;   // 要明顯繞圈才會帶動
        spinV += (clamp(turn, -25, 25) * 0.9 - spinV) * Math.min(1, dt * 4); }
      pva = va;
    } else { if (!dragging) pva = null; spinV *= Math.exp(-dt * 1.6); }
    spin += spinV * dt;
    sv.x += ((mvx - sq.x) * 160 - sv.x * 11) * dt; sv.y += ((mvy - sq.y) * 160 - sv.y * 11) * dt;
    sq.x += sv.x * dt; sq.y += sv.y * dt;
    var sm = clamp(Math.hypot(sq.x, sq.y) / 1400, 0, 0.32), sa = Math.atan2(sq.y, sq.x);
    // 排出前：縮起來憋住 → 細細顫三陣 → 最後往下一推
    var jx = 0, jy = 0, kx = 1, ky = 1;
    if (shakeUntil > now) {
      var k = (now - shakeStart) / (shakeUntil - shakeStart), bursts = [[0.06, 0.30], [0.38, 0.60], [0.68, 0.88]], tense = 0;
      for (var bi = 0; bi < 3; bi++) {
        var b0 = bursts[bi][0], b1 = bursts[bi][1];
        if (k >= b0 && k <= b1) { var u = (k - b0) / (b1 - b0); tense = Math.sin(u * Math.PI); jx = (Math.random() - 0.5) * 3.2 * tense; jy = (Math.random() - 0.5) * 1.6 * tense; }
      }
      if (k < 0.88) { var hold = Math.min(1, k / 0.06); kx = 1 + 0.06 * hold + 0.06 * tense; ky = 1 - 0.07 * hold - 0.07 * tense; }
      else { var p = (k - 0.88) / 0.12, push = Math.sin(p * Math.PI); kx = 1 - 0.08 * push; ky = 1 + 0.14 * push; jy = 4 * push; }
    }
    var dz = dizzy(now); if (dz) { jx += dz[0]; jy += dz[1]; }
    var breathe = 1 + Math.sin(t * 1.8) * 0.03;
    var fatT = 1 + 2 * (1 - Math.exp(-items.length / 8)); fat += (fatT - fat) * Math.min(1, dt * 3);   // 吃越多越圓，最多 3 倍
    var nb = Math.round(84 + 25 * (fat - 1) * 2);   // 能接住拖放、能點的範圍也跟著變大
    if (nb !== BOX) { BOX = nb; box.style.width = box.style.height = BOX + 'px'; }
    var S = (1 + 1.25 * grow) * popS, rot = Math.sin(t * 0.45) * 0.35 + Math.sin(t * 0.17) * 0.25;
    core.style.transform = 'translate(' + (jx + Math.sin(t * 1.7) * 3).toFixed(1) + 'px,' + (jy + Math.cos(t * 1.3) * 3).toFixed(1) + 'px) rotate(' + sa.toFixed(3) + 'rad) scale(' + (1 + sm).toFixed(3) + ',' + (1 - sm * 0.6).toFixed(3) + ') rotate(' + (-sa).toFixed(3) + 'rad) scale(' + (kx * breathe * S).toFixed(3) + ',' + (ky / breathe * S).toFixed(3) + ') rotate(' + rot.toFixed(3) + 'rad)';
    if (pa || (panelOn && now - lastPanel > 33)) { lastPanel = now; drawPanel(now); }
    if (now - lastOrb > 33 && !(panelOn && !pa)) { lastOrb = now; drawOrb(t, items.length ? 1.15 : 1, fat, spin + happySpin(now) + (dz ? dz[2] * 3 : 0), spinV); }
  }
  requestAnimationFrame(tick);
  function refreshAll() {
    box.classList.toggle('has', items.length > 0);
    if (panelOn) renderPanel();
  }

  /* ---------- 視窗 ---------- */
  var panelOn = false, pbg = el('canvas', 'bg'), pctx = pbg.getContext('2d'), pmid = null, pfoot = null, pdark = null;
  // 不規整的視窗：黃色外層、白色內層都是邊緣會起伏的軟塊，剛打開時起伏比較大
  function blobPath(c, x0, y0, w, h, amp, t, seed) {
    var cx = x0 + w / 2, cy = y0 + h / 2, a = w / 2, b = h / 2, N = 90, n = 4.2;
    c.beginPath();
    for (var i = 0; i <= N; i++) {
      var th = i / N * TAU, co = Math.cos(th), si = Math.sin(th);
      var px = cx + a * Math.sign(co) * Math.pow(Math.abs(co), 2 / n), py = cy + b * Math.sign(si) * Math.pow(Math.abs(si), 2 / n);
      var nz = Math.sin(3 * th + t * 1.3 + seed) + 0.6 * Math.sin(5 * th - t * 0.9 + seed * 2) + 0.35 * Math.sin(8 * th + t * 2.1);
      var dx = px - cx, dy = py - cy, dl = Math.hypot(dx, dy) || 1;
      px += dx / dl * nz * amp; py += dy / dl * nz * amp;
      if (i) c.lineTo(px, py); else c.moveTo(px, py);
    }
    c.closePath();
  }
  // 開關動畫：光點先脹大，再從光點的位置撐開成框；關的時候倒過來
  var pa = null, grow = 0;
  function ease(x) { x = clamp(x, 0, 1); return x * x * (3 - 2 * x); }
  // 形狀上的一點：圓（光點）和不規則框之間依 m 漸變；回傳座標和往外的方向
  function shapePt(x0, y0, w, h, ox, oy, R, m, amp, t, th) {
    var cx = x0 + w / 2, cy = y0 + h / 2, a = w / 2, b = h / 2, n = 4.2, co = Math.cos(th), si = Math.sin(th);
    var px = cx + a * Math.sign(co) * Math.pow(Math.abs(co), 2 / n), py = cy + b * Math.sign(si) * Math.pow(Math.abs(si), 2 / n);
    var nz = Math.sin(3 * th + t * 1.3) + 0.6 * Math.sin(5 * th - t * 0.9) + 0.35 * Math.sin(8 * th + t * 2.1);
    var dx = px - cx, dy = py - cy, dl = Math.hypot(dx, dy) || 1;
    px += dx / dl * nz * amp; py += dy / dl * nz * amp;
    var qx = ox + co * R * (1 + nz * 0.04), qy = oy + si * R * (1 + nz * 0.04);
    return [qx + (px - qx) * m, qy + (py - qy) * m, co * (1 - m) + dx / dl * m, si * (1 - m) + dy / dl * m];
  }
  function morphPath(c, x0, y0, w, h, ox, oy, R, m, amp, t) {
    c.beginPath();
    for (var i = 0; i <= 96; i++) { var p = shapePt(x0, y0, w, h, ox, oy, R, m, amp, t, i / 96 * TAU); if (i) c.lineTo(p[0], p[1]); else c.moveTo(p[0], p[1]); }
    c.closePath();
  }
  var M = 28;   // 畫布比框多出來的邊，留給光暈和毛
  function drawPanel(now) {
    var w = panel.offsetWidth, h = panel.offsetHeight, W = w + M * 2, H = h + M * 2, d = 0.5;   // 都是柔邊和光暈，用一半解析度畫再放大就夠，像素只剩四分之一
    if (pbg.width !== Math.round(W * d) || pbg.height !== Math.round(H * d)) { pbg.width = Math.round(W * d); pbg.height = Math.round(H * d); pbg.style.width = W + 'px'; pbg.style.height = H + 'px'; }
    var m = 1, el = 0, settle = 0;
    if (pa) {
      el = now - pa.t0;
      if (pa.dir > 0) { grow = ease(el / 110); m = ease((el - 80) / 260); settle = clamp(1 - (el - 260) / 450, 0, 1); if (el > 720) pa = null; }
      else { m = 1 - ease(el / 170); grow = 1 - ease((el - 140) / 120); if (el > 270) { pa = null; grow = 0; panel.classList.remove('on'); } }
    } else grow = panelOn ? 1 : 0;
    core.style.opacity = String(m < 0.12 ? 1 - m / 0.12 : 0);
    var co = ease((m - 0.7) / 0.3);
    if (pmid) pmid.style.opacity = String(co);
    if (pfoot) pfoot.style.opacity = String(co);
    panel.style.transform = 'rotate(' + (Math.sin(now / 1000 * 0.5) * 0.6).toFixed(2) + 'deg)';   // 跟著輕輕晃
    var c = pctx; c.setTransform(d, 0, 0, d, 0, 0); c.clearRect(0, 0, W, H);
    if (m <= 0.001) return;
    var t = now / 1000, amp = 3.2 + 7 * settle * settle;
    var r = panel.getBoundingClientRect(), ox = cur.x - r.left + M, oy = cur.y - r.top + M, R = 30 * fat;
    // 外層：跟光點一樣的暖黃光，邊緣是柔的
    var gx = ox + (M + w / 2 - ox) * m, gy = oy + (M + h * 0.45 - oy) * m, gr = R + (Math.max(w, h) * 0.75 - R) * m;
    c.save(); c.shadowColor = rgba(PAL.shadow || PAL.out, Math.min(1, 0.8 * PAL_G)); c.shadowBlur = 26 * Math.min(PAL_G, 1.6) * d; c.filter = 'blur(' + (2.5 * d) + 'px)';   // 模糊和陰影是用畫布的像素算，要跟著解析度縮
    morphPath(c, M, M, w, h, ox, oy, R, m, amp, t);
    var g = c.createRadialGradient(gx, gy, 2, gx, gy, gr);
    g.addColorStop(0, rgba(PAL.p0, 1)); g.addColorStop(0.6, rgba(PAL.p1, 1)); g.addColorStop(1, rgba(PAL.out, 1)); c.fillStyle = g; c.fill(); c.restore();
    // 邊上的細絨毛，和光點身上的一樣：先沿著外形取點、算出周長，再把毛平均放上去
    if (edgeFluff.length && m > 0.6) {
      var NP = 160, pts = [], acc = [0], tot = 0, q;
      for (q = 0; q <= NP; q++) pts.push(shapePt(M, M, w, h, ox, oy, R, m, amp, t, q / NP * TAU));
      for (q = 1; q <= NP; q++) { tot += Math.hypot(pts[q][0] - pts[q - 1][0], pts[q][1] - pts[q - 1][1]); acc.push(tot); }
      c.save(); c.lineCap = 'round'; c.lineWidth = 1.4;   // 半解析度本身就夠柔，不用再模糊
      var seg = 1, bk2 = [new Path2D(), new Path2D(), new Path2D()];   // 一樣分組一次畫完
      for (var i = 0; i < edgeFluff.length; i++) {
        var f = edgeFluff[i], want = f.u * tot;
        while (seg < NP && acc[seg] < want) seg++;
        var p0 = pts[seg - 1], p1 = pts[seg], kk = (want - acc[seg - 1]) / ((acc[seg] - acc[seg - 1]) || 1);
        var px = p0[0] + (p1[0] - p0[0]) * kk, py = p0[1] + (p1[1] - p0[1]) * kk;
        var tx = p1[0] - p0[0], ty = p1[1] - p0[1], tl = Math.hypot(tx, ty) || 1, nx0 = ty / tl, ny0 = -tx / tl;   // 往外的方向
        if (nx0 * (p0[2]) + ny0 * (p0[3]) < 0) { nx0 = -nx0; ny0 = -ny0; }
        var sw = Math.sin(t * 1.4 + f.ph) * 0.25 + f.b, ca = Math.cos(sw), sa = Math.sin(sw);
        var nx = nx0 * ca - ny0 * sa, ny = nx0 * sa + ny0 * ca, L = f.len * (0.4 + 0.6 * m);
        var bx = px - nx0 * f.dep, by = py - ny0 * f.dep;
        var pth = bk2[i % 3]; pth.moveTo(bx, by); pth.quadraticCurveTo(bx + nx0 * L * 0.6, by + ny0 * L * 0.6, bx + nx * (L + f.dep), by + ny * (L + f.dep));
      }
      for (var b3 = 0; b3 < 3; b3++) { c.strokeStyle = rgba(PAL.efur, 0.18 + b3 * 0.1); c.stroke(bk2[b3]); }
      c.restore();
    }
    if (pdark && m > 0.02) {
      var dx = M + pdark.offsetLeft, dy = M + pdark.offsetTop, dw = pdark.offsetWidth, dh = pdark.offsetHeight;
      // 中間：白光，不是一條白邊，而是慢慢暈開
      c.save(); c.filter = 'blur(' + (7 * d) + 'px)';
      morphPath(c, dx - 10, dy - 10, dw + 20, dh + 20, ox, oy, R * 0.55, m, amp * 0.6, t);
      c.fillStyle = rgba(PAL.inn, 0.95); c.fill(); c.restore();
      // 黑色的肚子：比格子再大一圈，保證圖片都在裡面
      c.save(); c.filter = 'blur(' + (1.2 * d) + 'px)';
      morphPath(c, dx - 6, dy - 6, dw + 12, dh + 12, ox, oy, R * 0.3, m, amp * 0.4, t);
      var bg = c.createRadialGradient(dx + dw / 2, dy + dh * 0.45, 4, dx + dw / 2, dy + dh / 2, Math.max(dw, dh) * 0.7);
      bg.addColorStop(0, rgba(BEL.b0, 1)); bg.addColorStop(0.75, rgba(BEL.b1, 1)); bg.addColorStop(1, rgba(BEL.b2, 1));
      c.fillStyle = bg; c.fill();
      c.restore();
    }
  }
  function placePanel() {
    var pw = panel.offsetWidth, ph = panel.offsetHeight, c = { x: pos.x + BOX / 2, y: pos.y + BOX / 2 };
    var left = clamp(c.x - pw + 40, 10, window.innerWidth - pw - 10), top = clamp(c.y - ph + 40, 10, window.innerHeight - ph - 10);
    panel.style.left = left + 'px'; panel.style.top = top + 'px';
    panel.style.transformOrigin = (c.x - left) + 'px ' + (c.y - top) + 'px';
  }
  function renderPanel() {
    panel.textContent = '';
    var mid = el('div', 'mid'), dark = el('div', 'dark');
    items.forEach(function (it) {
      var c = el('div', 'it'); c.style.setProperty('--r', ((Math.random() - 0.5) * 4).toFixed(1) + 'deg'); c.style.animationDelay = (-Math.random() * 3.6).toFixed(2) + 's';
      if (it.thumb) { var im = el('img'); im.src = it.thumb; im.alt = ''; im.draggable = false; c.appendChild(im); } else c.appendChild(el('i'));
      var rm = el('button', '', '×'); rm.type = 'button'; rm.setAttribute('aria-label', 'remove');
      rm.onclick = function () { removeItem(it.id); refreshAll(); };
      c.appendChild(rm); dark.appendChild(c);
    });
    if (items.length) {   // 空的時候裡面全黑，什麼都不放
      var add = el('button', 'add', '+'); add.type = 'button'; add.setAttribute('aria-label', 'add'); add.onclick = function () { fileIn.click(); };
      dark.appendChild(add);
    }
    mid.appendChild(dark);
    var foot = el('div', 'foot'), go = el('button', 'go', '排出↓'); go.type = 'button'; go.disabled = !items.length || busy;
    go.onclick = function () { closePanel(); setTimeout(dropZip, 300); };
    foot.appendChild(go);
    panel.appendChild(pbg); panel.appendChild(mid); panel.appendChild(foot);
    pmid = mid; pfoot = foot; pdark = dark;
    if (panelOn) placePanel();
  }
  var pdrag = null;
  panel.addEventListener('pointerdown', function (e) {
    if (e.button > 0 || e.target.closest('button') || e.target.closest('.it')) return;
    pdrag = { px: e.clientX, py: e.clientY, cx: cur.x, cy: cur.y, moved: 0 };
    try { panel.setPointerCapture(e.pointerId); } catch (er) {}
  });
  panel.addEventListener('pointermove', function (e) {
    if (!pdrag) return;
    if (e.pointerType === 'mouse' && e.buttons === 0) { pdragEnd(e); return; }
    var dx = e.clientX - pdrag.px, dy = e.clientY - pdrag.py; pdrag.moved = Math.max(pdrag.moved, Math.hypot(dx, dy));
    if (pdrag.moved < 4) return;
    panel.style.cursor = 'grabbing';
    cur.x = clamp(pdrag.cx + dx, BOX / 2, window.innerWidth - BOX / 2); cur.y = clamp(pdrag.cy + dy, BOX / 2, window.innerHeight - BOX / 2);
    vel.x = vel.y = 0; place(); placePanel();
  });
  function pdragEnd(e) {
    if (!pdrag) return;
    var d = pdrag; pdrag = null; panel.style.cursor = '';
    try { panel.releasePointerCapture(e.pointerId); } catch (er) {}
    if (d.moved >= 4) { home.x = tgt.x = cur.x; home.y = tgt.y = cur.y; homeRel = { rx: cur.x / window.innerWidth, ry: cur.y / window.innerHeight }; ls('fbHome', JSON.stringify(homeRel)); }
  }
  panel.addEventListener('pointerup', pdragEnd); panel.addEventListener('pointercancel', pdragEnd); panel.addEventListener('lostpointercapture', pdragEnd);
  function openPanel() {
    if (panelOn || pa || shakeUntil > performance.now()) return;
    renderPanel(); panelOn = true; placePanel();
    panel.style.pointerEvents = ''; panel.setAttribute('aria-hidden', 'false');
    pa = { dir: 1, t0: performance.now() }; drawPanel(pa.t0); panel.classList.add('on');
  }
  function closePanel() {
    if (!panelOn) return;
    panelOn = false; panel.style.pointerEvents = 'none'; panel.setAttribute('aria-hidden', 'true');
    pa = { dir: -1, t0: performance.now() };
  }
  box.addEventListener('click', function () { if (skipClick) return; if (panelOn) closePanel(); else openPanel(); });
  box.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); box.click(); } });
  document.addEventListener('pointerdown', function (e) { if (panelOn && !panel.contains(e.target) && !box.contains(e.target)) closePanel(); }, true);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanel(); });

  /* ---------- 餵食 ---------- */
  var lastDrag = null;
  function baseName(u) { try { var p = decodeURIComponent(new URL(u, location.href).pathname.split('/').pop() || ''); return p || 'file'; } catch (e) { return 'file'; } }
  document.addEventListener('dragstart', function (e) {
    var t = e.target; lastDrag = null;
    if (!t || !t.closest) return;
    var tile = t.closest('[data-lb]'), url = '';
    if (tile) { try { var d = JSON.parse(tile.getAttribute('data-lb')); url = d.full || ''; } catch (er) {} }
    if (!url) { var im = t.tagName === 'IMG' ? t : t.querySelector && t.querySelector('img'); if (im) url = im.currentSrc || im.src; }
    if (!url) { var a = t.closest('a[href]'); if (a && /\.(png|jpe?g|gif|webp|avif|bmp)(\?|#|$)/i.test(a.href)) url = a.href; }
    var vis = null, vim = t.tagName === 'IMG' ? t : (t.querySelector && t.querySelector('img'));
    if (vim) { var rc = vim.getBoundingClientRect(); vis = { src: vim.currentSrc || vim.src, w: rc.width, h: rc.height, br: getComputedStyle(vim).borderRadius }; }
    if (url) lastDrag = { urls: [{ url: new URL(url, location.href).href, name: baseName(url) }], sx: e.clientX, sy: e.clientY, vis: vis };
  }, true);
  document.addEventListener('dragend', function () { lastDrag = null; box.classList.remove('hot'); }, true);

  function uniqueName(name) {
    var base = name.replace(/[\\/:*?"<>|]+/g, '_'), n = base, k = 2, dot = base.lastIndexOf('.');
    var stem = dot > 0 ? base.slice(0, dot) : base, ext = dot > 0 ? base.slice(dot) : '';
    var has = function (x) { return items.some(function (it) { return it.name === x; }); };
    while (has(n)) n = stem + '(' + (k++) + ')' + ext;
    return n;
  }
  function feedFiles(files, at) {
    var first = null, p = Promise.resolve(), ok = 0;
    files.forEach(function (f) { p = p.then(function () { return addItem(uniqueName(f.name || 'file'), f).then(function () { ok++; if (!first) first = items[items.length - 1]; }); }); });
    return p.then(function () { if (ok) { if (at) swallow(first, at, ok); refreshAll(); } });
  }
  function feedUrls(list, at, vis) {
    var first = null, p = Promise.resolve(), ok = 0;
    list.forEach(function (u) {
      p = p.then(function () {
        return fetch(u.url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.blob(); })
          .then(function (b) { return addItem(uniqueName(u.name), b).then(function () { ok++; if (!first) first = items[items.length - 1]; }); })
          .catch(function () {});
      });
    });
    return p.then(function () { if (ok) { if (at) swallow(first, at, ok, vis); refreshAll(); } });
  }

  // 黑色假水：從光點流出一坨，包住圖片，再把它拖回自己身體裡
  function swallow(it, at, n, vis) {
    var A = { x: at.x, y: at.y };
    // 飛進去的是你拖的那張（頁面上看到的樣子、原本的長寬比），不是新做的縮圖
    var src = vis && vis.src ? vis.src : (it && it.thumb), fly = el(src ? 'img' : 'div', 'fb-fly');
    if (src) fly.src = src; else fly.style.background = '#999';
    var fw = vis ? vis.w : 72, fh = vis ? vis.h : 72, fs = Math.min(1, 130 / Math.max(fw, fh, 1)); fw *= fs; fh *= fs;
    fly.style.width = fw + 'px'; fly.style.height = fh + 'px'; if (vis && vis.br) fly.style.borderRadius = vis.br;
    var sz = Math.max(fw, fh), K = sz / 64;
    document.body.appendChild(fly); svg.style.display = ''; svgO.style.display = '';
    var gU = document.createElementNS(svgNS, 'g'), gO = document.createElementNS(svgNS, 'g'), shine = document.createElementNS(svgNS, 'ellipse');
    gU.setAttribute('filter', 'url(#fbgooA)'); gO.setAttribute('filter', 'url(#fbgooB)');
    gU.setAttribute('fill', rgba(BEL.c, 1)); gO.setAttribute('fill', rgba(BEL.c, 1)); shine.setAttribute('fill', 'rgba(255,255,255,.28)');
    svg.appendChild(gU); svgO.appendChild(gO); svgO.appendChild(shine);
    function circ(g) { var c = document.createElementNS(svgNS, 'circle'); g.appendChild(c); return c; }
    var NC = 10, chain = [], drips = [], ND = 7, i;
    for (i = 0; i < NC; i++) chain.push(circ(gU));
    var blob = circ(gU);
    for (i = 0; i < ND; i++) drips.push({ c: circ(gO), a: i / ND * TAU + Math.random() * 0.5, s: 0.7 + Math.random() * 0.6 });
    function set(c, x, y, r) { c.setAttribute('cx', x.toFixed(1)); c.setAttribute('cy', y.toFixed(1)); c.setAttribute('r', Math.max(0, r).toFixed(1)); }
    function ease(x) { x = clamp(x, 0, 1); return x * x * (3 - 2 * x); }
    var t0 = performance.now(), DUR = 2000;
    (function step(now) {
      var k = Math.min(1, (now - t0) / DUR), B = center();
      var out = ease(k / 0.32), wrap = ease((k - 0.3) / 0.28), back = ease((k - 0.58) / 0.42);
      // 拉長的那一坨的前端位置
      var P = { x: A.x + (B.x - A.x) * back, y: A.y + (B.y - A.y) * back };
      var L = { x: B.x + (P.x - B.x) * out, y: B.y + (P.y - B.y) * out };
      var dx = L.x - B.x, dy = L.y - B.y, len = Math.hypot(dx, dy) || 1, nx = -dy / len, ny = dx / len;
      var blobR = (9 + 13 * out + 20 * wrap) * K - (9 + 13 + 20) * K * 0.62 * back;
      for (var j = 0; j < NC; j++) {
        var f = (j + 1) / (NC + 1), sag = Math.sin(f * Math.PI) * (10 + 6 * Math.sin(now / 160 + j)) * (1 - back);
        var thin = 1 - Math.sin(f * Math.PI) * 0.45;                       // 中段比較細，像拉長的黏液
        set(chain[j], B.x + dx * f + nx * sag, B.y + dy * f + ny * sag, (11 * thin + 2 * Math.sin(now / 120 + j * 1.3)) * (0.4 + 0.6 * out) * (1 - back * 0.5));
      }
      set(blob, L.x, L.y, blobR);
      // 圖片被包住、跟著被拖回去
      var sc = 1 - back * 0.92;
      fly.style.left = (P.x - fw / 2) + 'px'; fly.style.top = (P.y - fh / 2) + 'px';
      fly.style.transform = 'scale(' + sc.toFixed(3) + ') rotate(' + (back * 35 + Math.sin(now / 90) * 4 * wrap).toFixed(1) + 'deg)';
      fly.style.filter = 'brightness(' + (1 - wrap * 0.55).toFixed(2) + ')';
      fly.style.opacity = out < 0.95 ? '1' : String(1 - back * 0.4);
      // 從邊緣往中間爬過圖片的黑液
      for (j = 0; j < ND; j++) {
        var d = drips[j], reachIn = 1 - wrap * 0.75, rr = (sz / 2 + 6) * sc * reachIn;
        var wob = Math.sin(now / 140 + j * 2) * 0.12;
        set(d.c, P.x + Math.cos(d.a + wob) * rr, P.y + Math.sin(d.a + wob) * rr, (4 + 16 * wrap * d.s) * K * Math.max(sc, 0.25) * (out > 0.9 ? 1 : 0));
      }
      var sr = Math.max(0, blobR) * 0.3;
      shine.setAttribute('cx', (L.x - blobR * 0.35).toFixed(1)); shine.setAttribute('cy', (L.y - blobR * 0.45).toFixed(1));
      shine.setAttribute('rx', sr.toFixed(1)); shine.setAttribute('ry', (sr * 0.55).toFixed(1));
      if (k < 1) requestAnimationFrame(step);
      else {
        fly.remove(); gU.remove(); gO.remove(); shine.remove();
        if (!svg.querySelector('g')) svg.style.display = 'none'; if (!svgO.querySelector('g')) svgO.style.display = 'none';
        kick((A.x - B.x) * -6, (A.y - B.y) * -6);   // 吞下去，身體晃一下
      }
    })(t0);
  }

  function onDropTarget(e) { return box.contains(e.target) || panel.contains(e.target); }
  box.addEventListener('dragenter', function (e) { e.preventDefault(); box.classList.add('hot'); });
  box.addEventListener('dragover', function (e) { e.preventDefault(); if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy'; box.classList.add('hot'); });
  box.addEventListener('dragleave', function (e) { if (!box.contains(e.relatedTarget)) box.classList.remove('hot'); });
  panel.addEventListener('dragover', function (e) { e.preventDefault(); });
  window.addEventListener('drop', function (e) {
    if (!onDropTarget(e)) return;
    e.preventDefault(); e.stopImmediatePropagation();
    try { window.dispatchEvent(new Event('dragleave')); } catch (er) {}
    box.classList.remove('hot');
    // 黑液往放開的那一側伸出去：看放開點在光點的哪個方向；正中間就看圖片從哪裡拖來
    var at = null;
    if (box.contains(e.target)) {
      var vx = e.clientX - cur.x, vy = e.clientY - cur.y;
      if (Math.hypot(vx, vy) < 8) { if (lastDrag && lastDrag.sx != null) { vx = lastDrag.sx - cur.x; vy = lastDrag.sy - cur.y; } else { vx = -1; vy = -1; } }
      var vl = Math.hypot(vx, vy) || 1;
      at = { x: clamp(cur.x + vx / vl * 170, 70, window.innerWidth - 70), y: clamp(cur.y + vy / vl * 170, 70, window.innerHeight - 70) };
    }
    var dt = e.dataTransfer, files = dt && dt.files ? [].slice.call(dt.files) : [];
    if (files.length) { feedFiles(files, at); return; }
    if (lastDrag && lastDrag.urls.length) { feedUrls(lastDrag.urls, at, lastDrag.vis); return; }
    var u = dt ? (dt.getData('text/uri-list') || dt.getData('text/plain') || '') : '';
    var urls = u.split(/\r?\n/).map(function (x) { return x.trim(); }).filter(function (x) { return /^https?:\/\//i.test(x); }).map(function (x) { return { url: x, name: baseName(x) }; });
    if (urls.length) feedUrls(urls, at);
  }, true);

  /* ---------- 排出 ZIP ---------- */
  var crcT = null;
  function crc32(u8) {
    if (!crcT) { crcT = new Int32Array(256); for (var n = 0; n < 256; n++) { var c = n; for (var k = 0; k < 8; k++) c = c & 1 ? (0xEDB88320 ^ (c >>> 1)) : (c >>> 1); crcT[n] = c; } }
    var crc = -1; for (var i = 0; i < u8.length; i++) crc = crcT[(crc ^ u8[i]) & 255] ^ (crc >>> 8);
    return (crc ^ -1) >>> 0;
  }
  function makeZip(list) {   // 只存放、不壓縮（圖片本來就壓過了）
    var enc = new TextEncoder(), parts = [], central = [], offset = 0, d = new Date();
    var time = (d.getHours() << 11) | (d.getMinutes() << 5) | (d.getSeconds() >> 1), date = ((d.getFullYear() - 1980) << 9) | ((d.getMonth() + 1) << 5) | d.getDate();
    var p = Promise.resolve();
    list.forEach(function (it) {
      p = p.then(function () { return it.blob.arrayBuffer(); }).then(function (buf) {
        var data = new Uint8Array(buf), name = enc.encode(it.name), crc = crc32(data);
        var h = new DataView(new ArrayBuffer(30));
        h.setUint32(0, 0x04034b50, true); h.setUint16(4, 20, true); h.setUint16(6, 0x0800, true); h.setUint16(8, 0, true);
        h.setUint16(10, time, true); h.setUint16(12, date, true); h.setUint32(14, crc, true); h.setUint32(18, data.length, true); h.setUint32(22, data.length, true);
        h.setUint16(26, name.length, true); h.setUint16(28, 0, true);
        parts.push(h.buffer, name, data);
        var c = new DataView(new ArrayBuffer(46));
        c.setUint32(0, 0x02014b50, true); c.setUint16(4, 20, true); c.setUint16(6, 20, true); c.setUint16(8, 0x0800, true); c.setUint16(10, 0, true);
        c.setUint16(12, time, true); c.setUint16(14, date, true); c.setUint32(16, crc, true); c.setUint32(20, data.length, true); c.setUint32(24, data.length, true);
        c.setUint16(28, name.length, true); c.setUint32(42, offset, true);
        central.push(c.buffer, name);
        offset += 30 + name.length + data.length;
      });
    });
    return p.then(function () {
      var csize = central.reduce(function (a, b) { return a + (b.byteLength || b.length); }, 0);
      var e = new DataView(new ArrayBuffer(22));
      e.setUint32(0, 0x06054b50, true); e.setUint16(8, list.length, true); e.setUint16(10, list.length, true); e.setUint32(12, csize, true); e.setUint32(16, offset, true);
      return new Blob(parts.concat(central, [e.buffer]), { type: 'application/zip' });
    });
  }
  function stamp() { var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + z(d.getMonth() + 1) + z(d.getDate()) + '-' + z(d.getHours()) + z(d.getMinutes()) + z(d.getSeconds()); }

  var busy = false, pkg = null, pkgDrag = null;
  function stamp() { var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + z(d.getMonth() + 1) + z(d.getDate()) + '-' + z(d.getHours()) + z(d.getMinutes()) + z(d.getSeconds()); }
  function dropZip() {
    if (busy || pkg || !items.length) return;
    if (items.length > 60000 || totalSize() > MAX_TOTAL) return;
    busy = true;
    var snapshot = items.slice(), now = performance.now();
    shakeStart = now; shakeUntil = now + 2000;
    var zipP = makeZip(snapshot);
    setTimeout(function () {
      zipP.then(function (blob) {
        var b = el('button', 'fb-pkg'); b.type = 'button'; b.setAttribute('aria-label', 'zip');
        b.innerHTML = '<svg viewBox="0 0 40 36"><rect x="3" y="8" width="34" height="26" rx="4" fill="#fff6bf" stroke="#e0b830" stroke-width="2"/><path d="M20 8v26" stroke="#7a5a00" stroke-width="3" stroke-dasharray="2.5 2.5"/><rect x="16.5" y="14" width="7" height="9" rx="2" fill="#7a5a00"/></svg>';
        var c = center(), x = c.x - 20, y = c.y + 6, floor = window.innerHeight - 46 - Math.random() * 6;
        b.style.left = x + 'px'; b.style.top = y + 'px'; document.body.appendChild(b);
        pkg = b; pkgDrag = null; b.addEventListener('mousedown', function (e) { e.stopPropagation(); });
        // 一拉出來肚子就清空；只有把包裹餵回去才會放回去
        snapshot.forEach(function (it) { removeItem(it.id); }); refreshAll();
        var vy = 0, t0 = performance.now(), bounce = 0, falling = true, life = 0;
        function gone(fade) {
          clearTimeout(life); falling = false; pkgDrag = null; busy = false; pkg = null; box.classList.remove('hot');
          if (fade) { b.style.transition = 'opacity .5s'; b.style.opacity = '0'; setTimeout(function () { b.remove(); }, 520); } else b.remove();
          refreshAll();
        }
        function arm() { clearTimeout(life); life = setTimeout(function () { gone(true); }, 20000); }   // 沒人理它就自己消失，裡面的東西也跟著不見
        arm();
        (function fall(n) {
          if (!falling) return;
          var dt = Math.min(0.04, (n - t0) / 1000); t0 = n;
          vy += 1800 * dt; y += vy * dt;
          if (y >= floor) { y = floor; if (bounce < 2 && vy > 150) { vy = -vy * 0.35; bounce++; } else { b.style.top = y + 'px'; return; } }
          b.style.top = y + 'px'; requestAnimationFrame(fall);
        })(t0);
        var zname = 'furball-' + stamp() + '.zip', zurl = URL.createObjectURL(blob), lastPT = '';
        function download() {
          var a = document.createElement('a');
          a.href = zurl; a.download = zname; document.body.appendChild(a); a.click(); a.remove();
          gone(false);
        }
        var oldGone = gone; gone = function (f) { oldGone(f); setTimeout(function () { URL.revokeObjectURL(zurl); }, 120000); };
        function eatBack() {   // 餵回去：包裹縮進光點，圖片放回肚子裡
          b.style.transition = 'left .25s ease-in,top .25s ease-in,transform .25s ease-in,opacity .25s';
          b.style.left = (cur.x - 20) + 'px'; b.style.top = (cur.y - 18) + 'px'; b.style.transform = 'scale(.1)'; b.style.opacity = '0';
          setTimeout(function () { gone(false); feedBack(); }, 270);
        }
        function feedBack() {
          var p = Promise.resolve();
          snapshot.forEach(function (it) { p = p.then(function () { return addItem(uniqueName(it.name), it.blob); }); });
          return p.then(function () { refreshAll(); kick(0, -500); });
        }
        b.addEventListener('pointerdown', function (e) {
          falling = false; arm(); lastPT = e.pointerType;
          pkgDrag = { on: true, px: e.clientX, py: e.clientY, x: parseFloat(b.style.left), y: parseFloat(b.style.top), moved: 0 };
          try { b.setPointerCapture(e.pointerId); } catch (er) {}
        });
        b.addEventListener('pointermove', function (e) {
          if (!pkgDrag) return;
          var dx = e.clientX - pkgDrag.px, dy = e.clientY - pkgDrag.py; pkgDrag.moved = Math.max(pkgDrag.moved, Math.hypot(dx, dy));
          if (pkgDrag.moved < 5) return;
          b.style.left = (pkgDrag.x + dx) + 'px'; b.style.top = (pkgDrag.y + dy) + 'px';
          box.classList.toggle('hot', Math.hypot(e.clientX - cur.x, e.clientY - cur.y) < 60);
        });
        function up(e) {
          if (!pkgDrag) return;
          var d = pkgDrag; pkgDrag = null; try { b.releasePointerCapture(e.pointerId); } catch (er) {}
          if (d.moved < 5) { download(); return; }
          if (Math.hypot(e.clientX - cur.x, e.clientY - cur.y) < 60) eatBack();
          else box.classList.remove('hot');
        }
        b.addEventListener('pointerup', up); b.addEventListener('pointercancel', up);
        b.addEventListener('click', function () { if (!lastPT && pkg === b) download(); lastPT = ''; });   // 鍵盤 Enter：下載（滑鼠、手指點一下由上面處理）
      }).catch(function () { busy = false; });
    }, 2000);
  }

  // 出現、消失：像泡泡一樣「啵」一下
  var popAnim = null, hidden = false;
  function pop(dir, done) {
    var t0 = performance.now();
    popAnim = function (now) {
      var k = clamp((now - t0) / (dir > 0 ? 420 : 260), 0, 1);
      if (dir > 0) popS = k < 0.55 ? 1.25 * ease(k / 0.55) : 1.25 - 0.25 * ease((k - 0.55) / 0.45);
      else popS = k < 0.4 ? 1 + 0.3 * ease(k / 0.4) : 1.3 * (1 - ease((k - 0.4) / 0.6));
      if (k >= 1) { popAnim = null; if (done) done(); }
    };
    if (dir < 0) setTimeout(function () { sparkle(); }, 110);
  }
  function sparkle() {
    for (var i = 0; i < 10; i++) {
      var d = el('div'), a = i / 10 * TAU + Math.random() * 0.4, r = 26 + Math.random() * 22, s = 3 + Math.random() * 4;
      d.style.cssText = 'position:fixed;z-index:706;pointer-events:none;width:' + s + 'px;height:' + s + 'px;border-radius:50%;background:#fff6c0;box-shadow:0 0 6px 2px rgba(255,226,110,.8);left:' + (cur.x - s / 2) + 'px;top:' + (cur.y - s / 2) + 'px;transition:transform .45s cubic-bezier(.2,.8,.3,1),opacity .45s';
      document.body.appendChild(d);
      (function (d, a, r) { requestAnimationFrame(function () { requestAnimationFrame(function () { d.style.transform = 'translate(' + (Math.cos(a) * r) + 'px,' + (Math.sin(a) * r) + 'px) scale(.3)'; d.style.opacity = '0'; }); }); setTimeout(function () { d.remove(); }, 500); })(d, a, r);
    }
  }
  (function popLoop(now) { requestAnimationFrame(popLoop); if (popAnim) popAnim(now); })(performance.now());
  /* ---------- 丟到亮暗模式按鈕上：收進按鈕；之後快速切換亮暗把它晃出來 ---------- */
  var themeBtn = document.getElementById('themeBtn'), tucked = false;
  function overTheme(x, y) { if (!themeBtn) return false; var r = themeBtn.getBoundingClientRect(); return x > r.left - 14 && x < r.right + 14 && y > r.top - 14 && y < r.bottom + 14; }
  function tuck() {
    tucked = true; ls('fbTucked', '1'); closePanel();
    var r = themeBtn.getBoundingClientRect(), tx = r.left + r.width / 2, ty = r.top + r.height / 2, sx = cur.x, sy = cur.y, t0 = performance.now();
    popAnim = function (now) {   // 一邊縮小一邊被吸進按鈕
      var k = clamp((now - t0) / 280, 0, 1), e = ease(k);
      cur.x = sx + (tx - sx) * e; cur.y = sy + (ty - sy) * e; popS = 1 - e;
      if (k >= 1) { popAnim = null; box.style.display = 'none'; }
    };
  }
  function untuck() {
    if (!tucked) return;
    tucked = false; ls('fbTucked', '0');
    var r = themeBtn.getBoundingClientRect();
    cur.x = clamp(r.left + r.width / 2, BOX / 2, window.innerWidth - BOX / 2); cur.y = clamp(r.bottom + BOX / 2, BOX / 2, window.innerHeight - BOX / 2);
    vel.x = vel.y = 0; nextPick = 0; box.style.display = ''; place(); pop(1);
  }

  /* ---------- 亮暗模式快速切來切去：轉暈 ---------- */
  var flips = [], dizzyAt = -1e9, DIZZY = 3200, stars = [];
  new MutationObserver(function () {
    var now = performance.now(); flips.push(now); flips = flips.filter(function (x) { return now - x < 2500; });
    if (flips.length >= 4 && now - dizzyAt > DIZZY) { flips = []; if (tucked && !hidden) untuck(); dizzyAt = performance.now(); makeStars(); }   // 收起來時被晃出來，暈暈地出現
  }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  function makeStars() {
    stars.forEach(function (x) { x.remove(); }); stars = [];
    for (var i = 0; i < 3; i++) { var s = el('span', 'fb-star', '✦'); box.appendChild(s); stars.push(s); }
  }
  function dizzy(now) {   // 回傳 [x 偏移, y 偏移, 額外轉動]
    var k = (now - dizzyAt) / DIZZY;
    if (k < 0 || k > 1) { if (stars.length) { stars.forEach(function (x) { x.remove(); }); stars = []; } return null; }
    var a = 1 - k, t = now / 1000, R0 = Math.max(18, BOX * 0.3);
    stars.forEach(function (s, i) {   // 頭上繞圈的小星星
      var th = t * 4 + i * TAU / 3, x = Math.cos(th) * R0, y = -R0 * 0.9 + Math.sin(th) * R0 * 0.28;
      s.style.transform = 'translate(' + (x - 5).toFixed(1) + 'px,' + (y - 6).toFixed(1) + 'px) scale(' + (0.8 + 0.3 * Math.sin(th)).toFixed(2) + ')';
      s.style.opacity = String(Math.min(1, a * 3));
    });
    return [Math.cos(t * 5.5) * 7 * a, Math.sin(t * 5.5) * 3 * a, Math.sin(t * 3.1) * 0.5 * a];
  }

  window.furballShow = function (on) {
    if (on === !hidden) return;
    if (on) { hidden = false; if (pkg) pkg.style.display = ''; if (tucked) return; box.style.display = ''; pop(1); }
    else { hidden = true; closePanel(); if (pkg) pkg.style.display = 'none'; pop(-1, function () { if (hidden) box.style.display = 'none'; }); }
  };
  // 預設住在亮暗開關裡；放出來過（記成 0）才會直接出現
  if (themeBtn && ls('fbTucked') !== '0') { tucked = true; box.style.display = 'none'; } else pop(1);
  loadAll();
})();
