<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

$pending = (int)db()->query('SELECT COUNT(*) FROM images WHERE sha1 IS NULL')->fetchColumn();
$thrMap = ['exact' => 0, 'strict' => 2, 'normal' => 5];
$madMap = ['exact' => 0, 'strict' => 5, 'normal' => 11];   // 16×16 色塊的平均色差上限（0～255）
// 比對嚴格度：選過一次就記住（存在這個瀏覽器的 cookie），下次直接用；網址有 ?m= 時以網址為準並更新記憶
$mode = (string)($_GET['m'] ?? ($_COOKIE['dupmode'] ?? 'strict'));
if (!isset($thrMap[$mode])) $mode = 'strict';
if (isset($_GET['m']) && $_GET['m'] === $mode && (($_COOKIE['dupmode'] ?? '') !== $mode)) {
    setcookie('dupmode', $mode, time() + 86400 * 365, '/');
}
$showIg = (($_GET['show'] ?? '') === 'ignored');
$groups = ($pending || $showIg) ? [] : find_dup_groups($thrMap[$mode], $madMap[$mode]);

$igGroups = $showIg ? ignored_dup_groups() : [];
$byId = [];
if ($groups || $igGroups) {
    $all = [];
    foreach (array_merge($groups, $igGroups) as $g) foreach ($g as $i) $all[] = $i;
    $rows = db()->query('SELECT * FROM images WHERE id IN (' . implode(',', $all) . ')')->fetchAll();
    attach_chars($rows);
    attach_scenarios($rows);
    foreach ($rows as $r) {
        $abs = ROOT . '/' . $r['file'];
        $sz = (is_local_rel($r['file']) && is_file($abs)) ? @getimagesize($abs) : false;
        $r['w'] = $sz ? $sz[0] : 0; $r['h'] = $sz ? $sz[1] : 0;
        $r['bytes'] = (is_local_rel($r['file']) && is_file($abs)) ? filesize($abs) : 0;
        $byId[(int)$r['id']] = $r;
    }
}
function dup_bytes($b) { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' KB'; }

page_head('重複圖片', ['admin' => true, 'active' => 'dups']);
?>
<div class="head-row"><h1>重複圖片 <small><?= $pending ? '尚未掃描完' : count($groups) . ' 組' ?></small></h1></div>

<div class="viewsw" style="margin-bottom:10px"><?php if ($showIg): ?><a href="<?= h(url('admin/duplicates.php')) ?>">待檢查</a><span class="on">已標示「不是重複」</span><?php else: ?><span class="on">待檢查</span><a href="<?= h(url('admin/duplicates.php?show=ignored')) ?>">已標示「不是重複」</a><?php endif; ?></div>

<?php if ($showIg): ?>
  <p class="muted" style="font-size:13px">這些是你按過「不是重複」的組合，比對時不會再列出。按「恢復為待檢查」就會取消標示。</p>
  <?php if (!$igGroups): ?><p class="empty">沒有標示過「不是重複」的圖片。</p><?php endif; ?>
  <?php foreach ($igGroups as $g): ?>
  <section class="dupgroup igroup" data-ids="<?= h(implode(',', $g)) ?>">
    <div class="dhead"><b><?= count($g) ?> 張</b> <span class="badge soft" style="background:#5a6b7a">不是重複</span>
      <span class="grow"></span>
      <button type="button" class="btn sm" data-act="unignore">恢復為待檢查</button>
    </div>
    <div class="dcards">
    <?php foreach ($g as $iid): if (!isset($byId[$iid])) continue; $im = $byId[$iid]; ?>
      <div class="dcard">
        <img src="<?= h(img_url($im)) ?>" alt="" loading="lazy">
        <div class="dmeta">
          <b>#<?= (int)$im['id'] ?></b> <?= h($im['title']) ?>
          <div><?= $im['w'] ? (int)$im['w'] . '×' . (int)$im['h'] . '・' . dup_bytes($im['bytes']) : '外部連結' ?></div>
          <a href="<?= h(url('admin/image.php?id=' . (int)$im['id'])) ?>" target="_blank">編輯 ↗</a>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
<?php elseif ($pending): ?>
<div class="card" id="scanBox" style="padding:16px;margin-bottom:16px">
  <p>還有 <b id="scanLeft"><?= $pending ?></b> 張圖片沒有計算過指紋（新增圖片時會自動計算，這裡處理的是之前就存在的圖）。</p>
  <button class="btn primary" id="scanBtn" type="button">開始掃描</button>
  <span id="scanMsg" class="muted" style="margin-left:10px"></span>
