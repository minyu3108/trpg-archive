/* 批次標籤：故事、BGM、影片的列表。操作和版面比照後台圖片頁：
 * 每個項目左上有勾選框（可用 Shift 連選、Esc 取消），批次面板在寬螢幕放右側、窄螢幕放上方，可收合。
 * 頁面要先設定 window.BULK = { type: 'story'|'bgm'|'video', unit: '則' }，每個項目要有 data-bid。 */
(function () {
  'use strict';
  var B = window.BULK, K = window.AdminKit;
  if (!B || !K) return;
  var el = K.el;
  var items = [].slice.call(document.querySelectorAll('[data-bid]'));
  if (!items.length) return;

  var root = items[0].closest('table, .bgm-list, .vgrid, .lk-all') || items[0].parentNode;
  var wrap = el('div', 'imgs-layout bulk-layout'); wrap.id = 'bulkLayout';
  root.parentNode.insertBefore(wrap, root);
  var bar = el('div', 'batchbar'); wrap.appendChild(bar); wrap.appendChild(root);

  var sel = {}, last = null, shiftDown = false;
  // 標完後要重新載入頁面才看得到新標籤；先把選取的項目記起來，重新載入後自動選回來
  var SK = 'bulkSel:' + location.pathname + location.search;
  function keepReload(ids, note) {
    try { sessionStorage.setItem(SK, JSON.stringify({ ids: ids, note: note })); } catch (e) { /* 忽略 */ }
    location.reload();
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Shift') shiftDown = true; });
  document.addEventListener('keyup', function (e) { if (e.key === 'Shift') shiftDown = false; });

  // 每個項目加勾選框
  items.forEach(function (it) {
    var c = el('input', 'bchk'); c.type = 'checkbox'; c.title = '選取（Shift 可連選）';
    if (it.tagName === 'TR') it.cells[0].insertBefore(c, it.cells[0].firstChild); else it.insertBefore(c, it.firstChild);
  });
  function visible() { return items.filter(function (it) { return !it.hidden && it.offsetParent !== null; }); }
  function count() { return Object.keys(sel).length; }
  function refresh() {
    items.forEach(function (it) {
      var id = it.getAttribute('data-bid'), c = it.querySelector('.bchk');
      it.classList.toggle('bsel', !!sel[id]);
      if (c) c.checked = !!sel[id];
    });
    cnt.textContent = count();
    bar.classList.toggle('on', count() > 0);
  }
  root.addEventListener('click', function (e) {
    var c = e.target;
    if (!c.classList || !c.classList.contains('bchk')) return;
    e.stopPropagation();
    var it = c.closest('[data-bid]'), id = it.getAttribute('data-bid');
    if ((e.shiftKey || shiftDown) && last && last !== it) {
      var all = visible(), a = all.indexOf(last), z = all.indexOf(it);
      if (a >= 0 && z >= 0) for (var i = Math.min(a, z); i <= Math.max(a, z); i++) {
        var k = all[i].getAttribute('data-bid'); if (c.checked) sel[k] = true; else delete sel[k];
      }
    } else if (c.checked) sel[id] = true; else delete sel[id];
    last = it;
    refresh();
  }, true);
  // 點項目上「沒有其他功能」的空白處（不是連結、按鈕、縮圖），也能選取／取消；Shift 一樣可連選
  root.addEventListener('click', function (e) {
    var t = e.target;
    if (t.closest('a, button, input, select, textarea, label, audio, [role=button], .vthumb')) return;
    var it = t.closest('[data-bid]');
    if (!it || !root.contains(it)) return;
    if (window.getSelection && String(window.getSelection())) return;   // 正在選取文字時不動作
    var id = it.getAttribute('data-bid'), val = !sel[id];
    if ((e.shiftKey || shiftDown) && last && last !== it) {
      var all = visible(), a = all.indexOf(last), z = all.indexOf(it);
      if (a >= 0 && z >= 0) for (var i = Math.min(a, z); i <= Math.max(a, z); i++) {
        var k = all[i].getAttribute('data-bid'); if (val) sel[k] = true; else delete sel[k];
      }
    } else if (val) sel[id] = true; else delete sel[id];
    last = it;
    refresh();
  });


  // 框選、Ctrl+A、Esc：共用 bandSelect
  K.bandSelect({
    skip: '[data-bid], .batchbar',
    items: visible,
    get: function (it) { return !!sel[it.getAttribute('data-bid')]; },
    set: function (it, v) { var k = it.getAttribute('data-bid'); if (v) sel[k] = true; else delete sel[k]; },
    done: refresh
  });

  // 面板：選取資訊列
  var info = el('div', 'sel-info');
  var cnt = el('b', '', '0'); cnt.id = 'bulkCount';
  info.appendChild(cnt); info.appendChild(document.createTextNode(' ' + B.unit + '已選　'));
  var all = el('button', 'link', '全選本頁'); all.type = 'button';
  all.onclick = function () { visible().forEach(function (it) { sel[it.getAttribute('data-bid')] = true; }); refresh(); };
  var none = el('button', 'btn sm', '取消選取'); none.type = 'button'; none.title = '快捷鍵 Esc';
  none.onclick = function () { sel = {}; refresh(); };
  var tgl = el('button', 'btn sm', '收合 ▴'); tgl.type = 'button';
  info.appendChild(all); info.appendChild(document.createTextNode('　')); info.appendChild(none); info.appendChild(tgl);
  bar.appendChild(info);

  var tools = el('div', 'batch-tools'); bar.appendChild(tools);
  var msg = el('div', 'dim bb-msg');

  // 角色／劇本：像圖片頁的標籤面板——先勾選項目，再點一下標籤＝加上（全都有時＝移除）。不重新載入頁面
  var TAGGED = true, RELOAD = B.type === 'link';   // 常用網站的標籤顯示比較複雜：改完重新載入（選取會保留）
  var chars = window.CHARS || [], charById = {};
  chars.forEach(function (c) { charById[c.id] = c; });
  function chOf(it) { return (it.getAttribute('data-ch') || '').split(',').filter(Boolean).map(Number); }
  function scOf(it) { return (it.getAttribute('data-sc') || '').split('、').filter(Boolean); }
  function selItems() { return items.filter(function (it) { return sel[it.getAttribute('data-bid')]; }); }
  function stateOf(list, has) {
    var n = list.filter(has).length;
    return !list.length || n === 0 ? 'none' : (n === list.length ? 'all' : 'some');
  }
  // 項目上顯示的標籤文字：改完直接換掉，不用重新載入
  function repaint(it) {
    var base = (window.APP && APP.base) || '';
    var cs = chOf(it).filter(function (id) { return charById[id]; }).sort(function (a, b) { return chars.indexOf(charById[a]) - chars.indexOf(charById[b]); });
    var ss = scOf(it);
    if (it.tagName === 'TR') {
      var c1 = it.cells[1], c2 = it.cells[2];
      if (c1) { c1.textContent = ''; if (cs.length) c1.textContent = cs.map(function (id) { return charById[id].name; }).join('、'); else c1.appendChild(el('span', 'bad', '未標記')); }
      if (c2) { c2.textContent = ''; if (ss.length) ss.forEach(function (n) { c2.appendChild(el('span', 'sc-tag', '# ' + n)); c2.appendChild(document.createTextNode(' ')); }); else c2.appendChild(el('span', 'bad', '未標記')); }
      return;
    }
    var meta = it.querySelector('.smeta'); if (!meta) return;
    [].slice.call(meta.querySelectorAll('.sc-tag, a.pl')).forEach(function (a) { a.remove(); });
    var anchor = meta.querySelector('a.icl');   // 影片卡片的編輯鈕要留在最後
    function put(node) { if (anchor) meta.insertBefore(node, anchor); else meta.appendChild(node); }
    ss.forEach(function (n) { put(el('span', 'sc-tag', '# ' + n)); });
    cs.forEach(function (id) { var a = el('a', 'pl', charById[id].name); a.href = base + 'character.php?id=' + id; put(a); });
  }

  var pane = el('div', 'tagpane');
  var ptabs = el('div', 'ptabs'), pq = el('input', 'psearch'), phint = el('div', 'tp-hint'), plist = el('div', 'tp-list'), ptoast = el('div', 'tp-toast');
  pq.type = 'search'; pq.autocomplete = 'off'; ptoast.hidden = true;
  var ptab = 'c';
  var tbC = el('button', '', '角色'), tbS = el('button', '', '劇本／活動');
  tbC.type = tbS.type = 'button';
  ptabs.appendChild(tbC); ptabs.appendChild(tbS);
  var busy = false;
  function say(t) { ptoast.textContent = t; ptoast.hidden = false; clearTimeout(say.t); say.t = setTimeout(function () { ptoast.hidden = true; }, 2200); }

  function prow(label, st, count, onClick, extra) {
    var r = el('div', 'tp-row ' + st + (extra ? ' ' + extra : ''));
    r.setAttribute('role', 'button'); r.tabIndex = 0;
    r.appendChild(el('span', 'tp-box', st === 'all' ? '✓' : (st === 'some' ? '–' : '')));
    r.appendChild(el('span', 'tp-name', label));
    if (count) r.appendChild(el('span', 'tp-n', String(count)));
    r.onclick = onClick;
    r.onkeydown = function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onClick(); } };
    return r;
  }
  function render() {
    var list = selItems(), s = pq.value.trim().toLowerCase();
    tbC.classList.toggle('on', ptab === 'c'); tbS.classList.toggle('on', ptab === 's');
    pq.placeholder = ptab === 'c' ? '搜尋角色…' : '搜尋或輸入新的劇本／活動…';
    phint.textContent = list.length ? '點一下＝加上／移除（✓ 全部有、– 部分有）' : '先勾選' + B.unit + '，再點標籤';
    plist.textContent = '';
    if (ptab === 'c') {
      var cnt = {}; list.forEach(function (it) { chOf(it).forEach(function (id) { cnt[id] = (cnt[id] || 0) + 1; }); });
      var ord = chars.slice().sort(function (a, b) { return (cnt[b.id] || 0) - (cnt[a.id] || 0); });
      ord.forEach(function (c) {
        if (s && (c.name + ' ' + c.sub + ' ' + c.pl).toLowerCase().indexOf(s) < 0) return;
        var st = stateOf(list, function (it) { return chOf(it).indexOf(c.id) >= 0; });
        plist.appendChild(prow(c.name, st, 0, function () { toggle('chars', c.id, st === 'all' ? 'remove' : 'add'); }));
      });
      if (!plist.children.length) plist.appendChild(el('span', 'dim', '沒有符合的角色'));
    } else {
      var names = {}; (window.SCENARIOS || []).forEach(function (n) { names[n] = true; });
      items.forEach(function (it) { scOf(it).forEach(function (n) { names[n] = true; }); });
      var sc = {}; list.forEach(function (it) { scOf(it).forEach(function (n) { sc[n] = (sc[n] || 0) + 1; }); });
      var exact = false;
      Object.keys(names).sort(function (a, b) { return ((sc[b] || 0) - (sc[a] || 0)) || a.localeCompare(b, 'zh-Hant'); }).forEach(function (n) {
        if (n.toLowerCase() === s) exact = true;
        if (s && n.toLowerCase().indexOf(s) < 0) return;
        var st = stateOf(list, function (it) { return scOf(it).indexOf(n) >= 0; });
        plist.appendChild(prow(n, st, 0, function () { toggle('sc', n, st === 'all' ? 'remove' : 'add'); }));
      });
      var raw = pq.value.trim();
      if (raw && !exact) plist.appendChild(prow('＋ 新增「' + raw + '」並加上', 'none', 0, function () { toggle('sc', raw, 'add'); pq.value = ''; }, 'rel'));
      if (!plist.children.length) plist.appendChild(el('span', 'dim', '還沒有劇本／活動，在上面輸入名稱就能新增'));
    }
  }
  function toggle(what, val, mode) {
    var list = selItems();
    if (!list.length) { say('請先勾選要標記的' + B.unit + '。'); return; }
    if (busy) return;
    busy = true;
    var data = { do: 'bulk_tag', target: B.type, what: what, mode: mode, ids: list.map(function (it) { return it.getAttribute('data-bid'); }) };
    if (what === 'chars') data.chars = String(val); else data.sc = val;
    K.post(data).then(function (r) {
      busy = false;
      if (!r.ok) { say(r.msg || '失敗了'); return; }
      list.forEach(function (it) {
        if (what === 'chars') {
          var a = chOf(it).filter(function (x) { return x !== val; });
          if (mode === 'add') a.push(val);
          it.setAttribute('data-ch', a.join(','));
        } else {
          var b = scOf(it).filter(function (x) { return x !== val; });
          if (mode === 'add') b.push(val);
          it.setAttribute('data-sc', b.join('、'));
        }
        if (!RELOAD) repaint(it);
      });
      if (RELOAD) { keepReload(data.ids, '已更新（' + list.length + ' ' + B.unit + '），選取還在。'); return; }
      var nm = what === 'chars' ? (charById[val] ? charById[val].name : '') : val;
      say((mode === 'add' ? '已加上「' : '已移除「') + nm + '」（' + list.length + ' ' + B.unit + '）');
      render();
    }, function () { busy = false; say('失敗了'); });
  }
  function clearAll() {
    var list = selItems();
    if (!list.length) { say('請先勾選要處理的' + B.unit + '。'); return; }
    var what = ptab === 'c' ? 'chars' : 'sc', nm = ptab === 'c' ? '角色' : '劇本／活動';
    if (!confirm('把選取的 ' + list.length + ' ' + B.unit + '的「' + nm + '」標籤全部清空？')) return;
    K.post({ do: 'bulk_tag', target: B.type, what: what, mode: 'set', ids: list.map(function (it) { return it.getAttribute('data-bid'); }) }).then(function (r) {
      if (!r.ok) { say(r.msg || '失敗了'); return; }
      list.forEach(function (it) { it.setAttribute(what === 'chars' ? 'data-ch' : 'data-sc', ''); if (!RELOAD) repaint(it); });
      if (RELOAD) { keepReload(list.map(function (it) { return it.getAttribute('data-bid'); }), '已清空（' + list.length + ' ' + B.unit + '）。'); return; }
      say('已清空' + nm + '標籤'); render();
    }, function () { say('失敗了'); });
  }
  var pclr = el('button', 'btn sm ghost', '清空選取項目的標籤'); pclr.type = 'button'; pclr.onclick = clearAll;
  tbC.onclick = function () { ptab = 'c'; render(); }; tbS.onclick = function () { ptab = 's'; render(); };
  pq.addEventListener('input', render);
  pq.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && ptab === 's' && pq.value.trim()) { e.preventDefault(); toggle('sc', pq.value.trim(), 'add'); pq.value = ''; }
  });
  pane.appendChild(ptabs); pane.appendChild(pq); pane.appendChild(phint); pane.appendChild(plist); pane.appendChild(pclr); pane.appendChild(ptoast);
  if (TAGGED) tools.appendChild(pane);
  var _refresh = refresh; refresh = function () { _refresh(); if (typeof render === 'function' && TAGGED) render(); };
  // 常用網站另外有：換分類、刪除
  function linkBulk(data, ask) {
    var ids = Object.keys(sel);
    if (!ids.length) { msg.textContent = '請先勾選要處理的' + B.unit + '。'; return; }
    if (ask && !confirm(ask.replace('N', ids.length))) return;
    data.do = 'link_bulk'; data.ids = ids;
    msg.textContent = '處理中…';
    K.post(data).then(function (r) { if (r.ok) { if (data.mode === 'delete') location.reload(); else keepReload(ids, '已完成（' + ids.length + ' ' + B.unit + '）。'); } else msg.textContent = r.msg || '失敗了'; }, function () { msg.textContent = '失敗了'; });
  }
  if (B.cat) {
    var rk = el('div', 'brow'); rk.appendChild(el('span', 'blab', '分類'));
    var ci = el('input'); ci.placeholder = '分類名稱（空白＝未分類）'; ci.maxLength = 50; ci.autocomplete = 'off'; ci.setAttribute('list', 'catList');
    var cb = el('button', 'btn sm', '換成這個分類'); cb.type = 'button';
    cb.onclick = function () { linkBulk({ mode: 'category', cat: ci.value }); };
    rk.appendChild(ci); rk.appendChild(cb); tools.appendChild(rk);
  }
  if (B.del) {
    var rd = el('div', 'brow'); rd.appendChild(el('span', 'blab', ''));
    var db = el('button', 'btn sm danger', '刪除選取的' + B.unit); db.type = 'button';
    db.onclick = function () { linkBulk({ mode: 'delete' }, '確定刪除選取的 N ' + B.unit + '網站？刪除後無法復原。'); };
    rd.appendChild(db); tools.appendChild(rd);
  }
  tools.appendChild(msg);

  // 收合：記在這個瀏覽器；沒設定過時，寬螢幕預設展開、窄螢幕預設收合（同圖片頁）
  var openKey = 'bulkOpen', want = null;
  try { want = localStorage.getItem(openKey); } catch (e) { /* 忽略 */ }
  var isOpen = want === null ? window.innerWidth >= 1100 : want === '1';
  function applyOpen() {
    wrap.classList.toggle('collapsed', !isOpen);
    tgl.textContent = isOpen ? '收合 ▴' : '批次編輯 ▾';
  }
  tgl.onclick = function () {
    isOpen = !isOpen; applyOpen();
    try { localStorage.setItem(openKey, isOpen ? '1' : '0'); } catch (e) { /* 忽略 */ }
  };
  applyOpen();
  try {
    var kept = JSON.parse(sessionStorage.getItem(SK) || 'null');
    sessionStorage.removeItem(SK);
    if (kept && kept.ids) {
      var here = {}; items.forEach(function (it) { here[it.getAttribute('data-bid')] = true; });
      kept.ids.forEach(function (id) { if (here[id]) sel[id] = true; });
      if (kept.note) msg.textContent = kept.note;
    }
  } catch (e) { /* 忽略 */ }
  refresh();
})();
