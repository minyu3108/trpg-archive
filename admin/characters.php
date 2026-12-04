<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'bulk_pl') {
    $sel = ids($_POST['sel'] ?? []);
    if (!$sel) {
        flash('請先勾選要更新的角色', 'err');
    } else {
        $pl = parse_one_pl($_POST['pl'] ?? '');
        $n = set_players_bulk($sel, $pl ? $pl[0] : '');
        flash($pl ? '已將 ' . $n . ' 位角色的 PL 設為「' . $pl[0] . '」' : '已清除 ' . $n . ' 位角色的 PL');
    }
    redirect(url('admin/characters.php'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    db()->prepare('DELETE FROM characters WHERE id = ? AND is_other = 0')->execute([$id]);
    flash('已刪除角色（它的圖片仍保留在圖庫，只是移除了標記）');
    redirect(url('admin/characters.php'));
}

$rows = db()->query(
    'SELECT c.*, p.file AS p_file, p.thumb AS p_thumb,
            (SELECT COUNT(*) FROM image_characters ic JOIN images im ON im.id = ic.image_id WHERE ic.character_id = c.id AND im.kind = \'portrait\') AS img_count
     FROM characters c LEFT JOIN images p ON p.id = c.portrait_id
     WHERE c.is_other = 0
     ORDER BY c.sort_order, c.id'
)->fetchAll();
attach_players($rows);
$players = all_players();
$noPl = 0; foreach ($rows as $c) if (!$c['pl']) $noPl++;
page_head('角色管理', ['admin' => true, 'active' => 'chars']);
?>
<div class="head-row">
  <h1>角色 <small><?= count($rows) ?> 位</small></h1>
  <div class="actions">
    <input id="q" class="search" type="search" placeholder="搜尋角色或 PL…" autocomplete="off">
    <button type="button" class="btn ghost" id="bulkToggle">批次選取</button>
    <a class="btn" href="<?= h(url('admin/import.php')) ?>">整批新增</a>
    <a class="btn primary" href="<?= h(url('admin/character.php')) ?>">＋ 新增角色</a>
  </div>
</div>
<?php if (!$rows): ?>
  <p class="empty">還沒有角色。<a href="<?= h(url('admin/import.php')) ?>">整批新增</a>或<a href="<?= h(url('admin/character.php')) ?>">新增一位</a>。</p>
<?php else: ?>
<?php if ($players): ?>
<div class="plbar" id="plbar">
  <span class="dim">PL</span>
  <button type="button" class="chip on" data-pl="">全部 <i><?= count($rows) ?></i></button>
  <?php foreach ($players as $p): ?><button type="button" class="chip" data-pl="<?= (int)$p['id'] ?>"><?= h($p['name']) ?> <i><?= (int)$p['n'] ?></i></button><?php endforeach; ?>
  <?php if ($noPl): ?><button type="button" class="chip" data-pl="none">未設定 <i><?= (int)$noPl ?></i></button><?php endif; ?>
</div>
<?php endif; ?>
<form method="post" id="bulkForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="bulk_pl">
  <div class="bulkbar" id="bulkbar" hidden>
    <span>已選 <b id="selCount">0</b> 位</span>
    <button type="button" class="btn ghost sm" id="selAllC">全選</button>
    <button type="button" class="btn ghost sm" id="selNoneC">取消選取</button>
    <input name="pl" list="plList" maxlength="100" placeholder="PL 名稱（留空 = 清除）" autocomplete="off">
    <datalist id="plList"><?php foreach ($players as $p): ?><option value="<?= h($p['name']) ?>"><?php endforeach; ?></datalist>
    <button class="btn primary sm">套用</button>
    <button type="button" class="btn ghost sm" id="bulkClose">完成</button>
  </div>
</form>
<p class="dim zipHint" id="zipMsg">把「立繪差分命名器」匯出的 ZIP，拖到角色的卡片上，差分會依圖片名稱存進該角色的「立繪」分類（ZIP 內有 sprite-namer.json 會依它的順序）。　<a href="https://minyu3108.github.io/sprite-namer/" target="_blank" rel="noopener noreferrer">工具連結 ↗</a></p>
<div class="acgrid" id="rows">
  <?php foreach ($rows as $c):
      $pic = $c['p_file'] ? asset($c['p_thumb'] ?: $c['p_file']) : '';
      $hasSheet = preg_match('#^https?://#i', $c['sheet_url']);
  ?>
  <?php $plIds = implode(',', array_map(function ($x) { return (int)$x['id']; }, $c['pl'])); ?>
  <a class="accard" data-pl="<?= h($plIds) ?>" href="<?= h(url('admin/character.php?id=' . (int)$c['id'])) ?>" data-q="<?= h(mb_strtolower($c['name'] . ' ' . $c['name_sub'] . ' ' . implode(' ', pl_names($c['pl'])))) ?>">
    <input type="checkbox" class="acsel" name="sel[]" form="bulkForm" value="<?= (int)$c['id'] ?>" aria-label="選取 <?= h($c['name']) ?>">
    <span class="acpic"><?php if ($pic): ?><img src="<?= h($pic) ?>" alt="" loading="lazy"><?php else: ?><span class="ph"><?= h(mb_substr($c['name'], 0, 1)) ?></span><?php endif; ?></span>
    <span class="acbody">
      <b><?= h($c['name']) ?></b>
      <span class="dim"><?= $c['pl'] ? h(pl_first($c['pl'])) : '未設 PL' ?>・立繪 <?= (int)$c['img_count'] ?> 張</span>
      <?php if (!$pic || !$hasSheet): ?><span class="acmiss"><?= !$pic ? '<em>缺立繪</em>' : '' ?><?= !$hasSheet ? '<em>缺角色卡</em>' : '' ?></span><?php endif; ?>
    </span>
    <span class="acfront" role="link" tabindex="0" data-href="<?= h(url('admin/images.php?c=' . (int)$c['id'])) ?>" title="看這位角色的所有圖片（後台）">圖片 ↗</span>
  </a>
  <?php endforeach; ?>
</div>
<p class="empty" id="noHit" hidden>沒有符合的角色。</p>
<?php endif; ?>
<script>
(function () {
  var grid = document.getElementById('rows'); if (!grid) return;
  var cards = [].slice.call(grid.querySelectorAll('.accard'));
  var bar = document.getElementById('bulkbar'), cnt = document.getElementById('selCount'), msg = document.getElementById('dropMsg');
  var last = null, shiftDown = false;
  document.addEventListener('keydown', function (e) { if (e.key === 'Shift') shiftDown = true; });
  document.addEventListener('keyup', function (e) { if (e.key === 'Shift') shiftDown = false; });
  function box(c) { return c.querySelector('.acsel'); }
  function vis() { return cards.filter(function (c) { return !c.hidden && c.offsetParent !== null; }); }
  function ids() { return cards.filter(function (c) { return box(c).checked; }).map(function (c) { return box(c).value; }); }
  function upd() { cnt.textContent = ids().length; }
  function setBulk(on) { grid.classList.toggle('bulk', on); bar.hidden = !on; if (!on) { cards.forEach(function (c) { box(c).checked = false; }); upd(); } }
  var on = function () { return grid.classList.contains('bulk'); };
  document.getElementById('bulkToggle').onclick = function () { setBulk(!on()); };
  document.getElementById('bulkClose').onclick = function () { setBulk(false); };
  document.getElementById('selAllC').onclick = function () { vis().forEach(function (c) { box(c).checked = true; }); upd(); };
  document.getElementById('selNoneC').onclick = function () { cards.forEach(function (c) { box(c).checked = false; }); upd(); };
  // 「圖片 ↗」：另開分頁，到後台圖片頁只看這位角色的圖
  function openFront(e) { var f = e.target.closest ? e.target.closest('.acfront') : null; if (!f) return false; e.preventDefault(); e.stopPropagation(); window.open(f.getAttribute('data-href'), '_blank'); return true; }
  grid.addEventListener('click', function (e) { openFront(e); }, true);
  grid.addEventListener('keydown', function (e) { if (e.key === 'Enter') openFront(e); });
  // 點選（Shift 連選）
  grid.addEventListener('click', function (e) {
    if (!on()) return;
    if (e.target.closest && e.target.closest('.acfront')) return;
    var card = e.target.closest('.accard'); if (!card) return;
    e.preventDefault();
    var b = box(card), val = e.target === b ? b.checked : !b.checked;
    if ((e.shiftKey || shiftDown) && last && last !== card) {
      var all = vis(), x = all.indexOf(last), y = all.indexOf(card);
      if (x >= 0 && y >= 0) for (var i = Math.min(x, y); i <= Math.max(x, y); i++) box(all[i]).checked = val;
    } else b.checked = val;
    last = card; upd();
  });
  // 框選：空白處拖出方框；Ctrl／Shift 為加選；空白處單擊＝取消選取
  var band = null, bs = null, base = null, moved = false, mod = false;
  function blank(t) { return t && t.nodeType === 1 && !t.closest('.accard, .bulkbar, form, a, button, input, select, textarea, label, header, nav, .plbar, .head-row, .rubber'); }
  var cur = null;
  function bandUpdate() {
    if (!band || !cur) return;
    var sx = window.pageXOffset, sy = window.pageYOffset;
    var x1 = Math.min(bs.x, cur.x + sx), y1 = Math.min(bs.y, cur.y + sy), x2 = Math.max(bs.x, cur.x + sx), y2 = Math.max(bs.y, cur.y + sy);
    band.style.cssText = 'left:' + (x1 - sx) + 'px;top:' + (y1 - sy) + 'px;width:' + (x2 - x1) + 'px;height:' + (y2 - y1) + 'px';
    cards.forEach(function (c) { box(c).checked = base.indexOf(c) >= 0; });
    vis().forEach(function (c) { var r = c.getBoundingClientRect(); if (!(r.right + sx < x1 || r.left + sx > x2 || r.bottom + sy < y1 || r.top + sy > y2)) box(c).checked = true; });
    upd();
  }
  document.addEventListener('mousedown', function (e) {
    if (!on() || e.button !== 0 || !blank(e.target)) return;
    moved = false; mod = e.ctrlKey || e.metaKey || e.shiftKey;
    bs = { x: e.clientX + window.pageXOffset, y: e.clientY + window.pageYOffset }; cur = { x: e.clientX, y: e.clientY };
    base = mod ? cards.filter(function (c) { return box(c).checked; }) : [];
    band = document.createElement('div'); band.className = 'rubber'; document.body.appendChild(band);
    document.body.classList.add('banding-page'); e.preventDefault();
  });
  document.addEventListener('mousemove', function (e) {
    if (!band) return;
    cur = { x: e.clientX, y: e.clientY };
    if (Math.abs(e.clientX + window.pageXOffset - bs.x) + Math.abs(e.clientY + window.pageYOffset - bs.y) > 4) moved = true;
    bandUpdate();
  });
  window.addEventListener('scroll', function () { if (band) { moved = true; bandUpdate(); } }, true);
  document.addEventListener('mouseup', function () {
    if (!band) return;
    band.remove(); band = null; document.body.classList.remove('banding-page');
    if (!moved && !mod) { cards.forEach(function (c) { box(c).checked = false; }); upd(); }
  });
  document.addEventListener('keydown', function (e) {
    if (!on()) return;
    var t = e.target; if (t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable)) return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a') { e.preventDefault(); vis().forEach(function (c) { box(c).checked = true; }); upd(); }
    else if (e.key === 'Escape') { cards.forEach(function (c) { box(c).checked = false; }); upd(); }
  });
  // 拖「立繪差分命名器」匯出的 ZIP 到角色頭像上：差分依圖片名稱存進該角色的「立繪」分類
  var msg = document.getElementById('zipMsg'), busy = false, hint0 = msg.innerHTML, dropCard = null;
  function hasFiles(e) { var t = e.dataTransfer && e.dataTransfer.types; return t && [].indexOf.call(t, 'Files') >= 0; }
  function picOf(e) { var t = e.target; return t && t.closest ? t.closest('.accard') : null; }
  document.addEventListener('dragover', function (e) {
    if (!hasFiles(e)) return;
    e.preventDefault();
    var p = picOf(e);
    if (dropCard && dropCard !== p) dropCard.classList.remove('zipover');
    dropCard = p; if (p) p.classList.add('zipover');
  });
  document.addEventListener('dragleave', function (e) { if (!e.relatedTarget && dropCard) { dropCard.classList.remove('zipover'); dropCard = null; } });
  async function inflate(en) {
    if (en.method === 0) return en.raw;
    if (en.method === 8 && typeof DecompressionStream !== 'undefined')
      return new Uint8Array(await new Response(new Blob([en.raw]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer());
    throw new Error('ZIP 用了不支援的壓縮方式，請用差分命名器匯出的 ZIP');
  }
  async function readZip(file) {
    var buf = new Uint8Array(await file.arrayBuffer()), dv = new DataView(buf.buffer, buf.byteOffset, buf.byteLength), e = -1;
    for (var i = buf.length - 22; i >= Math.max(0, buf.length - 65557); i--) if (dv.getUint32(i, true) === 0x06054b50) { e = i; break; }
    if (e < 0) throw new Error('不是有效的 ZIP 檔');
    var n = dv.getUint16(e + 10, true), off = dv.getUint32(e + 16, true), dec = new TextDecoder('utf-8'), out = [];
    for (var k = 0; k < n; k++) {
      if (dv.getUint32(off, true) !== 0x02014b50) throw new Error('ZIP 內容損壞');
      var method = dv.getUint16(off + 10, true), cs = dv.getUint32(off + 20, true), nl = dv.getUint16(off + 28, true), xl = dv.getUint16(off + 30, true), cl = dv.getUint16(off + 32, true), lo = dv.getUint32(off + 42, true);
      var flags = dv.getUint16(off + 8, true);
      var name = dec.decode(buf.subarray(off + 46, off + 46 + nl)); off += 46 + nl + xl + cl;
      if (name.slice(-1) === '/') continue;
      var ds = lo + 30 + dv.getUint16(lo + 26, true) + dv.getUint16(lo + 28, true);
      out.push({ name: name, method: method, raw: buf.subarray(ds, ds + cs) });
    }
    return out;
  }
  var MIME = { png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', webp: 'image/webp', gif: 'image/gif', bmp: 'image/bmp', avif: 'image/avif' };
  function bn(p) { return p.split('/').pop(); }
  document.addEventListener('drop', async function (e) {
    if (!hasFiles(e)) return;
    e.preventDefault();
    var pic = picOf(e); if (dropCard) { dropCard.classList.remove('zipover'); dropCard = null; }
    var f = [].filter.call(e.dataTransfer.files, function (x) { return /\.zip$/i.test(x.name); })[0];
    if (!pic) { msg.textContent = '請把 ZIP 拖到某個角色的卡片上。'; return; }
    if (!f) { msg.textContent = '這裡只收「立繪差分命名器」匯出的 .zip。'; return; }
    if (busy) return;
    var card = pic, cid = box(card).value, cname = card.querySelector('.acbody b').textContent;
    busy = true;
    try {
      msg.textContent = '讀取 ' + f.name + '…';
      var ents = await readZip(f), proj = null, imgs = [];
      for (var i = 0; i < ents.length; i++) {
        var en = ents[i], low = en.name.toLowerCase(), ext = (low.match(/\.([a-z0-9]+)$/) || [])[1] || '';
        if (/(^|\/)__macosx\//i.test(low) || /^\./.test(bn(low))) continue;
        if (ext === 'json') { if (!proj) { try { var o = JSON.parse(new TextDecoder().decode(await inflate(en))); if (o && o.app === 'sprite-namer' && Array.isArray(o.groups)) proj = o; } catch (x) { /* 忽略 */ } } }
        else if (MIME[ext]) imgs.push({ en: en, name: bn(en.name), ext: ext, path: en.name });
      }
      if (!imgs.length) throw new Error('ZIP 裡沒有圖片');
      // 有設定檔就照它的順序（版本順序＋圖片順序），沒有的接在後面
      if (proj) {
        var order = {}, n = 0;
        proj.groups.forEach(function (g) { (g.items || []).forEach(function (it) { if (it && it.path && order[it.path] === undefined) order[it.path] = n++; }); });
        imgs.forEach(function (im, i) { im.o = order[im.path] !== undefined ? order[im.path] : (order[im.name] !== undefined ? order[im.name] : 100000 + i); });
        imgs.sort(function (a, b) { return a.o - b.o; });
      }
      if (!confirm('把 ' + imgs.length + ' 張圖存進「' + cname + '」的立繪分類？' + (proj ? '（有讀到設定檔，會照它的順序）' : ''))) { msg.innerHTML = hint0; busy = false; return; }
      var csrf = (document.querySelector('#bulkForm input[name=csrf]') || {}).value || (window.APP && APP.csrf) || '', ok = 0, fail = 0, dup = 0, err = '';
      for (var j = 0; j < imgs.length; j++) {
        msg.textContent = '上傳中 ' + (j + 1) + ' / ' + imgs.length + '（' + cname + '）…';
        var data = await inflate(imgs[j].en);
        var fd = new FormData(); fd.append('do', 'upload'); fd.append('kind', 'portrait'); fd.append('chars', cid); fd.append('csrf', csrf);
        fd.append('file', new File([data], imgs[j].name, { type: MIME[imgs[j].ext] })); 
        var r = await window.AdminKit.send(fd);
        if (r && r.ok) { ok++; if (r.dup) dup++; } else { fail++; if (!err && r) err = r.msg || ''; }
      }
      var done = '完成：成功 ' + ok + ' 張' + (fail ? '，失敗 ' + fail + ' 張' : '') + (dup ? '，其中 ' + dup + ' 張和圖庫裡的圖重複' : '');
      if (fail) { msg.textContent = done + '。第一個錯誤：' + (err || '（沒有訊息）') + '　（有失敗時不會自動重新整理，請看完訊息再按 F5）'; }
      else { msg.textContent = done + '。重新整理中…'; setTimeout(function () { location.reload(); }, 1200); }
    } catch (x) { msg.textContent = '失敗：' + (x && x.message ? x.message : x); }
    busy = false;
  });
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
