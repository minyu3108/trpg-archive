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
        else flash('已更新到 ' . $r['tag'] . '（' . $n . ' 個檔案）。按 Ctrl+F5 重新整理，才會看到新的外觀。');
        redirect(url('admin/update.php'));
    }
}

list($latest, $err) = update_latest(false);
$hasNew = $latest && ver_newer($latest['tag'], APP_VERSION);

page_head('更新', ['admin' => true, 'active' => 'dash']);
?>
<h1>更新</h1>
<div class="panel">
  <p>目前版本：<b>v<?= h(APP_VERSION) ?></b>
    <?php if ($latest): ?>　最新版本：<b><?= h($latest['tag']) ?></b><?php endif; ?></p>
  <?php if ($err): ?><p class="bad"><?= h($err) ?></p><?php endif; ?>

  <?php if ($hasNew): ?>
    <?php if (trim($latest['notes']) !== ''): ?><pre class="upd-notes"><?= h($latest['notes']) ?></pre>
    <?php elseif ($latest['url'] !== ''): ?><p><a href="<?= h($latest['url']) ?>" target="_blank" rel="noopener noreferrer">看這一版改了什麼 ↗</a></p><?php endif; ?>
    <form method="post" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='更新中…';">
      <?= csrf_field() ?><input type="hidden" name="do" value="apply">
      <button class="btn primary big">更新到 <?= h($latest['tag']) ?></button>
    </form>
    <p class="dim">只會換程式檔，不會動你的資料、圖片和 config.php。</p>
  <?php elseif ($latest): ?>
    <p class="ok">已經是最新版。</p>
  <?php endif; ?>

  <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="check"><button class="btn ghost sm">重新檢查</button></form>
</div>
<style>.upd-notes { white-space: pre-wrap; background: var(--field); border: 1px solid var(--line); border-radius: 8px; padding: 10px 12px; max-height: 260px; overflow: auto; font: inherit; font-size: .9rem; }</style>
<?php page_foot(); ?>
