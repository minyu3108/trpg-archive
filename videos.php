<?php
require_once __DIR__ . '/inc/boot.php';

$per = 48;
$page = max(1, (int)($_GET['page'] ?? 1));
$f = [
    'c' => (isset($_GET['c']) && $_GET['c'] === 'none') ? 'none' : (int)($_GET['c'] ?? 0),
    'sc' => (isset($_GET['sc']) && $_GET['sc'] === 'none') ? 'none' : (int)($_GET['sc'] ?? 0),
    'q' => trim((string)($_GET['q'] ?? '')),
];
list($rows, $total) = video_query($f, $page, $per);
$chars = db()->query('SELECT id, name, name_sub FROM characters ORDER BY sort_order, id')->fetchAll();
$scs = all_scenarios();
$query = array_filter(['c' => $f['c'], 'sc' => $f['sc'], 'q' => $f['q']], function ($v) { return $v !== '' && $v !== 0; });
$admin = is_admin();
$edit = $admin && defined('ADMIN_VIEW');   // 編輯工具（新增、批次標籤、卡片上的編輯）只放在後台的影片頁，前台只看

page_head('影片', ['active' => 'videos']);
?>
<div class="head-row">
  <h1>影片 <small><?= (int)$total ?> 部</small></h1>
  <?php if ($edit): ?><a class="btn primary" href="<?= h(url('admin/video.php')) ?>">新增影片</a> <a class="btn" href="<?= h(url('admin/import_videos.php')) ?>">整批新增</a><?php endif; ?>
</div>
<form class="filters fbar" method="get">
  <input type="search" class="fq" name="q" value="<?= h($f['q']) ?>" placeholder="搜尋標題或備註…">
  <select name="c" data-autosubmit>
    <option value="">全部角色</option>
    <?php if ($admin): ?><option value="none" <?= $f['c'] === 'none' ? 'selected' : '' ?>>未標記角色</option><?php endif; ?>
    <?php foreach ($chars as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['c'] === (int)$c['id'] ? 'selected' : '' ?> data-sub="<?= h($c['name_sub']) ?>"><?= h($c['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="sc" data-autosubmit>
    <option value="">全部劇本／活動</option>
    <?php if ($admin): ?><option value="none" <?= $f['sc'] === 'none' ? 'selected' : '' ?>>未標記劇本／活動</option><?php endif; ?>
    <?php foreach ($scs as $s): if (!$s['nv'] && $f['sc'] !== (int)$s['id']) continue; ?><option value="<?= (int)$s['id'] ?>" <?= $f['sc'] === (int)$s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?> (<?= (int)$s['nv'] ?>)</option><?php endforeach; ?>
  </select>
  <button class="sr-only" tabindex="-1">搜尋</button>
  <?php if ($query): ?><a class="fclear" href="<?= h(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'videos.php')) ?>">✕ 清除篩選</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <p class="empty"><?= $query ? '沒有符合的影片。' : '還沒有任何影片。' ?><?php if ($edit && !$query): ?><a href="<?= h(url('admin/video.php')) ?>">新增一部</a>（貼 YouTube 連結即可）。<?php endif; ?></p>
<?php else: ?>
<?php $vd = function ($v) { return $v['shot_at'] ? $v['shot_at'] : substr((string)$v['created_at'], 0, 10); };
      $mc = month_counts($rows, $vd); $pm = null; ?>
<div class="vgrid">
  <?php foreach ($rows as $v) {
      $mk = substr($vd($v), 0, 7);
      if ($mk !== $pm) { echo month_head($vd($v), $mc[$mk], '部'); $pm = $mk; }
      echo video_card_html($v, $edit);
  } ?>
</div>
<?= pager($total, $page, $per, $query) ?>
<?php endif; ?>
<?php if ($edit): ?><script>window.BULK = { type: 'video', unit: '部' };</script><?php endif; ?>
<?php page_foot($edit ? ['assets/js/bulktag.js'] : []); ?>
