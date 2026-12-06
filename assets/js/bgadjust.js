/* 背景調整面板：右下角的小面板，邊拖邊看效果，按儲存才寫入。
   角色頁背景（quick.js）和後台總覽的全站背景共用。用法：BgAdjust({ bg: 背景元素, v: {op,x,y,z,fit,bl}, pm, title, defaults, defaultsTip, save: function (v, ar) { return Promise<{ok,msg}>; } }) */
(function () {
  'use strict';
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  window.BgAdjust = function (cfg) {
    var bg = cfg.bg;
    if (!bg || document.querySelector('.bgadj')) return;
    var orig = bg.getAttribute('style'), origCls = bg.className;
    var ar = parseFloat(bg.getAttribute('data-ar')) || 0;   // 圖片寬÷高
    var K = 1.6;   // 完整顯示時，位置每 1 格移動畫面的 1.6%
    var v = { op: +cfg.v.op, x: +cfg.v.x, y: +cfg.v.y, z: +cfg.v.z || 100, fit: cfg.v.fit === 'contain' ? 'contain' : 'cover', bl: +cfg.v.bl || 0 }, pm = +cfg.pm || 0;
    var pn = el('div', 'bgadj'), sync = [];
    // 背景實際畫出來的寬高（和 character.php 的 background-size 同一套算法）
    function drawn(fit, z) {
      var C = [bg.clientWidth, bg.clientHeight];
      var W = fit === 'cover' ? Math.max(C[0] * z, C[1] * z * ar) : Math.min(C[0] * z, C[1] * z * ar);
      return { C: C, I: [W, W / ar] };
    }
    // 舊資料的位置換算成新算法（50＝置中，0／100＝整張圖移出畫面），畫面保持不動
    if (ar && pm !== 2) {
      var d0 = drawn(v.fit, v.z / 100);
      var conv = function (p, i) {
        var C = d0.C[i], I = d0.I[i], off;
        if (pm === 1 && v.fit === 'contain') off = (C - I) / 2 + (p - 50) * K / 100 * C;
        else off = (C - I) * p / 100;
        return Math.max(0, Math.min(100, Math.round((50 + 100 * (off - (C - I) / 2) / (I + C)) * 100) / 100));
      };
      v.x = conv(v.x, 0); v.y = conv(v.y, 1);
    }
    var hd = el('div', 'bgadj-h'); hd.appendChild(el('h3', '', cfg.title || '調整背景'));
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
      // 霧面：模糊後邊緣會變淡，稍微放大蓋過去（和 boot.php 的 bg_blur_css 同一個算法）
      var bl = Math.round(v.bl);
      bg.style.filter = bl ? 'blur(' + bl + 'px)' : ''; bg.style.transform = bl ? 'scale(' + (1 + bl * 0.006).toFixed(3) + ')' : '';
    }
    function slider(label, key, min, max, unit) {
      var l = el('label'), t = el('span', '', label), out = el('b');
      // 右邊是數字框：可以直接輸入，和拉桿互相同步
      var num = el('input'); num.type = 'number'; num.className = 'bgnum'; num.min = min; num.max = max; num.step = (key === 'x' || key === 'y') ? '0.1' : '1';
      var fmt = function (n) { return (key === 'x' || key === 'y') ? String(Math.round(n * 10) / 10) : String(Math.round(n)); };
      num.value = fmt(v[key]); out.appendChild(num); out.appendChild(el('i', '', unit)); t.appendChild(out);
      var r = el('input'); r.type = 'range'; r.min = min; r.max = max; r.step = 'any'; r.value = v[key];
      r.oninput = function () { v[key] = +r.value; num.value = fmt(v[key]); apply(); };
      num.oninput = function () { var n = parseFloat(num.value); if (isNaN(n)) return; n = Math.max(min, Math.min(max, n)); v[key] = n; r.value = n; apply(); };
      num.onchange = function () { num.value = fmt(v[key]); };
      sync.push(function () { r.value = v[key]; num.value = fmt(v[key]); });
      l.appendChild(t); l.appendChild(r); pn.appendChild(l);
    }
    slider('明顯程度（越大越清楚）', 'op', 3, 100, '%');
    slider('水平位置（左 ↔ 右）', 'x', 0, 100, '%');
    slider('垂直位置（上 ↔ 下）', 'y', 0, 100, '%');
    slider('縮放', 'z', 10, 1000, '%');
    slider('霧面（模糊）', 'bl', 0, 30, 'px');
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
      cfg.save(v, ar).then(function (r) {
        if (!r || !r.ok) { msg.textContent = (r && r.msg) || '儲存失敗'; return; }
        close();
      }, function () { msg.textContent = '儲存失敗'; });
    };
    cancel.onclick = function () { bg.setAttribute('style', orig); bg.className = origCls; close(); };
    var reset = el('button', 'btn ghost sm', '回到預設'); reset.type = 'button';
    var D = cfg.defaults || { op: 20, x: 50, y: 50, z: 100, fit: 'contain' };
    reset.title = cfg.defaultsTip || '回到預設值（按儲存才會生效）';
    reset.onclick = function () { v.op = D.op; v.x = D.x; v.y = D.y; v.z = D.z; v.fit = D.fit; v.bl = D.bl || 0; sync.forEach(function (f) { f(); }); apply(); };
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
  };
})();
