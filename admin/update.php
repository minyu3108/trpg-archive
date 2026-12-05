<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require __DIR__ . '/../inc/storezip.php';
require __DIR__ . '/../inc/update.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    @set_time_limit(300);
    if (($_POST['do'] ?? '') === 'check') {
        list($r, $e) = update_latest(true);
        if ($e) flash($e, 'err');
        redirect(url('admin/update.php'));
    }
    if (($_POST['do'] ?? '') === 'apply') {
        list($r, $e) = update_latest(false);
        if ($e || !$r) { flash($e ?: '查不到最新版本', 'err'); redirect(url('admin/update.php')); }
        list($n, $e2) = update_apply($r['zip']);
        if ($e2) flash('更新沒有完成：' . $e2, 'err');
        else { set_setting('last_update', json_encode(['t' => date('Y-m-d H:i'), 'v' => $r['tag']])); flash('已更新到 ' . $r['tag'] . '（' . $n . ' 個檔案）。按 Ctrl+F5 重新整理，才會看到新的外觀。'); }
        redirect(url('admin/update.php'));
    }
}

list($latest, $err) = update_latest(false);
$lu = json_decode(setting('last_update', ''), true);
$hasNew = $latest && ver_newer($latest['tag'], APP_VERSION);

page_head('更新', ['admin' => true, 'active' => 'dash']);
?>
<h1>更新</h1>
<div class="updgrid">
<div class="panel updl">
  <p>目前版本：<b>v<?= h(APP_VERSION) ?></b></p>
  <?php if ($latest): ?><p>最新版本：<b><?= h($latest['tag']) ?></b><?= !empty($latest['date']) ? '<br><span class="dim">發布於 ' . h($latest['date']) . '</span>' : '' ?></p><?php endif; ?>
  <p class="dim">上次在這台更新：<br><?= is_array($lu) && !empty($lu['t']) ? h($lu['t']) . '（更新到 ' . h($lu['v']) . '）' : '還沒有用「一鍵更新」更新過' ?></p>
  <?php if ($err): ?><p class="bad"><?= h($err) ?></p><?php endif; ?>

  <?php if ($hasNew): ?>
    <form method="post" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='更新中…';">
      <?= csrf_field() ?><input type="hidden" name="do" value="apply">
      <button class="btn primary big">更新到 <?= h($latest['tag']) ?></button>
    </form>
    <p class="dim">只會換程式檔，不會動你的資料、圖片和 config.php。</p>
  <?php elseif ($latest): ?>
    <p class="ok">已經是最新版。</p>
  <?php endif; ?>

  <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="check"><button class="btn ghost sm">重新檢查</button></form>
  <p class="dim mt">專案頁面：<br><a href="https://github.com/<?= h(UPDATE_REPO) ?>" target="_blank" rel="noopener noreferrer">github.com/<?= h(UPDATE_REPO) ?> ↗</a></p>
