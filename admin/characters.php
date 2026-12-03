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

page_head('角色管理', ['admin' => true, 'active' => 'chars']);
?>
<div class="head-row">
  <h1>角色 <small><?= count($rows) ?> 位</small></h1>
  <div class="actions">
    <input id="q" class="search" type="search" placeholder="搜尋角色…" autocomplete="off">
    <a class="btn" href="<?= h(url('admin/import.php')) ?>">整批匯入</a>
    <a class="btn primary" href="<?= h(url('admin/character.php')) ?>">新增角色</a>
  </div>
</div>
<?php if (!$rows): ?>
  <p class="empty">還沒有角色。可以<a href="<?= h(url('admin/import.php')) ?>">整批貼上</a>，或<a href="<?= h(url('admin/character.php')) ?>">新增一位</a>。</p>
<?php else: ?>
<form method="post" id="bulkForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="bulk_pl">
  <div class="bulkbar">
    <span>已勾選 <b id="selCount">0</b> 位</span>
    <input name="pl" list="plList" maxlength="100" placeholder="輸入 PL 名稱（留空 = 清除 PL）" autocomplete="off">
    <datalist id="plList"><?php foreach ($players as $p): ?><option value="<?= h($p['name']) ?>"><?php endforeach; ?></datalist>
    <button class="btn primary sm">套用到已勾選的角色</button>
    <button type="button" class="btn ghost sm" id="selAll">全選</button>
    <button type="button" class="btn ghost sm" id="selNone">取消</button>
    <button type="button" class="btn ghost sm" id="selNoPl">選出未設 PL 的</button>
    <button type="button" class="btn ghost sm" id="selNoPic">選出沒有立繪的</button>
  </div>
</form>
<table class="tbl" id="rows">
  <thead><tr><th class="chk"></th><th></th><th>名稱</th><th>PL</th><th>角色卡</th><th>圖數</th><th>排序</th><th></th></tr></thead>
  <?php foreach ($rows as $c):
      $pic = $c['p_file'] ? asset($c['p_thumb'] ?: $c['p_file']) : '';
  ?>
  <tr data-q="<?= h(mb_strtolower($c['name'] . ' ' . $c['name_sub'] . ' ' . implode(' ', pl_names($c['pl'])))) ?>">
    <td class="chk"><input type="checkbox" name="sel[]" form="bulkForm" value="<?= (int)$c['id'] ?>" data-nopl="<?= $c['pl'] ? 0 : 1 ?>" data-nopic="<?= $c['p_file'] ? 0 : 1 ?>"></td>
    <td class="thumbcell"><?php if ($pic): ?><img src="<?= h($pic) ?>" alt=""><?php else: ?><span class="ph sm"><?= h(mb_substr($c['name'], 0, 1)) ?></span><?php endif; ?></td>
    <td><a href="<?= h(url('admin/character.php?id=' . (int)$c['id'])) ?>"><b><?= h($c['name']) ?></b></a><?php if ($c['name_sub'] !== ''): ?> <span class="dim"><?= h($c['name_sub']) ?></span><?php endif; ?></td>
    <td><?= $c['pl'] ? h(pl_first($c['pl'])) : '<span class="dim">—</span>' ?></td>
    <td><?= preg_match('#^https?://#i', $c['sheet_url']) ? '<a href="' . h($c['sheet_url']) . '" target="_blank" rel="noopener noreferrer">開啟 ↗</a>' : '<span class="dim">未填</span>' ?></td>
    <td><a href="<?= h(url('admin/images.php?c=' . (int)$c['id'])) ?>"><?= (int)$c['img_count'] ?></a></td>
    <td class="dim"><?= (int)$c['sort_order'] ?></td>
    <td class="right">
      <a class="btn sm" href="<?= h(url('admin/character.php?id=' . (int)$c['id'])) ?>">編輯</a>
      <form method="post" class="inline" onsubmit="return confirm('確定刪除「<?= h(addslashes($c['name'])) ?>」？圖片會保留，只移除標記。');">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <button class="btn sm danger">刪除</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<script>
(function () {
  var boxes = [].slice.call(document.querySelectorAll('input[name="sel[]"]'));
  var cnt = document.getElementById('selCount');
  if (!cnt) return;
  var upd = function () { cnt.textContent = boxes.filter(function (b) { return b.checked; }).length; };
  var visible = function (b) { return !b.closest('tr').hidden; };
  boxes.forEach(function (b) { b.addEventListener('change', upd); });
  document.getElementById('selAll').onclick = function () { boxes.forEach(function (b) { b.checked = visible(b); }); upd(); };
  document.getElementById('selNone').onclick = function () { boxes.forEach(function (b) { b.checked = false; }); upd(); };
  document.getElementById('selNoPic').onclick = function () { boxes.forEach(function (b) { b.checked = visible(b) && b.getAttribute('data-nopic') === '1'; }); upd(); };
  document.getElementById('selNoPl').onclick = function () { boxes.forEach(function (b) { b.checked = visible(b) && b.getAttribute('data-nopl') === '1'; }); upd(); };
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
