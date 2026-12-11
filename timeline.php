<?php
require_once __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/images.php';

$pdo = db();
$admin = is_admin();
$pendingDates = $admin ? (int)$pdo->query('SELECT COUNT(*) FROM images WHERE taken_src IS NULL')->fetchColumn() : 0;

// 每個劇本／活動底下所有內容的日期。rel＝這個日期是真的（圖片有擷取到日期、影片有拍攝日、故事有寫作日），否則是上傳／建立日的估計
$sql = "SELECT x.scenario_id AS sid, COALESCE(i.taken_at, i.created_at) AS d, (i.taken_src IS NOT NULL AND i.taken_src <> '' AND i.taken_at IS NOT NULL) AS rel, i.date_ok AS ok FROM image_scenarios x JOIN images i ON i.id = x.image_id WHERE " . nsfw_cond('i') . "
        UNION ALL
        SELECT w.scenario_id, COALESCE(v.shot_at, v.created_at), (v.shot_at IS NOT NULL), v.date_ok FROM video_scenarios w JOIN videos v ON v.id = w.video_id
        UNION ALL
        SELECT y.scenario_id, COALESCE(s.written_at, s.created_at), (s.written_at IS NOT NULL), s.date_ok FROM story_scenarios y JOIN stories s ON s.id = y.story_id";
$per = [];
foreach ($pdo->query($sql) as $r) $per[(int)$r['sid']][] = [strtotime($r['d']), (int)$r['rel'], (int)$r['ok']];
// 角色卡上寫的遊玩日期（算可靠日期）；有選角色篩選時，只用那位角色的日期
$cq = $pdo->prepare('SELECT x.scenario_id AS sid, x.played_on AS d FROM character_scenarios x WHERE x.played_on IS NOT NULL' . (isset($_GET['c']) && (int)$_GET['c'] ? ' AND x.character_id = ' . (int)$_GET['c'] : ''));
$cq->execute();
foreach ($cq->fetchAll() as $r) { $t = strtotime($r['d']); if ($t) $per[(int)$r['sid']][] = [$t, 1, 0]; }
// 角色卡上沒寫日期的劇本：沒有別的日期時，預設放 2000-01-01
$uq = $pdo->prepare('SELECT DISTINCT x.scenario_id AS sid FROM character_scenarios x WHERE x.played_on IS NULL' . (isset($_GET['c']) && (int)$_GET['c'] ? ' AND x.character_id = ' . (int)$_GET['c'] : ''));
$uq->execute();
$undatedSc = [];
foreach ($uq->fetchAll() as $r) { $sid = (int)$r['sid']; if (empty($per[$sid])) { $per[$sid][] = [strtotime(UNDATED_PLAY_DATE), 0, 0]; $undatedSc[$sid] = true; } }

$scAll = [];
foreach (all_scenarios() as $s) $scAll[(int)$s['id']] = $s;
$charName = [];
foreach ($pdo->query('SELECT id, name FROM characters')->fetchAll() as $r) $charName[(int)$r['id']] = $r['name'];
$scChars = scenario_char_map();
// 角色篩選：只留下有這位角色出現的劇本／活動，月份熱度也只算標記了這位角色的內容
$fc = (int)($_GET['c'] ?? 0);
$usedCh = [];
foreach ($scChars as $ids) foreach ($ids as $cid) $usedCh[(int)$cid] = true;
$chOpts = [];
foreach ($pdo->query('SELECT id, name FROM characters ORDER BY sort_order, id')->fetchAll() as $r) if (isset($usedCh[(int)$r['id']])) $chOpts[(int)$r['id']] = $r['name'];
if (!isset($chOpts[$fc])) $fc = 0;

$charIdByName = [];
foreach ($pdo->query('SELECT id, name FROM characters') as $r) $charIdByName[(int)$r['id']] = $r['name'];