</div>
<div class="panel updr">
  <?php if ($latest):
      // 每一版的更新說明：比目前新的放上面（最新的一版展開），目前和較早的版本收在下面
      $rels = !empty($latest['list']) ? $latest['list'] : [['tag' => $latest['tag'], 'name' => $latest['name'], 'notes' => $latest['notes'], 'url' => $latest['url'], 'date' => $latest['date'] ?? '']];
      $newer = array_values(array_filter($rels, function ($x) { return ver_newer($x['tag'], APP_VERSION); }));
      $older = array_values(array_filter($rels, function ($x) { return !ver_newer($x['tag'], APP_VERSION); }));
      $relBox = function ($x, $open, $cur) { ?>
    <details class="upd-rel"<?= $open ? ' open' : '' ?>>
      <?php   // 標題：Release 的名稱，開頭若重複寫了版號就拿掉
        $ttl = trim(preg_replace('/^v?' . preg_quote(ltrim($x['tag'], 'vV'), '/') . '\s*[-－–—:：｜|]?\s*/iu', '', trim((string)($x['name'] ?? '')))); ?>
      <summary><b><?= h($x['tag']) ?></b><?= $ttl !== '' ? '<span class="upd-ttl">' . h($ttl) . '</span>' : '' ?><?= $cur ? ' <span class="upd-cur">目前版本</span>' : '' ?><?= !empty($x['date']) ? ' <span class="dim upd-date">' . h($x['date']) . '</span>' : '' ?></summary>
      <?php if (trim($x['notes']) !== ''): ?><div class="upd-notes"><?= md_simple($x['notes']) ?></div>
      <?php elseif ($x['url'] !== ''): ?><p class="dim">這次抓不到文字內容，<a href="<?= h($x['url']) ?>" target="_blank" rel="noopener noreferrer">到專案頁面看 ↗</a></p>
      <?php else: ?><p class="dim">這一版沒有寫更新說明。</p><?php endif; ?>
    </details>
  <?php }; ?>
    <?php if ($newer): ?>
      <h3 class="upd-h">更新後會多出這些（<?= count($newer) ?> 個版本）</h3>
      <?php foreach ($newer as $i => $x) $relBox($x, $i === 0, false); ?>
    <?php endif; ?>
    <?php if ($older): ?>
      <h3 class="upd-h<?= $newer ? ' mt' : '' ?>"><?= $newer ? '目前與較早的版本' : '各版本的更新內容' ?></h3>
      <?php foreach ($older as $i => $x) $relBox($x, !$newer && $i === 0, ver_norm($x['tag']) === ver_norm(APP_VERSION)); ?>
    <?php endif; ?>
  <?php else: ?><p class="dim">查到版本後，這裡會顯示更新內容。</p><?php endif; ?>
</div>
</div>
<style>.updgrid { display: grid; grid-template-columns: minmax(220px, 300px) 1fr; gap: 14px; align-items: start; }
@media (max-width: 760px) { .updgrid { grid-template-columns: 1fr; } }
.updl p { margin: 0 0 10px; }
.upd-h { margin: 0 0 8px; font-size: 1rem; }
.upd-notes h3, .upd-notes h4, .upd-notes h5 { margin: .9em 0 .3em; font-size: 1rem; } .upd-notes h3:first-child { margin-top: 0; } .upd-notes p { margin: .3em 0; } .upd-notes ul, .upd-notes ol { margin: .3em 0; padding-left: 1.3em; } .upd-notes pre, .upd-notes code { background: var(--bg2); border-radius: 4px; padding: 0 .3em; } .upd-notes pre { padding: 6px 8px; overflow-x: auto; } .upd-notes blockquote { margin: .3em 0; padding-left: 10px; border-left: 3px solid var(--line); color: var(--dim); }
.upd-rel { border: 1px solid var(--line); border-radius: 8px; margin: 0 0 8px; background: var(--field); }
.upd-rel > summary { cursor: pointer; padding: 8px 12px; list-style: none; display: flex; align-items: baseline; gap: 8px; }
.upd-rel > summary::-webkit-details-marker { display: none; }
.upd-rel > summary::before { content: '▸'; color: var(--dim); }
.upd-rel[open] > summary::before { content: '▾'; }
.upd-rel .upd-notes { border: 0; border-top: 1px solid var(--line); border-radius: 0 0 8px 8px; max-height: none; min-height: 0; }
.upd-rel > summary > b, .upd-cur { flex: none; white-space: nowrap; }
.upd-ttl { flex: 1 1 auto; font-weight: 600; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.upd-date { flex: none; margin-left: auto; white-space: nowrap; padding-left: 8px; }   /* 日期固定在最右邊，不換行 */
.upd-cur { font-size: .78rem; border: 1px solid var(--accent); color: var(--accent); border-radius: 999px; padding: 0 7px; }
.upd-h.mt { margin-top: 16px; }
.upd-notes { background: var(--field); border: 1px solid var(--line); border-radius: 8px; padding: 10px 12px; max-height: calc(100vh - 220px); min-height: 160px; overflow: auto; font: inherit; font-size: .9rem; }</style>
<?php page_foot(); ?>
