/* 前台快速編輯（只在登入後載入）：角色視窗、燈箱內的圖片編輯 */
(function () {
  'use strict';
  var K = window.AdminKit;
  if (!K) return;
  var el = K.el, post = K.post;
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

  /* ---------- 角色頁：挑一張這位角色的圖當立繪或背景，或上傳新的 ---------- */
  function openPick(isBg) {
    var P = window.CHAR_PORTRAIT;
    var cur = isBg ? P.bg : P.current, what = isBg ? '背景' : '立繪';
    closeModal();
    modal = el('div', 'qmodal');
    var box = el('div', 'qbox');
    box.appendChild(el('h3', '', '更換' + what + '：' + P.name));
    var msg = el('div', 'dim', P.imgs.length ? '點一張圖就設為' + what + '（目前的有外框標示）。' : '這位角色還沒有圖片，可以直接上傳。');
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
    P.imgs.forEach(function (im) {
      var b = el('button', 'pcell' + (im.id === cur ? ' cur' : '') + (im.nsfw ? ' nsfw' : '')); b.type = 'button';
      var i = el('img'); i.src = im.thumb; i.alt = im.title; i.loading = 'lazy';
      b.appendChild(i); b.appendChild(el('span', '', im.kind));
      b.title = im.title;
      b.onclick = function () { if (im.id !== cur) setIt(im.id); else closeModal(); };
      grid.appendChild(b);
    });
    var scroller = el('div', 'pscroll'); scroller.appendChild(grid);
    box.appendChild(scroller);
    var up = el('input'); up.type = 'file'; up.accept = 'image/*';
    var upBtn = el('button', 'btn sm', '上傳並設為' + what); upBtn.type = 'button';
    upBtn.onclick = function () {
      if (!up.files || !up.files[0]) { msg.textContent = '請先選擇圖片檔'; return; }
      msg.textContent = '上傳中…';
      var fd = new FormData();
      fd.append('do', 'upload'); fd.append('kind', isBg ? 'art' : 'portrait'); fd.append('chars', String(P.char));
      fd.append('file', up.files[0]); fd.append('csrf', APP.csrf);
      K.send(fd).then(function (u) { if (u.ok) setIt(u.id); else msg.textContent = u.msg || '上傳失敗'; });
    };
    var row = el('div', 'actions'); row.appendChild(up); row.appendChild(upBtn);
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
  /* 背景調整：右下角的小面板，邊拖邊看效果，按儲存才寫入 */
  function openAdjust() {
    var P = window.CHAR_PORTRAIT, bg = document.querySelector('.cbg');
    if (!bg) return;
    var orig = bg.getAttribute('style'), origCls = bg.className;
    var ar = parseFloat(bg.getAttribute('data-ar')) || 0;   // 圖片寬÷高
    var K = 1.6;   // 完整顯示時，位置每 1 格移動畫面的 1.6%
    var v = { op: P.bgop, x: P.bgx, y: P.bgy, z: P.bgz || 100, fit: P.bgfit };
    var pn = el('div', 'bgadj'), sync = [];
    // 背景實際畫出來的寬高（和 character.php 的 background-size 同一套算法）
    function drawn(fit, z) {
      var C = [bg.clientWidth, bg.clientHeight];
      var W = fit === 'cover' ? Math.max(C[0] * z, C[1] * z * ar) : Math.min(C[0] * z, C[1] * z * ar);
      return { C: C, I: [W, W / ar] };
    }
    // 舊資料的位置換算成新算法（50＝置中，0／100＝整張圖移出畫面），畫面保持不動
    if (ar && P.bgpm !== 2) {
      var d0 = drawn(v.fit, v.z / 100);
      var conv = function (p, i) {
        var C = d0.C[i], I = d0.I[i], off;
        if (P.bgpm === 1 && v.fit === 'contain') off = (C - I) / 2 + (p - 50) * K / 100 * C;
        else off = (C - I) * p / 100;
        return Math.max(0, Math.min(100, Math.round((50 + 100 * (off - (C - I) / 2) / (I + C)) * 100) / 100));
      };
      v.x = conv(v.x, 0); v.y = conv(v.y, 1);
    }
    var hd = el('div', 'bgadj-h'); hd.appendChild(el('h3', '', '調整背景'));
    var fold = el('button', 'btn ghost sm', '收合'); fold.type = 'button';
    fold.onclick = function () { var c = pn.classList.toggle('folded'); fold.textContent = c ? '展開' : '收合'; };
    fold.className = 'btn ghost sm bgfold'; pn.appendChild(hd);   // 收合鈕放在下方按鈕列的最右邊
    function apply() {
      bg.style.opacity = v.op / 100;
      var z = v.z / 100, mm = v.fit === 'cover' ? 'max' : 'min';
      if (ar) {   // 新算法：和 character.php 同一套
        var W = mm + '(calc(100vw * ' + z + '), calc(100vh * ' + (z * ar).toFixed(4) + '))';
        var H = mm + '(calc(100vw * ' + (z / ar).toFixed(4) + '), calc(100vh * ' + z + '))';
        bg.style.backgroundPosition = 'calc(50% + ' + ((v.x - 50) / 100) + ' * (' + W + ' + 100vw)) calc(50% + ' + ((v.y - 50) / 100) + ' * (' + H + ' + 100vh))';
      } else bg.style.backgroundPosition = v.x + '% ' + v.y + '%';
      bg.style.backgroundSize = ar ? (v.fit === 'cover' ? 'max' : 'min') + '(calc(100% * ' + z + '), calc(100vh * ' + (z * ar).toFixed(4) + ')) auto' : v.fit;
      bg.classList.toggle('contain', v.fit === 'contain');
    }
    function slider(label, key, min, max, unit) {
      var l = el('label'), t = el('span', '', label), out = el('b', '', Math.round(v[key]) + unit);
      t.appendChild(out);
      var r = el('input'); r.type = 'range'; r.min = min; r.max = max; r.step = 'any'; r.value = v[key];
      r.oninput = function () { v[key] = +r.value; out.textContent = Math.round(v[key]) + unit; apply(); };
      sync.push(function () { r.value = v[key]; out.textContent = Math.round(v[key]) + unit; });
      l.appendChild(t); l.appendChild(r); pn.appendChild(l);
    }
    slider('明顯程度（越大越清楚）', 'op', 3, 100, '%');
    slider('水平位置（左 ↔ 右）', 'x', 0, 100, '%');
    slider('垂直位置（上 ↔ 下）', 'y', 0, 100, '%');
    slider('縮放', 'z', 10, 1000, '%');
    pn.appendChild(el('div', 'dim', '也可以直接在畫面上拖曳背景，用滾輪縮放'));
    var fr = el('div', 'fitrow');
    [['cover', '填滿'], ['contain', '完整顯示']].forEach(function (o) {
      var b = el('button', 'chip' + (v.fit === o[0] ? ' on' : ''), o[1]); b.type = 'button';
      b.onclick = function () { v.fit = o[0]; [].forEach.call(fr.querySelectorAll('.chip'), function (x) { x.classList.toggle('on', x === b); }); apply(); };
      fr.appendChild(b);
    });
    sync.push(function () { [].forEach.call(fr.querySelectorAll('.chip'), function (x, i) { x.classList.toggle('on', (i === 0) === (v.fit === 'cover')); }); });
    pn.appendChild(fr);
    var msg = el('div', 'dim');
    var act = el('div', 'actions');
    var save = el('button', 'btn primary sm', '儲存'); save.type = 'button';
    var cancel = el('button', 'btn ghost sm', '取消'); cancel.type = 'button';
    save.onclick = function () {
      msg.textContent = '儲存中…';
      post({ do: 'char_bg', char: P.char, op: v.op, x: v.x, y: v.y, zoom: v.z, fit: v.fit, pm: ar ? 2 : 0 }).then(function (r) {
        if (!r.ok) { msg.textContent = r.msg || '儲存失敗'; return; }
        P.bgop = v.op; P.bgx = v.x; P.bgy = v.y; P.bgz = v.z; P.bgfit = v.fit; P.bgpm = ar ? 2 : 0;
        close();
      });
    };
    cancel.onclick = function () { bg.setAttribute('style', orig); bg.className = origCls; close(); };
    var reset = el('button', 'btn ghost sm', '回到預設'); reset.type = 'button';
    reset.title = '明顯程度 20%、置中、完整顯示、縮放 100%（按儲存才會生效）';
    reset.onclick = function () { v.op = 20; v.x = 50; v.y = 50; v.z = 100; v.fit = 'contain'; sync.forEach(function (f) { f(); }); apply(); };
    act.appendChild(save); act.appendChild(reset); act.appendChild(cancel); act.appendChild(fold);
    pn.appendChild(act); pn.appendChild(msg);

    // 拖曳移動、滾輪縮放：調整時蓋一層透明的拖曳區在頁面上
    var cover = el('div', 'bgdrag');
    if (!ar) {   // 外部連結的圖：載入後才知道長寬比
      var img = new Image();
      img.onload = function () { if (img.naturalHeight) { ar = img.naturalWidth / img.naturalHeight; apply(); } };
      var m = (bg.style.backgroundImage || '').match(/url\(["']?(.*?)["']?\)/); if (m) img.src = m[1];
    }
    var drag = null;
    cover.addEventListener('pointerdown', function (e) { e.preventDefault(); drag = { x: e.clientX, y: e.clientY, vx: v.x, vy: v.y }; cover.setPointerCapture(e.pointerId); cover.classList.add('on'); });
    cover.addEventListener('pointermove', function (e) {
      if (!drag) return;
      var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
      function lim(n) { return Math.max(0, Math.min(100, Math.round(n * 100) / 100)); }
      if (ar) {   // 圖片跟著游標走，可以拖到畫面外
        var d = drawn(v.fit, v.z / 100);
        v.x = lim(drag.vx + dx / (d.I[0] + d.C[0]) * 100); v.y = lim(drag.vy + dy / (d.I[1] + d.C[1]) * 100);
      } else {
        v.x = lim(drag.vx - dx / bg.clientWidth * 100); v.y = lim(drag.vy - dy / bg.clientHeight * 100);
      }
      sync.forEach(function (f) { f(); }); apply();
    });
    function up() { drag = null; cover.classList.remove('on'); }
    cover.addEventListener('pointerup', up); cover.addEventListener('pointercancel', up);
    cover.addEventListener('wheel', function (e) {
      e.preventDefault();
      v.z = Math.max(10, Math.min(1000, Math.round(v.z * (e.deltaY < 0 ? 1.1 : 1 / 1.1))));
      sync.forEach(function (f) { f(); }); apply();
    }, { passive: false });
    function close() { if (pn.parentNode) pn.parentNode.removeChild(pn); if (cover.parentNode) cover.parentNode.removeChild(cover); }
    document.body.appendChild(cover);
    document.body.appendChild(pn);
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
        var fx = el('button', 'stk-fix' + (mvOn ? '' : ' on'), mvOn ? '可拖動' : '📌 固定'); fx.type = 'button';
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
    var rotL = el('label'), rotT = el('span', '', '旋轉 '), rotV = el('b', '', '0°'), rot = el('input');
    rot.type = 'range'; rot.min = -180; rot.max = 180; rot.step = 1;
    rotT.appendChild(rotV); rotL.appendChild(rotT); rotL.appendChild(rot); pn.appendChild(rotL);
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
      rotL.hidden = tools.hidden = fixL.hidden = !on;
      if (on) { var r = data(sel).rot; rot.value = r; rotV.textContent = r + '°'; fix.checked = sel.getAttribute('data-mv') !== '1'; }
    }
    function rot2ui(v) { rot.value = v; rotV.textContent = v + '°'; }
    rot.oninput = function () { if (!sel) return; var d = data(sel); d.rot = +rot.value; rotV.textContent = d.rot + '°'; put(sel, d); };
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
      box.appendChild(el('div', 'dim', P.imgs.length ? '去背的 PNG 最適合當貼紙。' : '這位角色還沒有圖片。'));
      var grid = el('div', 'pgrid');
      P.imgs.forEach(function (im) {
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
      });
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
      document.addEventListener('pointermove', onMove);
      document.addEventListener('pointerup', onUp, { once: true });
    }
    function onMove(e) {
      if (!drag || !sel) return;
      var d = data(sel);
      if (drag.mode === 'move') {
        d.x = drag.d0.x + (e.clientX - drag.x) / drag.lw * 100;
        d.y = drag.d0.y + (e.clientY - drag.y);
      } else {
        // 圓點離中心的距離決定大小，繞著中心轉的角度決定旋轉；按住 Shift 時每 15° 一格
        var dist = Math.hypot(e.clientX - drag.cx, e.clientY - drag.cy);
        d.w = Math.max(20, Math.min(1200, Math.round(drag.w0 * dist / (drag.d0 || 1))));
        var rot = drag.r0 + (Math.atan2(e.clientY - drag.cy, e.clientX - drag.cx) - drag.a0) * 180 / Math.PI;
        if (e.shiftKey) rot = Math.round(rot / 15) * 15;
        d.rot = Math.round(((rot % 360) + 540) % 360 - 180);
        rot2ui(d.rot);
      }
      put(sel, d);
    }
    function onUp() { drag = null; document.removeEventListener('pointermove', onMove); }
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
    if (bbtn) bbtn.onclick = function () { openPick(true); };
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
    wrap.appendChild(tgl); wrap.appendChild(panel);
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
