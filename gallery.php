<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/images.php';

$group = (($_GET['g'] ?? '') === 'sc');
$per = $group ? 120 : 48;
$page = max(1, (int)($_GET['page'] ?? 1));
list($cf[0], $cf[1]) = parse_char_filter();
$f = [
    'c' => $cf[0], 'cm' => $cf[1],
    'pl' => (int)($_GET['pl'] ?? 0),
    'sc' => (isset($_GET['sc']) && $_GET['sc'] === 'none') ? 'none' : (int)($_GET['sc'] ?? 0),
    'au' => (string)($_GET['au'] ?? ''),
    'nsfw' => in_array($_GET['nsfw'] ?? '', ['only', 'hide'], true) ? $_GET['nsfw'] : '',
    'kind' => (string)($_GET['kind'] ?? ''),
    'q' => trim((string)($_GET['q'] ?? '')),
];
list($imgs, $total) = image_query($f, $page, $per);
$chars = db()->query('SELECT id, name, name_sub FROM characters ORDER BY sort_order, id')->fetchAll();
$players = all_players();

$query = array_filter(['g' => $group ? 'sc' : '', 'au' => $f['au'], 'nsfw' => $f['nsfw'], 'c' => char_filter_param($f['c']), 'cm' => (is_array($f['c']) && count($f['c']) > 1 && $f['cm'] === 'any') ? 'any' : '', 'pl' => $f['pl'], 'sc' => $f['sc'], 'kind' => $f['kind'], 'q' => $f['q']], function ($v) { return $v !== '' && $v !== 0; });

page_head('圖庫', ['active' => 'gallery']);
?>
<div class="head-row"><h1>圖庫 <small><?= (int)$total ?> 張</small></h1>
  <div class="actions">
    <label class="check gsw" title="只影響縮圖，點開大圖是清楚的；滑鼠移上去會暫時變清楚"><input type="checkbox" data-nsfw-toggle checked> 模糊 NSFW</label>
    <label class="check gsw" title="勾選後，滑鼠移上去也不會自動變清楚"><input type="checkbox" data-nsfw-nohover> 滑過不顯示</label>
    <label class="check gsw"><input type="checkbox" id="groupSc" <?= $group ? 'checked' : '' ?>> 依劇本／活動分組</label>
    <span class="viewsw" id="gview" role="group" aria-label="檢視方式">
      <button type="button" data-view="" class="on" title="瀑布流（保留原比例）">瀑布流</button><button type="button" data-view="square" title="方格（統一裁成正方形）">方格</button><button type="button" data-view="big" title="大圖">大圖</button><button type="button" data-view="mini" title="緊密小圖">小圖</button>
    </span>
  </div>
</div>
<form class="filters" method="get">
  <select name="c" data-multi data-selected="<?= h($f['c'] === 'none' ? 'none' : implode(',', $f['c'])) ?>" data-mode="<?= h($f['cm']) ?>">
    <option value="">全部角色</option>
    <option value="none" <?= $f['c'] === 'none' ? 'selected' : '' ?>>未標記角色</option>
    <?php foreach ($chars as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (is_array($f['c']) && in_array((int)$c['id'], $f['c'], true)) ? 'selected' : '' ?> data-sub="<?= h($c['name_sub']) ?>"><?= h($c['name']) ?></option><?php endforeach; ?>
  </select>
  <?php if ($players): ?>
  <select name="pl" data-autosubmit>
    <option value="">全部 PL</option>
    <?php foreach ($players as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $f['pl'] === (int)$p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?>
  </select>
  <?php endif; ?>
  <?= scenario_select($f['sc'], true) ?>
  <?= author_select($f['au'], true) ?>
  <?= nsfw_select($f['nsfw']) ?>
  <select name="kind" data-autosubmit>
    <option value="">全部類型</option>
    <?php foreach (KINDS as $k => $label): ?><option value="<?= h($k) ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
  </select>
  <input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="搜尋標題或備註…">
  <button class="btn">搜尋</button>
  <?php if ($query): ?><a class="btn ghost" href="<?= h(url('gallery.php')) ?>">清除篩選</a><?php endif; ?>
</form>

<?php if (!$imgs): ?>
  <p class="empty">沒有符合的圖片。</p>
<?php else: ?>
  <?php if ($group):
    $by = [];
    foreach ($imgs as $im) {
        if (!$im['sc']) $by['未標記劇本／活動'][] = $im;
        else foreach ($im['sc'] as $s) $by[$s['name']][] = $im;
    }
    ksort($by);
    if (isset($by['未標記劇本／活動'])) { $none = $by['未標記劇本／活動']; unset($by['未標記劇本／活動']); $by['未標記劇本／活動'] = $none; }
    foreach ($by as $name => $list): ?>
    <h2 class="ghead"><?= h($name) ?> <small><?= count($list) ?></small></h2>
    <div class="masonry gv"><?php foreach ($list as $im) echo tile_html($im); ?></div>
  <?php endforeach; else: ?>
  <div class="masonry gv">
    <?php foreach ($imgs as $im) echo tile_html($im); ?>
  </div>
  <?php endif; ?>
  <?= pager($total, $page, $per, $query) ?>
<?php endif; ?>
<?php page_foot(); ?>
