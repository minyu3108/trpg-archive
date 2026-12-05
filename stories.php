<?php
require __DIR__ . '/inc/boot.php';

$per = 30;
$page = max(1, (int)($_GET['page'] ?? 1));
$f = [
    'c' => (isset($_GET['c']) && $_GET['c'] === 'none') ? 'none' : (int)($_GET['c'] ?? 0),
    'q' => trim((string)($_GET['q'] ?? '')),
];
list($rows, $total) = story_query($f, $page, $per);
$chars = db()->query('SELECT id, name, name_sub FROM characters ORDER BY sort_order, id')->fetchAll();
$query = array_filter(['c' => $f['c'], 'q' => $f['q']], function ($v) { return $v !== '' && $v !== 0; });
$admin = is_admin();

page_head('故事', ['active' => 'stories']);
?>
<div class="head-row">
  <h1>故事 <small><?= (int)$total ?> 則</small></h1>
  <?php if ($admin): ?><a class="btn primary" href="<?= h(url('admin/story.php')) ?>">新增故事</a><?php endif; ?>
</div>
<form class="filters fbar" method="get">
  <input type="search" class="fq" name="q" value="<?= h($f['q']) ?>" placeholder="搜尋標題、簡介或內文…">
  <select name="c" data-autosubmit>
    <option value="">全部角色</option>
    <?php if ($admin): ?><option value="none" <?= $f['c'] === 'none' ? 'selected' : '' ?>>未標記角色</option><?php endif; ?>
    <?php foreach ($chars as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['c'] === (int)$c['id'] ? 'selected' : '' ?> data-sub="<?= h($c['name_sub']) ?>"><?= h($c['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="sr-only" tabindex="-1">搜尋</button>
  <?php if ($query): ?><a class="fclear" href="<?= h(url('stories.php')) ?>">✕ 清除篩選</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <p class="empty"><?= $query ? '沒有符合的故事。' : '還沒有任何故事。' ?><?php if ($admin && !$query): ?><a href="<?= h(url('admin/story.php')) ?>">新增一則</a>，或<a href="<?= h(url('admin/import_stories.php')) ?>">整批貼上標題與連結</a>。<?php endif; ?></p>
<?php else: ?>
<?php $mc = month_counts($rows, 'story_date'); $pm = null; ?>
<div class="stories">
  <?php foreach ($rows as $s):
      $mk = substr(story_date($s), 0, 7);
      if ($mk !== $pm) { echo month_head(story_date($s), $mc[$mk], '則'); $pm = $mk; }
      $href = story_href($s);
      $ext = ($href === $s['url']);
  ?>
  <article class="story">
    <h3><a href="<?= h($href) ?>"<?= $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= h($s['title']) ?><?= $ext ? ' ↗' : '' ?></a></h3>
    <div class="smeta">
      <span class="dim"><?= h(story_date($s)) ?></span>
      <?php foreach ($s['chars'] as $ch): ?><a class="pl" href="<?= h(url('stories.php?c=' . (int)$ch['id'])) ?>"><?= h($ch['name']) ?></a><?php endforeach; ?>
      <?php foreach ($s['sc'] as $x): ?><a class="sc-tag" href="<?= h(url('scenario.php?id=' . (int)$x['id'])) ?>"># <?= h($x['name']) ?></a><?php endforeach; ?>
      <?php if ($s['has_body'] && $s['url'] !== ''): ?><a class="dim icl" href="<?= h($s['url']) ?>" target="_blank" rel="noopener noreferrer" title="外部連結" aria-label="外部連結"><?= icon('ext', 14) ?></a><?php endif; ?>
      <?php if ($admin): ?><a class="dim icl" href="<?= h(url('admin/story.php?id=' . (int)$s['id'])) ?>" title="編輯" aria-label="編輯"><?= icon('pen', 14) ?></a><?php endif; ?>
    </div>
    <?php if (trim((string)$s['summary']) !== ''): ?><p class="sum"><?= h(mb_strimwidth(trim($s['summary']), 0, 160, '…', 'UTF-8')) ?></p><?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<?= pager($total, $page, $per, $query) ?>
<?php endif; ?>
<?php page_foot(); ?>
