<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/images.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM scenarios WHERE id = ?');
$st->execute([$id]);
$sc = $st->fetch();
if (!$sc) {
    http_response_code(404);
    page_head('找不到劇本／活動', ['active' => 'scenarios']);
    echo '<p class="empty">找不到這個劇本／活動。<a href="' . h(url('timeline.php')) . '">回到劇本／活動列表</a></p>';
    page_foot();
    exit;
}

// 故事
$st = db()->prepare('SELECT s.id, s.title, s.url, s.summary, s.written_at, s.created_at, (s.body IS NOT NULL AND s.body <> \'\') AS has_body
    FROM stories s JOIN story_scenarios x ON x.story_id = s.id WHERE x.scenario_id = ?
    ORDER BY COALESCE(s.written_at, DATE(s.created_at)) DESC, s.id DESC');
$st->execute([$id]);
$stories = $st->fetchAll();
attach_story_chars($stories);
attach_story_scenarios($stories);

// 影片
list($videos, ) = video_query(['sc' => $id], 1, 200);
list($bgms, ) = bgm_query(['sc' => $id], 1, 200);

// 圖片（這個劇本／活動通常不會有幾千張，一次全放）
list($imgs, $nImg) = image_query(['sc' => $id], 1, 1000);

// 出現的角色（圖片與故事合併，依出現次數排）
$cnt = []; $nm = [];
foreach ($imgs as $im) foreach ($im['chars'] as $c) { $cnt[$c['id']] = ($cnt[$c['id']] ?? 0) + 1; $nm[$c['id']] = $c['name']; }
foreach ($videos as $vv) foreach ($vv['chars'] as $c) { $cnt[$c['id']] = ($cnt[$c['id']] ?? 0) + 1; $nm[$c['id']] = $c['name']; }
foreach ($stories as $s) foreach ($s['chars'] as $c) { $cnt[$c['id']] = ($cnt[$c['id']] ?? 0) + 1; $nm[$c['id']] = $c['name']; }
arsort($cnt);
// 角色卡上寫「經歷過這個劇本」的角色，沒有圖片或故事也列出來（排在最後）
$pq = db()->prepare('SELECT c.id, c.name FROM character_scenarios x JOIN characters c ON c.id = x.character_id WHERE x.scenario_id = ? AND c.is_other = 0 ORDER BY c.sort_order, c.id');
$pq->execute([$id]);
foreach ($pq->fetchAll() as $c) if (!isset($cnt[$c['id']])) { $cnt[$c['id']] = 0; $nm[$c['id']] = $c['name']; }
$admin = is_admin();

// 管理：改名（新名稱已存在就合併過去）或刪除這個標籤（內容本身不會被刪）
if ($admin && $_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'sc_delete') {
        delete_scenarios([$id]);
        flash('已刪除「' . $sc['name'] . '」這個標籤。');
        redirect(url('timeline.php'));
    } elseif ($act === 'sc_rename') {
        $nn = trim((string)($_POST['name'] ?? ''));
        list($tid, $nm2, $err) = merge_scenarios([$id], $nn);
        if ($err) flash($err, 'err'); else flash($nm2 ? '已合併到「' . $nn . '」。' : '已改名為「' . $nn . '」。');
        redirect(url('scenario.php?id=' . (int)($tid ?: $id)));
    }
}

page_head($sc['name'], ['active' => 'scenarios']);
?>
<p class="crumb"><a href="<?= h(url('timeline.php')) ?>">‹ 全部劇本／活動</a></p>
<div class="head-row">
  <h1># <?= h($sc['name']) ?> <small><?= count($stories) ?> 則故事・<?= count($videos) ?> 部影片・<?= (int)$nImg ?> 張圖片</small></h1>
  <div class="actions"><label class="check gsw" title="只影響縮圖，點開大圖是清楚的"><input type="checkbox" data-nsfw-toggle checked> 模糊 NSFW</label> <label class="check gsw" title="勾選後，滑鼠移上去也不會自動變清楚"><input type="checkbox" data-nsfw-nohover> 滑過不顯示</label></div>
