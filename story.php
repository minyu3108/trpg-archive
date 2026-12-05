<?php
require __DIR__ . '/inc/boot.php';
require_once __DIR__ . '/inc/images.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM stories WHERE id = ?');
$st->execute([$id]);
$s = $st->fetch();
if (!$s) {
    http_response_code(404);
    page_head('找不到故事', ['active' => 'stories']);
    echo '<p class="empty">找不到這則故事。<a href="' . h(url('stories.php')) . '">回到故事列表</a></p>';
    page_foot();
    exit;
}
$one = [$s];
attach_story_chars($one);
attach_story_scenarios($one);
$s = $one[0];

list($sbg, $bodyHtml, $colT, $colR, $lvT, $lvR) = story_render_with_images($s, story_images_get($id));

page_head($s['title'], ['active' => 'stories']);
echo $sbg;
?>
<p class="crumb"><a href="<?= h(url('stories.php')) ?>">‹ 全部故事</a></p>
<div class="swrap">
<div class="smain">
<?php if ($colT !== ''): ?><div class="stop h<?= $lvT ?>"><?= $colT ?></div><?php endif; ?>
<article class="reader">
  <h1><?= h($s['title']) ?></h1>
  <div class="smeta">
    <span class="dim"><?= h(story_date($s)) ?></span>
    <?php foreach ($s['chars'] as $ch): ?><a class="pl" href="<?= h(url('character.php?id=' . (int)$ch['id'])) ?>"><?= h($ch['name']) ?></a><?php endforeach; ?>
    <?php foreach ($s['sc'] as $x): ?><a class="sc-tag" href="<?= h(url('scenario.php?id=' . (int)$x['id'])) ?>"># <?= h($x['name']) ?></a><?php endforeach; ?>
  </div>
  <?php if ($s['url'] !== '' || is_admin()): ?><div class="actions cacts">
    <?php if ($s['url'] !== ''): ?><a class="btn primary csheet" href="<?= h($s['url']) ?>" target="_blank" rel="noopener noreferrer" title="開啟外部連結（新分頁）" aria-label="開啟外部連結"><?= icon('ext') ?></a><?php endif; ?>
    <?php if (is_admin()): ?><span class="ibar"><a class="ib" href="<?= h(url('admin/story.php?id=' . $id)) ?>" title="編輯" aria-label="編輯"><?= icon('pen', 17) ?></a></span><?php endif; ?>
  </div><?php endif; ?>
  <?php if (trim((string)$s['summary']) !== ''): ?><div class="note"><?= nl2br(h($s['summary'])) ?></div><?php endif; ?>
  <?php if ($bodyHtml !== ''): ?>
  <div class="story-body">
    <?= $bodyHtml ?>
  </div>
  <?php endif; ?>
</article>
</div>
<?php if ($colR !== ''): ?><aside class="sside r w<?= $lvR ?>"><?= $colR ?></aside><?php endif; ?>
</div>
<?php page_foot(); ?>
