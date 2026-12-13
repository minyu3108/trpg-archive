<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/autobk.php';
require_admin();

$err = ''; $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif (($_POST['act'] ?? '') === 'run') {
        session_write_close();
        list($good, $m) = autobk_run();
        if ($good) $ok = $m; else $err = '備份失敗：' . $m;
    } else {
        $on = !empty($_POST['on']);
        $dir = trim((string)($_POST['dir'] ?? ''), " \t\n\r\0\x0B\"'");
        $days = max(1, min(365, (int)($_POST['days'] ?? 1)));
        $keep = max(0, min(3650, (int)($_POST['keep'] ?? 14)));
        if ($on) { list($good, $r) = autobk_check_dir($dir); if (!$good) $err = $r; else $dir = $r; }
        if ($err === '') {
            set_setting('autobk_on', $on ? '1' : '0');
            if ($dir !== '') set_setting('autobk_dir', $dir);
            set_setting('autobk_days', (string)$days); set_setting('autobk_keep', (string)$keep);
            if ($on) set_setting('autobk_try', '0');   // 剛開啟：下次打開網站就會檢查
            $ok = $on ? '已開啟自動備份。下次你登入狀態下打開網站，就會自動備份一次' : '已關閉自動備份';
        }
    }
}
$c = autobk_cfg();
$list = $c['dir'] !== '' ? autobk_list($c['dir']) : [];
$total = 0; foreach ($list as $i) $total += $i[1];
page_head('自動備份', ['admin' => true, 'active' => 'dash']);
?>
<?= backup_tabs('auto') ?>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="flash"><?= h($ok) ?></div><?php endif; ?>

<form method="post" class="form wide" id="abForm">
  <?= csrf_field() ?>
  <label class="check"><input type="checkbox" name="on" id="abOn" value="1" <?= $c['on'] ? 'checked' : '' ?>> <b>開啟自動備份</b></label>
  <p class="dim ab-note">登入狀態下打開網站、而且距離上次超過設定天數時，會在背景做一份完整備份。</p>
  <div id="abOpts" <?= $c['on'] ? '' : 'hidden' ?>>
    <label>備份資料夾
      <input name="dir" id="abDir" value="<?= h($c['dir']) ?>" placeholder="例如 E:\TRPGBackup（要在網站資料夾以外）" autocomplete="off" spellcheck="false">
    </label>
    <div class="ab-row">
      每 <input type="number" name="days" value="<?= (int)$c['days'] ?>" min="1" max="365" step="1" required class="num"> 天備份一次，
      保留 <input type="number" name="keep" value="<?= (int)$c['keep'] ?>" min="0" max="3650" step="1" required class="num"> 天
      <span class="dim">（0＝不刪舊的）</span>
    </div>
  </div>
  <div class="actions"><button class="btn primary">儲存設定</button></div>
</form>

<?php if ($c['dir'] !== ''): ?>
<div class="panel ab-status">
  <div>
    <div>最近一次：<?= $c['last'] ? h(date('Y-m-d H:i', $c['last'])) : '還沒有' ?><?php if ($c['err'] !== ''): ?><span class="err-text">　失敗：<?= h($c['err']) ?></span><?php endif; ?></div>
    <div class="dim"><?= count($list) ?> 份，共 <?= h(autobk_size($total)) ?></div>
  </div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="run">
    <button class="btn" onclick="this.textContent='備份中…';this.form.submit();this.disabled=true;return false;">現在備份一次</button>
  </form>
</div>
<?php endif; ?>

<details class="help">
  <summary><b>說明</b></summary>
  <ul>
    <li><b>備份到雲端</b>：裝好 Google 雲端硬碟、OneDrive 或 Dropbox 的電腦版，在它的同步資料夾裡建一個資料夾，把路徑貼到上面就好，雲端軟體會自己上傳。</li>
    <li><b>備份到另一顆硬碟</b>：直接填那顆硬碟上的資料夾。外接硬碟沒接上時會失敗，接上後再打開網站就會重試。</li>
    <li><b>自動刪除</b>：只刪檔名是 <code><?= h(AUTOBK_PREFIX) ?>…zip</code> 的檔案，而且至少留最新一份。放在雲端資料夾時，雲端上的也會被刪。</li>
    <li><b>還原</b>：和手動備份是同一種檔案，到「匯入（回檔）」上傳就能還原。</li>
  </ul>
</details>
<script>
(function () {
  var on = document.getElementById('abOn'), box = document.getElementById('abOpts'), dir = document.getElementById('abDir');
  on.addEventListener('change', function () { box.hidden = !on.checked; if (on.checked) dir.focus(); });
  document.getElementById('abForm').addEventListener('submit', function (e) {
    if (on.checked && !dir.value.trim()) { e.preventDefault(); dir.focus(); alert('請先填備份資料夾的完整路徑'); }
  });
})();
</script>
<?php page_foot(); ?>