</div>
<?php if ($admin): ?>
<form method="post" class="tlp-edit" style="margin:6px 0 10px">
  <?= csrf_field() ?>
  <input type="text" name="name" value="<?= h($sc['name']) ?>" maxlength="100" aria-label="劇本名稱" list="scNames">
  <datalist id="scNames"><?php foreach (all_scenarios() as $o): ?><option value="<?= h($o['name']) ?>"><?php endforeach; ?></datalist>
  <button class="btn sm primary" name="action" value="sc_rename">改名</button>
  <button class="btn sm ghost" name="action" value="sc_delete" formnovalidate onclick="return confirm('要刪除這個標籤嗎？\n圖片、故事、影片本身不會被刪，只是不再有這個標籤。')">刪除這個標籤</button>
</form>
<?php endif; ?>
<?php if ($admin):
    $backQ = '&back=' . rawurlencode('scenario.php?id=' . $id);
    $scQ = 'sc=' . rawurlencode($sc['name']);
?>
<div class="actions" style="margin:6px 0 10px">
  <a class="btn sm primary" href="<?= h(url('admin/story.php?' . $scQ . $backQ)) ?>">＋ 新增故事</a>
  <a class="btn sm primary" href="<?= h(url('admin/video.php?' . $scQ . $backQ)) ?>">＋ 新增影片</a>
  <a class="btn sm primary" href="#scUploadBox" onclick="var d=document.getElementById('scUploadBox');d.open=true;">＋ 上傳圖片</a>
</div>
<details class="qup-wrap" id="scUploadBox">
  <summary>上傳圖片到這個劇本／活動</summary>
  <section class="panel" id="scUpload" data-sc="<?= h($sc['name']) ?>"></section>
</details>
<?php endif; ?>
<?php if ($cnt): ?>
<div class="smeta" style="margin-bottom:6px"><span class="dim">相關角色</span>
  <?php foreach ($cnt as $cid => $n): ?><a class="pl" href="<?= h(url('character.php?id=' . (int)$cid)) ?>"><?= h($nm[$cid]) ?></a><?php endforeach; ?>
</div>
<?php endif; ?>
<?= link_chips_html(links_for('sc', $id), $admin ? url('links.php?sc=' . $id . '&back=' . rawurlencode($_SERVER['REQUEST_URI'])) : '') ?>

<?php if ($stories): ?>
<h2 class="sc-sec">故事 <small><?= count($stories) ?></small></h2>
<div class="stories">
  <?php foreach ($stories as $s):
      $href = story_href($s);
      $ext = ($href === $s['url']);
  ?>
  <article class="story">
    <h3><a href="<?= h($href) ?>"<?= $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= h($s['title']) ?><?= $ext ? ' ↗' : '' ?></a></h3>
    <div class="smeta">
      <span class="dim"><?= h(story_date($s)) ?></span>
      <?php foreach ($s['chars'] as $ch): ?><a class="pl" href="<?= h(url('character.php?id=' . (int)$ch['id'])) ?>"><?= h($ch['name']) ?></a><?php endforeach; ?>
      <?php if ($admin): ?><a class="dim" href="<?= h(url('admin/story.php?id=' . (int)$s['id'])) ?>">編輯</a><?php endif; ?>
    </div>
    <?php if (trim((string)$s['summary']) !== ''): ?><p class="sum"><?= h(mb_strimwidth(trim($s['summary']), 0, 160, '…', 'UTF-8')) ?></p><?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($bgms): ?>
<h2 class="sc-sec">BGM <small><?= count($bgms) ?></small> <button type="button" class="btn sm" data-bgm-all="play"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg> 全部播放</button></h2>
<div class="bgm-list" data-bgm-list><?php foreach ($bgms as $bb) echo bgm_row_html($bb, $admin); ?></div>
<?php endif; ?>
<?php if ($videos): ?>
<h2 class="sc-sec">影片 <small><?= count($videos) ?></small></h2>
<div class="vgrid"><?php foreach ($videos as $vv) echo video_card_html($vv, $admin); ?></div>
<?php endif; ?>

<?php if ($imgs): ?>
<h2 class="sc-sec">圖片 <small><?= (int)$nImg ?></small></h2>
<div class="masonry gv"><?php foreach ($imgs as $im) echo tile_html($im); ?></div>
<?php endif; ?>
<?php if (!$stories && !$videos && !$imgs && !$bgms): ?>
  <p class="empty">這個劇本／活動還沒有任何內容。</p>
<?php endif; ?>
<?php page_foot(); ?>
