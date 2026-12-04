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
            (SELECT COUNT(*) FROM image_characters ic WHERE ic.character_id = c.id) AS img_count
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
    <span class="dim" id="dropMsg">選好角色後，把圖片檔拖進這個頁面，就會上傳並自動標上這些角色。</span>
  </div>
</form>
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
      <span class="dim"><?= $c['pl'] ? h(pl_first($c['pl'])) : '未設 PL' ?>・<?= (int)$c['img_count'] ?> 張</span>
      <?php if (!$pic || !$hasSheet): ?><span class="acmiss"><?= !$pic ? '<em>缺立繪</em>' : '' ?><?= !$hasSheet ? '<em>缺角色卡</em>' : '' ?></span><?php endif; ?>
    </span>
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
  // 點選（Shift 連選）
  grid.addEventListener('click', function (e) {
    if (!on()) return;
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
  document.addEventListener('mousedown', function (e) {
    if (!on() || e.button !== 0 || !blank(e.target)) return;
    moved = false; mod = e.ctrlKey || e.metaKey || e.shiftKey; bs = { x: e.clientX, y: e.clientY };
    base = mod ? cards.filter(function (c) { return box(c).checked; }) : [];
    band = document.createElement('div'); band.className = 'rubber'; document.body.appendChild(band);
    document.body.classList.add('banding-page'); e.preventDefault();
  });
  document.addEventListener('mousemove', function (e) {
    if (!band) return;
    if (Math.abs(e.clientX - bs.x) + Math.abs(e.clientY - bs.y) > 4) moved = true;
    var x1 = Math.min(bs.x, e.clientX), y1 = Math.min(bs.y, e.clientY), x2 = Math.max(bs.x, e.clientX), y2 = Math.max(bs.y, e.clientY);
    band.style.cssText = 'left:' + x1 + 'px;top:' + y1 + 'px;width:' + (x2 - x1) + 'px;height:' + (y2 - y1) + 'px';
    cards.forEach(function (c) { box(c).checked = base.indexOf(c) >= 0; });
    vis().forEach(function (c) { var r = c.getBoundingClientRect(); if (!(r.right < x1 || r.left > x2 || r.bottom < y1 || r.top > y2)) box(c).checked = true; });
    upd();
  });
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
  // 拖圖片檔進頁面：上傳並標上目前選到的角色
  var busy = false;
  function hasFiles(e) { var t = e.dataTransfer && e.dataTransfer.types; return t && [].indexOf.call(t, 'Files') >= 0; }
  document.addEventListener('dragover', function (e) { if (hasFiles(e)) { e.preventDefault(); if (on()) document.body.classList.add('filedrop'); } });
  document.addEventListener('dragleave', function (e) { if (!e.relatedTarget) document.body.classList.remove('filedrop'); });
  document.addEventListener('drop', function (e) {
    document.body.classList.remove('filedrop');
    if (!hasFiles(e)) return;
    e.preventDefault();
    var files = [].filter.call(e.dataTransfer.files, function (f) { return /^image\//.test(f.type) || /\.(png|jpe?g|gif|webp|avif|bmp)$/i.test(f.name); });
    var sel = ids();
    if (!on() || !sel.length) { msg.textContent = '請先按「批次選取」並點選角色，再拖圖片進來。'; if (!on()) setBulk(true); return; }
    if (!files.length || busy) { if (!files.length) msg.textContent = '沒有可用的圖片檔。'; return; }
    busy = true; var ok = 0, fail = 0, i = 0, csrf = (document.querySelector('#bulkForm input[name=csrf]') || {}).value || (window.APP && APP.csrf) || '';
    (function next() {
      if (i >= files.length) { msg.textContent = '完成：成功 ' + ok + ' 張' + (fail ? '，失敗 ' + fail + ' 張' : '') + '，重新整理中…'; setTimeout(function () { location.reload(); }, 800); return; }
      msg.textContent = '上傳中 ' + (i + 1) + ' / ' + files.length + '（標上 ' + sel.length + ' 位角色）…';
      var fd = new FormData(); fd.append('do', 'upload'); fd.append('kind', 'art'); fd.append('chars', sel.join(','));
      fd.append('file', files[i]); fd.append('csrf', csrf); fd.append('mtime', String(Math.round((files[i].lastModified || 0) / 1000)));
      window.AdminKit.send(fd).then(function (r) { if (r && r.ok) ok++; else fail++; i++; next(); }, function () { fail++; i++; next(); });
    })();
  });
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