</div>
<?php else: ?>
<form class="filters" method="get">
  <label>比對嚴格度
    <select name="m" data-autosubmit>
      <option value="exact" <?= $mode === 'exact' ? 'selected' : '' ?>>只找檔案完全相同</option>
      <option value="strict" <?= $mode === 'strict' ? 'selected' : '' ?>>幾乎一樣（縮放、重新壓縮、微小差異）</option>
      <option value="normal" <?= $mode === 'normal' ? 'selected' : '' ?>>稍微寬鬆（可能有少數誤判）</option>
    </select>
  </label>
  <?php if ($groups): ?><button type="button" class="btn" id="mergeExact">一鍵合併「檔案完全相同」的組</button><?php endif; ?>
</form>
<?php $st = db()->query("SELECT COUNT(*) AS n, SUM(phash <> '') AS ph, SUM(sha1 <> '') AS sh, (SELECT COUNT(*) FROM dup_ignore) AS ig FROM images")->fetch(); ?>
<p class="muted" style="font-size:13px">共 <?= (int)$st['n'] ?> 張圖片，其中 <?= (int)$st['ph'] ?> 張有外觀指紋可比對、<?= (int)$st['sh'] ?> 張有檔案指紋；你按過「不是重複」的配對有 <?= (int)$st['ig'] ?> 組（這些不會再列出）。</p>
<?php if (!function_exists('imagecreatefromstring')): ?>
<div class="card" style="padding:12px 16px;margin-bottom:12px"><b>這台 PHP 沒有啟用 GD 圖片擴充，所以算不出外觀指紋，只能找到「檔案完全相同」的圖。</b><br>
  <span class="muted">到 XAMPP 的 php.ini（控制面板 Apache → Config → PHP (php.ini)）把 <code>;extension=gd</code> 前面的分號拿掉，存檔後重啟 Apache，再回到這頁。</span></div>
<?php elseif ((int)$st['ph'] < (int)$st['n']):
  // 沒有外觀指紋的圖：分成「PHP 本來就解不開」（動態 WebP、尺寸太大）和「原因不明」
  $noFp = db()->query("SELECT id, file, title FROM images WHERE phash IS NULL OR phash = '' ORDER BY id")->fetchAll();
  $why = []; $unknown = 0;
  foreach ($noFp as $r) {
      $abs = ROOT . '/' . $r['file'];
      $reason = '';
      if (is_local_rel($r['file']) && is_file($abs)) {
          $inf = @getimagesize($abs);
          if ($inf && (int)$inf[2] === IMAGETYPE_WEBP && webp_animated($abs)) $reason = '動態 WebP';
          elseif ($inf && !gd_can_decode($inf, $abs)) $reason = '尺寸太大';
      } else $reason = '外部連結';
      if ($reason === '') $unknown++;
      $why[] = ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'why' => $reason];
  }
?>
<p class="muted" id="fpNoteMini" style="font-size:13px;margin:0 0 10px" hidden>有 <?= count($why) ?> 張圖片沒有外觀指紋（提示已隱藏）　<a href="#" id="fpNoteShow">顯示</a></p>
<div class="card" id="fpNote" data-n="<?= count($why) ?>" style="padding:12px 16px;margin-bottom:12px">有 <?= count($why) ?> 張圖片沒有外觀指紋，「外觀相似」比對看不到它們（「檔案完全相同」的比對還是看得到）。
  <ul style="margin:6px 0 0;padding-left:20px;font-size:13px">
  <?php foreach ($why as $w): ?>
    <li><a href="<?= h(url('admin/image.php?id=' . $w['id'])) ?>" target="_blank">#<?= $w['id'] ?> <?= h($w['title']) ?></a>　<span class="muted"><?= $w['why'] !== '' ? h($w['why']) . '：PHP 的 GD 解不開，所以算不出來，屬正常' : '原因不明，可以試試重新計算' ?></span></li>
  <?php endforeach; ?>
  </ul>
  <div style="margin-top:8px"><?php if ($unknown): ?><button type="button" class="btn sm primary" id="resetFp">重新計算外觀指紋</button> <span class="muted" id="resetMsg"></span> <?php endif; ?><button type="button" class="btn sm ghost" id="fpNoteHide">隱藏這個提示</button></div></div>
