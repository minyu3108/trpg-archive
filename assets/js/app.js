/* 前台共用：搜尋與 PL 篩選、篩選自動送出、圖片燈箱 */
(function () {
  'use strict';
  // 燈箱用的線條小圖示（和 inc/icons.php 同一套畫法）
  var ICON = (function () {
    var p = {
      full: '<path d="M14 4h6v6"/><path d="M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
      fs: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
      fsx: '<path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/>',
      download: '<path d="M12 4v11"/><path d="M7 10l5 5 5-5"/><path d="M5 20h14"/>',
      link: '<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1"/>',
      sliders: '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
      info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'
    }, o = {};
    Object.keys(p).forEach(function (k) { o[k] = '<svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p[k] + '</svg>'; });
    return o;
  })();

  // 安卓：選圖時若只接受 image/*，Chrome 會開「相片挑選器」，檔名會變成 1000047145 這種編號。
  // 在接受類型裡多加一個不存在的類型，就會改開系統的檔案挑選器，保留原本的檔名（檔名裡的日期、角色名稱才讀得到）。
  if (/Android/i.test(navigator.userAgent)) {
    document.addEventListener('click', function (e) {
      var t = e.target;
      if (t && t.tagName === 'INPUT' && t.type === 'file' && t.accept === 'image/*') t.accept = 'image/*,android/keepfilename';
    }, true);
  }

  // 依 data-q（文字）與 data-pl（PL 編號，逗號分隔）即時過濾角色牆、後台角色表
  var q = document.getElementById('q');
  var bar = document.getElementById('plbar');
  var items = [].slice.call(document.querySelectorAll('[data-q]'));
  if (items.length && (q || bar)) {
    var noHit = document.getElementById('noHit');
    var plSel = '', noPicOn = false;
    var apply = function () {
      var s = q ? q.value.trim().toLowerCase() : '', n = 0;
      items.forEach(function (el) {
        var hit = (!s || el.getAttribute('data-q').indexOf(s) > -1) && matchPl(el) && (!noPicOn || el.getAttribute('data-nopic') === '1');
        el.hidden = !hit;
        if (hit) n++;
      });
      if (noHit) noHit.hidden = n > 0;
    };
    var matchPl = function (el) {
      if (!plSel) return true;
      var v = el.getAttribute('data-pl') || '';
      if (plSel === 'none') return v === '';
      return (',' + v + ',').indexOf(',' + plSel + ',') > -1;
    };
    if (q) q.addEventListener('input', apply);
    if (bar) {
      var picChip = bar.querySelector('[data-nopic]');
      if (picChip) picChip.addEventListener('click', function () {
        noPicOn = !noPicOn;
        picChip.classList.toggle('on', noPicOn);
        apply();
      });
      var chips = [].slice.call(bar.querySelectorAll('[data-pl]'));
      var plKey = 'plTab:' + location.pathname;   // 前台角色牆與後台角色表各記各的
      var pick = function (val, save) {
        plSel = val;
        if (save) { try { localStorage.setItem(plKey, val); } catch (e) { /* 忽略 */ } }
        chips.forEach(function (c) { c.classList.toggle('on', c.getAttribute('data-pl') === val); });
        apply();
      };
      chips.forEach(function (c) {
        c.addEventListener('click', function () {
          var v = c.getAttribute('data-pl');
          pick(plSel === v ? '' : v, true);   // 再點一次同一個就取消
        });
      });
      var m = location.search.match(/[?&]pl=(\d+|none)/);
      var want = m ? m[1] : '';
      if (!m) { try { want = localStorage.getItem(plKey) || ''; } catch (e) { /* 忽略 */ } }
      // 記住的 PL 若已被刪除或改名，就當作沒記過，不要把畫面篩成空白
      if (want && chips.some(function (c) { return c.getAttribute('data-pl') === want; })) pick(want, false);
    }
  }

  // 角色牆的顯示方式：大卡片／小圖示／一行一位，記住上次的選擇
  var vsw = document.getElementById('viewsw'), grid = document.getElementById('cards');
  if (vsw && grid) {
    var setView = function (v, save) {
      grid.classList.remove('v-small', 'v-list');
      if (v) grid.classList.add('v-' + v);
      [].forEach.call(vsw.querySelectorAll('[data-view]'), function (b) { b.classList.toggle('on', b.getAttribute('data-view') === v); });
      if (save) { try { localStorage.setItem('wallView', v); } catch (e) {} }
    };
    var saved = '';
    try { saved = localStorage.getItem('wallView') || ''; } catch (e) {}
    setView(saved === 'small' || saved === 'list' ? saved : '', false);
    vsw.addEventListener('click', function (e) {
      var b = e.target.closest('[data-view]');
      if (b) setView(b.getAttribute('data-view'), true);
    });
  }

  // 貼紙拖曳時可以捲動頁面：滾輪照常捲動、拖到畫面上下邊緣會自動捲；捲動時貼紙跟著游標（app.js 的訪客拖動和 quick.js 的編輯共用）
  window.DragScroll = (function () {
    var last = null, sy0 = 0, raf = 0, cb = null;
    function loop() {
      raf = 0; if (!last) return;
      var m = 60, y = last.clientY, v = 0;
      if (y < m) v = -Math.ceil((m - y) / 3); else if (y > innerHeight - m) v = Math.ceil((y - innerHeight + m) / 3);
      if (v) { scrollBy(0, v); raf = requestAnimationFrame(loop); }
    }
    addEventListener('scroll', function () { if (last && cb) cb(last); }, { passive: true });
    function keep(e) { last = { clientX: e.clientX, clientY: e.clientY, shiftKey: e.shiftKey }; }
    return {
      start: function (e, f) { keep(e); sy0 = scrollY; cb = f; },
      move: function (e) { if (!last) return; keep(e); if (!raf) raf = requestAnimationFrame(loop); },
      dy: function () { return scrollY - sy0; },
      stop: function () { last = null; cb = null; if (raf) { cancelAnimationFrame(raf); raf = 0; } }
    };
  })();

  // 光暈自動強弱：背景和字的對比越高，光暈越弱。看目前顯示的背景圖（角色頁背景或全站背景），
  // 取「最接近字色」那一端的亮度（淺色字看最亮的 10%，深色字看最暗的 10%）和背景色混合，算出對比，再換成 0.3–1 的倍率
  (function () {
    var R = document.documentElement, cache = {};
    function lin(c) { c /= 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); }
    function lum(rgb) { return 0.2126 * lin(rgb[0]) + 0.7152 * lin(rgb[1]) + 0.0722 * lin(rgb[2]); }
    function rgbOf(str) {   // 支援 rgb(...) 和 color(srgb 0.1 0.2 0.3)
      var n = (String(str).match(/[\d.]+/g) || ['0', '0', '0']).slice(0, 3).map(Number);
      return /^color\(/.test(str) ? n.map(function (v) { return v * 255; }) : n;
    }
    function layers() {   // 目前看得到的背景圖層（由下到上）：角色頁／故事頁自己的，沒有就看全站背景
      var c = document.querySelectorAll('.cbg, .sbg'); if (c.length) return [].slice.call(c);
      var s = [].slice.call(document.querySelectorAll('.sitebg.sb-' + (R.getAttribute('data-theme') === 'dark' ? 'd' : 'l')));
      return s.filter(function (x) { return getComputedStyle(x).display !== 'none'; });
    }
    function sample(url, cb) {
      if (url in cache) return cb(cache[url]);
      var im = new Image();
      im.onload = function () {
        try {
          var w = 96, h = Math.max(1, Math.round(96 * im.naturalHeight / im.naturalWidth)), cv = document.createElement('canvas');
          cv.width = w; cv.height = h;
          var x = cv.getContext('2d'); x.drawImage(im, 0, 0, w, h);
          var d = x.getImageData(0, 0, w, h).data, L = [];
          for (var i = 0; i < d.length; i += 4) L.push(lum([d[i], d[i + 1], d[i + 2]]));
          L.sort(function (a, b) { return a - b; });
          cache[url] = { lo: L[Math.floor(L.length * 0.1)], hi: L[Math.floor(L.length * 0.9)], w: w, h: h, d: d, nw: im.naturalWidth, nh: im.naturalHeight };
        } catch (e) { cache[url] = null; }   // 外部網站的圖讀不到像素：照預設強度
        cb(cache[url]);
      };
      im.onerror = function () { cache[url] = null; cb(null); };
      im.src = url;
    }
    function cr(a, b) { return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05); }
    // 光暈顏色：從「字後面的顏色」出發，保留它的色相，只把明暗往字的反方向推，推到和字的對比夠（NEED）為止
    function hsl(c) {
      var r = c[0] / 255, g = c[1] / 255, b = c[2] / 255, mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, h = 0, s = 0, d = mx - mn;
      if (d) { s = d / (1 - Math.abs(2 * l - 1)); h = mx === r ? ((g - b) / d) % 6 : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; h *= 60; if (h < 0) h += 360; }
      return [h, s, l];
    }
    function rgbH(h, s, l) {
      var c = (1 - Math.abs(2 * l - 1)) * s, x = c * (1 - Math.abs((h / 60) % 2 - 1)), m = l - c / 2, k = Math.floor(h / 60) % 6;
      var t = [[c, x, 0], [x, c, 0], [0, c, x], [0, x, c], [x, 0, c], [c, 0, x]][k];
      return [(t[0] + m) * 255, (t[1] + m) * 255, (t[2] + m) * 255];
    }
    var NEED = 7;   // 光暈和字至少要有的對比（4.5 太接近背景，光暈看不太出來）
    function glowFor(back, text) {
      var tl0 = lum(text);
      if (cr(lum(back), tl0) >= NEED) return back;
      var q = hsl(back), dark = tl0 > 0.18, lo = dark ? 0 : q[2], hi = dark ? q[2] : 1, s = Math.min(q[1], 0.65);
      var end = rgbH(q[0], s, dark ? 0 : 1);
      if (cr(lum(end), tl0) < NEED) return end;
      for (var i = 0; i < 14; i++) {   // 找最接近原本明暗、但對比剛好夠的那一點
        var mid = (lo + hi) / 2, ok = cr(lum(rgbH(q[0], s, mid)), tl0) >= NEED;
        if (dark) { if (ok) lo = mid; else hi = mid; } else { if (ok) hi = mid; else lo = mid; }
      }
      return rgbH(q[0], s, dark ? lo : hi);
    }
    function css(c) { return 'rgb(' + c.map(function (v) { return Math.round(Math.max(0, Math.min(255, v))); }).join(',') + ')'; }
    // 算 CSS 長度（可能含 calc／max／%／vw）：放在寬（或高）為 base 的容器裡量出來
    var probe = null;
    function lenOf(expr, base, vert) {
      if (!probe) { probe = document.createElement('div'); probe.style.cssText = 'position:fixed;left:0;top:0;visibility:hidden;pointer-events:none'; probe.appendChild(document.createElement('i')); document.body.appendChild(probe); }
      var k = probe.firstChild; probe.style.width = (vert ? 0 : base) + 'px'; probe.style.height = (vert ? base : 0) + 'px';
      k.style.cssText = 'position:absolute;left:0;top:0;' + (vert ? 'top:' : 'left:') + expr;
      var v = vert ? k.offsetTop : k.offsetLeft; return v;
    }
    function split(str) { var out = [], d = 0, cur = ''; for (var i = 0; i < str.length; i++) { var ch = str[i]; if (ch === '(') d++; if (ch === ')') d--; if (ch === ' ' && !d) { if (cur) out.push(cur); cur = ''; } else cur += ch; } if (cur) out.push(cur); return out; }
    // 背景圖實際畫在畫面上的位置和大小（背景層固定在整個畫面，所以只要算一次，視窗大小變了再算）
    function geom(Lr, st) {
      var W0 = innerWidth, H0 = innerHeight, cs = getComputedStyle(Lr), ar = st.nw / st.nh, sz = split(cs.backgroundSize), w, h;
      if (sz[0] === 'cover' || sz[0] === 'contain') { var f = (sz[0] === 'cover' ? Math.max : Math.min)(W0 / st.nw, H0 / st.nh); w = st.nw * f; h = st.nh * f; }
      else if (sz[0] !== 'auto') { w = lenOf(sz[0], W0, false); h = (sz[1] && sz[1] !== 'auto') ? lenOf(sz[1], H0, true) : w / ar; }
      else if (sz[1] && sz[1] !== 'auto') { h = lenOf(sz[1], H0, true); w = h * ar; }
      else { w = st.nw; h = st.nh; }
      function pos(expr, area, vert) { var v0 = lenOf(expr, 0, vert), v1 = lenOf(expr, 1000, vert); return (v1 - v0) / 1000 * area + v0; }
      return { x: pos(cs.backgroundPositionX, W0 - w, false), y: pos(cs.backgroundPositionY, H0 - h, true), w: w, h: h,
               rep: cs.backgroundRepeat.indexOf('no-repeat') < 0, op: +cs.opacity || 0 };
    }
    // 畫面上某一點後面的顏色＝底色和每層背景圖（照透明度、由下到上）混起來
    function backAt(px, py, ls, base) {
      var c = base;
      ls.forEach(function (o) { c = backOne(px, py, o.G, o.st, c); });
      return c;
    }
    function backOne(px, py, G, st, base) {
      var u = (px - G.x) / G.w, v = (py - G.y) / G.h;
      if (G.rep) { u -= Math.floor(u); v -= Math.floor(v); } else if (u < 0 || u >= 1 || v < 0 || v >= 1) return base;
      var i = (Math.min(st.h - 1, Math.floor(v * st.h)) * st.w + Math.min(st.w - 1, Math.floor(u * st.w))) * 4, d = st.d;
      return [base[0] * (1 - G.op) + d[i] * G.op, base[1] * (1 - G.op) + d[i + 1] * G.op, base[2] * (1 - G.op) + d[i + 2] * G.op];
    }
    var LOC = null;   // 有背景圖時：{ st, G, base, els }，捲動時重算畫面上看得到的字
    function local() {
      if (!LOC) return;
      var H0 = innerHeight, o = LOC, vis = [], rects = [];
      // 先全部讀位置、再全部寫樣式：邊讀邊寫會讓瀏覽器每一段字都重算一次版面，手機捲動會頓
      o.els.forEach(function (x) { var r = x.e.getBoundingClientRect(); if (r.bottom < 0 || r.top > H0 || !r.width) return; vis.push(x); rects.push(r); });
      var out = vis.map(function (x, i) {
        var r = rects[i], cy = r.top + r.height / 2, sum = [0, 0, 0];
        [0.15, 0.5, 0.85].forEach(function (f) { var c = backAt(r.left + r.width * f, cy, o.ls, o.base); sum[0] += c[0]; sum[1] += c[1]; sum[2] += c[2]; });
        return css(glowFor([sum[0] / 3, sum[1] / 3, sum[2] / 3], x.c));
      });
      vis.forEach(function (x, i) { if (out[i] !== x.g) { x.g = out[i]; x.e.style.setProperty('--glow-c', out[i]); } });
    }
    var ticking = false, lastY = -9999, lastT = 0;
    // 捲動中最多每 120ms、且至少移動 24px 才重算一次；停下來後再補算一次
    function onScroll() {
      if (!LOC) return;
      var now = Date.now();
      clearTimeout(onScroll.t); onScroll.t = setTimeout(function () { lastY = scrollY; local(); }, 140);
      if (ticking || now - lastT < 120 || Math.abs(scrollY - lastY) < 24) return;
      ticking = true; requestAnimationFrame(function () { ticking = false; lastT = Date.now(); lastY = scrollY; local(); });
    }
    addEventListener('scroll', onScroll, { passive: true });
    addEventListener('resize', function () { if (LOC) { LOC.ls.forEach(function (o) { o.G = geom(o.L, o.st); }); lastY = -9999; onScroll(); } });
    function update() {
      var bs = getComputedStyle(document.body), tl = lum(rgbOf(bs.color)), bl = lum(rgbOf(bs.backgroundColor)), Ls = layers();
      // 卡片裡的光暈：卡片底色和字的反差夠就用卡片底色，不夠就改用白或黑
      var opp = tl > 0.18 ? '#000' : '#fff';
      var pl = lum(rgbOf(getComputedStyle(R).getPropertyValue('--panel-solid').trim() ? (function () { var t = document.createElement('i'); t.style.color = 'var(--panel-solid)'; document.body.appendChild(t); var c = getComputedStyle(t).color; t.remove(); return c; })() : 'rgb(0,0,0)'));
      document.body.style.setProperty('--glow-p', cr(tl, pl) >= 4.5 ? 'var(--panel-solid)' : opp);
      var bgc = rgbOf(bs.backgroundColor), txt = [];
      // 先清掉上一次各別設定的光暈色
      [].forEach.call(document.querySelectorAll('[data-glc]'), function (e) { e.style.removeProperty('--glow-c'); e.style.removeProperty('--glow-p'); e.removeAttribute('data-glc'); });
      document.body.style.setProperty('--glow-c', css(glowFor(bgc, rgbOf(bs.color))));
      // 有顏色的字（例如綠色的主題色連結、故事裡上色的字）：光暈減弱，避免把字的顏色蓋掉、看起來髒
      var tc = rgbOf(bs.color);
      [].forEach.call(document.querySelectorAll('[data-gkc]'), function (e) { e.style.removeProperty('--gk-c'); e.removeAttribute('data-gkc'); });
      // 先「全部讀」再「全部寫」：邊讀字色邊改樣式，瀏覽器每讀一次就要整頁重算一次樣式，元素一多就卡
      // 只看真的有文字的元素：從主內容區的文字節點往上找它的元素
      var owners = [], seen = new Set(), main = document.querySelector('main');
      if (main) {
        var tw = document.createTreeWalker(main, NodeFilter.SHOW_TEXT, { acceptNode: function (n) { return /\S/.test(n.nodeValue) ? 1 : 3; } });
        for (var tn = tw.nextNode(); tn; tn = tw.nextNode()) { var pe = tn.parentElement; if (pe && pe !== main && !seen.has(pe)) { seen.add(pe); owners.push(pe); } }
      }
      var colStr = owners.map(function (e) { return getComputedStyle(e).color; }), rgbCache = {};
      var writes = [];
      owners.forEach(function (e, i) {
        var cs0 = colStr[i], c = rgbCache[cs0] || (rgbCache[cs0] = rgbOf(cs0));
        txt.push({ e: e, c: c, g: '' });
        // 故事裡自己上色的字（例如深紅、深藍）：卡片裡的光暈也要挑反差夠的顏色
        if (e.style.color) { var cl = lum(c); if (cr(cl, pl) < 4.5) writes.push([e, '--glow-p', cl > 0.18 ? '#000' : '#fff', 'data-glc']); }
        var mx = Math.max(c[0], c[1], c[2]), mn = Math.min(c[0], c[1], c[2]);
        var diff = Math.abs(c[0] - tc[0]) + Math.abs(c[1] - tc[1]) + Math.abs(c[2] - tc[2]);
        if (diff > 40 && mx > 0 && (mx - mn) / mx > 0.25) writes.push([e, '--gk-c', '0.35', 'data-gkc']);
      });
      writes.forEach(function (w) { w[0].style.setProperty(w[1], w[2]); w[0].setAttribute(w[3], ''); });
      function done(sts) {
        // 有背景圖：每段字各自看它後面那一塊的顏色來挑光暈色；沒有背景圖：每段字對底色挑（有上色的字才需要另外設）
        LOC = null;
        var use = []; sts.forEach(function (st, i) { if (st && st.d) use.push({ L: Ls[i], st: st, G: geom(Ls[i], st) }); });
        if (use.length) {
          txt.forEach(function (x) { x.e.setAttribute('data-glc', ''); });
          LOC = { ls: use, base: bgc, els: txt }; local();
        } else {
          txt.forEach(function (x) { if (!x.e.style.color) return; x.e.style.setProperty('--glow-c', css(glowFor(bgc, x.c))); x.e.setAttribute('data-glc', ''); });
        }
        var near = bl;
        sts.forEach(function (st, i) { if (!st) return; var op = +getComputedStyle(Ls[i]).opacity || 0, p = tl > bl ? st.hi : st.lo; near = near * (1 - op) + p * op; });
        var a = Math.max(tl, near), b = Math.min(tl, near), cr = (a + 0.05) / (b + 0.05);
        var f = cr >= 10 ? 0.3 : cr <= 3 ? 1 : 1 - (cr - 3) / 7 * 0.7;
        document.body.style.setProperty('--gk-auto', f.toFixed(2));
        try { sessionStorage.setItem(GK, f.toFixed(2)); } catch (e) {}
      }
      if (!Ls.length) return done([]);
      var sts = [], left = Ls.length;
      Ls.forEach(function (l, i) {
        var m = getComputedStyle(l).backgroundImage.match(/url\(["']?(.*?)["']?\)/);
        if (!m) { sts[i] = null; if (!--left) done(sts); return; }
        sample(m[1], function (st) { sts[i] = st; if (!--left) done(sts); });
      });
    }
    window.updateGlowAuto = update;
    // 不要卡住切頁：先套上次算好的整體強度（很快），等畫面出來、瀏覽器有空時再精算
    var GK = 'glowAuto:' + (R.getAttribute('data-theme') || 'l');
    try { var prev = sessionStorage.getItem(GK); if (prev) document.body.style.setProperty('--gk-auto', prev); } catch (e) {}
    if (window.requestIdleCallback) requestAnimationFrame(function () { requestIdleCallback(update, { timeout: 600 }); });
    else setTimeout(update, 120);
    // 切換深淺色、後台預覽個人化（改 <html> 的 style）時重新算
    new MutationObserver(function () { requestAnimationFrame(update); }).observe(R, { attributes: true, attributeFilter: ['data-theme', 'style'] });
  })();

  // 常用網站：點分類標題收起／展開，收起了哪些分類記在瀏覽器裡
  (function () {
    var grps = document.querySelectorAll('.lk-grp'); if (!grps.length) return;
    var KEY = 'lkFoldCats', shut = [];
    try { shut = JSON.parse(localStorage.getItem(KEY) || '[]') || []; } catch (e) { shut = []; }
    [].forEach.call(grps, function (g) { if (shut.indexOf(g.getAttribute('data-cat')) > -1) g.classList.add('folded'); });
    document.addEventListener('click', function (e) {
      var h = e.target.closest && e.target.closest('.lk-h'); if (!h || e.target.closest('.lk-grip')) return;
      var g = h.closest('.lk-grp'), cat = g.getAttribute('data-cat'), f = g.classList.toggle('folded');
      shut = shut.filter(function (x) { return x !== cat; }); if (f) shut.push(cat);
      try { localStorage.setItem(KEY, JSON.stringify(shut)); } catch (e2) {}
    });
  })();

  // 角色頁、劇本頁的連結太多時：按「還有 N 個」展開，再按一次收起
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.lk-tog');
    if (!b) return;
    var box = b.closest('.lk-chips'), open = box.classList.toggle('open');
    b.textContent = open ? '收起 ▴' : b.getAttribute('data-more');
  });

  // 其他頁的顯示方式切換（例如常用網站）：<span class="viewsw" data-for="要切換的區塊" data-key="記住用的名稱">，按鈕的 data-view 會變成 v-○○ class
  [].forEach.call(document.querySelectorAll('.viewsw[data-for]'), function (sw) {
    var box = document.querySelector(sw.getAttribute('data-for')), key = sw.getAttribute('data-key');
    if (!box) return;
    var modes = [].map.call(sw.querySelectorAll('[data-view]'), function (b) { return b.getAttribute('data-view'); });
    function set(v, save) {
      modes.forEach(function (m) { if (m) box.classList.remove('v-' + m); });
      if (v) box.classList.add('v-' + v);
      [].forEach.call(sw.querySelectorAll('[data-view]'), function (b) { b.classList.toggle('on', b.getAttribute('data-view') === v); });
      if (save && key) { try { localStorage.setItem(key, v); } catch (e) {} }
    }
    var saved = '';
    if (key) { try { saved = localStorage.getItem(key) || ''; } catch (e) {} }
    set(modes.indexOf(saved) > -1 ? saved : '', false);
    sw.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) set(b.getAttribute('data-view'), true); });
  });

  // 影片卡片：點縮圖才載入 YouTube 播放器（youtube-nocookie），平常只有一張縮圖
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('.vthumb');
    if (!t || t.querySelector('iframe')) return;
    var id = t.getAttribute('data-yt'); if (!id) return;
    var f = document.createElement('iframe');
    f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(id) + '?autoplay=1&rel=0';
    f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen'; f.allowFullscreen = true; f.title = 'YouTube 影片';
    t.textContent = ''; t.classList.add('playing'); t.appendChild(f);
  });
  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('vthumb')) { e.preventDefault(); e.target.click(); }
  });

  // 角色牆排序：自訂順序（後台的排序值）／圖片數／最近有新圖／最新加入／名稱／PL，記住上次的選擇
  var sortSel = document.getElementById('sortSel');
  if (sortSel && grid) {
    var num = function (el, k) { return parseInt(el.getAttribute('data-' + k), 10) || 0; };
    var str = function (el, k) { return el.getAttribute('data-' + k) || ''; };
    var ageCmp = function (a, b, dir) {   // 沒有年齡的放最後
      var x = str(a, 'age'), y = str(b, 'age');
      if (x === '' || y === '') return x === y ? 0 : (x === '' ? 1 : -1);
      return (parseInt(x, 10) - parseInt(y, 10)) * dir;
    };
    var cmps = {
      '': function (a, b) { return num(a, 'ord') - num(b, 'ord'); },
      imgs: function (a, b) { return num(b, 'imgs') - num(a, 'imgs'); },
      recent: function (a, b) { return num(b, 'last') - num(a, 'last'); },
      newest: function (a, b) { return num(b, 'id') - num(a, 'id'); },
      age: function (a, b) { return ageCmp(a, b, 1); },
      agedesc: function (a, b) { return ageCmp(a, b, -1); },
      name: function (a, b) { return str(a, 'name').localeCompare(str(b, 'name'), 'zh-Hant'); },
      pl: function (a, b) {
        var x = str(a, 'plname'), y = str(b, 'plname');
        if (!x !== !y) return x ? -1 : 1;            // 沒有 PL 的放最後
        return x.localeCompare(y, 'zh-Hant');
      }
    };
    var applySort = function (v, save) {
      var f = cmps[v] || cmps[''];
      var items = [].slice.call(grid.children).map(function (el, i) { return { el: el, i: i }; });
      items.sort(function (a, b) { return f(a.el, b.el) || num(a.el, 'ord') - num(b.el, 'ord'); });   // 同分時維持自訂順序
      items.forEach(function (t) { grid.appendChild(t.el); });
      sortSel.value = v;
      if (save) { try { localStorage.setItem('wallSort', v); } catch (e) {} }
    };
    var sv = ''; try { sv = localStorage.getItem('wallSort') || ''; } catch (e) {}
    if (!cmps.hasOwnProperty(sv)) sv = '';
    if (sv) applySort(sv, false);
    sortSel.addEventListener('change', function () { applySort(sortSel.value, true); });
  }

  // 記住首頁「現在看到的順序」（含排序、搜尋、PL 篩選），角色頁的上一位／下一位就照這個順序走
  if (grid) {
    var saveOrder = function () {
      var list = [].slice.call(grid.children).filter(function (el) { return !el.hidden && el.getAttribute('data-id'); }).map(function (el) {
        var nm = el.querySelector('.meta strong');
        return { id: parseInt(el.getAttribute('data-id'), 10), name: nm ? nm.textContent.trim() : '' };
      });
      try { localStorage.setItem('wallOrder', JSON.stringify(list)); } catch (e) { /* 忽略 */ }
    };
    grid.addEventListener('click', saveOrder, true);
    grid.addEventListener('auxclick', saveOrder, true);
    window.addEventListener('pagehide', saveOrder);
  }


  // 從前台點進編輯頁（故事／影片／BGM／角色完整編輯）：幫連結加上 back，存檔後回到原本這一頁，而不是固定回後台
  if (location.pathname.indexOf('/admin/') < 0) {
    var patchBack = function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[href*="admin/"]') : null;
      if (!a || a.getAttribute('data-nb')) return;
      var h = a.getAttribute('href') || '';
      if (!/admin\/(story|video|bgm_edit|character)\.php/.test(h) || /[?&]back=/.test(h)) return;
      var f = location.pathname.split('/').pop() || 'index.php';
      var q = location.search.replace(/^\?/, '').split('&').filter(function (x) { return x && !/^(noshell|back)=/.test(x); }).join('&');
      var b = f + (q ? '?' + q : '');
      if (!/^[a-z_]+\.php(\?[A-Za-z0-9_=&%.-]*)?$/.test(b)) return;
      a.setAttribute('href', h + (h.indexOf('?') < 0 ? '?' : '&') + 'back=' + encodeURIComponent(b));
    };
    ['pointerdown', 'focusin', 'touchstart', 'contextmenu'].forEach(function (t) { document.addEventListener(t, patchBack, true); });
    document.addEventListener('click', patchBack, true);
  }

  // 圖片篩選的「複數角色」：可以選好幾位角色，預設找「同時出現在同一張圖」的圖片，也可以改成「任一位出現」
  [].forEach.call(document.querySelectorAll('.filters select[name=c][data-multi]'), function (sel) {
    var form = sel.form, opts = [].slice.call(sel.options).filter(function (o) { return o.value !== ''; });
    var byVal = {}, byText = {};
    opts.forEach(function (o) { byVal[o.value] = o; byText[o.text] = o; });
    var chosen = (sel.getAttribute('data-selected') || '').split(',').filter(function (x) { return x && byVal[x]; });
    var rec = []; try { rec = JSON.parse(localStorage.getItem('recentChars') || '[]'); } catch (e) { /* 忽略 */ }
    var wrap = document.createElement('span'); wrap.className = 'cmulti';
    var hid = document.createElement('input'); hid.type = 'hidden'; hid.name = 'c';
    var chips = document.createElement('span'); chips.className = 'cm-chips';
    var inp = document.createElement('input'); inp.type = 'search'; inp.className = 'combo'; inp.autocomplete = 'off';
    var dl = document.createElement('datalist'); dl.id = 'cmList' + Math.random().toString(36).slice(2, 7); inp.setAttribute('list', dl.id);
    var mode = document.createElement('select'); mode.name = 'cm'; mode.className = 'cm-mode';
    [['all', '同時出現'], ['any', '任一出現']].forEach(function (m) { var o = document.createElement('option'); o.value = m[0]; o.textContent = m[1]; if (sel.getAttribute('data-mode') === m[0]) o.selected = true; mode.appendChild(o); });
    var rank = function (o) { var i = rec.indexOf(parseInt(o.value, 10)); return i < 0 ? 1e6 : i; };
    opts.map(function (o, i) { return { o: o, r: o.value === 'none' ? -1 : rank(o), i: i }; }).sort(function (a, b) { return a.r - b.r || a.i - b.i; }).forEach(function (x) {
      var d = document.createElement('option'); d.value = x.o.text;
      var sub = x.o.getAttribute('data-sub') || ''; if (sub) d.label = sub + '　' + x.o.text;
      dl.appendChild(d);
    });
    var dirty = false;
    function render() {
      hid.value = chosen.join(',');
      chips.textContent = '';
      chosen.forEach(function (v) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'chip on'; b.textContent = byVal[v].text + ' ×';
        b.onclick = function () { chosen = chosen.filter(function (x) { return x !== v; }); dirty = true; render(); };
        chips.appendChild(b);
      });
      var real = chosen.filter(function (v) { return v !== 'none'; });
      mode.style.display = real.length > 1 ? '' : 'none';
      inp.placeholder = chosen.length ? '再加一位角色…' : '角色（可輸入名稱或別名，可選多位）';
      var sb = form && form.querySelector('button:not([type]), button[type=submit]');
      if (sb) sb.classList.toggle('primary', dirty);
    }
    function add(text) {
      var o = byText[text]; if (!o) return false;
      if (o.value === 'none') chosen = ['none'];
      else if (chosen.indexOf(o.value) < 0) chosen = chosen.filter(function (x) { return x !== 'none'; }).concat(o.value);
      inp.value = ''; dirty = true; render(); return true;
    }
    inp.addEventListener('change', function () { var t = inp.value.trim(); if (t) add(t); });
    inp.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = inp.value.trim();
      if (t === '') { return; }   // 空欄位按 Enter：照原本的表單行為送出搜尋
      e.preventDefault();
      if (add(t)) return;
      var low = t.toLowerCase(), first = null;
      Object.keys(byText).some(function (k) { var hay = (k + ' ' + (byText[k].getAttribute('data-sub') || '')).toLowerCase(); if (hay.indexOf(low) > -1) { first = k; return true; } return false; });
      if (first) add(first);
    });
    mode.addEventListener('change', function () { form.submit(); });
    sel.removeAttribute('name'); sel.style.display = 'none'; sel.disabled = true;
    wrap.appendChild(hid); wrap.appendChild(chips); wrap.appendChild(inp); wrap.appendChild(dl); wrap.appendChild(mode);
    sel.parentNode.insertBefore(wrap, sel);
    wrap._add = function (text) { var ok = add(text); if (ok) form.submit(); return ok; };   // 給篩選列的搜尋框用
    render();
  });

  // 篩選列的角色下拉選單角色一多就很難挑：改成可輸入搜尋的欄位（原本的 select 仍在，負責送出表單）。
  // 候選清單把最近選過的角色排在前面；清空欄位再按 Enter 就是「全部角色」。
  [].forEach.call(document.querySelectorAll('.filters select[name=c]:not([data-multi])'), function (sel) {
    if (sel.options.length < 12) return;   // 角色少的時候維持原本的下拉選單
    var opts = [].slice.call(sel.options), byText = {};
    var rec = []; try { rec = JSON.parse(localStorage.getItem('recentChars') || '[]'); } catch (e) { /* 忽略 */ }
    var inp = document.createElement('input'), dl = document.createElement('datalist');
    dl.id = 'cList' + Math.random().toString(36).slice(2, 7);
    inp.type = 'search'; inp.className = 'combo'; inp.setAttribute('list', dl.id); inp.autocomplete = 'off';
    inp.placeholder = '角色（可輸入名稱或別名）';
    var rank = function (o) { var i = rec.indexOf(parseInt(o.value, 10)); return i < 0 ? 1e6 : i; };
    opts.filter(function (o) { return o.value !== ''; }).map(function (o, i) { return { o: o, r: rank(o), i: i }; })
      .sort(function (a, b) { return a.r - b.r || a.i - b.i; })
      .forEach(function (x) {
        byText[x.o.text] = x.o;
        var d = document.createElement('option'); d.value = x.o.text;
        var sub = x.o.getAttribute('data-sub') || '';
        if (sub) d.label = sub + '　' + x.o.text;   // 別名放進 label：瀏覽器比對輸入文字時會一併比對別名
        dl.appendChild(d);
      });
    var cur = sel.options[sel.selectedIndex];
    inp.value = cur && cur.value !== '' ? cur.text : '';
    var commit = function () {
      var t = inp.value.trim(), hit = t === '' ? opts[0] : byText[t];
      if (!hit) return;   // 還在輸入、尚未完整對應到某個角色：先不送出
      if (sel.value !== hit.value) { sel.value = hit.value; sel.dispatchEvent(new Event('change', { bubbles: true })); }
    };
    inp.addEventListener('change', commit);
    inp.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = inp.value.trim();
      if (t === '' || byText[t]) { e.preventDefault(); commit(); return; }
      // 打了一部分文字就按 Enter：選第一個符合的角色
      var low = t.toLowerCase(), first = null;
      Object.keys(byText).some(function (k) {
        var hay = (k + ' ' + (byText[k].getAttribute('data-sub') || '')).toLowerCase();
        if (hay.indexOf(low) > -1) { first = k; return true; }
        return false;
      });
      if (first) { e.preventDefault(); inp.value = first; commit(); }
    });
    sel.style.display = 'none';
    sel.parentNode.insertBefore(inp, sel);
    sel.parentNode.insertBefore(dl, sel);
  });

  // 篩選列送出時，空白的欄位不放進網址（網址比較短，也不會把「頁面預設類型」誤蓋成「全部」）
  [].forEach.call(document.querySelectorAll('form.fbar'), function (form) {
    form.addEventListener('formdata', function (e) {
      var keys = []; e.formData.forEach(function (v, k) { if (v === '' && !(k === 'kind' && form.dataset.keepKind)) keys.push(k); });
      keys.forEach(function (k) { e.formData.delete(k); });
    });
  });
  // 篩選列的搜尋框兼角色搜尋：打字時下面列出符合的角色，點一下（或 ↓ 選好按 Enter）就改用角色篩選；
  // 直接按 Enter 則照原本搜尋文字。原本另外那格「角色」輸入框藏起來，避免兩個搜尋框重複
  [].forEach.call(document.querySelectorAll('form.fbar'), function (form) {
    var q = form.querySelector('input.fq'); if (!q) return;
    var multi = form.querySelector('.cmulti'), sel = form.querySelector('select[name=c]') || form.querySelector('select[data-multi]');
    if (!sel) return;
    var chars = [].slice.call(sel.options).filter(function (o) { return o.value !== '' && o.value !== '0' && o.value !== 'none'; })
      .map(function (o) { return { v: o.value, t: o.text, sub: o.getAttribute('data-sub') || '' }; });
    if (!chars.length) return;
    form.classList.add('smart');
    q.placeholder = q.placeholder.replace(/…$/, '') + '（打角色名稱可篩選角色）…';
    // 單選頁面：目前選的角色用一個小標籤顯示，按 × 取消
    if (!multi && sel.value !== '' && sel.value !== '0') {
      var cur = sel.options[sel.selectedIndex];
      var chip = document.createElement('button'); chip.type = 'button'; chip.className = 'chip on fchip';
      chip.textContent = (cur.value === 'none' ? '' : '角色：') + cur.text + ' ×'; chip.title = '取消角色篩選';
      chip.onclick = function () { sel.value = sel.options[0].value; sel.dispatchEvent(new Event('change', { bubbles: true })); };
      q.insertAdjacentElement('afterend', chip);
    }
    var box = document.createElement('div'); box.className = 'fsug'; box.hidden = true;
    var wrap = document.createElement('span'); wrap.className = 'fqwrap';
    q.parentNode.insertBefore(wrap, q); wrap.appendChild(q); wrap.appendChild(box);
    var hits = [], act = -1;
    function pick(c) {
      box.hidden = true;
      if (multi && multi._add) { q.value = ''; multi._add(c.t); return; }
      q.value = '';
      sel.value = c.v; sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function draw() {
      var t = q.value.trim().toLowerCase();
      box.textContent = ''; act = -1;
      hits = t ? chars.filter(function (c) { return (c.t + ' ' + c.sub).toLowerCase().indexOf(t) >= 0; }).slice(0, 8) : [];
      if (!hits.length) { box.hidden = true; return; }
      var hd = document.createElement('div'); hd.className = 'fsug-h'; hd.textContent = '用角色篩選'; box.appendChild(hd);
      hits.forEach(function (c, i) {
        var it = document.createElement('div'); it.className = 'fsug-i'; it.setAttribute('role', 'option');
        it.textContent = c.t; if (c.sub) { var sm = document.createElement('small'); sm.textContent = c.sub; it.appendChild(sm); }
        it.addEventListener('mousedown', function (e) { e.preventDefault(); pick(c); });
        box.appendChild(it);
      });
      var tip = document.createElement('div'); tip.className = 'fsug-f'; tip.textContent = '直接按 Enter＝搜尋文字'; box.appendChild(tip);
      box.hidden = false;
    }
    function mark() { [].forEach.call(box.querySelectorAll('.fsug-i'), function (x, i) { x.classList.toggle('on', i === act); }); }
    q.addEventListener('input', draw);
    q.addEventListener('focus', draw);
    q.addEventListener('blur', function () { setTimeout(function () { box.hidden = true; }, 120); });
    q.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); act = Math.min(hits.length - 1, act + 1); mark(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); act = Math.max(-1, act - 1); mark(); }
      else if (e.key === 'Enter' && act >= 0) { e.preventDefault(); pick(hits[act]); }
      else if (e.key === 'Escape') { box.hidden = true; }
    });
  });

  // 角色頁的「不固定」貼紙：誰都可以拖動、拉右下角圓點縮放和旋轉（和編輯時一樣），不會儲存，重新整理就回到原本的位置
  (function () {
    var layer = document.getElementById('stkLayer'); if (!layer) return;
    var cur = null, drag = null, frame = null, knob = null;
    function editing() { return document.body.classList.contains('stk-editing'); }
    function st(img) {   // 從畫面上的樣式讀出目前狀態
      var m = /rotate\((-?[\d.]+)deg\)/.exec(img.style.transform || '');
      return { x: parseFloat(img.style.left) || 0, y: parseFloat(img.style.top) || 0, w: parseFloat(img.style.width) || img.offsetWidth, rot: m ? parseFloat(m[1]) : 0 };
    }
    function apply(img, d) {
      img.style.left = d.x + '%'; img.style.top = d.y + 'px'; img.style.width = d.w + 'px';
      img.style.transform = 'translate(-50%,-50%) rotate(' + d.rot + 'deg)';
      place();
    }
    function place() {
      if (!frame) return;
      if (!cur || editing()) { frame.hidden = true; return; }
      var d = st(cur);
      frame.hidden = false;
      frame.style.left = d.x + '%'; frame.style.top = d.y + 'px';
      frame.style.width = cur.offsetWidth + 'px'; frame.style.height = cur.offsetHeight + 'px';
      frame.style.transform = 'translate(-50%,-50%) rotate(' + d.rot + 'deg)';
    }
    function ensureFrame() {
      if (frame && frame.isConnected) return;
      frame = document.createElement('div'); frame.className = 'stk-frame stk-vframe'; frame.hidden = true;
      knob = document.createElement('span'); knob.className = 'stk-knob'; knob.title = '拉這裡縮放、旋轉';
      frame.appendChild(knob); layer.appendChild(frame);
    }
    document.addEventListener('pointerdown', function (e) {
      if (editing()) return;
      var t = e.target;
      if (knob && t === knob && cur) {
        e.preventDefault();
        var r = cur.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2, d = st(cur);
        drag = { mode: 'size', cx: cx, cy: cy, d0: Math.hypot(e.clientX - cx, e.clientY - cy) || 1, a0: Math.atan2(e.clientY - cy, e.clientX - cx), w0: d.w, r0: d.rot };
      } else if (t.classList && t.classList.contains('stk-move') && layer.contains(t)) {
        // 手指：第一下只是選取貼紙（不擋捲動），選取後再按住才能拖動；這樣手指放在貼紙上也能正常滑動頁面
        if (e.pointerType === 'touch' && cur !== t) {
          if (cur) cur.classList.remove('stk-sel');
          ensureFrame(); cur = t; t.classList.add('stk-sel'); place(); return;
        }
        e.preventDefault();
        ensureFrame(); cur = t; place();
        drag = { mode: 'move', x: e.clientX, y: e.clientY, d0: st(t), lw: layer.getBoundingClientRect().width };
        t.classList.add('dragging');
      } else { if (cur) cur.classList.remove('stk-sel'); cur = null; place(); return; }   // 點到別的地方：收起選取框
      DragScroll.start(e, moveTo);
    });
    function moveTo(e) {
      if (!drag || !cur) return;
      var d = st(cur), dy = DragScroll.dy();
      if (drag.mode === 'move') {
        d.x = drag.d0.x + (e.clientX - drag.x) / drag.lw * 100;
        d.y = drag.d0.y + (e.clientY - drag.y) + dy;
      } else {
        var cy = drag.cy - dy;
        d.w = Math.max(8, Math.min(4000, Math.round(drag.w0 * Math.hypot(e.clientX - drag.cx, e.clientY - cy) / drag.d0)));
        var rot = drag.r0 + (Math.atan2(e.clientY - cy, e.clientX - drag.cx) - drag.a0) * 180 / Math.PI;
        if (e.shiftKey) rot = Math.round(rot / 15) * 15;
        d.rot = Math.round(((rot % 360) + 540) % 360 - 180);
      }
      apply(cur, d);
    }
    document.addEventListener('pointermove', function (e) { if (!drag || !cur) return; DragScroll.move(e); moveTo(e); });
    function end() { if (cur) cur.classList.remove('dragging'); drag = null; DragScroll.stop(); }
    document.addEventListener('pointerup', end); document.addEventListener('pointercancel', end);
  })();

  // 「模糊 NSFW」開關：記在這個瀏覽器，預設開啟（實際模糊由 CSS 依 <html data-blur> 決定）
  [].forEach.call(document.querySelectorAll('[data-nsfw-toggle]'), function (cb) {
    cb.checked = document.documentElement.getAttribute('data-blur') !== 'off';
    cb.addEventListener('change', function () {
      if (cb.checked) document.documentElement.removeAttribute('data-blur'); else document.documentElement.setAttribute('data-blur', 'off');
      try { localStorage.setItem('nsfwBlur', cb.checked ? '1' : '0'); } catch (e) { /* 忽略 */ }
      [].forEach.call(document.querySelectorAll('[data-nsfw-toggle]'), function (o) { o.checked = cb.checked; });
    });
  });

  // 「滑過不顯示」：勾選後 NSFW 縮圖滑鼠移上去也維持模糊
  [].forEach.call(document.querySelectorAll('[data-nsfw-nohover]'), function (cb) {
    cb.checked = document.documentElement.getAttribute('data-hover') === 'off';
    cb.addEventListener('change', function () {
      if (cb.checked) document.documentElement.setAttribute('data-hover', 'off'); else document.documentElement.removeAttribute('data-hover');
      try { localStorage.setItem('nsfwNoHover', cb.checked ? '1' : '0'); } catch (e) { /* 忽略 */ }
      [].forEach.call(document.querySelectorAll('[data-nsfw-nohover]'), function (o) { o.checked = cb.checked; });
    });
  });

  // 圖庫：檢視方式（瀑布流／方格／大圖／小圖）與「依劇本分組」
  var gv = document.getElementById('gview');
  if (gv) {
    var setG = function (v, save) {
      [].forEach.call(document.querySelectorAll('.gv'), function (m) {
        m.classList.remove('g-square', 'g-big', 'g-mini');
        if (v) m.classList.add('g-' + v);
      });
      [].forEach.call(gv.querySelectorAll('[data-view]'), function (b) { b.classList.toggle('on', b.getAttribute('data-view') === v); });
      if (save) { try { localStorage.setItem('galView', v); } catch (e) {} }
    };
    var sg = '';
    try { sg = localStorage.getItem('galView') || ''; } catch (e) {}
    setG(['square', 'big', 'mini'].indexOf(sg) >= 0 ? sg : '', false);
    gv.addEventListener('click', function (e) {
      var b = e.target.closest('[data-view]');
      if (b) setG(b.getAttribute('data-view'), true);
    });
    var gs = document.getElementById('groupSc');
    if (gs) gs.addEventListener('change', function () {
      var u = new URL(location.href);
      u.searchParams.delete('page');
      if (gs.checked) u.searchParams.set('g', 'sc'); else u.searchParams.delete('g');
      location.href = u.toString();
    });
  }

  // 手機導覽列可以左右滑：把目前的分頁捲到看得到的位置
  var navOn = document.querySelector('.top nav a.on');
  if (navOn && navOn.parentNode && navOn.parentNode.scrollWidth > navOn.parentNode.clientWidth) navOn.parentNode.scrollLeft = Math.max(0, navOn.offsetLeft - 60);

  // 亮／暗模式：預設跟隨系統，按按鈕後記住自己的選擇
  var tb = document.getElementById('themeBtn');
  if (tb) tb.addEventListener('click', function () {
    var cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    var next = cur === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    // 這一頁有自己記住的亮暗（角色頁）：只暫時切換這次看的畫面，不改全站設定
    if (document.documentElement.hasAttribute('data-page-theme')) return;
    try { localStorage.setItem('theme', next); } catch (e) {}
  });

  // BGM：播放指令交給外殼頁（player.php）的浮動播放器，換頁音樂不會中斷
  (function () {
    function item(row) { try { return JSON.parse(row.getAttribute('data-bgm')); } catch (e) { return null; } }
    function all() { var box = document.querySelector('[data-bgm-list]'); return box ? [].slice.call(box.querySelectorAll('.bgm-row')) : []; }
    function send(msg) {
      if (window.parent === window) return false;
      msg.src = 'bgm'; window.parent.postMessage(msg, location.origin); return true;
    }
    function ack(btn, text) { var o = btn.innerHTML; btn.textContent = btn.classList.contains('ib') ? '✓' : text; setTimeout(function () { btn.innerHTML = o; }, 1200); }
    document.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('[data-bgm-act],[data-bgm-all]') : null;
      if (!a) return;
      e.preventDefault();
      var rows, list;
      if (a.getAttribute('data-bgm-act')) {
        var row = a.closest('.bgm-row'); rows = all(); list = rows.map(item).filter(Boolean);
        var one = item(row);
        if (a.getAttribute('data-bgm-act') === 'play') {
          if (!send({ action: 'play', list: list, index: Math.max(0, rows.indexOf(row)) }) && one) window.open('https://youtu.be/' + one.yt, '_blank', 'noopener');
        } else if (send({ action: 'queue', list: [one] })) ack(a, '✓ 已加入');
      } else {
        list = all().map(item).filter(Boolean);
        var mode = a.getAttribute('data-bgm-all');
        if (mode === 'queue') { if (send({ action: 'queue', list: list })) ack(a, '✓ 已加入'); }
        else send({ action: 'play', list: list, index: 0, shuffle: mode === 'shuffle' });
      }
    });
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data || e.data.src !== 'bgm-now') return;
      all().forEach(function (r) { var it = item(r); r.classList.toggle('now', !!(it && e.data.yt && it.yt === e.data.yt)); r.classList.toggle('now-playing', !!(it && e.data.yt && it.yt === e.data.yt && e.data.playing)); });
    });
  })();

  /* 類型多選：打勾後稍等一下（可以連續勾幾個）就送出篩選 */
  [].forEach.call(document.querySelectorAll('[data-kindsel]'), function (w) {
    var form = w.closest('form'), hid = w.querySelector('input[type=hidden]'), det = w.querySelector('details'), t = null;
    var cbs = [].slice.call(w.querySelectorAll('input[type=checkbox]')), allBtn = w.querySelector('[data-kindall]');
    function allOn() { return cbs.every(function (c) { return c.checked; }); }
    function sync() { allBtn.textContent = allOn() ? '取消全選' : '全選'; }
    function go() {
      var v = cbs.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
      hid.value = v.length === cbs.length ? '' : (v.length ? v.join(',') : 'none');   // 全打勾＝不篩選；全取消＝不顯示
      form.dataset.keepKind = '1';   // 明確改過類型：「全部」也要送出，才不會被頁面預設蓋掉
      form.submit();
    }
    var dirty = false;   // 勾選過但還沒套用；選完按「套用」，或點清單外面收起時才送出，不會一邊勾一邊重新整理
    w.addEventListener('change', function (e) { if (e.target.type !== 'checkbox') return; dirty = true; sync(); });
    allBtn.onclick = function () { var on = !allOn(); cbs.forEach(function (c) { c.checked = on; }); dirty = true; sync(); };
    w.querySelector('[data-kindgo]').onclick = function () { go(); };
    var defBtn = w.querySelector('[data-kinddef]');
    if (defBtn) defBtn.onclick = function () {   // admin.js 比 app.js 晚載入，要等按下去時才取 AdminKit
      var v = cbs.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
      var val = v.length === cbs.length ? '' : (v.length ? v.join(',') : 'none'), m = w.querySelector('[data-kindmsg]');
      if (!window.AdminKit) { m.textContent = '頁面還沒載入完，請重新整理'; return; }
      m.textContent = '儲存中…';
      window.AdminKit.post({ do: 'kind_default', kind: val, scope: defBtn.getAttribute('data-kinddef') }).then(function (r) { m.textContent = r && r.ok ? '已設為預設' : ((r && r.msg) || '失敗了'); }, function () { m.textContent = '失敗了'; });
    };
    document.addEventListener('click', function (e) { if (det.open && !w.contains(e.target)) { det.open = false; if (dirty) go(); } });
  });
  // 下拉選單（⚙ 顯示、更多篩選）：一次只開一個，點外面就收起
  var menus = [].slice.call(document.querySelectorAll('details.dropmenu'));
  menus.forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open) return;
      menus.forEach(function (o) { if (o !== d) o.open = false; });
      // 選單超出畫面右邊時改成靠右對齊
      var m = d.querySelector('.menu'); if (!m) return;
      m.classList.remove('alignr');
      if (m.getBoundingClientRect().right > document.documentElement.clientWidth - 8) m.classList.add('alignr');
    });
  });
  document.addEventListener('click', function (e) { menus.forEach(function (d) { if (d.open && !d.contains(e.target)) d.open = false; }); });
  // 篩選列：有套用的下拉選單加上強調框
  [].forEach.call(document.querySelectorAll('form.fbar select'), function (sel) {
    if (sel.closest('.cmulti')) return;
    if (sel.value !== '' && sel.value !== '0') sel.classList.add('fon');
  });
  // 篩選列：搜尋框按 ✕ 清空時直接重新篩選
  [].forEach.call(document.querySelectorAll('form.fbar input.fq'), function (q) {
    var init = q.value;
    q.addEventListener('search', function () { if (q.value === '' && init !== '') q.form.submit(); });
  });
  [].forEach.call(document.querySelectorAll('[data-autosubmit]'), function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  // 一般的摺疊區塊（data-remember）：記住開合；有 data-force 時（例如環境檢查有問題）一律先展開
  [].forEach.call(document.querySelectorAll('details[data-remember]'), function (d) {
    var key = 'fold_' + d.getAttribute('data-remember');
    if (!d.hasAttribute('data-force')) { try { var v = localStorage.getItem(key); if (v !== null) d.open = v === '1'; } catch (e) {} }
    d.addEventListener('toggle', function () { try { localStorage.setItem(key, d.open ? '1' : '0'); } catch (e) {} });
  });
  // 角色頁的圖片分類摺疊：記住每一類的開合
  [].forEach.call(document.querySelectorAll('details.kgroup'), function (d) {
    var key = 'kg_' + d.getAttribute('data-k');
    try { if (localStorage.getItem(key) === '0') d.open = false; } catch (e) {}
    d.addEventListener('toggle', function () { try { localStorage.setItem(key, d.open ? '1' : '0'); } catch (e) {} });
  });

  // 燈箱
  var tiles = [].slice.call(document.querySelectorAll('[data-lb]'));
  if (!tiles.length) return;
  var box = null, idx = 0;

  // 立繪差分的版本切換（角色頁）：按版本只顯示該版本的立繪；燈箱裡也能切換，會跳到同一個位置的差分
  var verBars = [].slice.call(document.querySelectorAll('[data-vertabs]'));
  function verTiles(bar) { return [].slice.call(bar.parentNode.querySelectorAll('.masonry [data-lb]')); }
  function setVer(bar, v) {
    [].forEach.call(bar.querySelectorAll('.vtab'), function (b) { b.classList.toggle('on', b.getAttribute('data-v') === v); });
    verTiles(bar).forEach(function (t) { t.classList.toggle('vhide', v !== '*' && (t.getAttribute('data-var') || '') !== v); });
  }
  verBars.forEach(function (bar) {
    bar.addEventListener('click', function (e) { var b = e.target.closest('.vtab'); if (b) setVer(bar, b.getAttribute('data-v')); });
    setVer(bar, bar.getAttribute('data-default') || '*');
  });
  // 燈箱用：這張圖所在的版本列，以及同一版本的圖
  function verInfo(t) {
    var v = t.getAttribute('data-var'); if (!v) return null;
    var g = t.closest('.kgroup'), bar = g && g.querySelector('[data-vertabs]'); if (!bar) return null;
    var all = verTiles(bar), names = [];
    all.forEach(function (x) { var n = x.getAttribute('data-var'); if (n && names.indexOf(n) < 0) names.push(n); });
    if (names.length < 2) return null;
    var same = all.filter(function (x) { return x.getAttribute('data-var') === v; });
    return { bar: bar, all: all, names: names, v: v, pos: same.indexOf(t) };
  }

  // 滾輪縮放（以游標為中心）、放大後拖曳平移、雙擊還原；觸控可雙指縮放
  var zoom = (function () {
    var img = null, s = 1, tx = 0, ty = 0, MAX = 8;
    var ptrs = {}, last = null;   // 目前按著的指標；上一次的雙指距離與中心
    function apply() {
      img.style.transform = s === 1 ? '' : 'translate(' + tx + 'px,' + ty + 'px) scale(' + s + ')';
      img.classList.toggle('zoomed', s > 1);
    }
    function center() {            // 圖片未變形時的中心點（transform-origin 在中心，平移會讓矩形中心位移，縮放不會）
      var r = img.getBoundingClientRect();
      return [r.left + r.width / 2 - tx, r.top + r.height / 2 - ty];
    }
    function zoomAt(mx, my, factor) {
      var ns = Math.min(MAX, Math.max(1, s * factor));
      if (ns === s) return;
      var c = center();
      tx = mx - c[0] - (mx - c[0] - tx) * ns / s;
      ty = my - c[1] - (my - c[1] - ty) * ns / s;
      s = ns;
      if (s === 1) { tx = 0; ty = 0; }
      apply();
    }
    function reset() { s = 1; tx = 0; ty = 0; ptrs = {}; last = null; if (img) apply(); }
    function attach(el) {
      img = el;
      // 滾輪／觸控板：滑鼠滾輪一格放大 1.2 倍；觸控板的雙指滑動、雙指捏合是很多個小量，照量連續縮放才順
      var host = img.parentNode || img;
      host.addEventListener('wheel', function (e) {
        if (e.target !== img && (host.hidden || !host.classList.contains('fs') || (e.target.closest && e.target.closest('.lb-cap')))) return;
        e.preventDefault();
        var dy = e.deltaMode === 1 ? e.deltaY * 33 : e.deltaY;
        var notch = e.deltaMode === 1 || (!e.ctrlKey && e.deltaX === 0 && Math.abs(dy) >= 50 && Math.abs(dy) % 1 === 0);
        var f = notch ? (dy < 0 ? 1.2 : 1 / 1.2) : Math.exp(-dy * (e.ctrlKey ? 0.012 : 0.004));
        zoomAt(e.clientX, e.clientY, f);
      }, { passive: false });
      img.addEventListener('dblclick', function (e) {
        e.preventDefault();
        if (s > 1) reset(); else zoomAt(e.clientX, e.clientY, 2.5);
      });
      img.addEventListener('pointerdown', function (e) {
        ptrs[e.pointerId] = [e.clientX, e.clientY];
        last = null;
        // 只有放大後拖曳平移、或觸控雙指縮放時才攔住指標；沒放大時用滑鼠拖，就是把圖片拖出去分享
        if (s > 1 || e.pointerType !== 'mouse') { try { img.setPointerCapture(e.pointerId); } catch (x) { /* 忽略 */ } }
      });
      img.addEventListener('dragstart', function (e) { if (s > 1) e.preventDefault(); });
      img.addEventListener('pointermove', function (e) {
        var p = ptrs[e.pointerId];
        if (!p) return;
        var keys = Object.keys(ptrs);
        if (keys.length === 2) {
          ptrs[e.pointerId] = [e.clientX, e.clientY];
          var a = ptrs[keys[0]], b = ptrs[keys[1]];
          var dist = Math.hypot(a[0] - b[0], a[1] - b[1]), mx = (a[0] + b[0]) / 2, my = (a[1] + b[1]) / 2;
          if (last && last.d > 0) { zoomAt(mx, my, dist / last.d); tx += mx - last.x; ty += my - last.y; apply(); }
          last = { d: dist, x: mx, y: my };
        } else if (keys.length === 1 && s > 1) {
          tx += e.clientX - p[0]; ty += e.clientY - p[1];
          ptrs[e.pointerId] = [e.clientX, e.clientY];
          apply();
        }
      });
      var up = function (e) { delete ptrs[e.pointerId]; last = null; };
      img.addEventListener('pointerup', up);
      img.addEventListener('pointercancel', up);
    }
    return { attach: attach, reset: reset };
  })();


  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text) e.textContent = text;
    return e;
  }
  function build() {
    box = el('div', 'lb');
    box.hidden = true;
    var img = el('img'), cap = el('div', 'lb-cap');
    img.draggable = true;   // 用瀏覽器原本的拖曳：放大檢視的圖就是原始檔（GIF 會動），拖到 Discord、桌面都是整個檔案
    var close = el('button', 'lb-btn lb-close', '×'), prev = el('button', 'lb-btn lb-prev', '‹'), next = el('button', 'lb-btn lb-next', '›');
    [close, prev, next].forEach(function (b) { b.type = 'button'; });
    close.onclick = hide;
    // 全螢幕時，滑鼠停 2 秒就把按鈕和說明藏起來，動一下再出現；點空白處可以馬上藏／叫出來
    var idleT = 0, quiet = null;
    function poke(e) {
      if (quiet && e && e.type === 'mousemove') {   // 剛用點的藏起來：滑鼠要明顯移動才再出現
        if (Math.abs(e.clientX - quiet.x) + Math.abs(e.clientY - quiet.y) < 40) return;
      }
      quiet = null;
      box.classList.add('act'); clearTimeout(idleT); idleT = setTimeout(function () { box.classList.remove('act'); }, 2000);
    }
    box.addEventListener('mousemove', poke);
    function zoneOf(x) { var w = box.clientWidth; return x < w / 3 ? 'l' : x > w * 2 / 3 ? 'r' : ''; }
    box.addEventListener('mousemove', function (e) {   // 游標提示：空白處的左右區塊顯示左右箭頭
      var z = box.classList.contains('fs') && e.target === box && tiles.length > 1 ? zoneOf(e.clientX) : '';
      if (box.getAttribute('data-zone') !== z) box.setAttribute('data-zone', z);
    });
    box.addEventListener('lb:hideui', function (ev) { clearTimeout(idleT); if (box.classList.contains('act')) { box.classList.remove('act'); quiet = ev.detail; } else poke(); });
    var onFs = function () {
      if (fsEl() === box) box.classList.remove('pfs');
      var on = fsEl() === box || box.classList.contains('pfs');
      box.classList.toggle('fs', on);
      var b = box.querySelector('.lbfs');
      if (b) { b.innerHTML = ICON[on ? 'fsx' : 'fs']; b.title = on ? '離開全螢幕（F）' : '全螢幕（F）'; }
      if (on) poke();
    };
    document.addEventListener('fullscreenchange', onFs);
    document.addEventListener('webkitfullscreenchange', onFs);
    box.addEventListener('lb:pfs', onFs);
    prev.onclick = function (e) { e.stopPropagation(); go(-1); };
    next.onclick = function (e) { e.stopPropagation(); go(1); };
    box.onclick = function (e) {
      if (e.target !== box) return;
      if (box.classList.contains('fs') && !box.classList.contains('editing')) {
        // 全螢幕：左邊三分之一上一張、右邊三分之一下一張，中間藏／叫出資訊
        var z = zoneOf(e.clientX);
        if (z && tiles.length > 1) go(z === 'l' ? -1 : 1);
        else box.dispatchEvent(new CustomEvent('lb:hideui', { detail: { x: e.clientX, y: e.clientY } }));
      } else hide();
    };
    box.appendChild(img); box.appendChild(cap); box.appendChild(close); box.appendChild(prev); box.appendChild(next);
    zoom.attach(img);   // 要等圖片放進 box 之後，全螢幕時在空白處滾動也能縮放
    // 全螢幕時點一下圖片也能藏／叫出資訊；拖曳過、或其實是雙擊放大時不算
    var downAt = null, clickT = 0;
    img.addEventListener('pointerdown', function (e) { downAt = [e.clientX, e.clientY]; });
    img.addEventListener('click', function (e) {
      if (!box.classList.contains('fs') || box.classList.contains('editing')) return;
      if (downAt && Math.abs(e.clientX - downAt[0]) + Math.abs(e.clientY - downAt[1]) > 6) return;
      var d = { x: e.clientX, y: e.clientY };
      clearTimeout(clickT);
      clickT = setTimeout(function () { box.dispatchEvent(new CustomEvent('lb:hideui', { detail: d })); }, 260);
    });
    img.addEventListener('dblclick', function () { clearTimeout(clickT); });
    document.body.appendChild(box);
    document.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target && e.target.tagName) || '');
      if (e.key === 'Escape') { if (box.classList.contains('pfs')) pseudoFs(false); else hide(); }
      else if (!typing && e.key === 'ArrowLeft') go(-1);
      else if (!typing && e.key === 'ArrowRight') go(1);
      else if (!typing && (e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); toggleFs(); }
    });
  }
  function show(i) {
    if (!box) build();
    idx = (i + tiles.length) % tiles.length;
    var d = JSON.parse(tiles[idx].getAttribute('data-lb'));
    box.classList.remove('editing');
    zoom.reset();
    var lbImg = box.querySelector('img');
    var cap = box.querySelector('.lb-cap');
    cap.textContent = '';
    // 第一列：標題・類型・尺寸・NSFW
    var r1 = el('div', 'lb-r1');
    if (d.title) r1.appendChild(el('span', 't', d.title));
    if (d.kind) r1.appendChild(el('span', 'kd', '（' + d.kind + '）'));
    cap.appendChild(r1);
    var vi = verInfo(tiles[idx]);
    if (vi) {
      var vr = el('div', 'lb-vers');
      vi.names.forEach(function (n) {
        var named = !/^@\d+$/.test(n), first = vi.all.filter(function (x) { return x.getAttribute('data-var') === n; })[0];
        var b = el('button', 'vtab' + (n === vi.v ? ' on' : '') + (named ? '' : ' noname')); b.type = 'button';
        var th = first && first.querySelector('img'); if (th) { var im = el('img'); im.src = th.src; im.alt = ''; b.appendChild(im); }
        if (named) b.appendChild(el('span', '', n)); else b.setAttribute('aria-label', '切換版本');
        b.onclick = function (e) {
          e.stopPropagation();
          if (n === vi.v) return;
          var list = vi.all.filter(function (x) { return x.getAttribute('data-var') === n; });
          var t = list[Math.min(Math.max(vi.pos, 0), list.length - 1)];
          if (vi.bar.querySelector('.vtab.on[data-v="*"]') === null) setVer(vi.bar, n);   // 頁面上沒選「全部」時，一起切到新版本
          show(tiles.indexOf(t));
        };
        vr.appendChild(b);
      });
      cap.appendChild(vr);
    }
    // 圖片實際像素尺寸：載入完成後用圖片自己的大小填入（外部連結的圖也讀得到）
    var sz = el('span', 'sz');
    r1.appendChild(sz);
    if (d.nsfw) r1.appendChild(el('span', 'nsfw-badge', 'NSFW'));
    var showSize = function () { sz.textContent = lbImg.naturalWidth ? lbImg.naturalWidth + '×' + lbImg.naturalHeight : ''; };
    lbImg.onload = showSize;
    lbImg.src = d.full;
    if (lbImg.complete) showSize();
    // 標籤列：角色・作者・劇本／活動
    var r2 = el('div', 'lb-r2');
    (d.chars || []).forEach(function (c) {
      var a = el('a', '', c.name);
      a.href = APP.base + 'character.php?id=' + c.id;
      r2.appendChild(a);
    });
    String(d.author || '').split('、').filter(Boolean).forEach(function (name) {   // 多位作者各自一個連結
      var au = el('a', 'au-tag', '✎ ' + name);
      au.href = APP.base + 'gallery.php?au=' + encodeURIComponent(name);
      r2.appendChild(au);
    });
    (d.sc || []).forEach(function (s) {
      var a = el('a', 'sc-tag', '# ' + s.name);
      a.href = APP.base + 'scenario.php?id=' + s.id;
      r2.appendChild(a);
    });
    if (r2.childNodes.length) cap.appendChild(r2);
    var tail = el('div', 'lb-tools');
    function tool(cls, label, icon) { var a = el('a', 'lbt ' + cls); a.title = label; a.setAttribute('aria-label', label); a.innerHTML = ICON[icon]; tail.appendChild(a); return a; }
    var fsOn = box.classList.contains('fs');
    var fb = tool('lbfs', fsOn ? '離開全螢幕（F）' : '全螢幕（F）', fsOn ? 'fsx' : 'fs'); fb.href = '#';
    fb.onclick = function (e) { e.preventDefault(); e.stopPropagation(); toggleFs(); };
    var o = tool('', '開啟原圖（新分頁）', 'full'); o.href = d.full; o.target = '_blank'; o.rel = 'noopener';
    // 下載原檔：拖曳被擋住時（例如對方程式用系統管理員身分執行），先下載再從資料夾拖過去最穩
    var dl = tool('', '下載原檔', 'download'); dl.href = d.full;
    var ext = ((String(d.full).split(/[?#]/)[0].match(/\.([a-z0-9]+)$/i) || [])[1] || '').toLowerCase();
    dl.setAttribute('download', String(d.title || 'image').replace(/[\\/:*?"<>|]+/g, '_') + (ext ? '.' + ext : ''));
    if (d.source) { var s = tool('', '來源網頁', 'link'); s.href = d.source; s.target = '_blank'; s.rel = 'noopener noreferrer'; }
    if (APP.admin && d.id) { var ed = tool('', '完整編輯頁', 'sliders'); ed.href = APP.base + 'admin/image.php?id=' + d.id; }
    cap.appendChild(tail);
    var multi = tiles.length > 1;
    box.querySelector('.lb-prev').hidden = !multi;
    box.querySelector('.lb-next').hidden = !multi;
    box.hidden = false;
    document.body.style.overflow = 'hidden';
    // 讓快速編輯（quick.js）在說明文字下面加上編輯區
    document.dispatchEvent(new CustomEvent('lb:show', { detail: { tile: tiles[idx], data: d, cap: cap, box: box } }));
  }
  function fsEl() { return document.fullscreenElement || document.webkitFullscreenElement || null; }
  // 瀏覽器不肯進全螢幕時（例如被擋），退而求其次：鋪滿整個視窗、黑底、說明自動藏
  function pseudoFs(on) { box.classList.toggle('pfs', on); box.dispatchEvent(new Event('lb:pfs')); }
  function toggleFs() {
    if (!box) return;
    if (box.classList.contains('pfs')) { pseudoFs(false); return; }
    if (fsEl()) { (document.exitFullscreen || document.webkitExitFullscreen).call(document); return; }
    var r = box.requestFullscreen || box.webkitRequestFullscreen;
    if (!r) { pseudoFs(true); return; }
    try { var pr = r.call(box); if (pr && pr.catch) pr.catch(function () { pseudoFs(true); }); } catch (e) { pseudoFs(true); return; }
    // 有些內嵌瀏覽器既不成功也不失敗，1 秒內沒進去就改用鋪滿視窗
    setTimeout(function () { if (!fsEl() && !box.hidden && !box.classList.contains('pfs')) pseudoFs(true); }, 1000);
  }
  function hide() { if (fsEl() === box || box.classList.contains('pfs')) toggleFs(); box.hidden = true; document.body.style.overflow = ''; zoom.reset(); }
  function go(n) {
    // 版本切換隱藏起來的圖不在左右切換的範圍內
    for (var k = 1; k <= tiles.length; k++) {
      var j = ((idx + n * k) % tiles.length + tiles.length) % tiles.length;
      if (!tiles[j].classList.contains('vhide') || j === idx) { show(j); return; }
    }
  }

  tiles.forEach(function (t) {
    t.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      show(tiles.indexOf(t));
    });
  });

  // 提供給快速編輯使用
  window.Lightbox = {
    refresh: function () { show(idx); },
    removeCurrent: function () {
      var t = tiles[idx];
      tiles.splice(idx, 1);
      if (t && t.parentNode) t.parentNode.removeChild(t);
      if (!tiles.length) { hide(); return; }
      show(Math.min(idx, tiles.length - 1));
    }
  };
})();

/* 載入比較久的頁面（重複圖片要逐張比對）：一點下去就先顯示「處理中」，避免以為按鈕沒反應 */
(function () {
  var SLOW = 'duplicates.php';
  var bar = null;
  function busy(msg) {
    if (bar) return;
    bar = document.createElement('div');
    bar.className = 'busybar';
    bar.setAttribute('role', 'status');
    bar.innerHTML = '<i></i><span></span>';
    bar.lastChild.textContent = msg;
    document.body.appendChild(bar);
    document.documentElement.classList.add('is-busy');
  }
  function clear() {
    if (bar) { bar.remove(); bar = null; }
    document.documentElement.classList.remove('is-busy');
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || (a.target && a.target !== '_self')) return;
    if (a.href.indexOf(SLOW) < 0 || a.href.indexOf('#') >= 0 && a.pathname === location.pathname && !a.search) return;
    busy('正在比對重複圖片，請稍候…');
  });
  // 重複圖片頁上的篩選（嚴格度、已標示不是重複）
  document.addEventListener('submit', function (e) {
    if (location.pathname.indexOf(SLOW) >= 0 && !e.defaultPrevented) busy('正在重新比對，請稍候…');
  });
  document.addEventListener('change', function (e) {
    if (location.pathname.indexOf(SLOW) >= 0 && e.target && e.target.matches && e.target.matches('[data-autosubmit]')) busy('正在重新比對，請稍候…');
  });
  window.addEventListener('pageshow', clear);   // 按「上一頁」回來時不要卡著
})();

/* 日期欄：改成可以直接打字的格式（YYYY-MM-DD）。打完 4 位數年份會自動接「-」並跳到月份，月份、日期同理；旁邊的小按鈕可以開日曆選 */
(function () {
  function fmt(digits, keepTail) {
    var y = digits.slice(0, 4), m = digits.slice(4, 6), d = digits.slice(6, 8), out = y;
    if (digits.length > 4 || (keepTail && digits.length === 4)) out += '-' + m;
    if (digits.length > 6 || (keepTail && digits.length === 6)) out += '-' + d;
    return out;
  }
  function enhance(inp) {
    if (inp.getAttribute('data-df')) return;
    inp.setAttribute('data-df', '1');
    var val = inp.value;
    inp.type = 'text'; inp.value = val; inp.removeAttribute('min'); inp.removeAttribute('max');
    inp.maxLength = 10; inp.placeholder = 'YYYY-MM-DD'; inp.setAttribute('inputmode', 'numeric'); inp.autocomplete = 'off';
    if (!inp.style.width && !inp.className) inp.style.width = '9.5em';
    inp.addEventListener('input', function (e) {
      var del = e.inputType && e.inputType.indexOf('delete') === 0;
      var digits = inp.value.replace(/\D/g, '').slice(0, 8);
      inp.value = fmt(digits, !del);
    });
    var pick = document.createElement('input');
    pick.type = 'date'; pick.setAttribute('data-df', 'pick'); pick.tabIndex = -1; pick.setAttribute('aria-hidden', 'true');
    pick.style.cssText = 'position:absolute;width:0;height:0;opacity:0;pointer-events:none;border:0;padding:0';
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'dfbtn'; btn.title = '用日曆選'; btn.setAttribute('aria-label', '用日曆選日期');
    btn.innerHTML = '<svg class="ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>';
    btn.addEventListener('click', function () {
      pick.value = /^\d{4}-\d{2}-\d{2}$/.test(inp.value) ? inp.value : '';
      try { pick.showPicker(); } catch (e) { pick.focus(); pick.click(); }
    });
    pick.addEventListener('change', function () {
      inp.value = pick.value;
      inp.dispatchEvent(new Event('change', { bubbles: true }));
    });
    inp.after(btn); btn.after(pick);
  }
  function scan(root) { [].forEach.call((root || document).querySelectorAll('input[type=date]:not([data-df])'), enhance); }
  scan();
  new MutationObserver(function (ms) {
    ms.forEach(function (m) { [].forEach.call(m.addedNodes, function (n) { if (n.nodeType === 1) { if (n.matches && n.matches('input[type=date]')) enhance(n); else scan(n); } }); });
  }).observe(document.documentElement, { childList: true, subtree: true });
})();

/* 頂端導覽列（與 .tabs 分頁列）：電腦版用滑鼠按住左右拖動，滾輪也可左右捲；拖動後不會誤點到連結 */
(function () {
  function setup(el) {
    var down = false, moved = false, sx = 0, sl = 0;
    el.addEventListener('mousedown', function (e) {
      if (e.button !== 0 || el.scrollWidth <= el.clientWidth) return;
      down = true; moved = false; sx = e.clientX; sl = el.scrollLeft;
    });
    window.addEventListener('mousemove', function (e) {
      if (!down) return;
      var dx = e.clientX - sx;
      if (!moved && Math.abs(dx) > 4) { moved = true; el.style.cursor = 'grabbing'; }
      if (moved) { el.scrollLeft = sl - dx; e.preventDefault(); }
    });
    window.addEventListener('mouseup', function () { down = false; el.style.cursor = ''; });
    el.addEventListener('click', function (e) { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, true);
    el.addEventListener('dragstart', function (e) { e.preventDefault(); });   // 不讓連結被當成「拖出網址」
    el.addEventListener('wheel', function (e) {
      if (el.scrollWidth <= el.clientWidth || Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
      el.scrollLeft += e.deltaY; e.preventDefault();
    }, { passive: false });
  }
  document.querySelectorAll('.top nav:not(.navr), .tabs').forEach(setup);
})();
