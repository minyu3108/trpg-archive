/* 作者欄位的多選清單：點欄位就跳出清單，點一下加上、再點一下取消，可以一直選；打字會篩選，沒有的名字可以直接新增。
   套用在所有掛著 list="aList" 的欄位（上傳、編輯圖片、批次設定、角色頁的圖片編輯），欄位內容仍是「A、B」這種格式。 */
(function () {
  'use strict';
  var SEP = /[、,，\/;；]/, panel = null, inp = null;
  function known() {
    var dl = document.getElementById('aList'), out = [];
    if (dl) [].forEach.call(dl.options, function (o) { out.push({ name: o.value, n: +o.getAttribute('data-n') || 0 }); });
    return out.sort(function (a, b) { return b.n - a.n || (a.name < b.name ? -1 : 1); });
  }
  function toks(v) { return String(v).split(SEP).map(function (s) { return s.trim(); }).filter(Boolean); }
  // 目前正在打的字（最後一段）：只有使用者剛打過字、而且欄位不是以分隔符號結尾時才算；原本就有的內容不算
  var typed = false;
  function frag(v) { if (!typed || !v || SEP.test(v.slice(-1))) return ''; var t = toks(v); return t[t.length - 1] || ''; }
  function fire(i) { i.dispatchEvent(new Event('input', { bubbles: true })); i.dispatchEvent(new Event('change', { bubbles: true })); }
  function close() { if (panel) { panel.remove(); panel = null; } inp = null; }
  function render() {
    if (!inp) return;
    var all = known(), v = inp.value, f = frag(v), chosen = toks(v), fl = f.toLowerCase();
    var cur = f ? chosen.slice(0, -1) : chosen;   // 已選好的（不含正在打的那段）
    if (!panel) { panel = document.createElement('div'); panel.className = 'apick'; panel.addEventListener('mousedown', function (e) { e.preventDefault(); }); document.body.appendChild(panel); }
    panel.innerHTML = '';
    var shown = all.filter(function (a) { return !fl || a.name.toLowerCase().indexOf(fl) > -1; });
    // 已選的排最前面
    shown.sort(function (a, b) { return (cur.indexOf(b.name) > -1) - (cur.indexOf(a.name) > -1); });
    function row(name, n, on, isNew) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'apick-row' + (on ? ' on' : '');
      var m = document.createElement('span'); m.className = 'apick-ck'; m.textContent = on ? '✓' : (isNew ? '＋' : ''); b.appendChild(m);
      var t = document.createElement('span'); t.className = 'apick-nm'; t.textContent = isNew ? '新增「' + name + '」' : name; b.appendChild(t);
      if (n) { var c = document.createElement('span'); c.className = 'dim'; c.textContent = n + ' 張'; b.appendChild(c); }
      b.onclick = function () {
        var list = chosen.slice(); if (f) list.pop();
        var i = list.indexOf(name); if (i > -1 && !isNew) list.splice(i, 1); else if (i < 0) list.push(name);
        inp.value = list.join('、') + (list.length ? '、' : ''); typed = false; fire(inp); inp.focus(); render();
      };
      panel.appendChild(b);
    }
    if (f && !all.some(function (a) { return a.name === f; })) row(f, 0, false, true);
    shown.forEach(function (a) { row(a.name, a.n, cur.indexOf(a.name) > -1, false); });
    if (!panel.children.length) { var e = document.createElement('div'); e.className = 'dim apick-empty'; e.textContent = '還沒有作者，直接輸入就會新增。'; panel.appendChild(e); }
    var r = inp.getBoundingClientRect(), below = innerHeight - r.bottom, h = Math.min(panel.scrollHeight, 260);
    panel.style.left = Math.max(4, Math.min(r.left, innerWidth - 4 - Math.max(r.width, 220))) + 'px'; panel.style.minWidth = Math.max(r.width, 220) + 'px';
    if (below < h + 12 && r.top > below) { panel.style.top = ''; panel.style.bottom = (innerHeight - r.top + 2) + 'px'; } else { panel.style.bottom = ''; panel.style.top = (r.bottom + 2) + 'px'; }
  }
  function mine(t) { return t && t.tagName === 'INPUT' && (t.getAttribute('list') === 'aList' || t.getAttribute('data-alist')); }
  document.addEventListener('focusin', function (e) {
    var t = e.target; if (!mine(t)) { if (panel && !panel.contains(t)) close(); return; }
    if (t.getAttribute('list')) { t.setAttribute('data-alist', '1'); t.removeAttribute('list'); }   // 用我們自己的清單，不要再跳瀏覽器內建的
    inp = t; typed = false; render();
  });
  document.addEventListener('input', function (e) { if (e.target === inp) { if (e.isTrusted) typed = true; render(); } });
  document.addEventListener('click', function (e) { if (inp && e.target === inp) render(); });
  // 點到清單和欄位以外的地方才收起（用按下的當下判斷；清單被點了會重畫，等到 click 時目標已經不在清單裡了）
  document.addEventListener('pointerdown', function (e) { if (panel && !panel.contains(e.target) && e.target !== inp) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel) close(); });
  document.addEventListener('focusout', function (e) {
    if (e.target !== inp) return;
    var i = e.target; setTimeout(function () {
      if (document.activeElement === i) return;
      close(); var v = i.value.replace(/[、,，\/;；\s]+$/, ''); if (v !== i.value) { i.value = v; fire(i); }   // 離開欄位時去掉最後多的「、」
    }, 120);
  });
  addEventListener('scroll', function () { if (panel) render(); }, true); addEventListener('resize', function () { if (panel) render(); });
})();