<?php endif; ?>
<p class="muted" style="font-size:13px">每組預設保留像素最多的一張（同樣就看檔案大小、再看較舊的）；合併時會把其他張的角色、劇本、作者、NSFW 標籤併進保留的那張，立繪也會改指向它，其餘刪除。</p>

<?php if (!$groups): ?>
  <p class="empty">沒有找到重複的圖片。</p>
<?php endif; ?>

<?php foreach ($groups as $g):
    $items = [];
    foreach ($g as $i) if (isset($byId[$i])) $items[] = $byId[$i];
    usort($items, function ($a, $b) {
        $pa = $a['w'] * $a['h']; $pb = $b['w'] * $b['h'];
        return $pb <=> $pa ?: $b['bytes'] <=> $a['bytes'] ?: $a['id'] <=> $b['id'];
    });
    $sha = array_unique(array_filter(array_map(function ($x) { return $x['sha1']; }, $items)));
    $far = 0;   // 組內最不像的兩張，指紋差了幾個位元（0～64，越小越像）
    foreach ($items as $x1) foreach ($items as $x2) if ($x1['id'] < $x2['id'] && $x1['phash'] !== '' && $x2['phash'] !== '') $far = max($far, hamming_hex($x1['phash'], $x2['phash']));
    $exact = count($items) > 1 && count($sha) === 1 && count(array_filter($items, function ($x) { return $x['sha1'] === ''; })) === 0;
?>
<section class="dupgroup" data-ids="<?= h(implode(',', $g)) ?>" data-exact="<?= $exact ? 1 : 0 ?>">
  <div class="dhead"><b><?= count($items) ?> 張</b> <?= $exact ? '<span class="badge">檔案完全相同</span>' : '<span class="badge soft">外觀相似・差異 ' . $far . '/64</span>' ?>
    <span class="grow"></span>
    <button type="button" class="btn sm primary" data-act="merge">合併（保留選取的）</button>
    <button type="button" class="btn sm ghost" data-act="ignore">不是重複</button>
  </div>
  <div class="dcards">
  <?php foreach ($items as $k => $im): ?>
    <label class="dcard<?= $k === 0 ? ' keep' : '' ?>">
      <input type="radio" name="keep<?= (int)$g[0] ?>" value="<?= (int)$im['id'] ?>" <?= $k === 0 ? 'checked' : '' ?>>
      <img src="<?= h(img_url($im)) ?>" alt="" loading="lazy">
      <div class="dmeta">
        <b>#<?= (int)$im['id'] ?></b> <?= h($im['title']) ?>
        <div><?= $im['w'] ? (int)$im['w'] . '×' . (int)$im['h'] . '・' . dup_bytes($im['bytes']) : '外部連結（無法比對大小）' ?>・<?= h(isset(KINDS[$im['kind']]) ? KINDS[$im['kind']] : '') ?><?= $im['nsfw'] ? '・NSFW' : '' ?></div>
        <div><?= $im['chars'] ? h(implode('、', array_map(function ($x) { return $x['name']; }, $im['chars']))) : '<span class="muted">未標記角色</span>' ?></div>
        <?php if ($im['sc']): ?><div># <?= h(implode('、', sc_names($im['sc']))) ?></div><?php endif; ?>
        <?php if ($im['author'] !== ''): ?><div>✎ <?= h($im['author']) ?></div><?php endif; ?>
        <a href="<?= h(url('admin/image.php?id=' . (int)$im['id'])) ?>" target="_blank" onclick="event.stopPropagation()">編輯 ↗</a>
      </div>
    </label>
  <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<?php endif; ?>

