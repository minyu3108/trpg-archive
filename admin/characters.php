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
    <button type="button" class="btn ghost" id="bulkToggle">批次設定 PL</button>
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
    <input name="pl" list="plList" maxlength="100" placeholder="PL 名稱（留空 = 清除）" autocomplete="off">
    <datalist id="plList"><?php foreach ($players as $p): ?><option value="<?= h($p['name']) ?>"><?php endforeach; ?></datalist>
    <button class="btn primary sm">套用</button>
    <button type="button" class="btn ghost sm" id="bulkClose">完成</button>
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
  var boxes = [].slice.call(grid.querySelectorAll('.acsel'));
  var bar = document.getElementById('bulkbar'), cnt = document.getElementById('selCount');
  function upd() { cnt.textContent = boxes.filter(function (b) { return b.checked; }).length; }
  function setBulk(on) { grid.classList.toggle('bulk', on); bar.hidden = !on; if (!on) { boxes.forEach(function (b) { b.checked = false; }); upd(); } }
  document.getElementById('bulkToggle').onclick = function () { setBulk(!grid.classList.contains('bulk')); };
  document.getElementById('bulkClose').onclick = function () { setBulk(false); };
  grid.addEventListener('click', function (e) {
    if (!grid.classList.contains('bulk')) return;
    var card = e.target.closest('.accard'); if (!card) return;
    e.preventDefault();
    var b = card.querySelector('.acsel'); if (e.target !== b) b.checked = !b.checked; upd();
  });
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
