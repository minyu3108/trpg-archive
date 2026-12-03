<?php
require_once __DIR__ . '/inc/boot.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM bgms WHERE id = ?');
$st->execute([$id]);
$b = $st->fetch();
if (!$b) {
    page_head('找不到這首 BGM', ['active' => 'bgm']);
    echo '<p class="empty">找不到這首 BGM。<a href="' . h(url('bgm.php')) . '">回到 BGM 列表</a></p>';
    page_foot();
    exit;
}
$rows = [$b];
attach_bgm_tags($rows);
$b = $rows[0];
$lyrics = trim((string)($b['lyrics'] ?? ''));
$src = trim((string)($b['lyrics_src'] ?? ''));
$srcIsUrl = (bool)preg_match('#^https?://\S+$#i', $src);

page_head($b['title'] . '｜歌詞', ['active' => 'bgm']);
?>
<p class="crumb"><a href="<?= h(url('bgm.php')) ?>">‹ 全部 BGM</a></p>
<h1><?= h($b['title']) ?></h1>
<div class="bgm-list" data-bgm-list>
  <?= bgm_row_html($b, is_admin(), true) ?>
</div>
<?php if ($lyrics === ''): ?>
  <p class="empty">這首還沒有歌詞。<?php if (is_admin()): ?><a href="<?= h(url('admin/bgm_edit.php?id=' . $id)) ?>">到後台新增</a><?php endif; ?></p>
<?php else: ?>
  <article class="lyrics"><?= rich_render($lyrics) ?></article>
  <?php if ($src !== ''): ?>
  <p class="lyrics-src">歌詞來源：<?php if ($srcIsUrl): ?><a href="<?= h($src) ?>" target="_blank" rel="noopener noreferrer"><?= h(preg_replace('#^https?://(www\.)?#i', '', $src)) ?> ↗</a><?php else: ?><?= h($src) ?><?php endif; ?></p>
  <?php endif; ?>
<?php endif; ?>
<?php page_foot(); ?>
