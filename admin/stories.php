<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'delete') {
    db()->prepare('DELETE FROM stories WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
    cleanup_scenarios();
    flash('已刪除故事');
    redirect(url('admin/stories.php'));
}

$per = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$f = [
    'c' => (isset($_GET['c']) && $_GET['c'] === 'none') ? 'none' : (int)($_GET['c'] ?? 0),
    'sc' => (isset($_GET['sc']) && $_GET['sc'] === 'none') ? 'none' : (int)($_GET['sc'] ?? 0),
    'q' => trim((string)($_GET['q'] ?? '')),
];
list($rows, $total) = story_query($f, $page, $per);
$chars = db()->query('SELECT id, name FROM characters ORDER BY sort_order, id')->fetchAll();
$query = array_filter(['c' => $f['c'], 'sc' => $f['sc'], 'q' => $f['q']], function ($v) { return $v !== '' && $v !== 0; });

page_head('故事管理', ['admin' => true, 'active' => 'stories']);
?>
<div class="head-row">
  <h1>故事 <small><?= (int)$total ?> 則</small></h1>
  <div class="actions">
    <a class="btn" href="<?= h(url('admin/import_stories.php')) ?>">整批新增</a>
    <a class="btn primary" href="<?= h(url('admin/story.php')) ?>">新增故事</a>
  </div>
</div>
<form class="filters" method="get">
  <select name="c" data-autosubmit>
    <option value="">全部角色</option>
    <option value="none" <?= $f['c'] === 'none' ? 'selected' : '' ?>>未標記角色</option>
    <?php foreach ($chars as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['c'] === (int)$c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="sc" data-autosubmit>
    <option value="">全部劇本／活動</option>
    <option value="none" <?= $f['sc'] === 'none' ? 'selected' : '' ?>>未標記劇本／活動</option>
    <?php foreach (all_scenarios() as $sc): ?><option value="<?= (int)$sc['id'] ?>" <?= $f['sc'] === (int)$sc['id'] ? 'selected' : '' ?>><?= h($sc['name']) ?> (<?= (int)$sc['ns'] ?>)</option><?php endforeach; ?>
  </select>
  <input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="搜尋標題、簡介或內文…（按 Enter）">
  <button class="sr-only" tabindex="-1">搜尋</button>
  <?php if ($query): ?><a class="fclear" href="<?= h(url('admin/stories.php')) ?>">✕ 清除篩選</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <p class="empty"><?= $query ? '沒有符合的故事。' : '還沒有故事。' ?></p>
<?php else: ?>
<table class="tbl" id="bulkRoot">
  <thead><tr><th>標題</th><th>角色</th><th>劇本／活動</th><th>日期</th><th>內容</th><th></th></tr></thead>
  <?php foreach ($rows as $s): ?>
  <tr data-bid="<?= (int)$s['id'] ?>" data-ch="<?= h(implode(',', array_map(function ($x) { return (int)$x['id']; }, $s['chars']))) ?>" data-sc="<?= h(implode('、', array_map(function ($x) { return $x['name']; }, $s['sc']))) ?>">
    <td><a href="<?= h(url('admin/story.php?id=' . (int)$s['id'])) ?>"><b><?= h($s['title']) ?></b></a></td>
    <td><?php if ($s['chars']): ?><?= h(implode('、', array_map(function ($x) { return $x['name']; }, $s['chars']))) ?><?php else: ?><span class="bad">未標記</span><?php endif; ?></td>
    <td><?php if ($s['sc']): foreach ($s['sc'] as $x): ?><a class="sc-tag" href="<?= h(url('admin/stories.php?sc=' . (int)$x['id'])) ?>"># <?= h($x['name']) ?></a> <?php endforeach; else: ?><span class="bad">未標記</span><?php endif; ?></td>
    <td class="dim"><?= h(story_date($s)) ?></td>
    <td class="dim"><?= $s['has_body'] ? '站內全文' : '' ?><?= ($s['has_body'] && $s['url'] !== '') ? ' + ' : '' ?><?= $s['url'] !== '' ? '<a class="icl" href="' . h($s['url']) . '" target="_blank" rel="noopener noreferrer" title="外部連結">外部 ' . icon('ext', 14) . '</a>' : '' ?></td>
    <td class="right">
      <span class="ibar sm">
        <a class="ib" href="<?= h(url('admin/story.php?id=' . (int)$s['id'])) ?>" title="編輯" aria-label="編輯"><?= icon('pen') ?></a>
        <button class="ib ib-danger" form="sdel<?= (int)$s['id'] ?>" title="刪除" aria-label="刪除"><?= icon('trash') ?></button>
      </span>
      <form method="post" class="inline" id="sdel<?= (int)$s['id'] ?>" hidden onsubmit="return confirm('確定刪除「<?= h(addslashes($s['title'])) ?>」？');">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?= pager($total, $page, $per, $query) ?>
<?php endif; ?>
<?= chars_for_js() ?>
<script>window.BULK = { type: 'story', unit: '則' };</script>
<?php page_foot(['assets/js/admin.js', 'assets/js/bulktag.js']); ?>
