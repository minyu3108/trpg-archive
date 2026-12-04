<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require __DIR__ . '/../inc/storezip.php';
require __DIR__ . '/../inc/update.php';
require_admin();
list($upd) = update_latest(false);   // 6 小時內查過就用暫存，不會每次都連 GitHub
$updNew = $upd && ver_newer($upd['tag'], APP_VERSION);

$n = db()->query(
    'SELECT (SELECT COUNT(*) FROM characters WHERE is_other = 0) AS chars,
            (SELECT COUNT(*) FROM images) AS imgs,
            (SELECT COUNT(*) FROM stories) AS stories,
            (SELECT COUNT(*) FROM images i WHERE NOT EXISTS (SELECT 1 FROM image_characters x WHERE x.image_id = i.id)) AS untagged,
            (SELECT COUNT(*) FROM characters WHERE is_other = 0 AND portrait_id IS NULL) AS nopic,
            (SELECT COUNT(*) FROM characters WHERE is_other = 0 AND sheet_url = \'\') AS nosheet'
)->fetch();

$upDir = ROOT . '/uploads';
$checks = [
    ['GD 圖片擴充（產生縮圖）', function_exists('imagecreatefromstring'), '沒有 GD 時不會產生縮圖，列表頁會直接載入原圖，較慢'],
    ['WebP 縮圖支援', function_exists('imagewebp'), '沒有時，WebP 圖片的縮圖會存成 PNG，不影響使用'],
    ['curl 擴充（網址下載圖片）', function_exists('curl_init'), '沒有時只能用上傳檔案，或把網址存成外部連結'],
    ['curl 憑證檔', ca_bundle() !== '' || ini_get('curl.cainfo') !== '', '找不到時，https 網址下載可能失敗（錯誤 60），需在 php.ini 設定 curl.cainfo'],
    ['uploads 資料夾可寫入', is_dir($upDir) && is_writable($upDir), '請確認 ' . $upDir . ' 存在且可寫入'],
];

page_head('總覽', ['admin' => true, 'active' => 'dash']);
?>
<h1>總覽</h1>
<?php if ($updNew): ?><div class="flash ok">有新版本 <b><?= h($upd['tag']) ?></b>　<a href="<?= h(url('admin/update.php')) ?>">前往更新 ›</a></div><?php endif; ?>
<div class="dashgrid">
<div class="dcol">
<div class="stats">
  <div><b><?= (int)$n['chars'] ?></b><span>角色</span></div>
  <div><b><?= (int)$n['imgs'] ?></b><span>圖片</span></div>
  <div><b><?= (int)$n['stories'] ?></b><span>故事</span></div>
  <div><b><?= (int)$n['untagged'] ?></b><span>未標記角色的圖片</span><?php if ($n['untagged']): ?><a href="<?= h(url('admin/images.php?c=none')) ?>">去整理 ›</a><?php endif; ?></div>
  <div><b><?= (int)$n['nopic'] ?></b><span>還沒有立繪的角色</span></div>
  <div><b><?= (int)$n['nosheet'] ?></b><span>還沒填角色卡連結</span></div>
</div>

<h2>快速開始</h2>
<ol class="steps">
  <li><a href="<?= h(url('admin/import.php')) ?>">整批新增角色</a>：把角色卡連結整批貼上</li>
  <li><a href="<?= h(url('admin/add.php')) ?>">新增圖片</a>：拖曳上傳或貼網址，同時指定這批圖是哪些角色</li>
  <li><a href="<?= h(url('admin/images.php?c=none')) ?>">整理圖片</a>：勾選多張圖，一次加上或移除角色</li>
  <li><a href="<?= h(url('admin/import_stories.php')) ?>">整批新增故事</a>：貼上「標題、連結、角色」，或到<a href="<?= h(url('admin/story.php')) ?>">故事</a>頁手動新增</li>
</ol>

</div>
<div class="dcol">
<?php $bad = count(array_filter($checks, function ($c) { return !$c[1]; })); ?>
<details class="envbox" data-remember="env"<?= $bad ? ' open data-force' : '' ?>>
<summary><h2 class="first">環境檢查 <small class="<?= $bad ? 'bad' : 'ok' ?>"><?= $bad ? $bad . ' 項需注意' : '全部正常' ?></small></h2></summary>
<table class="tbl">
  <?php foreach ($checks as $c): ?>
    <tr><td><?= h($c[0]) ?></td><td><?= $c[1] ? '<span class="ok">正常</span>' : '<span class="bad">需注意</span>' ?></td><td class="dim"><?= $c[1] ? '' : h($c[2]) ?></td></tr>
  <?php endforeach; ?>
  <tr><td>單檔上傳上限</td><td><?= h(ini_get('upload_max_filesize')) ?></td><td class="dim">單次請求上限 <?= h(ini_get('post_max_size')) ?>；超過時改用網址匯入，或調高 php.ini 的 upload_max_filesize 與 post_max_size</td></tr>
</table>
</details>

<h2>版本</h2>
<p>目前 v<?= h(APP_VERSION) ?>　<a href="<?= h(url('admin/update.php')) ?>">檢查更新 ›</a></p>

<h2>備份</h2>
<p>到<a href="<?= h(url('admin/export.php')) ?>">匯出／回檔</a>下載完整備份，包含資料和圖片。</p>
</div>
</div>
<style>.dashgrid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 8px 32px; align-items: start; }
.dcol h2.first { margin-top: 0; }
.envbox > summary { cursor: pointer; list-style: none; }
.envbox > summary::-webkit-details-marker { display: none; }
.envbox > summary h2::before { content: '▸ '; color: var(--dim); }
.envbox[open] > summary h2::before { content: '▾ '; }
.envbox > summary small { font-size: .8rem; font-weight: normal; }
@media (max-width: 900px) { .dashgrid { grid-template-columns: 1fr; } .dcol h2.first { margin-top: 1.2em; } }</style>
<?php page_foot(); ?>
