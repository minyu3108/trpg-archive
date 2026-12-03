<?php
require_once __DIR__ . '/inc/boot.php';

// 記住上次用的檢視方式（列表／時間軸）：從導覽列進來時直接回到上次的那個；明確選「列表」（?v=list）就留在列表
if (($_GET['v'] ?? '') !== 'list' && ($_COOKIE['scview'] ?? '') === 'timeline') redirect(url('timeline.php'));
setcookie('scview', 'list', time() + 86400 * 365, '/');

$nsfwOk = nsfw_cond('im');
$rows = db()->query(
    "SELECT s.id, s.name,
        (SELECT COUNT(*) FROM image_scenarios x JOIN images im ON im.id = x.image_id WHERE x.scenario_id = s.id AND $nsfwOk) AS n_img,
        (SELECT COUNT(*) FROM story_scenarios y WHERE y.scenario_id = s.id) AS n_story,
        (SELECT COUNT(*) FROM video_scenarios w WHERE w.scenario_id = s.id) AS n_video,
        (SELECT MAX(d) FROM (
            SELECT x2.scenario_id AS sid, COALESCE(i2.taken_at, i2.created_at) AS d FROM image_scenarios x2 JOIN images i2 ON i2.id = x2.image_id
            UNION ALL SELECT w2.scenario_id, COALESCE(v2.shot_at, v2.created_at) FROM video_scenarios w2 JOIN videos v2 ON v2.id = w2.video_id
            UNION ALL SELECT y2.scenario_id, COALESCE(s2.written_at, s2.created_at) FROM story_scenarios y2 JOIN stories s2 ON s2.id = y2.story_id
        ) q WHERE q.sid = s.id) AS last_at,
        (SELECT v3.yt_id FROM video_scenarios w3 JOIN videos v3 ON v3.id = w3.video_id WHERE w3.scenario_id = s.id AND v3.yt_id <> '' ORDER BY COALESCE(v3.shot_at, v3.created_at) DESC, v3.id DESC LIMIT 1) AS vcover,
        (SELECT CONCAT(im.nsfw, '|', IF(im.thumb <> '', im.thumb, im.file)) FROM image_scenarios x JOIN images im ON im.id = x.image_id WHERE x.scenario_id = s.id ORDER BY im.nsfw, im.id DESC LIMIT 1) AS cover,
        (SELECT GROUP_CONCAT(DISTINCT c.name ORDER BY c.sort_order, c.id SEPARATOR '、') FROM (
            SELECT ic.character_id, x.scenario_id FROM image_scenarios x JOIN image_characters ic ON ic.image_id = x.image_id JOIN images im ON im.id = x.image_id AND $nsfwOk
            UNION SELECT sc.character_id, y.scenario_id FROM story_scenarios y JOIN story_characters sc ON sc.story_id = y.story_id
        ) t JOIN characters c ON c.id = t.character_id AND c.is_other = 0 WHERE t.scenario_id = s.id) AS chars
     FROM scenarios s ORDER BY s.name"
)->fetchAll();
if (!is_admin()) {   // 只有 NSFW 圖片的劇本／活動，登入前不列出
    $rows = array_values(array_filter($rows, function ($r) { return (int)$r['n_img'] + (int)$r['n_story'] + (int)$r['n_video'] > 0; }));
}

page_head('劇本／活動', ['active' => 'scenarios']);
?>
<div class="head-row"><h1>劇本／活動 <small><?= count($rows) ?> 個</small></h1><div class="viewsw"><span class="on">列表</span><a href="<?= h(url('timeline.php')) ?>">時間軸</a></div></div>
<?php if (!$rows): ?>
  <p class="empty">還沒有任何劇本／活動標籤。標記方式：圖片在後台「圖片」頁或新增時填「劇本／活動」，故事在編輯頁填「劇本／活動標籤」。</p>
<?php else: ?>
<div class="filters sc-tools">
  <input type="search" id="scQ" placeholder="搜尋劇本名稱或角色…" autocomplete="off">
  <select id="scSort" aria-label="排序">
    <option value="last">最近有動靜</option>
    <option value="n">內容最多</option>
    <option value="name">名稱</option>
  </select>
  <span class="dim" id="scCount"></span>
</div>
<div class="sc-list rich" id="scList">
  <?php foreach ($rows as $r):
      $n = (int)$r['n_story'] + (int)$r['n_video'] + (int)$r['n_img'];
      $cv = $r['cover'] ? explode('|', $r['cover'], 2) : null;
      $last = $r['last_at'] ? date('Y-m-d', strtotime($r['last_at'])) : '';
  ?>
  <a class="sc-card" href="<?= h(url('scenario.php?id=' . (int)$r['id'])) ?>" data-name="<?= h($r['name']) ?>" data-text="<?= h($r['name'] . ' ' . $r['chars']) ?>" data-n="<?= $n ?>" data-last="<?= h($last) ?>">
    <?php if ($r['vcover']): ?><span class="cv vid"><img src="<?= h(youtube_thumb($r['vcover'])) ?>" alt="" loading="lazy"><i>▶</i></span><?php else: ?>
    <span class="cv<?= $cv && $cv[0] === '1' ? ' nsfw' : '' ?>"><?php if ($cv): ?><img src="<?= h(asset($cv[1])) ?>" alt="" loading="lazy"><?php else: ?>#<?php endif; ?></span><?php endif; ?>
    <span class="bd">
      <b><?= h($r['name']) ?></b>
      <span class="nums"><?= (int)$r['n_story'] ?> 則故事・<?= (int)$r['n_video'] ?> 部影片・<?= (int)$r['n_img'] ?> 張圖片<?= $last ? '・最近 ' . h($last) : '' ?></span>
      <?php if ($r['chars'] !== null && $r['chars'] !== ''): ?><span class="chars"><?= h(mb_strimwidth($r['chars'], 0, 80, '…', 'UTF-8')) ?></span><?php endif; ?>
    </span>
  </a>
  <?php endforeach; ?>
</div>
<p class="empty" id="scNone" hidden>沒有符合的劇本／活動。</p>
<script>
(function () {
  var list = document.getElementById('scList'), q = document.getElementById('scQ'), sort = document.getElementById('scSort'), cnt = document.getElementById('scCount'), none = document.getElementById('scNone');
  var cards = [].slice.call(list.children);
  try { var sv = localStorage.getItem('scSort'); if (sv) sort.value = sv; } catch (e) {}
  function apply() {
    var kw = q.value.trim().toLowerCase(), by = sort.value, shown = 0;
    cards.sort(function (a, b) {
      if (by === 'name') return a.dataset.name.localeCompare(b.dataset.name, 'zh-Hant');
      if (by === 'n') return (b.dataset.n - a.dataset.n) || a.dataset.name.localeCompare(b.dataset.name, 'zh-Hant');
      return (b.dataset.last || '').localeCompare(a.dataset.last || '') || a.dataset.name.localeCompare(b.dataset.name, 'zh-Hant');
    }).forEach(function (c) {
      var ok = !kw || c.dataset.text.toLowerCase().indexOf(kw) >= 0;
      c.hidden = !ok; if (ok) shown++;
      list.appendChild(c);
    });
    cnt.textContent = kw ? shown + ' / ' + cards.length + ' 個' : '';
    none.hidden = shown > 0;
  }
  q.addEventListener('input', apply);
  sort.addEventListener('change', function () { try { localStorage.setItem('scSort', sort.value); } catch (e) {} apply(); });
  apply();
})();
</script>
<?php endif; ?>
<?php page_foot(); ?>