<style>
.dupgroup{border:1px solid var(--line,#ddd);border-radius:10px;padding:12px;margin:14px 0;background:var(--card,#fff)}
.dupgroup .dhead{display:flex;gap:8px;align-items:center;margin-bottom:10px}.dupgroup .grow{flex:1}
.dupgroup .badge{font-size:12px;padding:2px 8px;border-radius:99px;background:#c0392b;color:#fff}.dupgroup .badge.soft{background:#b9770e}
.dcards{display:flex;gap:12px;flex-wrap:wrap}
.dcard{width:220px;border:2px solid transparent;border-radius:8px;padding:6px;cursor:pointer;position:relative;background:var(--bg,#fafafa)}
.dcard.keep{border-color:#2e8b57}
.dcard input{position:absolute;top:10px;left:10px;z-index:2}
.dcard img{width:100%;height:200px;object-fit:contain;background:rgba(128,128,128,.12);border-radius:6px}
.dcard .dmeta{font-size:12px;line-height:1.5;margin-top:6px;word-break:break-all}
</style>
<script>
(function () {
  function post(d) {
    var fd = new FormData();
    for (var k in d) { if (Array.isArray(d[k])) d[k].forEach(function (v) { fd.append(k + '[]', v); }); else fd.append(k, d[k]); }
    fd.append('csrf', APP.csrf);
    return fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  // 「沒有外觀指紋」提示：可以隱藏（記在這個瀏覽器）；之後如果又多出沒指紋的圖，會再顯示
  (function () {
    var box = document.getElementById('fpNote'), mini = document.getElementById('fpNoteMini');
    if (!box || !mini) return;
    var KEY = 'hideNoFp', n = parseInt(box.getAttribute('data-n'), 10) || 0, saved = null;
    try { saved = localStorage.getItem(KEY); } catch (e) { /* 忽略 */ }
    function hideIt(h) { box.hidden = h; mini.hidden = !h; }
    if (saved !== null && n <= parseInt(saved, 10)) hideIt(true);
    document.getElementById('fpNoteHide').onclick = function () { try { localStorage.setItem(KEY, String(n)); } catch (e) { /* 忽略 */ } hideIt(true); };
    document.getElementById('fpNoteShow').onclick = function (e) { e.preventDefault(); try { localStorage.removeItem(KEY); } catch (er) { /* 忽略 */ } hideIt(false); };
  })();
  var rf = document.getElementById('resetFp');
  if (rf) rf.onclick = function () {
    rf.disabled = true;
    post({ do: 'dup_reset' }).then(function (r) { if (r.ok) location.reload(); else { document.getElementById('resetMsg').textContent = r.msg || '失敗'; rf.disabled = false; } });
  };
  var sb = document.getElementById('scanBtn');
  if (sb) sb.onclick = function () {
    sb.disabled = true;
    var left = document.getElementById('scanLeft'), msg = document.getElementById('scanMsg');
    (function step() {
      post({ do: 'dup_scan' }).then(function (r) {
        if (!r.ok) { msg.textContent = '失敗：' + (r.msg || ''); sb.disabled = false; return; }
        left.textContent = r.left; msg.textContent = '掃描中…';
        if (r.left > 0 && r.done > 0) step(); else location.reload();
      }).catch(function () { msg.textContent = '連線失敗'; sb.disabled = false; });
    })();
  };
  document.querySelectorAll('.igroup').forEach(function (sec) {
    sec.querySelector('[data-act=unignore]').onclick = function () {
      post({ do: 'dup_unignore', ids: sec.dataset.ids.split(',') }).then(function (r) { if (r.ok) sec.remove(); else alert(r.msg || '失敗'); });
    };
  });
  document.querySelectorAll('.dupgroup:not(.igroup)').forEach(function (sec) {
    var ids = sec.dataset.ids.split(',');
    sec.addEventListener('change', function () {
      sec.querySelectorAll('.dcard').forEach(function (c) { c.classList.toggle('keep', c.querySelector('input').checked); });
    });
    sec.querySelector('[data-act=merge]').onclick = function () { merge(sec, true); };
    sec.querySelector('[data-act=ignore]').onclick = function () {
      post({ do: 'dup_ignore', ids: ids }).then(function (r) { if (r.ok) sec.remove(); else alert(r.msg || '失敗'); });
    };
  });
  function merge(sec, ask) {
    var ids = sec.dataset.ids.split(','), keep = sec.querySelector('input:checked').value;
    var others = ids.filter(function (i) { return i !== keep; });
    if (ask && !confirm('保留 #' + keep + '，刪除其餘 ' + others.length + ' 張？（標籤會併入保留的那張，無法復原）')) return Promise.resolve();
    return post({ do: 'dup_merge', keep: keep, ids: others }).then(function (r) { if (r.ok) sec.remove(); else alert(r.msg || '失敗'); });
  }
  var me = document.getElementById('mergeExact');
  if (me) me.onclick = function () {
    var secs = [].slice.call(document.querySelectorAll('.dupgroup[data-exact="1"]'));
    if (!secs.length) { alert('沒有「檔案完全相同」的組'); return; }
    if (!confirm('將 ' + secs.length + ' 組完全相同的圖片各自合併成一張（保留目前選取的），無法復原。繼續？')) return;
    secs.reduce(function (p, s) { return p.then(function () { return merge(s, false); }); }, Promise.resolve()).then(function () { location.reload(); });
  };
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