$entries = [];
foreach ($per as $sid => $list) {
    if (!isset($scAll[$sid])) continue;
    if ($fc && !in_array($fc, array_map('intval', $scChars[$scAll[$sid]['name']] ?? []), true)) continue;
    $list = array_filter($list, function ($x) { return !$x[2]; }) ?: $list;   // 後台標了「略過」的內容不算進日期範圍
    $real = array_filter($list, function ($x) { return $x[1]; });
    $use = $real ?: $list;
    $ts = array_map(function ($x) { return $x[0]; }, $use);
    $entries[] = ['id' => $sid, 'name' => $scAll[$sid]['name'], 'from' => min($ts), 'to' => max($ts), 'approx' => !$real, 'undated' => isset($undatedSc[$sid]),
        'ns' => (int)$scAll[$sid]['ns'], 'nv' => (int)$scAll[$sid]['nv'], 'n' => (int)$scAll[$sid]['n'],
        'chars' => array_values(array_filter(array_map(function ($id) use ($charName) { return $charName[$id] ?? null; }, $scChars[$scAll[$sid]['name']] ?? [])))];
}
usort($entries, function ($a, $b) { return $b['from'] <=> $a['from']; });
// 封面小圖：有影片用影片縮圖，否則用一張圖片（優先非 NSFW）
$vcov = []; $icov = [];
foreach ($pdo->query("SELECT w.scenario_id AS sid, v.yt_id FROM video_scenarios w JOIN videos v ON v.id = w.video_id WHERE v.yt_id <> '' ORDER BY COALESCE(v.shot_at, v.created_at) DESC, v.id DESC") as $r) if (!isset($vcov[(int)$r['sid']])) $vcov[(int)$r['sid']] = $r['yt_id'];
foreach ($pdo->query("SELECT x.scenario_id AS sid, im.nsfw, IF(im.thumb <> '', im.thumb, im.file) AS f FROM image_scenarios x JOIN images im ON im.id = x.image_id ORDER BY im.nsfw, im.id DESC") as $r) if (!isset($icov[(int)$r['sid']])) $icov[(int)$r['sid']] = [(int)$r['nsfw'], $r['f']];

// 月份熱度：只算有可靠日期的內容
$heat = [];
$ci = $fc ? " AND EXISTS (SELECT 1 FROM image_characters z WHERE z.image_id = images.id AND z.character_id = $fc)" : '';
$cv = $fc ? " AND EXISTS (SELECT 1 FROM video_characters z WHERE z.video_id = videos.id AND z.character_id = $fc)" : '';
$cs = $fc ? " AND EXISTS (SELECT 1 FROM story_characters z WHERE z.story_id = stories.id AND z.character_id = $fc)" : '';
$hq = "SELECT m, SUM(n) AS n FROM (
        SELECT DATE_FORMAT(taken_at, '%Y-%m') AS m, COUNT(*) AS n FROM images WHERE taken_at IS NOT NULL AND taken_src <> '' AND " . nsfw_cond('images') . "$ci GROUP BY m
        UNION ALL SELECT DATE_FORMAT(shot_at, '%Y-%m'), COUNT(*) FROM videos WHERE shot_at IS NOT NULL$cv GROUP BY 1
        UNION ALL SELECT DATE_FORMAT(written_at, '%Y-%m'), COUNT(*) FROM stories WHERE written_at IS NOT NULL$cs GROUP BY 1
      ) t GROUP BY m";
foreach ($pdo->query($hq) as $r) $heat[$r['m']] = (int)$r['n'];
$undated = (int)$pdo->query("SELECT COUNT(*) FROM images WHERE (taken_at IS NULL OR taken_src = '' OR taken_src IS NULL) AND " . nsfw_cond('images') . $ci)->fetchColumn();
$maxHeat = $heat ? max($heat) : 1;
$years = [];
foreach (array_keys($heat) as $m) $years[(int)substr($m, 0, 4)] = true;
foreach ($entries as $e) $years[(int)date('Y', $e['from'])] = true;
krsort($years);

