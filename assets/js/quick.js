/* 前台快速編輯（只在登入後載入）：角色視窗、燈箱內的圖片編輯 */
(function () {
  'use strict';
  var K = window.AdminKit;
  if (!K) return;
  var el = K.el, post = K.post;
  // 小圖示（和 PHP 的 icon() 同一套線條風格）
  var ICONS = {
    half: '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/>',
    sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    moon: '<path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/>',
    pin: '<path d="M9 3h6l-1 6 3 3H7l3-3z"/><path d="M12 12v8"/>'
  };
  function svgIcon(name, size) {
    return '<svg class="ic" viewBox="0 0 24 24" width="' + size + '" height="' + size + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
  }
  var CHARS = window.CHARS || [], PLAYERS = window.PLAYERS || [], SCENARIOS = window.SCENARIOS || [], AUTHORS = window.AUTHORS || [];
  if (!document.getElementById('aList')) {
    var adl = el('datalist'); adl.id = 'aList';
    AUTHORS.forEach(function (n) { var o = el('option'); o.value = n; adl.appendChild(o); });
    document.body.appendChild(adl);
  }
  if (!document.getElementById('scList')) {
    var dl = el('datalist'); dl.id = 'scList';
    SCENARIOS.forEach(function (n) { var o = el('option'); o.value = n; dl.appendChild(o); });
    document.body.appendChild(dl);
  }

  function findChar(id) {
    for (var i = 0; i < CHARS.length; i++) if (CHARS[i].id === id) return CHARS[i];
    return null;
  }
  function labelled(text, node) {
    var l = el('label');
    l.appendChild(document.createTextNode(text));
    l.appendChild(node);
    return l;
  }

  /* 挑圖視窗的小頁籤：「這位角色」／「共用」（沒標角色的圖片）。shared 為 null（例如換立繪）就不顯示頁籤。fill(list) 負責把格子畫進 grid */
  function pickTabs(box, name, mine, shared, fill) {
    if (!shared) { fill(mine); return; }
    var bar = el('div', 'vertabs pk-tabs');
    [[name, mine], ['共用', shared]].forEach(function (t, i) {
      var b = el('button', 'vtab sm' + (i === 0 ? ' on' : ''), t[0] + ' ' + t[1].length); b.type = 'button';
      b.onclick = function () { [].forEach.call(bar.children, function (x) { x.classList.toggle('on', x === b); }); fill(t[1]); };
      bar.appendChild(b);
    });
    box.appendChild(bar);
    if (!mine.length && shared.length) bar.children[1].click(); else fill(mine);
  }

  /* ---------- 角色頁：挑一張這位角色的圖當立繪或背景，或上傳新的 ---------- */
  function openPick(isBg) {
    var P = window.CHAR_PORTRAIT;
    var cur = isBg ? P.bg : P.current, what = isBg ? '背景' : '立繪';
    closeModal();
    modal = el('div', 'qmodal');
    var box = el('div', 'qbox');
    box.appendChild(el('h3', '', '更換' + what + '：' + P.name));
    var msg = el('div', 'dim', (P.imgs.length || (isBg && P.bgs && P.bgs.length)) ? '點一張圖就設為' + what + '（目前的有外框標示）。' : '這位角色還沒有圖片，可以直接上傳。');
    box.appendChild(msg);
    var fit = P.bg ? (P.bgfit || 'cover') : 'contain';   // 還沒有背景時，預設完整顯示
    if (isBg) {   // 背景的顯示方式：填滿（可能裁切）或完整顯示
      var fr = el('div', 'fitrow'); fr.appendChild(el('span', 'dim', '顯示方式'));
      [['cover', '填滿'], ['contain', '完整顯示（不裁切）']].forEach(function (o) {
        var b = el('button', 'chip' + (fit === o[0] ? ' on' : ''), o[1]); b.type = 'button';
        b.onclick = function () {
          fit = o[0];
          [].forEach.call(fr.querySelectorAll('.chip'), function (x) { x.classList.toggle('on', x === b); });
          if (P.bg) { msg.textContent = '處理中…'; post({ do: 'char_bg', char: P.char, fit: fit }).then(function (r) { if (r.ok) location.reload(); else msg.textContent = r.msg || '設定失敗'; }); }
        };
        fr.appendChild(b);
      });
      box.appendChild(fr);
    }
    function setIt(id) {
      msg.textContent = '處理中…';
      var data = { do: isBg ? 'char_bg' : 'portrait', char: P.char, id: id };
      if (isBg) data.fit = fit;
      post(data).then(function (r) {
        if (r.ok) location.reload(); else msg.textContent = r.msg || '設定失敗';
      });
    }
    var grid = el('div', 'pgrid');
    // 背景：這位角色的「背景」類型排前面，再來是他的其他圖片；沒標角色的圖片放在「共用」頁籤（一樣「背景」排前面）
    var mine = isBg ? P.imgs.filter(function (im) { return im.kind === '背景'; }).concat(P.imgs.filter(function (im) { return im.kind !== '背景'; })) : P.imgs;
    pickTabs(box, P.name, mine, isBg ? (P.bgs || []) : null, function (list) {
      grid.innerHTML = '';
      if (!list.length) grid.appendChild(el('div', 'dim pempty', isBg ? '還沒有沒標角色的圖片。' : '這位角色還沒有圖片。'));
      list.forEach(function (im) {
        var b = el('button', 'pcell' + (im.id === cur ? ' cur' : '') + (im.nsfw ? ' nsfw' : '')); b.type = 'button';
        var i = el('img'); i.src = im.thumb; i.alt = im.title; i.loading = 'lazy';
        b.appendChild(i); b.appendChild(el('span', '', im.kind));
        b.title = im.title;
        b.onclick = function () { if (im.id !== cur) setIt(im.id); else closeModal(); };
        grid.appendChild(b);
      });
    });
    var scroller = el('div', 'pscroll'); scroller.appendChild(grid);
    box.appendChild(scroller);
    // 上傳：選好檔案就直接上傳並套用（不用再按一次按鈕）
    var upBtn = el('label', 'btn sm', '上傳新的' + what + '…');
    var up = el('input'); up.type = 'file'; up.accept = 'image/*'; up.hidden = true; upBtn.appendChild(up);
    up.onchange = function () {
      if (!up.files || !up.files[0]) return;
      msg.textContent = '上傳中…';
      var fd = new FormData();
      fd.append('do', 'upload'); fd.append('kind', isBg ? 'bg' : 'portrait'); fd.append('chars', String(P.char));
      fd.append('file', up.files[0]); fd.append('csrf', APP.csrf);
      K.send(fd).then(function (u) { if (u.ok) setIt(u.id); else msg.textContent = u.msg || '上傳失敗'; up.value = ''; });
    };
    var row = el('div', 'actions'); row.appendChild(upBtn);
    box.appendChild(row);
    var act = el('div', 'actions');
    if (isBg && P.bg) {
      var adj = el('button', 'btn sm', '調整明顯程度與位置'); adj.type = 'button';
      adj.onclick = function () { closeModal(); openAdjust(); };
      act.appendChild(adj);
    }
    var none = el('button', 'btn ghost sm', '不使用' + what); none.type = 'button';
    none.onclick = function () { if (isBg || confirm('取消' + what + '？圖片仍會留在圖庫。')) setIt(0); };
    var cl = el('button', 'btn ghost sm', '關閉'); cl.type = 'button'; cl.onclick = closeModal;
    act.appendChild(none); act.appendChild(cl);
    box.appendChild(act);
    modal.appendChild(box);
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) closeModal(); });
    document.body.appendChild(modal);
    document.body.style.overflow = 'hidden';
  }
  /* 背景調整：右下角的小面板（實作在 bgadjust.js，總覽的全站背景也用同一個） */
  function openAdjust() {
    var P = window.CHAR_PORTRAIT, bg = document.querySelector('.cbg');
    if (!bg || !window.BgAdjust) return;
    window.BgAdjust({
      bg: bg, title: '調整背景', pm: P.bgpm,
      v: { op: P.bgop, x: P.bgx, y: P.bgy, z: P.bgz || 100, fit: P.bgfit, bl: P.bgbl || 0 },
      defaults: { op: 20, x: 50, y: 50, z: 100, fit: 'contain', bl: 0 }, defaultsTip: '明顯程度 20%、置中、完整顯示、縮放 100%、不模糊（按儲存才會生效）',
      save: function (v, ar) {
        return post({ do: 'char_bg', char: P.char, op: v.op, x: v.x, y: v.y, zoom: v.z, fit: v.fit, pm: ar ? 2 : 0, blur: Math.round(v.bl) }).then(function (r) {
          if (r.ok) { P.bgop = v.op; P.bgx = v.x; P.bgy = v.y; P.bgz = v.z; P.bgfit = v.fit; P.bgpm = ar ? 2 : 0; P.bgbl = Math.round(v.bl); }
          return r;
        });
      }
    });
  }

  /* 背景可以疊很多層：右下角的圖層面板（實作在 bglayers.js） */
  function openBgLayers() {
    var P = window.CHAR_PORTRAIT;
    if (!window.BgLayers) return;
    window.BgLayers({
      title: '角色頁背景', cid: +P.char, cname: P.name, sel: '.cbg', cls: 'cbg', layers: P.bgLayers || [], kinds: P.kinds, defaults: { op: 20, fit: 'contain' },
      saved: function (full) { P.bgLayers = full; },
      save: function (list) { return post({ do: 'bgs_save', type: 'char', char: P.char, layers: JSON.stringify(list) }); }
    });
  }

  /* 小貼紙：把這位角色的圖片放在頁面任何地方。拖曳移動、右下角的圓點調大小，面板可旋轉、調圖層、刪除；按儲存才寫入 */
  function openStickers() {
    var P = window.CHAR_PORTRAIT, layer = document.getElementById('stkLayer');
    if (!layer || document.querySelector('.stkpanel')) return;
    [].forEach.call(layer.querySelectorAll('.stk-vframe'), function (x) { x.remove(); });   // 訪客拖動用的選取框不要算進去
    var orig = layer.innerHTML, sel = null;
    document.body.classList.add('stk-editing');
    function data(img) { return { x: +img.getAttribute('data-x'), y: +img.getAttribute('data-y'), w: +img.getAttribute('data-w'), rot: +img.getAttribute('data-rot') }; }
    function put(img, d) {
      ['x', 'y', 'w', 'rot'].forEach(function (k) { img.setAttribute('data-' + k, String(Math.round(d[k] * 1000) / 1000)); });
      img.style.left = d.x + '%'; img.style.top = d.y + 'px'; img.style.width = d.w + 'px';
      img.style.transform = 'translate(-50%,-50%) rotate(' + d.rot + 'deg)';
      if (img === sel) place();
    }
    // 選取框與調大小的圓點
    var frame = el('div', 'stk-frame'), knob = el('span', 'stk-knob');
    frame.appendChild(knob); layer.appendChild(frame); frame.hidden = true;
    function place() {
      if (!sel) { frame.hidden = true; return; }
      var d = data(sel);
      frame.hidden = false;
      frame.style.left = d.x + '%'; frame.style.top = d.y + 'px';
      frame.style.width = sel.offsetWidth + 'px'; frame.style.height = sel.offsetHeight + 'px';
      frame.style.transform = 'translate(-50%,-50%) rotate(' + d.rot + 'deg)';
    }
    function pick(img) {
      sel = img; place(); sync(); if (typeof renderList === 'function') renderList();
    }
    // 面板
    var pn = el('div', 'bgadj stkpanel');
    var hd = el('div', 'bgadj-h'); hd.appendChild(el('h3', '', '小貼紙')); pn.appendChild(hd);
    // 收合：只留標題和「儲存／取消」，方便看整頁效果
    var fold = el('button', 'btn ghost sm bgfold', '收合'); fold.type = 'button';   // 和背景調整一樣：放在最下面那排的最右邊
    fold.onclick = function () { var c = pn.classList.toggle('folded'); fold.textContent = c ? '展開' : '收合'; };
    var add = el('button', 'btn sm', '＋ 加一張'); add.type = 'button';
    pn.appendChild(add);
    // 元件總覽：最上層排在最上面；拖左邊的 ⋮⋮ 可以調整上下層，點一列就選取那張貼紙
    var ovT = el('div', 'stk-ovt', '元件總覽'), ov = el('div', 'stk-ov');
    pn.appendChild(ovT); pn.appendChild(ov);
    function renderList() {
      ov.textContent = '';
      var list = stickers().slice().reverse();
      ovT.textContent = '元件總覽（' + list.length + '）';
      list.forEach(function (img, i) {
        var row = el('div', 'stk-row' + (img === sel ? ' on' : ''));
        row._stk = img;
        var hdl = el('span', 'stk-hdl', '⋮⋮'); hdl.title = '拖曳調整上下層';
        var th = el('img'); th.src = img.src; th.alt = '';
        var nm = el('span', 'stk-nm', (i === 0 ? '最上層' : (i === list.length - 1 ? '最下層' : '第 ' + (i + 1) + ' 層')));
        // 固定／可拖動：點一下切換（固定＝大家看到的位置不動；可拖動＝訪客能拖，重新整理回原位）
        var mvOn = img.getAttribute('data-mv') === '1';
        var fx = el('button', 'stk-fix' + (mvOn ? '' : ' on'), ''); fx.type = 'button';
        fx.innerHTML = mvOn ? '可拖動' : svgIcon('pin', 14) + ' 固定';
        fx.title = '點一下切換：固定／訪客可拖動';
        fx.onclick = function (e) {
          e.stopPropagation();
          var nowMv = img.getAttribute('data-mv') !== '1';
          img.setAttribute('data-mv', nowMv ? '1' : '0'); img.classList.toggle('stk-move', nowMv);
          if (img === sel) fix.checked = !nowMv;
          renderList();
        };
        row.appendChild(hdl); row.appendChild(th); row.appendChild(nm); row.appendChild(fx);
        row.onclick = function () { pick(img); };
        hdl.addEventListener('pointerdown', function (e) { startSort(e, row); });
        ov.appendChild(row);
      });
      if (!list.length) ov.appendChild(el('div', 'dim', '還沒有貼紙'));
    }
    // 拖曳排序（滑鼠、觸控都可以）
    function startSort(e, row) {
      e.preventDefault(); e.stopPropagation();
      row.classList.add('moving');
      function mv(ev) {
        var rows = [].slice.call(ov.querySelectorAll('.stk-row'));
        for (var i = 0; i < rows.length; i++) {
          var b = rows[i].getBoundingClientRect();
          if (rows[i] !== row && ev.clientY > b.top && ev.clientY < b.bottom) {
            ov.insertBefore(row, ev.clientY < b.top + b.height / 2 ? rows[i] : rows[i].nextSibling);
            break;
          }
        }
      }
      function upH() {
        document.removeEventListener('pointermove', mv);
        row.classList.remove('moving');
        // 依清單順序重排圖層：清單最下面的放最底
        [].slice.call(ov.querySelectorAll('.stk-row')).reverse().forEach(function (rw) { layer.insertBefore(rw._stk, frame); });
        place(); renderList();
      }
      document.addEventListener('pointermove', mv);
      document.addEventListener('pointerup', upH, { once: true });
    }
    var tip = el('div', 'dim', '拖曳貼紙移動位置；拉右下角圓點可以同時調大小和旋轉（按住 Shift 每次轉 15°）。'); pn.appendChild(tip);
    // 數字框：拉桿旁可以直接輸入數字
    function numBox(min, max, step, unit) {
      var b = el('b'), n = el('input'); n.type = 'number'; n.className = 'snum'; n.min = min; n.max = max; n.step = step;
      b.appendChild(n); b.appendChild(el('i', '', unit)); return { b: b, n: n };
    }
    var rotL = el('label'), rotT = el('span', '', '旋轉'), rotNB = numBox(-180, 180, 1, '°'), rot = el('input');
    rot.type = 'range'; rot.min = -180; rot.max = 180; rot.step = 1;
    rotT.appendChild(rotNB.b); rotL.appendChild(rotT); rotL.appendChild(rot); pn.appendChild(rotL);
    // 縮放：寬度 8–4000px。拉桿用對數刻度（小的時候也能細調），數字框是實際寬度
    var W_MIN = 8, W_MAX = 4000, szL = el('label'), szT = el('span', '', '縮放（寬度）'), szNB = numBox(W_MIN, W_MAX, 1, 'px'), sz = el('input');
    sz.type = 'range'; sz.min = 0; sz.max = 1000; sz.step = 1;
    szT.appendChild(szNB.b); szL.appendChild(szT); szL.appendChild(sz); pn.appendChild(szL);
    function w2t(w) { return Math.round(1000 * Math.log(Math.max(W_MIN, Math.min(W_MAX, w)) / W_MIN) / Math.log(W_MAX / W_MIN)); }
    function t2w(t) { return Math.round(W_MIN * Math.pow(W_MAX / W_MIN, t / 1000)); }
    function w2ui(w) { sz.value = w2t(w); szNB.n.value = w; }
    var fixL = el('label', 'check'), fix = el('input'); fix.type = 'checkbox';
    fixL.appendChild(fix); fixL.appendChild(document.createTextNode(' 固定元件'));
    fixL.title = '勾選：大家看到的位置都固定不動。不勾：訪客可以拖著玩，重新整理就回到儲存時的位置';
    pn.appendChild(fixL);
    fix.onchange = function () { if (!sel) return; sel.setAttribute('data-mv', fix.checked ? '0' : '1'); sel.classList.toggle('stk-move', !fix.checked); renderList(); };
    var tools = el('div', 'actions');
    var up = el('button', 'btn ghost sm', '移到最上層'); up.type = 'button';
    var down = el('button', 'btn ghost sm', '移到最下層'); down.type = 'button';
    var del = el('button', 'btn ghost sm danger', '刪除'); del.type = 'button';
    tools.appendChild(up); tools.appendChild(down); tools.appendChild(del); pn.appendChild(tools);
    var act = el('div', 'actions stk-main-act'), msg = el('div', 'dim');
    var save = el('button', 'btn primary sm', '儲存'); save.type = 'button';
    var cancel = el('button', 'btn ghost sm', '取消'); cancel.type = 'button';
    act.appendChild(save); act.appendChild(cancel); act.appendChild(fold); pn.appendChild(act); pn.appendChild(msg);
    function sync() {
      var on = !!sel;
      rotL.hidden = szL.hidden = tools.hidden = fixL.hidden = !on;
      if (on) { var dd = data(sel); rot2ui(dd.rot); w2ui(dd.w); fix.checked = sel.getAttribute('data-mv') !== '1'; }
    }
    function rot2ui(v) { rot.value = v; rotNB.n.value = v; }
    rot.oninput = function () { if (!sel) return; var d = data(sel); d.rot = +rot.value; rotNB.n.value = d.rot; put(sel, d); };
    rotNB.n.oninput = function () { if (!sel) return; var v = parseFloat(rotNB.n.value); if (isNaN(v)) return; var d = data(sel); d.rot = Math.max(-180, Math.min(180, Math.round(v))); rot.value = d.rot; put(sel, d); };
    rotNB.n.onchange = function () { if (sel) rotNB.n.value = data(sel).rot; };
    sz.oninput = function () { if (!sel) return; var d = data(sel); d.w = t2w(+sz.value); szNB.n.value = d.w; put(sel, d); };
    szNB.n.oninput = function () { if (!sel) return; var v = parseFloat(szNB.n.value); if (isNaN(v)) return; var d = data(sel); d.w = Math.max(W_MIN, Math.min(W_MAX, Math.round(v))); sz.value = w2t(d.w); put(sel, d); };
    szNB.n.onchange = function () { if (sel) szNB.n.value = data(sel).w; };
    up.onclick = function () { if (sel) { layer.insertBefore(sel, frame); place(); renderList(); } };
    down.onclick = function () { if (sel) { layer.insertBefore(sel, layer.firstChild); place(); renderList(); } };
    del.onclick = function () { if (sel) { sel.remove(); sel = null; place(); sync(); renderList(); } };
    function stickers() { return [].slice.call(layer.querySelectorAll('img.stk')); }
    // 加一張：從這位角色的圖片挑
    add.onclick = function () {
      closeModal();
      modal = el('div', 'qmodal');
      var box = el('div', 'qbox');
      box.appendChild(el('h3', '', '挑一張圖當貼紙'));
      // 這位角色的「元件」排前面，再來是他的其他圖片；沒標角色的圖片放在「共用」頁籤（一樣「元件」排前面）
      var mine = P.imgs.filter(function (im) { return im.kind === '元件'; }).concat(P.imgs.filter(function (im) { return im.kind !== '元件'; }));
      box.appendChild(el('div', 'dim', (mine.length || (P.els && P.els.length)) ? '去背的 PNG 最適合當貼紙。' : '這位角色還沒有圖片，也還沒有沒標角色的圖片。'));
      var grid = el('div', 'pgrid');
      pickTabs(box, P.name, mine, P.els || [], function (list) {
        grid.innerHTML = '';
        if (!list.length) grid.appendChild(el('div', 'dim pempty', '還沒有沒標角色的圖片。'));
        list.forEach(cell);
      });
      function cell(im) {
        var b = el('button', 'pcell' + (im.nsfw ? ' nsfw' : '')); b.type = 'button';
        var i = el('img'); i.src = im.thumb; i.alt = im.title; i.loading = 'lazy';
        b.appendChild(i); b.appendChild(el('span', '', im.kind)); b.title = im.title;
        b.onclick = function () {
          closeModal();
          var img = el('img', 'stk'); img.src = im.full; img.alt = ''; img.setAttribute('data-img', im.id); img.setAttribute('data-mv', '0');
          var r = layer.getBoundingClientRect();
          // 放在目前畫面的正中間
          put(img, { x: Math.round((window.innerWidth / 2 - r.left) / r.width * 1000) / 10, y: Math.round(window.innerHeight / 2 - r.top), w: 140, rot: 0 });
          layer.insertBefore(img, frame);
          img.onload = place;
          pick(img);
        };
        grid.appendChild(b);
      }
      var sc = el('div', 'pscroll'); sc.appendChild(grid); box.appendChild(sc);
      var a2 = el('div', 'actions'), cl = el('button', 'btn ghost sm', '關閉'); cl.type = 'button'; cl.onclick = closeModal;
      a2.appendChild(cl); box.appendChild(a2);
      modal.appendChild(box);
      modal.addEventListener('mousedown', function (e) { if (e.target === modal) closeModal(); });
      document.body.appendChild(modal);
    };
    // 拖曳移動、拉圓點調大小
    var drag = null;
    function onDown(e) {
      var t = e.target;
      if (t === knob) {
        e.preventDefault(); e.stopPropagation();
        var d = data(sel), r = sel.getBoundingClientRect();
        var cx = r.left + r.width / 2, cy = r.top + r.height / 2;
        drag = { mode: 'size', cx: cx, cy: cy, d0: Math.hypot(e.clientX - cx, e.clientY - cy), a0: Math.atan2(e.clientY - cy, e.clientX - cx), w0: d.w, r0: d.rot };
      } else if (t.classList && t.classList.contains('stk') && layer.contains(t)) {
        e.preventDefault();
        pick(t);
        drag = { mode: 'move', x: e.clientX, y: e.clientY, d0: data(t), lw: layer.getBoundingClientRect().width };
      } else return;
      if (DS) DS.start(e, moveTo);
      document.addEventListener('pointermove', onMove);
      document.addEventListener('pointerup', onUp, { once: true });
    }
    // 拖曳時可以捲動頁面（滾輪、拖到畫面上下邊緣自動捲），貼紙跟著游標
    var DS = window.DragScroll || null;
    function onMove(e) { if (!drag || !sel) return; if (DS) DS.move(e); moveTo(e); }
    function moveTo(e) {
      if (!drag || !sel) return;
      var d = data(sel), dy = DS ? DS.dy() : 0;
      if (drag.mode === 'move') {
        d.x = drag.d0.x + (e.clientX - drag.x) / drag.lw * 100;
        d.y = drag.d0.y + (e.clientY - drag.y) + dy;
      } else {
        // 圓點離中心的距離決定大小，繞著中心轉的角度決定旋轉；按住 Shift 時每 15° 一格
        var cy = drag.cy - dy, dist = Math.hypot(e.clientX - drag.cx, e.clientY - cy);
        d.w = Math.max(8, Math.min(4000, Math.round(drag.w0 * dist / (drag.d0 || 1))));
        var rot = drag.r0 + (Math.atan2(e.clientY - cy, e.clientX - drag.cx) - drag.a0) * 180 / Math.PI;
        if (e.shiftKey) rot = Math.round(rot / 15) * 15;
        d.rot = Math.round(((rot % 360) + 540) % 360 - 180);
        rot2ui(d.rot); w2ui(d.w);
      }
      put(sel, d);
    }
    function onUp() { drag = null; if (DS) DS.stop(); document.removeEventListener('pointermove', onMove); }
    layer.addEventListener('pointerdown', onDown);
    function finish() {
      layer.removeEventListener('pointerdown', onDown);
      frame.remove(); pn.remove();
      document.body.classList.remove('stk-editing');
    }
    cancel.onclick = function () { finish(); layer.innerHTML = orig; };
    save.onclick = function () {
      var list = stickers().map(function (img) { var d = data(img); return { image_id: +img.getAttribute('data-img'), x: d.x, y: d.y, w: d.w, rot: d.rot, movable: img.getAttribute('data-mv') === '1' ? 1 : 0 }; });
      msg.textContent = '儲存中…';
      post({ do: 'stickers_save', char: P.char, data: JSON.stringify(list) }).then(function (r) {
        if (r.ok) { msg.textContent = '已儲存 ' + r.n + ' 張貼紙'; finish(); location.reload(); } else msg.textContent = r.msg || '儲存失敗';
      }, function () { msg.textContent = '儲存失敗'; });
    };
    sync(); renderList();
    document.body.appendChild(pn);
    if (!stickers().length) add.onclick();
  }

  if (window.CHAR_PORTRAIT) {
    var pbtn = document.getElementById('pchange'), bbtn = document.getElementById('bgchange'), sbtn = document.getElementById('stkchange');
    if (sbtn) sbtn.onclick = openStickers;
    if (pbtn) pbtn.onclick = function () { openPick(false); };
    if (bbtn) bbtn.onclick = openBgLayers;
    // 這一頁的亮暗：跟隨全站 → 固定淺色 → 固定深色，存在伺服器，訪客看到的也一樣
    var tbtn = document.getElementById('thchange');
    if (tbtn) {
      var TH = { '': ['half', '跟隨全站'], light: ['sun', '固定淺色'], dark: ['moon', '固定深色'] };
      var show = function () { var v = tbtn.getAttribute('data-v') || ''; tbtn.innerHTML = svgIcon(TH[v][0], 15) + ' ' + TH[v][1]; };
      show();
      tbtn.onclick = function () {
        var v = tbtn.getAttribute('data-v') || '', next = v === '' ? 'light' : v === 'light' ? 'dark' : '';
        post({ do: 'char_theme', char: window.CHAR_PORTRAIT.char, v: next }).then(function (r) {
          if (!r.ok) return;
          tbtn.setAttribute('data-v', next); show();
          var R = document.documentElement, t = next;
          if (!t) { try { t = localStorage.getItem('theme'); } catch (e) {} if (t !== 'dark' && t !== 'light') t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; R.removeAttribute('data-page-theme'); }
          else R.setAttribute('data-page-theme', t);
          R.setAttribute('data-theme', t);
        });
      };
    }
  }

  /* ---------- 角色快速編輯視窗 ---------- */
  var modal = null;
  function closeModal() {
    if (!modal) return;
    modal.parentNode.removeChild(modal);
    modal = null;
    document.body.style.overflow = '';
  }
  function openChar(id) {
    var c = id ? findChar(id) : null;
    var modalWasEdit = !!id;
    if (id && !c) { alert('找不到這位角色的資料，請重新整理頁面'); return; }
    closeModal();
    modal = el('div', 'qmodal');
    var form = el('form', 'qbox');
    form.appendChild(el('h3', '', c ? '快速編輯：' + c.name : '新增角色'));

    var name = el('input'); name.value = c ? c.name : ''; name.required = true; name.maxLength = 100;
    var sub = el('input'); sub.value = c ? c.sub : ''; sub.maxLength = 100;
    var pl = el('input'); pl.value = c ? c.pl : ''; pl.placeholder = '例如：小明'; pl.maxLength = 100;
    var url = el('input'); url.type = 'url'; url.value = c ? c.url : ''; url.placeholder = 'https://docs.google.com/spreadsheets/d/…';
    var note = el('textarea'); note.rows = 4; note.value = c ? c.note : '';

    form.appendChild(labelled('角色名稱 *', name));
    form.appendChild(labelled('別名／英文名', sub));
    form.appendChild(labelled('PL（玩家，一位）', pl));
    if (PLAYERS.length) {
      var row = el('div', 'plpick');
      row.appendChild(el('span', 'dim', '已有的 PL：'));
      PLAYERS.forEach(function (p) {
        var b = el('button', 'chip', p);
        b.type = 'button';
        b.onclick = function () { pl.value = p; };
        row.appendChild(b);
      });
      form.appendChild(row);
    }
    form.appendChild(labelled('角色卡連結（貼上 Google 試算表網址可自動讀名稱）', url));
    var sheetRow = el('div', 'sheet-read');
    var sheetBtn = el('button', 'btn sm', '從試算表讀取名稱與 PL'); sheetBtn.type = 'button';
    var sheetMsg = el('span', 'dim', '');
    sheetRow.appendChild(sheetBtn); sheetRow.appendChild(sheetMsg);
    form.appendChild(sheetRow);
    K.bindSheet(url, name, pl, sheetMsg, sheetBtn);
    form.appendChild(labelled('備註', note));

    var pfile = el('input'); pfile.type = 'file'; pfile.accept = 'image/*';
    var purl = el('input'); purl.placeholder = '或貼圖片網址 https://…';
    var pdl = el('input'); pdl.type = 'checkbox'; pdl.checked = true;
    var pdlLabel = el('label', 'check'); pdlLabel.appendChild(pdl); pdlLabel.appendChild(document.createTextNode(' 網址圖片下載到本機（建議）'));
    var pbox = el('fieldset'); pbox.appendChild(el('legend', '', '立繪（選填，會取代現有的立繪）'));
    pbox.appendChild(pfile); pbox.appendChild(purl); pbox.appendChild(pdlLabel);
    form.appendChild(pbox);

    var err = el('div', 'err');
    var actions = el('div', 'actions stick');
    var save = el('button', 'btn primary', '儲存');
    var cancel = el('button', 'btn ghost', '取消'); cancel.type = 'button';
    cancel.onclick = closeModal;
    actions.appendChild(save); actions.appendChild(cancel);
    if (c) {
      var full = el('a', 'btn ghost', '完整編輯頁（含立繪）');
      full.href = APP.base + 'admin/character.php?id=' + c.id;
      actions.appendChild(full);
    }
    actions.appendChild(err); form.appendChild(actions);   // 錯誤訊息跟著按鈕列一起固定在視窗底部，不會被捲到畫面外

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      save.disabled = true; err.textContent = '';
      post({ do: 'char_save', id: id || 0, name: name.value, name_sub: sub.value, sheet_url: url.value, pl: pl.value, note: note.value })
        .then(function (r) {
          if (!r.ok) { err.textContent = r.msg || '儲存失敗'; save.disabled = false; return null; }
          id = r.id;   // 之後若立繪失敗要重試，就會是更新這位角色，不會重複新增
          var file = pfile.files && pfile.files[0], pu = purl.value.trim();
          if (!file && !pu) return { ok: true };
          err.textContent = '儲存完成，上傳立繪中…';
          var up;
          if (file) {
            var fd = new FormData();
            fd.append('do', 'upload'); fd.append('kind', 'portrait'); fd.append('chars', String(id));
            fd.append('file', file); fd.append('csrf', APP.csrf);
            up = K.send(fd);
          } else {
            up = post({ do: 'add_url', url: pu, download: pdl.checked ? 1 : 0, kind: 'portrait', chars: String(id) });
          }
          return up.then(function (u) {
            if (!u.ok) return { ok: false, msg: '角色已儲存，但立繪沒有成功：' + (u.msg || '未知原因') };
            return post({ do: 'portrait', char: id, id: u.id });
          });
        })
        .then(function (r) {
          if (r === null) return;
          if (r.ok) { if (modalWasEdit) location.reload(); else location.href = APP.base + 'character.php?id=' + id; }
          else { err.textContent = r.msg || '立繪設定失敗'; save.disabled = false; }
        });
    });
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) closeModal(); });
    modal.appendChild(form);
    document.body.appendChild(modal);
    document.body.style.overflow = 'hidden';
    name.focus();
  }
  document.addEventListener('keydown', function (e) { if (modal && e.key === 'Escape') closeModal(); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-qe]') : null;
    if (b) { e.preventDefault(); openChar(parseInt(b.getAttribute('data-qe'), 10)); return; }
    if (e.target.closest && e.target.closest('[data-qe-new]')) { e.preventDefault(); openChar(0); }
  });

  /* ---------- 角色頁：拖曳上傳並自動標上這位角色 ---------- */
  var qu = document.getElementById('charUpload') || document.getElementById('scUpload');
  if (qu && K.makeUploader) {
    var cid = parseInt(qu.getAttribute('data-char'), 10), presetSc = qu.getAttribute('data-sc') || '';
    var forSc = !!presetSc;
    var kindSel = el('select');
    Object.keys(APP.kinds || {}).forEach(function (k) {
      var o = el('option', '', APP.kinds[k]); o.value = k;
      if (k === 'art') o.selected = true;
      kindSel.appendChild(o);
    });
    var pk = el('div', 'picker pop');
    pk.setAttribute('data-selected', JSON.stringify(forSc ? [] : [cid]));
    K.initPicker(pk);
    var cw = el('div');
    cw.appendChild(el('div', '', forSc ? '角色標籤（選填；劇本裡出現過的角色會排在前面）' : '角色標籤（已預選這位角色，群像圖可以再加其他角色）'));
    cw.appendChild(pk);

    var upSc = el('input'); upSc.setAttribute('list', 'scList'); upSc.maxLength = 200; upSc.placeholder = '例如：雨夜之後'; upSc.value = presetSc;
    var drop = el('div', 'drop');
    drop.appendChild(el('p', '', '把圖片拖到這裡，或'));
    var pickBtn = el('button', 'btn', '選擇檔案'); pickBtn.type = 'button';
    var fileIn = el('input'); fileIn.type = 'file'; fileIn.accept = 'image/*'; fileIn.multiple = true; fileIn.hidden = true;
    drop.appendChild(pickBtn); drop.appendChild(fileIn);
    drop.appendChild(el('p', 'dim', '類型選「立繪」且這位角色還沒有立繪時，第一張會自動設為立繪'));

    var urls = el('textarea'); urls.rows = 3; urls.placeholder = '或貼上圖片網址，一行一個';
    var dl = el('input'); dl.type = 'checkbox'; dl.checked = true;
    var dlLabel = el('label', 'check'); dlLabel.appendChild(dl); dlLabel.appendChild(document.createTextNode(' 下載到本機（建議；Discord 等網站的連結會失效）'));
    var addUrl = el('button', 'btn', '加入網址'); addUrl.type = 'button';

    var queue = el('ul', 'queue'), summary = el('p', 'dim');
    var reload = el('button', 'btn primary', '重新整理，看看新圖片'); reload.type = 'button'; reload.hidden = true;
    reload.onclick = function () { location.reload(); };

    var uploader = K.makeUploader(queue, summary, function () {
      return { kind: kindSel.value, chars: pk.getValue().join(','), sc: upSc.value.trim() };
    }, function (ok, fail) {
      if (!fail) setTimeout(function () { location.reload(); }, 700);   // 全部成功就直接重新整理
      else reload.hidden = false;                                       // 有失敗的留著清單讓你看原因
    });

    pickBtn.onclick = function () { fileIn.click(); };
    fileIn.onchange = function () { uploader.addFiles(fileIn.files); fileIn.value = ''; };
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
    // 檔案丟在上傳框裡或頁面任何地方，都交給下面的整頁拖曳處理（避免重複上傳）
    addUrl.onclick = function () { uploader.addUrls(urls.value, dl.checked); urls.value = ''; };
    if (K.pageDrop) K.pageDrop(forSc ? '放開就上傳到這個劇本／活動' : '放開就上傳到這位角色', function (files, links) {
      var box = qu.closest('details'); if (box) box.open = true;
      if (files.length) uploader.addFiles(files);
      if (links) uploader.addUrls(links, dl.checked);
      qu.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    qu.appendChild(labelled('類型', kindSel));
    qu.appendChild(cw);
    qu.appendChild(labelled('關聯劇本／活動（選填，多個用頓號分隔）', upSc));
    qu.appendChild(drop);
    qu.appendChild(urls); qu.appendChild(dlLabel); qu.appendChild(addUrl);
    qu.appendChild(queue); qu.appendChild(summary); qu.appendChild(reload);
    if (K.refreshBoost) K.refreshBoost();   // 預填了劇本／活動：讓角色挑選器把相關角色排前面
  }

  /* ---------- 燈箱內的圖片快速編輯 ---------- */
  document.addEventListener('lb:show', function (ev) {
    var d = ev.detail.data, cap = ev.detail.cap, tile = ev.detail.tile, lb = ev.detail.box;
    if (!d.id) return;   // 角色頁最上方的立繪不是圖庫裡的圖片，沒有編輯區
    var wrap = el('div', 'lb-qe');
    var tgl = el('button', 'btn sm', '快速編輯'); tgl.type = 'button';
    var panel = el('div', 'lb-edit'); panel.hidden = true;
    wrap.appendChild(panel);
    // 按鈕放進最後一列（和開啟原圖、下載等小圖示同一排）
    var row = cap.querySelector('.lb-tools') || cap;
    var sep = el('span', 'lbsep'); row.appendChild(sep);
    row.appendChild(tgl);
    if (window.TrpgEditor) {
      var edb = el('button', 'btn sm', '用編輯器編輯'); edb.type = 'button';
      var est = el('span', 'dim lb-est');
      edb.onclick = function () {
        window.TrpgEditor.open({ id: d.id, src: d.full, name: String(d.full || 'image.png').split(/[?#]/)[0].split('/').pop() || 'image.png' },
          function (t, href) { if (!est.isConnected) return window.TrpgEditor.toast(t, href); est.textContent = t; if (href) { est.appendChild(document.createTextNode(' ')); var a = el('a', '', '看新圖片'); a.href = href; est.appendChild(a); } });
      };
      row.appendChild(edb);
      wrap.appendChild(est);
    }
    cap.appendChild(wrap);
    var built = false;

    tgl.onclick = function () {
      if (!built) { build(); built = true; }
      panel.hidden = !panel.hidden;
      lb.classList.toggle('editing', !panel.hidden);
    };

    function build() {
      var title = el('input'); title.value = d.title || ''; title.maxLength = 200;
      var kind = el('select');
      Object.keys(APP.kinds || {}).forEach(function (k) {
        var o = el('option', '', APP.kinds[k]); o.value = k;
        if (APP.kinds[k] === d.kind) o.selected = true;
        kind.appendChild(o);
      });
      var sc = el('input'); sc.value = (d.sc || []).map(function (x) { return x.name; }).join('、'); sc.setAttribute('list', 'scList'); sc.maxLength = 200; sc.placeholder = '例如：雨夜之後';
      var au = el('input'); au.value = d.author || ''; au.setAttribute('list', 'aList'); au.maxLength = 255; au.placeholder = '繪師或創作者，多位用「、」分隔';
      var nsfw = el('input'); nsfw.type = 'checkbox'; nsfw.checked = !!d.nsfw;
      var nsfwLabel = el('label', 'check'); nsfwLabel.appendChild(nsfw); nsfwLabel.appendChild(document.createTextNode(' NSFW（縮圖模糊）'));
      var pk = el('div', 'picker pop');
      pk.setAttribute('data-selected', JSON.stringify((d.chars || []).map(function (c) { return c.id; })));
      var status = el('span', 'dim');

      var row1 = el('div', 'lb-row');
      row1.appendChild(labelled('標題', title)); row1.appendChild(labelled('類型', kind));
      panel.appendChild(row1);
      var cw = el('div'); cw.appendChild(el('div', '', '角色標籤')); cw.appendChild(pk);
      panel.appendChild(cw);
      panel.appendChild(labelled('關聯劇本／活動（多個用頓號分隔）', sc));
      var row2 = el('div', 'lb-row');
      row2.appendChild(labelled('作者', au)); row2.appendChild(nsfwLabel);
      panel.appendChild(row2);
      K.initPicker(pk);

      var actions = el('div', 'actions stick');
      var save = el('button', 'btn primary sm', '儲存'); save.type = 'button';
      var del = el('button', 'btn danger sm', '刪除這張圖'); del.type = 'button';
      actions.appendChild(save); actions.appendChild(del); actions.appendChild(status);
      panel.appendChild(actions);

      if ((d.chars || []).length) {
        var pr = el('div', 'actions');
        pr.appendChild(el('span', 'dim', '設為立繪：'));
        d.chars.forEach(function (c) {
          var b = el('button', 'chip', c.name); b.type = 'button';
          b.onclick = function () {
            status.textContent = '處理中…';
            post({ do: 'portrait', char: c.id, id: d.id }).then(function (r) {
              status.textContent = r.ok ? '已設為「' + c.name + '」的立繪' : (r.msg || '設定失敗');
            });
          };
          pr.appendChild(b);
        });
        panel.appendChild(pr);
      }

      save.onclick = function () {
        status.textContent = '儲存中…';
        post({ do: 'img_save', id: d.id, title: title.value, kind: kind.value, chars: pk.getValue().join(','), sc: sc.value, author: au.value, nsfw: nsfw.checked ? 1 : '' }).then(function (r) {
          if (!r.ok) { status.textContent = r.msg || '儲存失敗'; return; }
          d.title = r.title; d.kind = r.kind; d.chars = r.chars; d.sc = r.sc || []; d.author = r.author || ''; d.nsfw = r.nsfw ? 1 : 0;
          tile.classList.toggle('nsfw', !!d.nsfw);
          tile.setAttribute('data-lb', JSON.stringify(d));
          var im = tile.querySelector('img');
          if (im) im.alt = r.title;
          window.Lightbox.refresh();
        });
      };
      del.onclick = function () {
        if (!confirm('確定刪除這張圖片？本機檔案也會一併刪除，無法復原。')) return;
        post({ do: 'delete', ids: [d.id] }).then(function (r) {
          if (r.ok) window.Lightbox.removeCurrent();
          else status.textContent = r.msg || '刪除失敗';
        });
      };
    }
  });
})();
