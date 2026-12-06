/* 背景圖層管理：角色頁、故事頁、後台總覽（全站背景）共用。
   背景可以疊很多層，每層各自有明顯程度、位置、縮放、填滿／完整、霧面；在右下角的面板排順序、選一層來調整，按儲存才寫入。
   用法：BgLayers({ title, sel: '.cbg', cls: 'cbg', layers: [{id,url,thumb,ar,op,x,y,z,fit,bl,pm}], kinds: {bg:'背景',...}, defaults: {op,fit}, save: function (list) { return Promise<{ok,msg}>; } }) */
(function () {
  'use strict';
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function post(data) {
    var fd = new FormData(); for (var k in data) fd.append(k, data[k]); fd.append('csrf', APP.csrf);
    return fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  var MAX = 12;

  window.BgLayers = function (cfg) {
    if (document.querySelector('.bgadj')) return;
    var K = 1.6;
    var olds = [].slice.call(document.querySelectorAll(cfg.sel));
    var anchor = olds.length ? olds[0] : null, host = anchor ? anchor.parentNode : document.body;
    var def = cfg.defaults || { op: 20, fit: 'cover' };
    var L = [], sel = -1, drag = null;   // L：由下到上；每項 { v:{id,op,x,y,z,fit,bl,pm}, url, thumb, ar, nsfw, node }
    var pn = el('div', 'bgadj bglp'), sync = [];

    function drawn(n, ar, fit, z) {
      var C = [n.clientWidth, n.clientHeight];
      var W = fit === 'cover' ? Math.max(C[0] * z, C[1] * z * ar) : Math.min(C[0] * z, C[1] * z * ar);
      return { C: C, I: [W, W / ar] };
    }
    function paint(o) {
      var v = o.v, n = o.node, ar = o.ar, z = v.z / 100, mm = v.fit === 'cover' ? 'max' : 'min';
      n.style.opacity = v.op / 100;
      if (ar) {
        var W = mm + '(calc(100vw * ' + z + '), calc(100vh * ' + (z * ar).toFixed(4) + '))';
        var H = mm + '(calc(100vw * ' + (z / ar).toFixed(4) + '), calc(100vh * ' + z + '))';
        n.style.backgroundPosition = 'calc(50% + ' + ((v.x - 50) / 100) + ' * (' + W + ' + 100vw)) calc(50% + ' + ((v.y - 50) / 100) + ' * (' + H + ' + 100vh))';
        n.style.backgroundSize = mm + '(calc(100% * ' + z + '), calc(100vh * ' + (z * ar).toFixed(4) + ')) auto';
      } else { n.style.backgroundPosition = v.x + '% ' + v.y + '%'; n.style.backgroundSize = v.fit; }
      n.classList.toggle('contain', v.fit === 'contain');
      var bl = Math.round(v.bl);
      if (!o.nsfw) { n.style.filter = bl ? 'blur(' + bl + 'px)' : ''; n.style.transform = bl ? 'scale(' + (1 + bl * 0.006).toFixed(3) + ')' : ''; }
    }
    // 舊資料的位置換算成新算法（畫面保持不動）
    function convert(o) {
      var v = o.v; if (v.pm === 2) return;
      if (o.ar) {
        var d0 = drawn(o.node, o.ar, v.fit, v.z / 100);
        var conv = function (p, i) {
          var C = d0.C[i], I = d0.I[i], off;
          if (v.pm === 1 && v.fit === 'contain') off = (C - I) / 2 + (p - 50) * K / 100 * C; else off = (C - I) * p / 100;
          return Math.max(0, Math.min(100, Math.round((50 + 100 * (off - (C - I) / 2) / (I + C)) * 100) / 100));
        };
        v.x = conv(v.x, 0); v.y = conv(v.y, 1); v.pm = 2;
      }
    }
    function mk(o) {   // 建立圖層的元素；插在原本的位置，後面的蓋在前面上
      var n = el('div', cfg.cls); n.setAttribute('aria-hidden', 'true'); n.setAttribute('data-ar', o.ar || 0);
      n.style.backgroundImage = 'url("' + o.url.replace(/"/g, '%22') + '")';
      if (o.nsfw) n.classList.add('nsfw');
      o.node = n; return n;
    }
    function loadAr(o) {
      if (o.ar) return;
      var im = new Image(); im.onload = function () { if (im.naturalHeight) { o.ar = im.naturalWidth / im.naturalHeight; o.node.setAttribute('data-ar', o.ar); if (o.v.pm !== 2) convert(o); paint(o); } };
      im.src = o.url;
    }
    // 先記下插入點，再把原本的圖層元素拿掉，改成我們自己控制的
    var marker = el('span'); marker.hidden = true;
    host.insertBefore(marker, anchor || null);
    olds.forEach(function (n) { n.parentNode && n.parentNode.removeChild(n); });
    (cfg.layers || []).forEach(function (a) {
      var o = { v: { id: +a.id, op: +a.op, x: +a.x, y: +a.y, z: +a.z || 100, fit: a.fit === 'contain' ? 'contain' : 'cover', bl: +a.bl || 0, pm: a.pm === undefined ? 2 : +a.pm }, url: a.url, thumb: a.thumb || a.url, ar: +a.ar || 0, nsfw: !!(cfg.nsfwBlur && a.nsfw) };
      mk(o); L.push(o); host.insertBefore(o.node, marker);
    });
    L.forEach(function (o) { convert(o); paint(o); loadAr(o); });

    function order() { L.forEach(function (o) { host.insertBefore(o.node, marker); }); }
    function cur() { return L[sel] || null; }

    // ---------- 面板 ----------
    var hd = el('div', 'bgadj-h'); hd.appendChild(el('h3', '', cfg.title || '調整背景'));
    pn.appendChild(hd);
    var addBtn = el('button', 'btn sm', '＋ 加一層背景'); addBtn.type = 'button';
    addBtn.onclick = function () { if (L.length >= MAX) { msg.textContent = '最多 ' + MAX + ' 層'; return; } openPick(); };
    pn.appendChild(addBtn);
    var list = el('div', 'bgl-list'); pn.appendChild(list);
    var ctl = el('div', 'bgl-ctl'); pn.appendChild(ctl);

    function slider(label, key, min, max, unit) {
      var l = el('label'), t = el('span', '', label), out = el('b');
      var num = el('input'); num.type = 'number'; num.className = 'bgnum'; num.min = min; num.max = max; num.step = (key === 'x' || key === 'y') ? '0.1' : '1';
      var fmt = function (n) { return (key === 'x' || key === 'y') ? String(Math.round(n * 10) / 10) : String(Math.round(n)); };
      out.appendChild(num); out.appendChild(el('i', '', unit)); t.appendChild(out);
      var r = el('input'); r.type = 'range'; r.min = min; r.max = max; r.step = 'any';
      function set(n) { var o = cur(); if (!o) return; o.v[key] = n; paint(o); }
      r.oninput = function () { num.value = fmt(+r.value); set(+r.value); };
      num.oninput = function () { var n = parseFloat(num.value); if (isNaN(n)) return; n = Math.max(min, Math.min(max, n)); r.value = n; set(n); };
      num.onchange = function () { var o = cur(); if (o) num.value = fmt(o.v[key]); };
      sync.push(function () { var o = cur(); if (!o) return; r.value = o.v[key]; num.value = fmt(o.v[key]); });
      l.appendChild(t); l.appendChild(r); ctl.appendChild(l);
    }
    slider('明顯程度（越大越清楚）', 'op', 3, 100, '%');
    slider('水平位置（左 ↔ 右）', 'x', 0, 100, '%');
    slider('垂直位置（上 ↔ 下）', 'y', 0, 100, '%');
    slider('縮放', 'z', 10, 1000, '%');
    slider('霧面（模糊）', 'bl', 0, 30, 'px');
    var fr = el('div', 'fitrow');
    [['cover', '填滿'], ['contain', '完整顯示']].forEach(function (op) {
      var b = el('button', 'chip', op[1]); b.type = 'button';
      b.onclick = function () { var o = cur(); if (!o) return; o.v.fit = op[0]; syncAll(); paint(o); };
      fr.appendChild(b);
    });
    ctl.appendChild(fr);
    ctl.appendChild(el('div', 'dim', '選好一層後，也可以直接在畫面上拖曳它、用滾輪縮放'));
    var reset = el('button', 'btn ghost sm', '這層回到預設'); reset.type = 'button';
    reset.onclick = function () { var o = cur(); if (!o) return; var v = o.v; v.op = def.op; v.x = 50; v.y = 50; v.z = 100; v.fit = def.fit; v.bl = 0; syncAll(); paint(o); };
    ctl.appendChild(reset);

    var msg = el('div', 'dim'), act = el('div', 'actions');
    var save = el('button', 'btn primary sm', '儲存'); save.type = 'button';
    var cancel = el('button', 'btn ghost sm', '取消'); cancel.type = 'button';
    var fold = el('button', 'btn ghost sm bgfold', '收合'); fold.type = 'button';
    fold.onclick = function () { var c = pn.classList.toggle('folded'); fold.textContent = c ? '展開' : '收合'; };
    act.appendChild(save); act.appendChild(cancel); act.appendChild(fold);
    pn.appendChild(act); pn.appendChild(msg);

    function syncAll() {
      sync.forEach(function (f) { f(); });
      var o = cur();
      [].forEach.call(fr.querySelectorAll('.chip'), function (x, i) { x.classList.toggle('on', !!o && (i === 0) === (o.v.fit === 'cover')); });
      ctl.hidden = !o;
      cover.hidden = !o;
    }
    function renderList() {
      list.innerHTML = '';
      if (!L.length) list.appendChild(el('div', 'dim', '還沒有背景。按下面的按鈕加一層。'));
      else list.appendChild(el('div', 'dim bgl-note', '點一層開始調整（再點一次取消選取）；拖曳可以換順序；由上到下＝由前到後'));
      for (var i = L.length - 1; i >= 0; i--) (function (i) {
        var o = L[i], row = el('div', 'stk-row' + (i === sel ? ' on' : '')); row.draggable = true;
        var im = el('img'); im.src = o.thumb; im.alt = ''; row.appendChild(im);
        row.appendChild(el('span', 'stk-nm', '第 ' + (i + 1) + ' 層' + (i === L.length - 1 && L.length > 1 ? '（最上面）' : '')));
        var x = el('button', 'btn ghost sm', '✕'); x.type = 'button'; x.title = '移除這層';
        x.onclick = function (e) { e.stopPropagation(); o.node.remove(); L.splice(i, 1); if (sel === i) sel = -1; else if (sel > i) sel--; renderList(); syncAll(); };
        row.appendChild(x);
        row.onclick = function () { sel = (sel === i ? -1 : i); renderList(); syncAll(); };
        row.addEventListener('dragstart', function (e) { drag = i; try { e.dataTransfer.setData('text/plain', 'bgl'); } catch (er) {} e.dataTransfer.effectAllowed = 'move'; setTimeout(function () { row.classList.add('moving'); }, 0); });
        row.addEventListener('dragover', function (e) { if (drag === null) return; e.preventDefault(); });
        row.addEventListener('drop', function (e) {
          if (drag === null) return; e.preventDefault();
          var from = drag, to = i; drag = null; if (from === to) return;
          var m = L.splice(from, 1)[0]; L.splice(to, 0, m);
          if (sel === from) sel = to; else if (from < sel && to >= sel) sel--; else if (from > sel && to <= sel) sel++;
          order(); renderList(); syncAll();
        });
        row.addEventListener('dragend', function () { drag = null; row.classList.remove('moving'); });
        list.appendChild(row);
      })(i);
    }

    // ---------- 拖曳移動、滾輪縮放（只動選到的那層） ----------
    var cover = el('div', 'bgdrag'); cover.hidden = true;
    var dg = null;
    cover.addEventListener('pointerdown', function (e) { var o = cur(); if (!o) return; e.preventDefault(); dg = { x: e.clientX, y: e.clientY, vx: o.v.x, vy: o.v.y }; cover.setPointerCapture(e.pointerId); cover.classList.add('on'); });
    cover.addEventListener('pointermove', function (e) {
      var o = cur(); if (!dg || !o) return;
      var dx = e.clientX - dg.x, dy = e.clientY - dg.y;
      function lim(n) { return Math.max(0, Math.min(100, Math.round(n * 100) / 100)); }
      if (o.ar) { var d = drawn(o.node, o.ar, o.v.fit, o.v.z / 100); o.v.x = lim(dg.vx + dx / (d.I[0] + d.C[0]) * 100); o.v.y = lim(dg.vy + dy / (d.I[1] + d.C[1]) * 100); }
      else { o.v.x = lim(dg.vx - dx / o.node.clientWidth * 100); o.v.y = lim(dg.vy - dy / o.node.clientHeight * 100); }
      syncAll(); paint(o);
    });
    function up() { dg = null; cover.classList.remove('on'); }
    cover.addEventListener('pointerup', up); cover.addEventListener('pointercancel', up);
    cover.addEventListener('wheel', function (e) {
      var o = cur(); if (!o) return; e.preventDefault();
      o.v.z = Math.max(10, Math.min(1000, Math.round(o.v.z * (e.deltaY < 0 ? 1.1 : 1 / 1.1)))); syncAll(); paint(o);
    }, { passive: false });

    function close(keep) {
      if (pn.parentNode) pn.parentNode.removeChild(pn); if (cover.parentNode) cover.parentNode.removeChild(cover);
      if (marker.parentNode) marker.parentNode.removeChild(marker);
      if (!keep) { L.forEach(function (o) { o.node.remove(); }); olds.forEach(function (n) { host.appendChild(n); }); }
    }
    cancel.onclick = function () { close(false); if (window.updateGlowAuto) window.updateGlowAuto(); };
    save.onclick = function () {
      msg.textContent = '儲存中…';
      var out = L.map(function (o) { var v = o.v; return { id: v.id, op: Math.round(v.op), x: Math.round(v.x * 100) / 100, y: Math.round(v.y * 100) / 100, z: Math.round(v.z), fit: v.fit, bl: Math.round(v.bl), pm: 2 }; });
      cfg.save(out).then(function (r) {
        if (!r || !r.ok) { msg.textContent = (r && r.msg) || '儲存失敗'; return; }
        close(true);
        if (cfg.saved) cfg.saved(L.map(function (o, i) { var q = out[i]; q.url = o.url; q.thumb = o.thumb; q.ar = o.ar; q.nsfw = o.nsfw; return q; }));
        if (window.updateGlowAuto) window.updateGlowAuto();   // 文字光暈依新的背景重新計算
      }, function () { msg.textContent = '儲存失敗'; });
    };

    // ---------- 挑圖片 ----------
    function openPick() {
      var modal = el('div', 'qmodal'), box = el('div', 'qbox');
      box.appendChild(el('h3', '', '選一張圖當背景'));
      var m2 = el('div', 'dim', '載入中…'); box.appendChild(m2);
      var kinds = cfg.kinds || { bg: '背景' }, curK = 'bg', cache = {}, NAMES = {};
      if (cfg.cid) { var k2 = { __own: cfg.cname || '這位角色' }; for (var q in kinds) k2[q] = kinds[q]; kinds = k2; }   // 角色頁：最前面多一個「角色自己的圖」分頁
      var kk = Object.keys(kinds);
      var kbar = el('div', 'vertabs pk-tabs');
      var rk = function (k) { return k === '__own' ? 0 : k === 'bg' ? 1 : 2; };
      kk.sort(function (a, b) { return rk(a) - rk(b); });
      var tabs = {};
      function setK(k) { curK = k; who.hidden = (k === '__own'); kk.forEach(function (x) { tabs[x].classList.toggle('on', x === k); }); }
      kk.forEach(function (k) {
        var b = el('button', 'vtab sm' + (k === curK ? ' on' : ''), kinds[k]); b.type = 'button'; tabs[k] = b;
        b.onclick = function () { setK(k); load(); };
        kbar.appendChild(b);
      });
      box.appendChild(kbar);
      var who = el('select'); who.setAttribute('aria-label', '用角色篩選'); box.appendChild(who);
      var grid = el('div', 'pgrid'), sc = el('div', 'pscroll'); sc.appendChild(grid); box.appendChild(sc);
      function draw() {
        var list = cache[curK] || [], v = who.value;
        grid.innerHTML = '';
        var shown = list.filter(function (m) { return v === '' ? true : v === 'none' ? !m.cids.length : m.cids.indexOf(+v) > -1; });
        if (cfg.cid) shown = shown.filter(function (m) { return m.cids.indexOf(cfg.cid) > -1; }).concat(shown.filter(function (m) { return m.cids.indexOf(cfg.cid) < 0; }));   // 這位角色自己的圖排最前面
        if (!shown.length) grid.appendChild(el('div', 'dim pempty', '沒有圖片'));
        shown.forEach(function (m) {
          var b = el('button', 'pcell' + (m.nsfw ? ' nsfw' : '')); b.type = 'button'; b.title = m.title;
          var i = el('img'); i.src = m.thumb; i.alt = ''; i.loading = 'lazy'; b.appendChild(i);
          if (curK === '__own' && m._k) b.appendChild(el('span', '', m._k)); else if (m.who) b.appendChild(el('span', '', m.who));
          b.onclick = function () { add(m); closeM(); };
          grid.appendChild(b);
        });
      }
      function fillWho() {
        var list = cache[curK] || [], cnt = {}, none = 0;
        list.forEach(function (m) { if (!m.cids.length) none++; else m.cids.forEach(function (id) { cnt[id] = (cnt[id] || 0) + 1; }); });
        var ids = Object.keys(cnt).sort(function (a, b) { return cnt[b] - cnt[a]; });
        who.innerHTML = '<option value="">全部（' + list.length + '）</option>' + (none ? '<option value="none">沒標角色（' + none + '）</option>' : '')
          + ids.map(function (id) { return '<option value="' + id + '">' + String(NAMES[id] || ('#' + id)).replace(/[<&]/g, '') + '（' + cnt[id] + '）</option>'; }).join('');
      }
      who.onchange = draw;
      function load() {
        if (cache[curK]) { if (curK !== '__own') fillWho(); draw(); m2.textContent = '點一張就加成新的一層。'; return; }
        m2.textContent = '載入中…'; grid.innerHTML = '';
        post({ do: 'img_list', kind: curK }).then(function (r) {
          if (!r.ok) { m2.textContent = r.msg || '載入失敗'; return; }
          cache[curK] = r.imgs; NAMES = r.names || NAMES; m2.textContent = '點一張就加成新的一層。'; fillWho();
          draw();
        }, function () { m2.textContent = '載入失敗'; });
      }
      var up = el('label', 'btn sm', '上傳新的背景圖…'), inp = el('input'); inp.type = 'file'; inp.accept = 'image/*'; inp.hidden = true; up.appendChild(inp);
      inp.onchange = function () {
        if (!inp.files || !inp.files[0]) return;
        m2.textContent = '上傳中…';
        var fd = new FormData(); fd.append('do', 'upload'); fd.append('kind', 'bg'); fd.append('file', inp.files[0]); fd.append('csrf', APP.csrf);
        fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
          if (!r.ok || !r.id) { m2.textContent = r.msg || '上傳失敗'; return; }
          return post({ do: 'img_list', kind: 'bg' }).then(function (l) {
            var f = (l.imgs || []).filter(function (m) { return m.id === r.id; })[0];
            if (f) { add(f); closeM(); } else m2.textContent = '已上傳，但找不到這張圖，請重新開啟再選。';
          });
        }, function () { m2.textContent = '上傳失敗'; });
      };
      var acts = el('div', 'actions'), cl = el('button', 'btn ghost sm', '取消'); cl.type = 'button'; cl.onclick = closeM;
      acts.appendChild(up); acts.appendChild(cl); box.appendChild(acts);
      function closeM() { modal.remove(); document.body.style.overflow = ''; }
      modal.addEventListener('mousedown', function (e) { if (e.target === modal) closeM(); });
      modal.appendChild(box); document.body.appendChild(modal);
      // 角色頁：先把各分類載進來，湊成「角色自己的圖」（背景分類排前面）；他有圖就先顯示這一頁，沒有就從「背景」開始
      if (!cfg.cid) { setK(kk[0]); load(); }
      else {
        var real = kk.filter(function (k) { return k !== '__own'; });
        Promise.all(real.map(function (k) { return post({ do: 'img_list', kind: k }).then(function (r) { return { k: k, r: r }; }); })).then(function (all) {
          var mine = [];
          all.forEach(function (x) { if (!x.r.ok) return; cache[x.k] = x.r.imgs; NAMES = x.r.names || NAMES; });
          real.slice().sort(function (a, b) { return (a === 'bg' ? 0 : 1) - (b === 'bg' ? 0 : 1); }).forEach(function (k) {
            (cache[k] || []).forEach(function (m) { if (m.cids.indexOf(cfg.cid) > -1) { m._k = kinds[k]; mine.push(m); } });
          });
          cache.__own = mine; tabs.__own.textContent = kinds.__own + ' ' + mine.length;
          setK(mine.length ? '__own' : 'bg'); load();
        }, function () { m2.textContent = '載入失敗'; });
      }
    }
    function add(m) {
      var o = { v: { id: m.id, op: def.op, x: 50, y: 50, z: 100, fit: def.fit, bl: 0, pm: 2 }, url: m.full || m.thumb, thumb: m.thumb, ar: 0, nsfw: !!(cfg.nsfwBlur && m.nsfw) };
      mk(o); L.push(o); host.insertBefore(o.node, marker); paint(o); loadAr(o);
      sel = L.length - 1; renderList(); syncAll();
    }

    document.body.appendChild(cover);
    document.body.appendChild(pn);
    sel = -1;   // 一打開先不選任何一層：先看清單、可以直接加圖，點一層才開始調整
    renderList(); syncAll();
    if (!L.length) openPick();   // 還沒有背景：和貼紙一樣，直接跳出選圖視窗
  };
})();
