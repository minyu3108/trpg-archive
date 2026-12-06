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
page_head('自動備份', ['admin' => true, 'active' => 'export']);
?>
<h1>匯出／回檔</h1>
<?= backup_tabs('auto') ?>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="flash"><?= h($ok) ?></div><?php endif; ?>

<form method="post" class="form wide" id="abForm">
  <?= csrf_field() ?>
  <label class="check"><input type="checkbox" name="on" id="abOn" value="1" <?= $c['on'] ? 'checked' : '' ?>> <b>開啟自動備份</b></label>
  <p class="dim">開啟後，每次你<b>登入狀態下</b>打開網站，如果距離上次備份已經超過設定的天數，就會在背景自動做一份完整備份（和手動「完整備份」一樣，可以用「匯入（回檔）」還原）。沒有人打開網站的那幾天不會備份。</p>
  <div id="abOpts" <?= $c['on'] ? '' : 'hidden' ?>>
    <label>備份資料夾（完整路徑，要在網站資料夾以外）
      <input name="dir" id="abDir" value="<?= h($c['dir']) ?>" placeholder="例如 E:\TRPGBackup" autocomplete="off" spellcheck="false">
    </label>
    <div class="dim">不知道填什麼？看下面「想備份到雲端」的說明。按儲存時會先測試能不能寫入。</div>
    <label>每隔幾天備份一次（1–365）
      <input type="number" name="days" value="<?= (int)$c['days'] ?>" min="1" max="365" step="1" required class="num">
    </label>
    <label>舊備份保留幾天，超過就自動刪除（1–3650；填 0＝不自動刪除）
      <input type="number" name="keep" value="<?= (int)$c['keep'] ?>" min="0" max="3650" step="1" required class="num">
    </label>
    <div class="dim">只會刪資料夾裡檔名是 <code><?= h(AUTOBK_PREFIX) ?>日期時間.zip</code> 的備份，不會動其他檔案；而且永遠至少留最新的一份。</div>
  </div>
  <div class="actions"><button class="btn primary">儲存設定</button></div>
</form>

<?php if ($c['dir'] !== ''): ?>
<h2>目前狀態</h2>
<ul class="dim">
  <li>最近一次成功：<?= $c['last'] ? h(date('Y-m-d H:i', $c['last'])) . '（' . h($c['msg']) . '）' : '還沒有' ?></li>
  <?php if ($c['err'] !== ''): ?><li class="err-text">最近一次失敗：<?= h($c['err']) ?></li><?php endif; ?>
  <li>資料夾裡有 <?= count($list) ?> 份自動備份，共 <?= h(autobk_size($total)) ?><?php if ($list): ?>；最新的是 <?= h(key($list)) ?><?php endif; ?></li>
</ul>
<form method="post" class="form wide"><?= csrf_field() ?><input type="hidden" name="act" value="run">
  <button class="btn" <?= $c['dir'] === '' ? 'disabled' : '' ?> onclick="this.textContent='備份中，請稍候…';this.form.submit();this.disabled=true;return false;">現在備份一次</button>
  <span class="dim">圖片很多時需要一些時間，請不要關閉這一頁。</span>
</form>
<?php endif; ?>

<h2>想備份到雲端？</h2>
<details class="help" open>
  <summary><b>用電腦版的雲端同步資料夾（最簡單，不用任何金鑰）</b></summary>
  <p>原理：網站把備份寫進你電腦上的一個資料夾，雲端的電腦版軟體會自動把這個資料夾上傳到雲端。網站不需要登入你的雲端帳號。</p>
  <ol>
    <li>在這台電腦安裝雲端的電腦版軟體並登入：Google 雲端硬碟（Google Drive for desktop）、OneDrive 或 Dropbox。</li>
    <li>在它的同步資料夾裡新增一個空資料夾，例如叫 <code>TRPGBackup</code>。同步資料夾常見位置：<code>C:\Users\你的使用者名稱\OneDrive</code>、<code>C:\Users\你的使用者名稱\Dropbox</code>；Google 雲端硬碟會出現成一個磁碟代號（例如 <code>G:\我的雲端硬碟</code>）。實際位置依你的設定而定。</li>
    <li>在檔案總管打開那個資料夾，點網址列複製完整路徑，例如 <code>C:\Users\Amy\OneDrive\TRPGBackup</code>。</li>
    <li>回到這一頁，勾選「開啟自動備份」，把路徑貼進「備份資料夾」，按儲存。成功的話會提示已開啟。</li>
    <li>按「現在備份一次」，到那個資料夾確認有檔案，再等雲端軟體顯示同步完成（上傳完成的圖示）。</li>
  </ol>
  <p><b>注意：</b></p>
  <ul>
    <li>Google 雲端硬碟若設成「串流」，檔案可能不佔本機空間，這樣寫入也沒問題；但備份檔大的時候，上傳需要時間。</li>
    <li>網站刪除過期備份時，雲端上的那份也會被刪除（可能進雲端的垃圾桶，視各家設定而定）。</li>
    <li>如果備份資料夾放在 Apache 沒有權限寫入的位置（例如別的使用者的資料夾），測試會失敗，請改選一個有權限的位置。</li>
    <li>這些軟體的選單名稱會隨版本改變，以上以資料夾路徑的概念為主。</li>
  </ul>
</details>
<details class="help">
  <summary><b>只想備份到另一顆硬碟</b></summary>
  <p>直接填那顆硬碟上的資料夾，例如 <code>E:\TRPGBackup</code>。外接硬碟請確認打開網站時有接上；沒接上時，備份會失敗並顯示在上面的「目前狀態」，等接上後一小時內再打開網站就會重試。</p>
</details>
<details class="help">
  <summary><b>如何還原</b></summary>
  <p>自動備份和手動備份是同一種 .zip。到「匯入（回檔）」，把檔案複製進網站的 <code>backups</code> 資料夾，或直接上傳，就能選它還原。</p>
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
