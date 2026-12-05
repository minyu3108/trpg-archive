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

  // 角色
  var rc = el('div', 'brow'); rc.appendChild(el('span', 'blab', '角色'));
  var pk = el('div', 'picker pop'); pk.setAttribute('data-name', 'bt_chars[]'); pk.setAttribute('data-selected', '[]');
  // 劇本／活動
  var rs = el('div', 'brow'); rs.appendChild(el('span', 'blab', '劇本／活動'));
  var si = el('input'); si.placeholder = '劇本／活動標籤…（多個用「、」）'; si.maxLength = 300; si.autocomplete = 'off';
  var dl = el('datalist'); dl.id = 'btScList';
  (window.SCENARIOS || []).forEach(function (n) { var o = el('option'); o.value = n; dl.appendChild(o); });
  si.setAttribute('list', 'btScList');

  function run(what, mode) {
    var ids = Object.keys(sel);
    if (!ids.length) { msg.textContent = '請先勾選要標記的' + B.unit + '。'; return; }
    var data = { do: 'bulk_tag', target: B.type, what: what, mode: mode, ids: ids };
    if (what === 'chars') {
      var cs = [].map.call(pk.querySelectorAll('input[name="bt_chars[]"]'), function (i) { return i.value; });
      if (!cs.length && mode !== 'set') { msg.textContent = '請先選角色。'; return; }
      data.chars = cs.join(',');
    } else {
      if (!si.value.trim() && mode !== 'set') { msg.textContent = '請先輸入劇本／活動標籤。'; return; }
      data.sc = si.value;
    }
    if (mode === 'set' && !confirm((what === 'chars' ? '角色' : '劇本／活動') + '標籤會' + (data.chars || data.sc ? '全部換成上面選的' : '全部清空') + '（共 ' + ids.length + ' ' + B.unit + '）。確定？')) return;
    msg.textContent = '處理中…';
    K.post(data).then(function (r) {
      if (r.ok) location.reload(); else msg.textContent = r.msg || '失敗了';
    }, function () { msg.textContent = '失敗了'; });
  }
  function btns(row, what) {
    [['add', '加上', ''], ['remove', '移除', ''], ['set', '取代', ' ghost']].forEach(function (o) {
      var b = el('button', 'btn sm' + o[2], o[1]); b.type = 'button';
      if (o[0] === 'set') b.title = '先清掉原本的標籤，再換成這裡的';
      b.onclick = function () { run(what, o[0]); }; row.appendChild(b);
    });
  }
  rc.appendChild(el('span')); btns(rc, 'chars'); rc.appendChild(pk);
  rs.appendChild(si); rs.appendChild(dl); btns(rs, 'sc');
  tools.appendChild(rc); tools.appendChild(rs);
  // 常用網站另外有：換分類、刪除
  function linkBulk(data, ask) {
    var ids = Object.keys(sel);
    if (!ids.length) { msg.textContent = '請先勾選要處理的' + B.unit + '。'; return; }
    if (ask && !confirm(ask.replace('N', ids.length))) return;
    data.do = 'link_bulk'; data.ids = ids;
    msg.textContent = '處理中…';
    K.post(data).then(function (r) { if (r.ok) location.reload(); else msg.textContent = r.msg || '失敗了'; }, function () { msg.textContent = '失敗了'; });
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
  K.initPicker(pk);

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
  refresh();
})();
