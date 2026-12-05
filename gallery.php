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
    'kind' => kind_norm(isset($_GET['kind']) ? $_GET['kind'] : setting('front_kind_default', '')),   // 網址沒指定類型時，用「設為頁面預設」存的前台預設
    'q' => trim((string)($_GET['q'] ?? '')),
];
list($imgs, $total) = image_query($f, $page, $per);
$chars = db()->query('SELECT id, name, name_sub FROM characters ORDER BY sort_order, id')->fetchAll();
$players = all_players();

$query = array_filter(['g' => $group ? 'sc' : '', 'au' => $f['au'], 'nsfw' => $f['nsfw'], 'c' => char_filter_param($f['c']), 'cm' => (is_array($f['c']) && count($f['c']) > 1 && $f['cm'] === 'any') ? 'any' : '', 'pl' => $f['pl'], 'sc' => $f['sc'], 'kind' => $f['kind'], 'q' => $f['q']], function ($v) { return $v !== '' && $v !== 0; });
if (isset($_GET['kind']) && $f['kind'] === '') $query['kind'] = '';   // 明確選了「全部類型」：翻頁時要保留

page_head('圖庫', ['active' => 'gallery']);
?>
<div class="head-row"><h1>圖庫 <small><?= (int)$total ?> 張</small></h1>
  <div class="actions">
    <?php if (is_admin()): $aq = $query; unset($aq['g']); if (!isset($aq['kind'])) $aq['kind'] = $f['kind']; ?>
    <span class="ibar"><a class="ib" href="<?= h(url('admin/images.php') . '?' . http_build_query($aq)) ?>" title="在後台開啟（用同樣的篩選條件）" aria-label="在後台開啟"><?= icon('images', 17) ?></a></span>
    <?php endif; ?>
    <span class="viewsw" id="gview" role="group" aria-label="檢視方式">
      <button type="button" data-view="" class="on" title="瀑布流（保留原比例）" aria-label="瀑布流"><?= icon('v-masonry') ?></button><button type="button" data-view="square" title="方格（統一裁成正方形）" aria-label="方格"><?= icon('v-grid') ?></button><button type="button" data-view="big" title="大圖" aria-label="大圖"><?= icon('v-big') ?></button><button type="button" data-view="mini" title="緊密小圖" aria-label="小圖"><?= icon('v-mini') ?></button>
    </span>
    <details class="dropmenu dispmenu">
      <summary class="btn sm icbtn" title="顯示設定" aria-label="顯示設定"><?= icon('gear') ?></summary>
      <div class="menu">
        <label class="check" title="只影響縮圖，點開大圖是清楚的；滑鼠移上去會暫時變清楚"><input type="checkbox" data-nsfw-toggle checked> 模糊 NSFW 縮圖</label>
        <label class="check" title="勾選後，滑鼠移上去也不會自動變清楚"><input type="checkbox" data-nsfw-nohover> 滑過時不顯示</label>
        <label class="check"><input type="checkbox" id="groupSc" <?= $group ? 'checked' : '' ?>> 依劇本／活動分組</label>
      </div>
    </details>
  </div>
</div>
<form class="filters fbar" method="get">
  <input type="search" class="fq" name="q" value="<?= h($f['q']) ?>" placeholder="搜尋標題、備註或檔名（例如 .gif）…">
  <select name="c" data-multi data-selected="<?= h($f['c'] === 'none' ? 'none' : implode(',', $f['c'])) ?>" data-mode="<?= h($f['cm']) ?>">
    <option value="">全部角色</option>
    <option value="none" <?= $f['c'] === 'none' ? 'selected' : '' ?>>未標記角色</option>
    <?php foreach ($chars as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (is_array($f['c']) && in_array((int)$c['id'], $f['c'], true)) ? 'selected' : '' ?> data-sub="<?= h($c['name_sub']) ?>"><?= h($c['name']) ?></option><?php endforeach; ?>
  </select>
  <?= scenario_select($f['sc'], true) ?>
  <?php if ($players): ?>
  <select name="pl" data-autosubmit>
<option value="">全部 PL</option>
<?php foreach ($players as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $f['pl'] === (int)$p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?>
  </select>
  <?php endif; ?>
  <?= author_select($f['au'], true) ?>
  <?= nsfw_select($f['nsfw']) ?>
  <?= kind_select($f['kind'], is_admin() ? 'front' : '') ?>
  <button class="sr-only" tabindex="-1">搜尋</button>
  <?php $hasF = $query; unset($hasF['g']); if (!isset($_GET['kind'])) unset($hasF['kind']);   // 「顯示」的分組和頁面預設類型不算篩選 ?>
  <?php if ($hasF): ?><a class="fclear" href="<?= h(url('gallery.php')) ?>">✕ 清除篩選</a><?php endif; ?>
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