page_head('劇本／活動', ['active' => 'scenarios']);
?>
<div class="head-row"><h1>劇本／活動 <small><?= count($entries) ?> 個<?= $fc ? '（' . h($chOpts[$fc]) . '）' : '' ?></small></h1></div>
<form class="filters fbar" method="get" onsubmit="return false">
  <input type="search" class="fq" id="tlQ" placeholder="搜尋劇本名稱或角色…" autocomplete="off">
  <select name="c" aria-label="角色篩選" onchange="this.form.onsubmit=null;this.form.submit()">
    <option value="0">全部角色</option>
    <?php foreach ($chOpts as $cid => $cn): ?><option value="<?= $cid ?>"<?= $cid === $fc ? ' selected' : '' ?>><?= h($cn) ?></option><?php endforeach; ?>
  </select>
  <select id="tlZ" aria-label="內容數量篩選">
    <option value="">全部事件</option>
    <option value="hide0">隱藏沒有內容的</option>
    <option value="only0">只看沒有內容的</option>
  </select>
  <span class="dim" id="tlCount"></span>
  <?php if ($fc): ?><a class="fclear" href="<?= h(url('timeline.php')) ?>" onclick="try{var o=JSON.parse(localStorage.getItem('tlFilters')||'{}');o.c='0';localStorage.setItem('tlFilters',JSON.stringify(o))}catch(e){}">✕ 清除篩選</a><?php endif; ?>
</form>

<?php if ($admin && $pendingDates): ?>
<div class="panel" id="dateBox" style="margin-bottom:14px">
  還有 <b id="dateLeft"><?= $pendingDates ?></b> 張圖片還沒擷取日期（EXIF、網址、檔名）。
  <button class="btn sm primary" id="dateBtn" type="button">開始擷取</button> <span class="dim" id="dateMsg"></span>
</div>
<?php endif; ?>

<?php if (!$entries && !$heat): ?>
  <p class="empty"><?= $fc ? '這位角色還沒有出現在任何有日期的劇本／活動。' : '還沒有帶日期的內容。' ?></p>
<?php else: ?>
<div class="heat" aria-label="每月內容量">
  <div class="heat-h"><span></span><?php for ($m = 1; $m <= 12; $m++): ?><span><?= $m ?></span><?php endfor; ?></div>
  <?php foreach ($years as $y => $_): ?>
  <div class="heat-r"><b><?= (int)$y ?></b>
    <?php for ($m = 1; $m <= 12; $m++): $key = sprintf('%04d-%02d', $y, $m); $n = $heat[$key] ?? 0; ?>
      <a class="hc" href="#m<?= h($key) ?>" title="<?= (int)$y ?> 年 <?= $m ?> 月：<?= $n ?> 筆"><i style="opacity:<?= $n ? round(.2 + .8 * $n / $maxHeat, 2) : 0.06 ?>"></i></a>
    <?php endfor; ?>
  </div>
  <?php endforeach; ?>
</div>
<p class="dim heat-note">顏色越深＝那個月的圖片、影片、故事越多。只計算有可靠日期的內容<?= $undated ? '；另有 ' . $undated . ' 張圖片沒有日期，沒有算進來' : '' ?>。</p>

<div class="tl">
<?php $curM = ''; foreach ($entries as $e):
    $m = date('Y-m', $e['from']);
    if ($m !== $curM): $curM = $m; ?>
  <h2 class="tl-m" id="m<?= h($m) ?>"><?= (int)date('Y', $e['from']) ?> 年 <?= (int)date('n', $e['from']) ?> 月</h2>
<?php endif;
    $span = ($e['to'] - $e['from'] > 40 * 86400) ? date('Y-m', $e['from']) . ' ～ ' . date('Y-m', $e['to']) : date('Y-m-d', $e['from']);
    $sid0 = (int)$e['id'];
?>
  <a class="tl-item" href="<?= h(url('scenario.php?id=' . (int)$e['id'])) ?>" data-text="<?= h($e['name'] . ' ' . implode(' ', $e['chars'])) ?>" data-cnt="<?= (int)$e['ns'] + (int)$e['nv'] + (int)$e['n'] ?>">
    <?php $sid = (int)$e['id']; if (isset($vcov[$sid])): ?><span class="tl-cv vid"><img src="<?= h(youtube_thumb($vcov[$sid])) ?>" alt="" loading="lazy"><i>▶</i></span>
    <?php elseif (isset($icov[$sid])): ?><span class="tl-cv<?= $icov[$sid][0] ? ' nsfw' : '' ?>"><img src="<?= h(asset($icov[$sid][1])) ?>" alt="" loading="lazy"></span>
    <?php else: ?><span class="tl-cv empty">#</span><?php endif; ?>
    <span class="tl-bd">
      <b><?= h($e['name']) ?></b>
      <span class="dim"><?= !empty($e['undated']) ? '未註明日期' : ($e['approx'] ? '約 ' : '') . h($span) ?>・<?= $e['ns'] ?> 則故事・<?= $e['nv'] ?> 部影片・<?= $e['n'] ?> 張圖片</span>
      <?php if ($e['chars']): ?><span class="tl-ch"><?= h(implode('、', array_slice($e['chars'], 0, 8))) . (count($e['chars']) > 8 ? '…' : '') ?></span><?php endif; ?>
    </span>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<script>
