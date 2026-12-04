<?php
require_once __DIR__ . '/inc/boot.php';

$f = [
    'c' => (int)($_GET['c'] ?? 0),
    'ct' => in_array($_GET['ct'] ?? '', ['any', 'none'], true) ? $_GET['ct'] : '',
    'sc' => (isset($_GET['sc']) && $_GET['sc'] === 'none') ? 'none' : (int)($_GET['sc'] ?? 0),
    'q' => trim((string)($_GET['q'] ?? '')),
];
list($rows, $total) = bgm_query($f, 1, 500);
$chars = db()->query('SELECT id, name, name_sub FROM characters ORDER BY sort_order, id')->fetchAll();
$scs = db()->query('SELECT s.id, s.name, COUNT(*) AS n FROM scenarios s JOIN bgm_scenarios x ON x.scenario_id = s.id GROUP BY s.id, s.name ORDER BY s.name')->fetchAll();
$query = array_filter(['c' => $f['c'], 'ct' => $f['ct'], 'sc' => $f['sc'], 'q' => $f['q']], function ($v) { return $v !== '' && $v !== 0; });
$admin = is_admin();
$edit = $admin && defined('ADMIN_VIEW');   // 編輯工具（新增、批次標籤、每首的編輯）只放在後台的 BGM 頁，前台只聽
$self = (defined('ADMIN_VIEW') ? 'admin/' : '') . 'bgm.php';

page_head('BGM', ['active' => 'bgm']);
?>
<div class="head-row">
  <h1>BGM <small><?= (int)$total ?> 首</small></h1>
  <?php if ($edit): ?><a class="btn primary" href="<?= h(url('admin/bgm_edit.php')) ?>">新增 BGM</a><?php endif; ?>
</div>
<form class="filters fbar" method="get">
  <input type="search" class="fq" name="q" value="<?= h($f['q']) ?>" placeholder="搜尋標題或備註…">
  <select name="ct" data-autosubmit title="角色標記狀態">
    <option value="">標記狀態：全部</option>
    <option value="any" <?= $f['ct'] === 'any' ? 'selected' : '' ?>>有標記角色</option>
    <?php if ($admin): ?><option value="none" <?= $f['ct'] === 'none' ? 'selected' : '' ?>>未標記角色</option><?php endif; ?>
  </select>
  <select name="c" data-autosubmit>
    <option value="">全部角色</option>
    <?php foreach ($chars as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['c'] === (int)$c['id'] ? 'selected' : '' ?> data-sub="<?= h($c['name_sub']) ?>"><?= h($c['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="sc" data-autosubmit>
    <option value="">全部劇本／活動</option>
    <?php if ($admin): ?><option value="none" <?= $f['sc'] === 'none' ? 'selected' : '' ?>>未標記劇本／活動</option><?php endif; ?>
    <?php foreach ($scs as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $f['sc'] === (int)$s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?> (<?= (int)$s['n'] ?>)</option><?php endforeach; ?>
  </select>
  <button class="sr-only" tabindex="-1">搜尋</button>
  <?php if ($query): ?><a class="fclear" href="<?= h(url($self)) ?>">✕ 清除篩選</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <p class="empty"><?= $query ? '沒有符合的 BGM。' : '還沒有任何 BGM。' ?><?php if ($edit && !$query): ?><a href="<?= h(url('admin/bgm_edit.php')) ?>">新增一首</a>（貼 YouTube 連結即可）。<?php endif; ?></p>
<?php else: ?>
<div class="bgm-bar">
  <button type="button" class="btn primary" data-bgm-all="play"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg> 全部播放<?= $query ? '（目前篩選）' : '' ?></button>
  <button type="button" class="btn" data-bgm-all="shuffle"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/></svg> 隨機播放</button>
  <button type="button" class="btn ghost" data-bgm-all="queue">＋ 全部加入佇列</button>
</div>
<div class="bgm-list" data-bgm-list>
  <?php foreach ($rows as $b) echo bgm_row_html($b, $edit); ?>
</div>
<?php endif; ?>
<?php if ($edit): ?><script>window.BULK = { type: 'bgm', unit: '首' };</script><?php endif; ?>
<?php page_foot($edit ? ['assets/js/bulktag.js'] : []); ?>
