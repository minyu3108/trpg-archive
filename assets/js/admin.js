/* 後台：角色挑選器、圖片批次操作、批次上傳 */
(function () {
  'use strict';

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text) e.textContent = text;
    return e;
  }
  function post(data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (k) {
      var v = data[k];
      if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); });
      else fd.append(k, v);
    });
    fd.append('csrf', APP.csrf);
    return send(fd);
  }
  function send(fd) {
    return fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) {
        return r.text().then(function (t) {
          try { return JSON.parse(t); } catch (e) {
            // 伺服器回傳的不是 JSON（通常是 PHP 錯誤頁）：把錯誤訊息擷取出來顯示
            var m = t.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
            var f = m.match(/(Fatal error|Warning|Parse error)[^]*?(on line \d+|$)/);
            return { ok: false, msg: '伺服器錯誤' + (r.status >= 400 ? '（HTTP ' + r.status + '）' : '') + '：' + (f ? f[0] : m).slice(0, 200) };
          }
        });
      })
      .catch(function (e) { return { ok: false, msg: '連線失敗或伺服器沒有回應（' + e + '）' }; });
  }

  /* ---- 角色挑選器 ---- */
  // 最近選過的角色排在候選清單前面（記在這個瀏覽器的 localStorage，所有挑選器共用）
  function getRecent() {
    try { var a = JSON.parse(localStorage.getItem('recentChars') || '[]'); return Array.isArray(a) ? a : []; } catch (e) { return []; }
  }
  function pushRecent(id) {
    var a = getRecent().filter(function (x) { return x !== id; });
    a.unshift(id);
    try { localStorage.setItem('recentChars', JSON.stringify(a.slice(0, 40))); } catch (e) { /* 忽略 */ }
  }
  function byRecent(chars) {
    var rec = getRecent(), rank = {};
    rec.forEach(function (id, i) { rank[id] = i; });
    var inR = chars.filter(function (c) { return rank[c.id] !== undefined; }).sort(function (a, b) { return rank[a.id] - rank[b.id]; });
    var rest = chars.filter(function (c) { return rank[c.id] === undefined; });
    return inR.concat(rest);
  }
  // 劇本／活動相關角色：輸入劇本／活動標籤後，該劇本／活動裡出現過的角色排在候選清單最前面（頁面上所有挑選器一起更新）
  var boostIds = [], pickers = [];
  function computeBoost(texts) {
    var map = window.SC_CHARS || {}, low = {}, out = [], seen = {};
    Object.keys(map).forEach(function (k) { low[k.toLowerCase()] = map[k]; });
    texts.forEach(function (t) {
      String(t || '').split(/[、,，]+/).forEach(function (n) {
        n = n.trim().toLowerCase();
        (low[n] || []).forEach(function (id) { if (!seen[id]) { seen[id] = true; out.push(id); } });
      });
    });
    return out;
  }
  function refreshBoost() {
    var texts = [].map.call(document.querySelectorAll('input[list=scList], #batchSc, #upSc'), function (i) { return i.value; });
    // 圖片整理頁：勾選的圖片已有的劇本／活動標籤也算（依勾選的圖片推薦角色）
    [].forEach.call(document.querySelectorAll('#agrid .cell input[type=checkbox]:checked'), function (b) {
      var c = b.closest('.cell'); if (c) texts.push(c.getAttribute('data-sc') || '');
    });
    boostIds = computeBoost(texts);
    pickers = pickers.filter(function (r) { return document.body.contains(r); });
    pickers.forEach(function (r) { r.refresh(); });
  }
  document.addEventListener('input', function (e) { if (e.target && e.target.matches && e.target.matches('input[list=scList], #batchSc, #upSc')) refreshBoost(); });
  document.addEventListener('change', function (e) { if (e.target && e.target.matches && e.target.matches('input[list=scList], #batchSc, #upSc')) refreshBoost(); });
  // 由已選角色推薦劇本／活動：同一個表單裡的劇本／活動輸入框下方列出「這些角色出現過的劇本／活動」，點一下就加進去
  function updateScRecs(root, sel) {
    var box = root.closest('form, .panel, .qbox, .lb-edit, #uploader'); if (!box) return;
    var inputs = box.querySelectorAll('input[list=scList]'); if (!inputs.length) return;
    var map = window.SC_CHARS || {}, ids = Object.keys(sel);
    [].forEach.call(inputs, function (inp) {
      var recs = inp.nextElementSibling && inp.nextElementSibling.classList.contains('sc-recs') ? inp.nextElementSibling : null;
      if (!recs) { recs = el('div', 'sc-recs'); inp.parentNode.insertBefore(recs, inp.nextSibling); }
      function draw() {
        recs.textContent = '';
        var have = {}; String(inp.value || '').split(/[、,，]+/).forEach(function (n) { have[n.trim().toLowerCase()] = true; });
        var sc = [];
        Object.keys(map).forEach(function (n) {
          var k = 0; map[n].forEach(function (id) { if (sel[id]) k++; });
          if (k && !have[n.toLowerCase()]) sc.push([n, k]);
        });
        sc.sort(function (a, b) { return (b[1] - a[1]) || a[0].localeCompare(b[0], 'zh-Hant'); });
        recs.hidden = !sc.length; if (!sc.length) return;
        recs.appendChild(el('span', 'dim', '這些角色出現過的劇本／活動'));
        sc.slice(0, 6).forEach(function (x) {
          var b = el('button', 'chip sc-rec', x[0]); b.type = 'button'; b.title = '點一下加入';
          b.onclick = function () {
            var v = inp.value.trim(); inp.value = v ? v.replace(/[、,，]\s*$/, '') + '、' + x[0] : x[0];
            inp.dispatchEvent(new Event('input', { bubbles: true })); inp.dispatchEvent(new Event('change', { bubbles: true }));
            draw();
          };
          recs.appendChild(b);
        });
      }
      draw();
      if (!inp._recBound) { inp._recBound = true; inp.addEventListener('input', function () { if (inp._recDraw) inp._recDraw(); }); }
      inp._recDraw = draw;
    });
  }
  function initPicker(root) {
    var chars = window.CHARS || [];
    var name = root.getAttribute('data-name');
    var sel = {};
    try { JSON.parse(root.getAttribute('data-selected') || '[]').forEach(function (i) { sel[i] = true; }); } catch (e) { /* 忽略 */ }
    var chips = el('div', 'chips'), search = el('input', 'psearch'), list = el('div', 'plist'), hidden = el('div');
    search.type = 'search';
    search.placeholder = '輸入名稱搜尋角色…';
    root.appendChild(chips); root.appendChild(search); root.appendChild(list); root.appendChild(hidden);

    function render() {
      chips.textContent = ''; hidden.textContent = ''; list.textContent = '';
      var any = false;
      chars.forEach(function (c) {
        if (!sel[c.id]) return;
        any = true;
        var b = el('button', 'chip on', c.name + ' ×');
        b.type = 'button';
        b.onclick = function () { delete sel[c.id]; render(); };
        chips.appendChild(b);
        if (name) { var i = el('input'); i.type = 'hidden'; i.name = name; i.value = c.id; hidden.appendChild(i); }
      });
      if (!any) chips.appendChild(el('span', 'dim', '尚未選擇角色'));
      var s = search.value.trim().toLowerCase();
      var rel = {}, relOrder = [], why = {};
      var byId = {}; chars.forEach(function (c) { byId[c.id] = c; });
      // ① 已選角色常一起出現的角色 ② 劇本／活動裡出現過的角色
      var co = window.CO || {}, fs = {};
      Object.keys(sel).forEach(function (a) { (co[a] || []).forEach(function (p) { if (!sel[p[0]]) fs[p[0]] = (fs[p[0]] || 0) + p[1]; }); });
      Object.keys(fs).map(Number).sort(function (x, y) { return fs[y] - fs[x]; }).forEach(function (id) {
        if (byId[id] && !rel[id]) { rel[id] = true; why[id] = '常和已選的角色一起出現'; relOrder.push(byId[id]); }
      });
      boostIds.forEach(function (id) { if (byId[id] && !rel[id]) { rel[id] = true; why[id] = '這個劇本／活動裡出現過的角色'; relOrder.push(byId[id]); } });
      relOrder.concat(byRecent(chars).filter(function (c) { return !rel[c.id]; })).forEach(function (c) {
        if (sel[c.id]) return;
        if (s && (c.name + ' ' + c.sub).toLowerCase().indexOf(s) < 0) return;
        var b = el('button', 'chip' + (rel[c.id] ? ' sc-rel' : ''), c.name);
        if (rel[c.id]) b.title = why[c.id];
        b.type = 'button';
        b.onclick = function () { sel[c.id] = true; pushRecent(c.id); render(); if (root.classList.contains('pop')) search.focus(); };
        list.appendChild(b);
      });
      if (!list.children.length) list.appendChild(el('span', 'dim', chars.length ? '沒有符合的角色' : '還沒有角色，請先新增角色'));
      updateScRecs(root, sel);
    }
    search.addEventListener('input', render);
    search.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      var first = list.querySelector('button.chip');
      if (first) { first.click(); search.value = ''; render(); search.focus(); }
    });
    root.getValue = function () { return Object.keys(sel).map(Number); };
    root.addIds = function (ids) { ids.forEach(function (i) { sel[i] = true; }); render(); };
    root.refresh = render;
    pickers.push(root);
    render();
  }
  [].forEach.call(document.querySelectorAll('.picker'), initPicker);
  refreshBoost();

  /* ---- 共用：框選（圖片頁、角色頁、故事／BGM／影片列表都用這一份） ----
     在空白處按住滑鼠拖出方框選取；按住 Ctrl 或 Shift 為加選；空白處單擊＝取消選取；
     捲動時起點記在整頁座標上，先框到的不會掉。另有 Ctrl+A 全選、Esc 取消。
     o.items()：目前看得到的項目；o.get(項目)／o.set(項目, 是否選取)；o.done()：選取改變後更新畫面；
     o.skip：項目本身與面板的選擇器（不算空白）；o.enabled()：要不要啟用（選填） */
  var NOT_BLANK = 'a, button, input, select, textarea, label, summary, details[open] > :not(summary), [contenteditable], .picker, .kindsel, .cmulti, audio, iframe, video, header, [draggable=true], .rubber, .lb, #lightbox, .modal, [role=dialog], .fb, .fb-panel, .fb-pkg';   // 最後三個是毛球：抓毛球時不要開始框選
  function bandSelect(o) {
    var on = o.enabled || function () { return true; };
    var band = null, start = null, cur = null, base = [], moved = false, mod = false;
    function blank(t) { return t && t.nodeType === 1 && !t.closest(o.skip + ', ' + NOT_BLANK); }
    function setAll(v) { o.items().forEach(function (it) { o.set(it, v); }); o.done(); }
    function update() {
      var sx = window.pageXOffset, sy = window.pageYOffset;
      var x1 = Math.min(start.x, cur.x + sx), y1 = Math.min(start.y, cur.y + sy), x2 = Math.max(start.x, cur.x + sx), y2 = Math.max(start.y, cur.y + sy);
      band.style.cssText = 'left:' + (x1 - sx) + 'px;top:' + (y1 - sy) + 'px;width:' + (x2 - x1) + 'px;height:' + (y2 - y1) + 'px';
      o.items().forEach(function (it) {
        var r = it.getBoundingClientRect();
        o.set(it, base.indexOf(it) >= 0 || !(r.right + sx < x1 || r.left + sx > x2 || r.bottom + sy < y1 || r.top + sy > y2));
      });
      o.done();
    }
    document.addEventListener('mousedown', function (e) {
      if (!on() || e.button !== 0 || !blank(e.target)) return;
      moved = false; mod = e.ctrlKey || e.metaKey || e.shiftKey;
      start = { x: e.clientX + window.pageXOffset, y: e.clientY + window.pageYOffset }; cur = { x: e.clientX, y: e.clientY };
      base = mod ? o.items().filter(o.get) : [];
      band = el('div', 'rubber'); document.body.appendChild(band);
      document.body.classList.add('banding-page');
      e.preventDefault();
    });
    document.addEventListener('mousemove', function (e) {
      if (!band) return;
      cur = { x: e.clientX, y: e.clientY };
      if (Math.abs(e.clientX + window.pageXOffset - start.x) + Math.abs(e.clientY + window.pageYOffset - start.y) > 4) moved = true;
      update();
    });
    window.addEventListener('scroll', function () { if (band) { moved = true; update(); } }, true);
    document.addEventListener('mouseup', function () {
      if (!band) return;
      band.remove(); band = null; document.body.classList.remove('banding-page');
      if (!moved && !mod) setAll(false);
    });
    document.addEventListener('keydown', function (e) {
      var t = e.target;
      if (!on() || (t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable))) return;
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a') { e.preventDefault(); setAll(true); }
      else if (e.key === 'Escape') setAll(false);
    });
  }
  window.AdminKit = { el: el, post: post, send: send, initPicker: initPicker, refreshBoost: refreshBoost, bandSelect: bandSelect };   // 供 quick.js 使用

  /* ---- 圖片整理：勾選與批次操作 ---- */
  var batch = document.getElementById('batch');
  if (batch) {
    var grid = document.getElementById('agrid');
    var count = document.getElementById('selCount');
    var shiftDown = false, last = null;
    document.addEventListener('keydown', function (e) { if (e.key === 'Shift') shiftDown = true; });
    document.addEventListener('keyup', function (e) { if (e.key === 'Shift') shiftDown = false; });

    var boxes = function () { return [].slice.call(grid.querySelectorAll('input[type=checkbox]')); };
    var selected = function () { return boxes().filter(function (b) { return b.checked; }).map(function (b) { return b.value; }); };
    function refresh() {
      var n = 0;
      boxes().forEach(function (b) {
        b.closest('.cell').classList.toggle('sel', b.checked);
        if (b.checked) n++;
      });
      count.textContent = n;
      batch.classList.toggle('on', n > 0);
      refreshBoost();
    }
    grid.addEventListener('click', function (e) {
      var b = e.target;
      if (b.type !== 'checkbox') return;
      if ((e.shiftKey || shiftDown) && last && last !== b) {
        var all = boxes(), a = all.indexOf(last), z = all.indexOf(b);
        for (var i = Math.min(a, z); i <= Math.max(a, z); i++) all[i].checked = b.checked;
      }
      last = b;
      refresh();
    });
    // 批次工具可以收合；寬螢幕時它放在圖片右側（CSS 決定），收合後只剩一條細條。選擇記在這個瀏覽器
    var layout = document.getElementById('imgsLayout'), tgl = document.getElementById('batchToggle');
    if (layout && tgl) {
      var openKey = 'batchOpen', want = null;
      try { want = localStorage.getItem(openKey); } catch (e) { /* 忽略 */ }
      var isOpen = want === null ? window.innerWidth >= 1100 : want === '1';
      var applyOpen = function () {
        layout.classList.toggle('collapsed', !isOpen);
        tgl.textContent = isOpen ? '收合 ▴' : '批次編輯 ▾';
        tgl.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      };
      tgl.onclick = function () {
        isOpen = !isOpen;
        applyOpen();
        try { localStorage.setItem(openKey, isOpen ? '1' : '0'); } catch (e) { /* 忽略 */ }
      };
      applyOpen();
    }
    document.getElementById('selAll').onclick = function () { boxes().forEach(function (b) { b.checked = true; }); refresh(); };
    document.getElementById('selNone').onclick = function () { boxes().forEach(function (b) { b.checked = false; }); refresh(); };

    /* ---- 標籤面板（類似檔案總管的導覽窗格）：沒選圖時點角色＝檢視；選了圖時點角色＝加上／移除標籤；也可把選取的圖拖到角色上 ---- */
    var pane = document.getElementById('tagpane');
    if (pane) { initTagPane(pane); initPaneTabs(pane); }
    /* 面板分頁：角色／劇本／活動／其他，每頁都能用滿面板高度，不用一直往下捲 */
    function initPaneTabs(pane) {
      var tools = pane.closest('.batch-tools'); if (!tools) return;
      var q = pane.querySelector('.psearch'), mode = pane.querySelector('.tp-mode'), hint = pane.querySelector('.tp-hint');
      var listC = pane.querySelector('.tp-list:not(.tp-sc)'), titleS = pane.querySelector('.tp-title'), listS = pane.querySelector('.tp-sc'), toast = pane.querySelector('.tp-toast');
      var rows = [].slice.call(tools.querySelectorAll(':scope > .brow'));
      var scRow = rows.filter(function (r) { return r.querySelector('#batchSc'); })[0];
      var others = rows.filter(function (r) { return r !== scRow; });
      var bar = el('div', 'ptabs'), secC = el('div', 'psec'), secS = el('div', 'psec'), secO = el('div', 'psec');
      var tabs = [['c', '角色', secC], ['s', '劇本／活動', secS], ['o', '作者・類型・刪除', secO]];
      secC.appendChild(mode); secC.appendChild(listC);
      titleS.hidden = true; titleS.classList.add('gone');
      secS.appendChild(listS); if (scRow) secS.appendChild(scRow);
      others.forEach(function (r) { secO.appendChild(r); });
      pane.textContent = '';
      pane.appendChild(bar); pane.appendChild(q); pane.appendChild(hint); pane.appendChild(secC); pane.appendChild(secS); pane.appendChild(secO); pane.appendChild(toast);
      var cur = 'c';
      try { cur = localStorage.getItem('paneTab') || 'c'; } catch (e) { /* 忽略 */ }
      function show(k) {
        cur = k; try { localStorage.setItem('paneTab', k); } catch (e) { /* 忽略 */ }
        tabs.forEach(function (t) { t[2].hidden = t[0] !== k; t[3].classList.toggle('on', t[0] === k); });
        q.hidden = hint.hidden = k === 'o';
        q.placeholder = k === 's' ? '搜尋劇本／活動…' : '搜尋角色…';
      }
      tabs.forEach(function (t) {
        var b = el('button', '', t[1]); b.type = 'button'; b.onclick = function () { show(t[0]); };
        t.push(b); bar.appendChild(b);
      });
      show(['c', 's', 'o'].indexOf(cur) >= 0 ? cur : 'c');
    }
    function cellsSel() { return boxes().filter(function (b) { return b.checked; }).map(function (b) { return b.closest('.cell'); }); }
    function chOf(cell) { return (cell.getAttribute('data-ch') || '').split(',').filter(Boolean).map(Number); }
    function scOf(cell) { return (cell.getAttribute('data-sc') || '').split('、').filter(Boolean); }
    function initTagPane(root) {
      var chars = window.CHARS || [], busy = false;
      var q = el('input', 'psearch'); q.type = 'search'; q.placeholder = '搜尋角色或劇本／活動…';
      var hint = el('div', 'tp-hint'), listC = el('div', 'tp-list'), titleS = el('div', 'tp-title', '劇本／活動'), listS = el('div', 'tp-list tp-sc'), toast = el('div', 'tp-toast');
      toast.hidden = true;
      var recMode = 'sc';
      try { recMode = localStorage.getItem('recMode') === 'freq' ? 'freq' : 'sc'; } catch (e) { /* 忽略 */ }
      var modeBar = el('div', 'tp-mode'), mSc = el('button', '', '依劇本／活動'), mFq = el('button', '', '依常一起出現');
      mSc.type = mFq.type = 'button';
      modeBar.appendChild(el('span', 'dim', '推薦角色')); modeBar.appendChild(mSc); modeBar.appendChild(mFq);
      function setMode(m) {
        recMode = m; try { localStorage.setItem('recMode', m); } catch (e) { /* 忽略 */ }
        render();
      }
      mSc.onclick = function () { setMode('sc'); }; mFq.onclick = function () { setMode('freq'); };
      root.appendChild(q); root.appendChild(modeBar); root.appendChild(hint); root.appendChild(listC); root.appendChild(titleS); root.appendChild(listS); root.appendChild(toast);
      function say(t) { toast.textContent = t; toast.hidden = false; clearTimeout(say.t); say.t = setTimeout(function () { toast.hidden = true; }, 2200); }
      function state(sel, has) {
        var n = sel.filter(has).length;
        return !sel.length || n === 0 ? 'none' : (n === sel.length ? 'all' : 'some');
      }
      function row(label, st, count, onClick, viewHref, onDrop) {
        var r = el('div', 'tp-row ' + st);
        r.setAttribute('role', 'button'); r.tabIndex = 0;
        r.appendChild(el('span', 'tp-box', st === 'all' ? '✓' : (st === 'some' ? '–' : '')));
        r.appendChild(el('span', 'tp-name', label));
        if (count !== null) r.appendChild(el('span', 'tp-n', String(count)));
        var v = el('a', 'tp-view', '↗'); v.href = viewHref; v.title = '檢視這個標籤的圖片';
        v.onclick = function (e) { e.stopPropagation(); };
        r.appendChild(v);
        r.onclick = onClick;
        r.onkeydown = function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onClick(); } };
        r.addEventListener('dragover', function (e) { e.preventDefault(); r.classList.add('drop'); });
        r.addEventListener('dragleave', function () { r.classList.remove('drop'); });
        r.addEventListener('drop', function (e) { e.preventDefault(); r.classList.remove('drop'); onDrop(); });
        return r;
      }
      var ordCache = {};
      function render() {
        var sel = cellsSel(), s = q.value.trim().toLowerCase();
        hint.textContent = sel.length ? '點一下＝加上／移除（✓ 全部有、– 部分有），也可把圖拖到標籤上' : '先勾選圖片再點標籤；沒選圖時點標籤＝看它的圖';
        mSc.classList.toggle('on', recMode === 'sc'); mFq.classList.toggle('on', recMode === 'freq');
        listC.textContent = ''; listS.textContent = '';
        var byId = {}, rel = {}, ordered = [];
        chars.forEach(function (c) { byId[c.id] = c; });
        // 排序：① 選取的圖片上已有的角色（出現在越多張的越前面）② 劇本／活動相關角色 ③ 最近用過的
        // 點標籤加上／移除後，列表順序不動；換選取的圖、或換推薦方式時才重新排序
        var sig = sel.map(function (c) { return c.getAttribute('data-id'); }).join(',') + '|' + recMode + '|' + boostIds.join(',');
        var hit = ordCache.sig === sig;
        var selCnt = {}, inSel = {};
        sel.forEach(function (cell) { chOf(cell).forEach(function (id) { selCnt[id] = (selCnt[id] || 0) + 1; }); });
        var first = chars.filter(function (c) { return selCnt[c.id]; }).sort(function (a, b) { return selCnt[b.id] - selCnt[a.id]; });
        first.forEach(function (c) { inSel[c.id] = true; ordered.push(c); });
        var recIds = boostIds;
        if (recMode === 'freq') {
          var co = window.CO || {}, sc2 = {};
          Object.keys(selCnt).forEach(function (a) {
            (co[a] || []).forEach(function (p) { if (!inSel[p[0]]) sc2[p[0]] = (sc2[p[0]] || 0) + selCnt[a] * p[1]; });
          });
          recIds = Object.keys(sc2).map(Number).sort(function (x, y) { return sc2[y] - sc2[x]; });
        }
        recIds.forEach(function (id) { if (byId[id] && !inSel[id]) { rel[id] = true; ordered.push(byId[id]); } });
        ordered = ordered.concat(byRecent(chars).filter(function (c) { return !rel[c.id] && !inSel[c.id]; }));
        if (hit) { ordered = ordCache.ordered.slice(); rel = ordCache.rel; }
        else { ordCache.sig = sig; ordCache.ordered = ordered.slice(); ordCache.rel = rel; ordCache.scOrder = null; }
        ordered.forEach(function (c) {
          if (s && (c.name + ' ' + c.sub + ' ' + c.pl).toLowerCase().indexOf(s) < 0) return;
          var st = state(sel, function (cell) { return chOf(cell).indexOf(c.id) >= 0; });
          var r = row(c.name, st, c.n || 0, function () {
            if (!sel.length) { location.href = APP.base + 'admin/images.php?c=' + c.id; return; }
            apply('char', c, st === 'all' ? 'remove' : 'add');
          }, APP.base + 'admin/images.php?c=' + c.id, function () { apply('char', c, 'add'); });
          if (rel[c.id]) r.classList.add('rel');
          listC.appendChild(r);
        });
        if (!listC.children.length) listC.appendChild(el('span', 'dim', '沒有符合的角色'));
        var names = {};
        (window.SCENARIOS || []).forEach(function (n) { names[n] = true; });
        sel.forEach(function (cell) { scOf(cell).forEach(function (n) { names[n] = true; }); });
        // 反向推薦：選取的圖片裡出現的角色，曾經出現在哪些劇本／活動，那些劇本／活動排在最前面（分數＝選取的圖片裡有幾張是這些劇本／活動的角色）
        var chCnt = {}, score = {}, scMap = window.SC_CHARS || {};
        sel.forEach(function (cell) { chOf(cell).forEach(function (id) { chCnt[id] = (chCnt[id] || 0) + 1; }); });
        Object.keys(names).forEach(function (n) {
          var sc = 0; (scMap[n] || []).forEach(function (id) { sc += chCnt[id] || 0; });
          score[n] = sc;
        });
        var scList;
        if (hit && ordCache.scOrder) {
          var seenN = {}; scList = ordCache.scOrder.filter(function (n) { return names[n]; });
          scList.forEach(function (n) { seenN[n] = 1; });
          Object.keys(names).forEach(function (n) { if (!seenN[n]) scList.push(n); });
          score = ordCache.scScore;
        } else {
          scList = Object.keys(names).sort(function (a, b) { return (score[b] - score[a]) || a.localeCompare(b, 'zh-Hant'); });
          ordCache.scOrder = scList.slice(); ordCache.scScore = score;
        }
        scList.forEach(function (n) {
          if (s && n.toLowerCase().indexOf(s) < 0) return;
          var st = state(sel, function (cell) { return scOf(cell).indexOf(n) >= 0; });
          var scObj = { name: n };
          var srow = row(n, st, null, function () {
            if (!sel.length) { location.href = APP.base + 'admin/images.php?q=&sc=' + encodeURIComponent(scId(n)); return; }
            apply('sc', scObj, st === 'all' ? 'remove' : 'add');
          }, APP.base + 'admin/images.php?sc=' + encodeURIComponent(scId(n)), function () { apply('sc', scObj, 'add'); });
          if (score[n] > 0) { srow.classList.add('rel'); srow.title = '選取圖片的角色出現過的劇本／活動'; }
          listS.appendChild(srow);
        });
        if (!hit) { listC.scrollTop = 0; listS.scrollTop = 0; }   // 換了選取的圖：回到最上面
        listS.hidden = !listS.children.length; titleS.hidden = true;
        titleS.textContent = sel.length ? '劇本／活動（有這些角色出現過的排在前面）' : '劇本／活動';
      }
      function scId(n) { var m = window.SC_IDS || {}; return m[n] || ''; }
      function updateCaption(cell) {
        var cap = cell.querySelector('.cap'); if (!cap) return;
        var ch = chOf(cell), byId = {}; chars.forEach(function (c) { byId[c.id] = c; });
        var names = ch.filter(function (id) { return byId[id]; }).sort(function (a, b) { return chars.indexOf(byId[a]) - chars.indexOf(byId[b]); }).map(function (id) { return byId[id].name; });
        var first = cap.querySelector('.names:not(.sc)');
        var k = first && first.querySelector('.k');
        if (first) {
          first.textContent = ''; if (k) first.appendChild(k);
          if (names.length) first.appendChild(document.createTextNode(names.join('、')));
          else { var nb = el('b', 'none', '未標記'); first.appendChild(nb); }
        }
        var scs = scOf(cell), ss = cap.querySelector('.names.sc'), au = ss && ss.querySelector('i');
        if (scs.length || au) {
          if (!ss) { ss = el('span', 'names sc'); cap.appendChild(ss); }
          ss.textContent = '';
          if (scs.length) ss.appendChild(document.createTextNode('# ' + scs.join('、')));
          if (au) { ss.appendChild(document.createTextNode(' ')); ss.appendChild(au); }
        } else if (ss) ss.remove();
        cap.title = [k ? k.textContent : '', names.join('、'), au ? au.textContent : '', scs.length ? '# ' + scs.join('、') : ''].filter(Boolean).join('　');
      }
      function apply(kind, obj, mode) {
        var sel = cellsSel();
        if (busy || !sel.length) return;
        busy = true;
        var ids = sel.map(function (c) { return c.getAttribute('data-id'); });
        var req = kind === 'char' ? post({ do: 'tag', mode: mode, ids: ids, chars: String(obj.id) }) : post({ do: 'tag_sc', mode: mode, ids: ids, sc: obj.name });
        req.then(function (r) {
          busy = false;
          if (!r.ok) { say(r.msg || '操作失敗'); return; }
          var changed = 0;
          sel.forEach(function (cell) {
            if (kind === 'char') {
              var a = chOf(cell), has = a.indexOf(obj.id) >= 0;
              if (mode === 'add' && !has) { a.push(obj.id); changed++; }
              if (mode === 'remove' && has) { a = a.filter(function (x) { return x !== obj.id; }); changed++; }
              cell.setAttribute('data-ch', a.join(','));
            } else {
              var b = scOf(cell), h = b.indexOf(obj.name) >= 0;
              if (mode === 'add' && !h) { b.push(obj.name); changed++; }
              if (mode === 'remove' && h) { b = b.filter(function (x) { return x !== obj.name; }); changed++; }
              cell.setAttribute('data-sc', b.join('、'));
            }
            updateCaption(cell);
          });
          if (kind === 'char') { obj.n = Math.max(0, (obj.n || 0) + (mode === 'add' ? changed : -changed)); if (mode === 'add') pushRecent(obj.id); }
          say((mode === 'add' ? '已加上「' : '已移除「') + (kind === 'char' ? obj.name : obj.name) + '」・' + changed + ' 張有變動');
          refreshBoost();
        });
      }
      q.addEventListener('input', render);
      root.refresh = render;
      pickers.push(root);
      root.applyDrop = function () {};
      render();
    }

    // 拖曳：選取的圖片可以拖到標籤面板的角色／劇本／活動上。沒被選到的圖開始拖時，只選它自己
    grid.addEventListener('dragstart', function (e) {
      var cell = e.target.closest && e.target.closest('.cell');
      if (!cell) return;
      var cb = cell.querySelector('input[type=checkbox]');
      if (!cb.checked) { boxes().forEach(function (b) { b.checked = false; }); cb.checked = true; refresh(); }
      e.dataTransfer.effectAllowed = 'copy';
      try { e.dataTransfer.setData('text/plain', 'images'); } catch (x) { /* 忽略 */ }
    });
    // 下載：把勾選的圖片原始檔打包成 zip
    var dlBtn = document.getElementById('selDownload');
    if (dlBtn) dlBtn.onclick = function () {
      var ids = boxes().filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
      if (!ids.length) { alert('請先勾選要下載的圖片'); return; }
      var f = document.createElement('form'); f.method = 'post'; f.action = APP.base + 'admin/download.php'; f.hidden = true;
      var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
      add('csrf', APP.csrf); ids.forEach(function (id) { add('ids[]', id); });
      document.body.appendChild(f); f.submit(); setTimeout(function () { f.remove(); }, 1000);
    };
    // 框選、Ctrl+A、Esc：共用 bandSelect；拖曳時讓格子不要被選到文字
    bandSelect({
      skip: '.cell, .batchbar',
      items: function () { return boxes().map(function (b) { return b.closest('.cell'); }); },
      get: function (c) { return c.querySelector('input[type=checkbox]').checked; },
      set: function (c, v) { c.querySelector('input[type=checkbox]').checked = v; },
      done: refresh
    });
    // 快捷鍵：Delete 刪除勾選的圖片（輸入文字時不攔截）
    document.addEventListener('keydown', function (e) {
      var t = e.target, typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
      if (typing) return;
      if (e.key === 'Delete') {   // Delete：刪除勾選的圖片（會先跳確認；燈箱開著時不動作）
        var lb = document.querySelector('.lb'); if (lb && !lb.hidden) return;
        if (!boxes().some(function (b) { return b.checked; })) return;
        var del = document.querySelector('[data-batch="delete"]'); if (del) { e.preventDefault(); del.click(); }
      }
    });

    function run(data) {
      post(data).then(function (r) {
        if (r.ok) location.reload();
        else alert(r.msg || '操作失敗');
      });
    }
    [].forEach.call(batch.querySelectorAll('[data-batch]'), function (btn) {
      btn.onclick = function () {
        var mode = btn.getAttribute('data-batch'), ids = selected();
        if (!ids.length) { alert('請先勾選圖片'); return; }
        if (mode === 'delete') {
          if (confirm('確定刪除選取的 ' + ids.length + ' 張圖片？本機檔案也會一併刪除，無法復原。')) run({ do: 'delete', ids: ids });
          return;
        }
        run({ do: 'tag', mode: mode, ids: ids, chars: '' });
      };
    });
    [].forEach.call(batch.querySelectorAll('[data-batch-sc]'), function (btn) {
      btn.onclick = function () {
        var ids = selected(), name = document.getElementById('batchSc').value.trim();
        if (!ids.length) { alert('請先勾選圖片'); return; }
        if (!name) { alert('請先輸入劇本／活動標籤（多個用頓號分隔）'); return; }
        run({ do: 'tag_sc', mode: btn.getAttribute('data-batch-sc'), ids: ids, sc: name });
      };
    });
    [].forEach.call(batch.querySelectorAll('[data-batch-meta]'), function (btn) {
      btn.onclick = function () {
        var ids = selected(), mode = btn.getAttribute('data-batch-meta');
        if (!ids.length) { alert('請先勾選圖片'); return; }
        var data = { do: 'meta', mode: mode, ids: ids };
        if (mode === 'author' || mode === 'author_add') {
          data.author = document.getElementById('batchAu').value.trim();
          if (mode === 'author_add' && data.author === '') { alert('請先輸入要加上的作者'); return; }
          if (mode === 'author' && data.author === '' && !confirm('沒有輸入作者，這會清除選取圖片的作者。要繼續嗎？')) return;
        }
        run(data);
      };
    });
    document.getElementById('batchKind').onchange = function () {
      var ids = selected();
      if (!this.value) return;
      if (!ids.length) { alert('請先勾選圖片'); this.value = ''; return; }
      run({ do: 'kind', kind: this.value, ids: ids });
    };
  }

  /* ---- 逐張上傳的佇列（新增圖片頁與角色頁共用） ---- */
  // getCommon() 回傳 { kind, chars }；全部處理完時呼叫 onDone(成功數, 失敗數)
  function makeUploader(queue, summary, getCommon, onDone) {
    var jobs = [], active = 0, MAX = 3, ok = 0, fail = 0, dupN = 0, doneIds = [];
    function addJob(label, run) {
      var li = el('li'), st = el('span', '', '等待中');
      li.appendChild(el('span', '', label)); li.appendChild(st);
      queue.appendChild(li);
      jobs.push({ li: li, st: st, run: run });
      pump();
    }
    function start(j) {
      active++;
      j.st.textContent = '處理中…';
      j.run().then(function (r) {
        if (r.ok && r.id) doneIds.push(r.id);
        if (r.ok && r.dup) { ok++; dupN++; j.li.className = 'ok dup'; j.st.textContent = '完成・內容與 #' + r.dup + ' 相同（之後到「重複圖片」頁處理）'; }
        else if (r.ok) { ok++; j.li.className = 'ok'; j.st.textContent = '完成' + (r.det && r.det.length ? '・辨識到：' + r.det.join('、') : ''); }
        else { fail++; j.li.className = 'bad'; j.st.textContent = '失敗：' + (r.msg || '未知原因'); }
      }, function () {
        fail++; j.li.className = 'bad'; j.st.textContent = '失敗：連線中斷';
      }).then(function () {
        active--;
        summary.textContent = '已處理 ' + (ok + fail) + ' 張，剩 ' + (jobs.length + active) + ' 張…';
        pump();
      });
    }
    function pump() {
      while (active < MAX && jobs.length) start(jobs.shift());
      if (!active && !jobs.length) {
        summary.textContent = (ok || fail) ? '完成 ' + ok + ' 張' + (dupN ? '（其中 ' + dupN + ' 張疑似重複，可到後台「重複圖片」處理）' : '') + (fail ? '，失敗 ' + fail + ' 張（見上方清單）' : '') + '。' : '';
        if ((ok || fail) && onDone) onDone(ok, fail);
      }
    }
    window.addEventListener('beforeunload', function (e) {
      if (active || jobs.length) { e.preventDefault(); e.returnValue = ''; }
    });
    return {
      ids: function () { return doneIds.slice(); },
      reset: function () { doneIds = []; ok = 0; fail = 0; dupN = 0; queue.textContent = ''; summary.textContent = ''; },
      addFiles: function (list) {
        var c = getCommon();
        [].forEach.call(list, function (f) {
          addJob(f.name, function () {
            var fd = new FormData();
            fd.append('do', 'upload'); fd.append('kind', c.kind); fd.append('chars', c.chars); fd.append('sc', c.sc || ''); if (c.detect) fd.append('detect', '1');
            if (c.author) fd.append('author', c.author); if (c.nsfw) fd.append('nsfw', '1');
            fd.append('file', f); fd.append('mtime', String(f.lastModified || 0)); fd.append('csrf', APP.csrf);
            return send(fd);
          });
        });
      },
      addUrls: function (text, download) {
        var c = getCommon();
        text.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean).forEach(function (u) {
          addJob(u, function () { return post({ do: 'add_url', url: u, download: download ? 1 : 0, kind: c.kind, chars: c.chars, sc: c.sc || '', detect: c.detect ? 1 : '', author: c.author || '', nsfw: c.nsfw ? 1 : '' }); });
        });
      }
    };
  }
  window.AdminKit.makeUploader = makeUploader;

  /* ---- 從試算表讀角色名稱與 PL（新增角色表單共用） ----
     貼上／修改網址時，名稱還是空的就自動讀；按鈕則一定會讀，並覆蓋名稱（PL 只在空白時填入）。 */
  window.AdminKit.bindSheet = function (urlEl, nameEl, plEl, msgEl, btn, ageEl, scEl) {
    var busy = false;
    function run(force) {
      var u = urlEl.value.trim();
      if (!/^https:\/\/docs\.google\.com\/spreadsheets\//.test(u)) {
        if (force) msgEl.textContent = '請先貼上 Google 試算表網址';
        return;
      }
      if (busy || (!force && nameEl.value.trim() !== '')) return;
      busy = true;
      var label = btn ? btn.textContent : '';
      if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spin"></span>讀取中…'; }
      msgEl.innerHTML = '<span class="spin"></span>正在讀取角色卡，可能要幾秒…';
      msgEl.classList.add('loading');
      post({ do: 'sheet_info', url: u }).then(function (r) {
        busy = false;
        if (btn) { btn.disabled = false; btn.textContent = label; }
        msgEl.classList.remove('loading');
        if (!r.ok) { msgEl.textContent = r.msg || '讀取失敗'; return; }
        var got = [];
        if (r.name && (force || nameEl.value.trim() === '')) { nameEl.value = r.name; got.push('名稱「' + r.name + '」'); }
        if (r.pl && plEl.value.trim() === '') { plEl.value = r.pl; got.push('PL「' + r.pl + '」'); }
        if (ageEl && r.age && ageEl.value.trim() === '') { ageEl.value = r.age; got.push('年齡「' + r.age + '」'); }
        if (scEl && r.sc && r.sc.length) {
          // 劇本（一行一個，前面可有日期）：只補上還沒列的；已經有的只在沒日期時補日期，名稱和自己改過的都不動
          var DATE = /^((?:19|20)\d{2}\s*[\/\-.年]\s*\d{1,2}(?:\s*[\/\-.月]\s*\d{1,2}日?)?)[\s｜|:：]+(.+)$/;
          var lines = scEl.value.split(/\r?\n/).map(function (x) { return x.trim(); }).filter(Boolean), idx = {}, added = 0, dated = 0;
          lines.forEach(function (l, i) { var m = DATE.exec(l); idx[(m ? m[2] : l).trim().toLowerCase()] = i; });
          r.sc.forEach(function (e) {
            var k = e.name.toLowerCase();
            if (k in idx) { var i = idx[k]; if (e.date && !DATE.test(lines[i])) { lines[i] = e.date + ' ' + lines[i]; dated++; } }
            else { lines.push((e.date ? e.date + ' ' : '') + e.name); idx[k] = lines.length - 1; added++; }
          });
          if (added || dated) { scEl.value = lines.join('\n'); got.push((added ? '新劇本 ' + added + ' 個' : '') + (added && dated ? '、' : '') + (dated ? '補上日期 ' + dated + ' 個' : '')); }
        }
        var tail = (scEl && r.sc_err) ? '（' + r.sc_err + '）' : '';
        msgEl.textContent = (got.length ? '已讀到：' + got.join('、') : '讀到了，但沒有可填入的新內容') + tail;
      });
    }
    urlEl.addEventListener('change', function () { run(false); });
    urlEl.addEventListener('paste', function () { setTimeout(function () { run(false); }, 50); });
    if (btn) btn.addEventListener('click', function () { run(true); });
  };

  /* ---- 整頁拖曳上傳：把圖片（或別的網頁上的圖）拖到頁面任何地方 ----
     onDrop(files, 網址文字)。只要有一頁呼叫過，就會攔下整頁的拖放，避免瀏覽器直接打開圖片 */
  window.AdminKit.pageDrop = function (label, onDrop) {
    var ov = null, depth = 0, inner = false;
    // 從這一頁自己拖出來的圖片或連結（例如拖動縮圖）不算上傳
    document.addEventListener('dragstart', function () { inner = true; });
    document.addEventListener('dragend', function () { inner = false; });
    function wanted(e) {
      if (inner) return false;
      var t = e.dataTransfer && e.dataTransfer.types ? [].slice.call(e.dataTransfer.types) : [];
      if (t.indexOf('Files') < 0 && e.target && e.target.closest && e.target.closest('input:not([type=file]), textarea')) return false;   // 網址拖進輸入框就照一般方式填字
      return t.indexOf('Files') > -1 || t.indexOf('text/uri-list') > -1;
    }
    function show() { if (ov) return; ov = el('div', 'dropall'); ov.appendChild(el('div', '', label)); document.body.appendChild(ov); }
    function hide() { depth = 0; if (ov) { ov.parentNode.removeChild(ov); ov = null; } }
    window.addEventListener('dragenter', function (e) { if (!wanted(e)) return; e.preventDefault(); depth++; show(); });
    window.addEventListener('dragover', function (e) { if (!wanted(e)) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
    window.addEventListener('dragleave', function (e) { if (!ov) return; depth--; if (depth <= 0 || !e.relatedTarget) hide(); });
    window.addEventListener('drop', function (e) {
      if (!wanted(e)) return;
      e.preventDefault(); hide();
      var files = [].filter.call(e.dataTransfer.files || [], function (f) { return /^image\//.test(f.type) || /\.(jpe?g|png|gif|webp)$/i.test(f.name); });
      var links = '';
      if (!files.length) {
        var u = e.dataTransfer.getData('text/uri-list') || e.dataTransfer.getData('text/plain') || '';
        links = u.split(/\r?\n/).filter(function (x) { return /^https?:\/\//i.test(x.trim()); }).join('\n');
      }
      if (files.length || links) onDrop(files, links);
    });
  };

  /* ---- 新增圖片頁 ---- */
  var up = document.getElementById('uploader');
  if (up) {
    var upPicker = document.getElementById('upPicker');
    function common() {
      return { kind: document.getElementById('upKind').value, chars: upPicker.getValue().join(','), sc: document.getElementById('upSc').value.trim(), detect: document.getElementById('upDetect').checked, author: document.getElementById('upAu').value.trim(), nsfw: document.getElementById('upNsfw').checked };
    }
    var after = document.getElementById('upAfter'), afterMsg = document.getElementById('upAfterMsg');
    var uploader = makeUploader(document.getElementById('queue'), document.getElementById('upSummary'), common, function () {
      var ids = uploader.ids(); if (!ids.length) return;
      after.hidden = false;
      document.getElementById('upAfterN').textContent = ids.length;
      document.getElementById('upView').href = APP.base + 'admin/images.php?ids=' + ids.join(',');
      afterMsg.textContent = '';
    });
    // 上傳後才發現忘了選標籤：把右邊目前的標籤補到這批（只會加上，不會拿掉原本的）
    document.getElementById('upApply').onclick = function () {
      var ids = uploader.ids(), c = common(); if (!ids.length) return;
      if (!c.chars && !c.sc && !c.author && !c.nsfw && !confirm('右邊沒有選角色、劇本／活動或作者，只會套用「類型」。要繼續嗎？')) return;
      afterMsg.textContent = '套用中…';
      var jobs = [post({ do: 'kind', ids: ids, kind: c.kind })];
      if (c.chars) jobs.push(post({ do: 'tag', mode: 'add', ids: ids, chars: c.chars }));
      if (c.sc) jobs.push(post({ do: 'tag_sc', mode: 'add', ids: ids, sc: c.sc }));
      if (c.author) jobs.push(post({ do: 'meta', mode: 'author', ids: ids, author: c.author }));
      if (c.nsfw) jobs.push(post({ do: 'meta', mode: 'nsfw_on', ids: ids }));
      Promise.all(jobs).then(function (rs) {
        var bad = rs.filter(function (r) { return !r || !r.ok; });
        afterMsg.textContent = bad.length ? '有部分沒有成功：' + (bad[0] && bad[0].msg || '') : '已套用到這批 ' + ids.length + ' 張。';
      }, function () { afterMsg.textContent = '失敗了，請再試一次'; });
    };
    document.getElementById('upClear').onclick = function () { uploader.reset(); after.hidden = true; };
    var files = document.getElementById('files'), drop = document.getElementById('drop');
    document.getElementById('pickFiles').onclick = function () { files.click(); };
    files.onchange = function () { uploader.addFiles(files.files); files.value = ''; };
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
    });
    window.AdminKit.pageDrop('放開就上傳', function (fl, links) {
      if (fl.length) uploader.addFiles(fl);
      if (links) uploader.addUrls(links, document.getElementById('dl').checked);
    });
    document.getElementById('addUrls').onclick = function () {
      var box = document.getElementById('urls');
      uploader.addUrls(box.value, document.getElementById('dl').checked);
      box.value = '';
    };
  }
})();

/* 編輯頁的「儲存」：表單有改動時，儲存列固定在畫面下方，不用捲到最底才能按（沒改動時維持原樣，不佔畫面） */
(function () {
  [].forEach.call(document.querySelectorAll('form.form'), function (f) {
    var kids = [].slice.call(f.children), act = null;
    for (var i = kids.length - 1; i >= 0; i--) if (kids[i].classList.contains('actions')) { act = kids[i]; break; }
    if (!act || !act.querySelector('.btn.primary')) return;
    act.classList.add('savebar');
    function mark(e) {
      if (e && e.target && e.target.closest && e.target.closest('.savebar')) return;
      f.classList.add('dirty');
    }
    f.addEventListener('input', mark);
    f.addEventListener('change', mark);
    // 標籤挑選器這類用程式改隱藏欄位的元件，不會觸發 input：點到裡面的選項也算改動
    // 按了表單裡的一般按鈕（切換 PL、讀取試算表、新增／移除連結…）通常也會改內容，一律算改動
    f.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.picker .chip, .picker .plist *, .chips *, [data-dirty], button[type=button], .chip')) mark(e); });
    f.addEventListener('drop', mark);   // 拖圖片當立繪、拖曳調整連結順序
    document.addEventListener('drop', function (e) { if (f.querySelector('#portraitBox') ) mark(e); });
    f.addEventListener('submit', function () { f.classList.remove('dirty'); });
  });
})();