(function () {
  var q = document.getElementById('tlQ'), cnt = document.getElementById('tlCount'), z = document.getElementById('tlZ'); if (!q) return;
  var items = [].slice.call(document.querySelectorAll('.tl-item')), heads = [].slice.call(document.querySelectorAll('.tl-m'));
  function apply() {
    var kw = q.value.trim().toLowerCase(), shown = 0, zv = z ? z.value : '';
    items.forEach(function (it) {
      var c = parseInt(it.getAttribute('data-cnt'), 10) || 0;
      var ok = (!kw || it.getAttribute('data-text').toLowerCase().indexOf(kw) >= 0) && (zv !== 'hide0' || c > 0) && (zv !== 'only0' || c === 0);
      it.hidden = !ok; if (ok) shown++;
    });
    heads.forEach(function (h) {
      var n = h.nextElementSibling, any = false;
      while (n && !n.classList.contains('tl-m')) { if (n.classList.contains('tl-item') && !n.hidden) any = true; n = n.nextElementSibling; }
      h.hidden = !any;
    });
    cnt.textContent = (kw || zv) ? shown + ' / ' + items.length + ' 個' : '';
  }
  q.addEventListener('input', apply);
  if (z) z.addEventListener('change', apply);
  // 記住篩選：搜尋字、內容數量、角色（存在這個瀏覽器，下次進來維持）
  var K = 'tlFilters', cs = document.querySelector('select[name=c]');
  function save() { try { localStorage.setItem(K, JSON.stringify({ q: q.value, z: z ? z.value : '', c: cs ? cs.value : '0' })); } catch (e) {} }
  q.addEventListener('input', save); if (z) z.addEventListener('change', save);
  if (cs) cs.addEventListener('change', save);
  try {
    var st = JSON.parse(localStorage.getItem(K) || 'null');
    if (st) {
      var hasC = /[?&]c=/.test(location.search);
      if (!hasC && cs && st.c && st.c !== '0' && [].some.call(cs.options, function (o) { return o.value === st.c; })) { location.replace(location.pathname + '?c=' + encodeURIComponent(st.c)); return; }
      q.value = st.q || ''; if (z) z.value = st.z || '';
      apply();
    }
  } catch (e) {}
})();
</script>
<?php if ($admin && $pendingDates): ?>
<script>
window.addEventListener('load', function () {
  var btn = document.getElementById('dateBtn'), left = document.getElementById('dateLeft'), msg = document.getElementById('dateMsg'), found = 0, run = false;
  function go() {
    var fd = new FormData(); fd.append('do', 'date_scan'); fd.append('csrf', APP.csrf);
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (!r.ok) { msg.textContent = r.msg || '失敗'; run = false; btn.disabled = false; return; }
      found += r.found; left.textContent = r.left; msg.textContent = '已找到 ' + found + ' 張的日期…';
      if (r.left > 0 && r.done > 0) go(); else { msg.textContent = '完成：找到 ' + found + ' 張的日期。重新整理後會更新時間軸。'; btn.textContent = '重新整理'; btn.disabled = false; btn.onclick = function () { location.reload(); }; }
    }, function () { msg.textContent = '連線失敗'; run = false; btn.disabled = false; });
  }
  btn.onclick = function () { if (run) return; run = true; btn.disabled = true; msg.textContent = '處理中…'; go(); };
});
</script>
<?php endif; ?>
<?php page_foot(); ?>
