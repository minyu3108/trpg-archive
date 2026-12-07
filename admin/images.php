<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

$per = 60;
$page = max(1, (int)($_GET['page'] ?? 1));
list($cf[0], $cf[1]) = parse_char_filter();
$f = [
    'c' => $cf[0], 'cm' => $cf[1],
    'sc' => (isset($_GET['sc']) && $_GET['sc'] === 'none') ? 'none' : (int)($_GET['sc'] ?? 0),
    'au' => (string)($_GET['au'] ?? ''),
    'nsfw' => in_array($_GET['nsfw'] ?? '', ['only', 'hide'], true) ? $_GET['nsfw'] : '',
    'kind' => kind_norm(isset($_GET['kind']) || isset($_GET['ids']) ? ($_GET['kind'] ?? '') : setting('admin_kind_default', '')),   // 網址沒指定類型時，用「設為預設」存的
    'q' => trim((string)($_GET['q'] ?? '')),
    'ids' => preg_replace('/[^0-9,]/', '', (string)($_GET['ids'] ?? '')),   // 只看指定的圖片（新增圖片頁「看這批」）
];
list($imgs, $total) = image_query($f, $page, $per);
$chars = db()->query('SELECT id, name, name_sub FROM characters ORDER BY sort_order, id')->fetchAll();
$query = array_filter(['c' => char_filter_param($f['c']), 'cm' => (is_array($f['c']) && count($f['c']) > 1 && $f['cm'] === 'any') ? 'any' : '', 'sc' => $f['sc'], 'au' => $f['au'], 'nsfw' => $f['nsfw'], 'kind' => $f['kind'], 'q' => $f['q'], 'ids' => $f['ids']], function ($v) { return $v !== '' && $v !== 0; });
if (isset($_GET['kind']) && $f['kind'] === '') $query['kind'] = '';   // 明確選了「全部類型」：翻頁時要保留，不然會又套回預設

page_head('圖片整理', ['admin' => true, 'active' => 'images']);
?>
<div class="head-row">
  <h1>圖片 <small><?= (int)$total ?> 張</small></h1>
  <div class="actions">
    <?php $fq = $query; unset($fq['ids']); ?>
    <span class="ibar"><a class="ib" href="<?= h(url('gallery.php') . ($fq ? '?' . http_build_query($fq) : '')) ?>" title="在前台圖庫開啟（用同樣的篩選條件）" aria-label="在前台開啟"><?= icon('gallery', 17) ?></a></span>
    <a class="btn primary" href="<?= h(url('admin/add.php')) ?>">新增圖片</a>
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
  <?= author_select($f['au'], true) ?>
  <?= nsfw_select($f['nsfw']) ?>
  <?= kind_select($f['kind'], 'admin') ?>
  <label class="check" title="只影響縮圖；滑鼠移上去會暫時變清楚"><input type="checkbox" data-nsfw-toggle checked> 模糊 NSFW</label>
  <button class="sr-only" tabindex="-1">搜尋</button>
  <?php if ($query): ?><a class="fclear" href="<?= h(url('admin/images.php')) ?>">✕ 清除篩選</a><?php endif; ?>
</form>

<?php if (!$imgs): ?>
  <p class="empty">沒有符合的圖片。</p>
<?php else: ?>
<div class="imgs-layout" id="imgsLayout">
<div class="batchbar" id="batch">
  <div class="sel-info"><b id="selCount">0</b> 張已選　<button type="button" class="link" id="selAll">全選本頁</button>　<button type="button" class="btn sm" id="selNone" title="快捷鍵 Esc，或點圖片之間的空白處">取消選取</button>
    <button type="button" class="btn sm" id="selDownload" title="下載選取的圖片（原始檔打包成 zip）"><?= icon('download', 15) ?>下載</button>
    <button type="button" class="btn sm" id="batchToggle" aria-expanded="true">收合 ▴</button></div>
  <div class="batch-tools">
    <div class="tagpane" id="tagpane"></div>
    <div class="brow"><span class="blab">劇本／活動</span>
      <input id="batchSc" list="scList" placeholder="劇本／活動標籤…" maxlength="100" autocomplete="off">
      <button type="button" class="btn sm" data-batch-sc="add">加上</button>
      <button type="button" class="btn sm" data-batch-sc="remove">移除</button>
    </div>
    <div class="brow"><span class="blab">作者</span>
      <input id="batchAu" list="aList" placeholder="作者…（多位用「、」分隔）" maxlength="255" autocomplete="off">
      <button type="button" class="btn sm" data-batch-meta="author_add" title="保留原本的作者，再加上這些">加上</button>
      <button type="button" class="btn sm" data-batch-meta="author" title="換成這些作者；留空＝清除">取代</button>
    </div>
    <div class="brow"><span class="blab">其他</span>
      <select id="batchKind"><option value="">更改類型…</option><?php foreach (KINDS as $k => $label): ?><option value="<?= h($k) ?>"><?= h($label) ?></option><?php endforeach; ?></select>
      <button type="button" class="btn sm" data-batch-meta="nsfw_on">標為 NSFW</button>
      <button type="button" class="btn sm" data-batch-meta="nsfw_off">取消 NSFW</button>
      <button type="button" class="btn sm danger icx" data-batch="delete" title="刪除選取的圖片"><?= icon('trash', 15) ?>刪除</button>
    </div>
  </div>
</div>

<div class="agrid" id="agrid">
  <?php foreach ($imgs as $im): ?>
    <div class="cell<?= $im['nsfw'] ? ' nsfw' : '' ?>" data-id="<?= (int)$im['id'] ?>" data-sc="<?= h(implode('、', sc_names($im['sc']))) ?>" data-ch="<?= h(implode(',', array_map(function ($x) { return (int)$x['id']; }, $im['chars']))) ?>" draggable="true">
      <label class="chk"><input type="checkbox" value="<?= (int)$im['id'] ?>"><img src="<?= h(img_url($im)) ?>" alt="<?= h($im['title']) ?>" loading="lazy"></label>
      <a class="edit" href="<?= h(url('admin/image.php?id=' . (int)$im['id'])) ?>" title="編輯">✎</a>
      <div class="cap" title="<?= h(trim((isset(KINDS[$im['kind']]) ? KINDS[$im['kind']] : '') . '　' . implode('、', array_map(function ($x) { return $x['name']; }, $im['chars'])) . ($im['author'] !== '' ? '　✎ ' . $im['author'] : '') . ($im['sc'] ? '　# ' . implode('、', sc_names($im['sc'])) : ''))) ?>">
        <span class="names"><span class="k"><?= h(isset(KINDS[$im['kind']]) ? KINDS[$im['kind']] : '') ?></span>
        <?php if ($im['chars']): ?><?= h(implode('、', array_map(function ($x) { return $x['name']; }, $im['chars']))) ?><?php else: ?><b class="none">未標記</b><?php endif; ?></span>
        <?php if ($im['sc'] || $im['author'] !== ''): ?><span class="names sc"><?php if ($im['sc']): ?># <?= h(implode('、', sc_names($im['sc']))) ?><?php endif; ?><?php if ($im['author'] !== ''): ?> <i>✎ <?= h($im['author']) ?></i><?php endif; ?></span><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>
</div>
<?= pager($total, $page, $per, $query) ?>
<?php endif; ?>
<?= scenario_datalist() ?>
<?= author_datalist() ?>
<?= chars_for_js() ?>
<?php page_foot(['assets/js/admin.js', 'assets/js/authorpick.js']); ?>
