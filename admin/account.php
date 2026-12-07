<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

$hash = (string)setting('admin_hash');
$nopass = setting('admin_nopass', '0') === '1';
$err = ''; $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['act'] ?? '');
    $cur = (string)($_POST['cur'] ?? '');
    $curOk = $nopass || ($hash !== '' && password_verify($cur, $hash));   // 免密碼模式下任何人本來就是管理員，不用再驗舊密碼
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif ($act === 'pw') {
        $p1 = (string)($_POST['p1'] ?? ''); $p2 = (string)($_POST['p2'] ?? '');
        if (!$curOk) { usleep(600000); $err = '目前的密碼不正確'; }
        elseif (mb_strlen($p1) < 6) $err = '新密碼至少 6 個字元';
        elseif ($p1 !== $p2) $err = '兩次輸入的新密碼不一樣';
        else {
            set_setting('admin_hash', password_hash($p1, PASSWORD_DEFAULT));
            $hash = (string)setting('admin_hash');
            $ok = '已更改登入密碼';
        }
    } elseif ($act === 'nopass_on') {
        if (!$curOk) { usleep(600000); $err = '目前的密碼不正確，沒有開啟'; }
        else { set_setting('admin_nopass', '1'); $nopass = true; $ok = '已開啟免密碼：現在打開網站的人都直接是管理員'; }
    } elseif ($act === 'nopass_off') {
        set_setting('admin_nopass', '0'); $nopass = false;
        $_SESSION['admin'] = true;   // 目前這個瀏覽器維持登入，其他人之後要輸入密碼
        $ok = '已關閉免密碼：之後要用密碼登入（密碼是上次設定的那組，想換可以在上面改）';
    }
}
page_head('登入密碼', ['admin' => true, 'active' => 'dash']);
?>
<?= backup_tabs('pw') ?>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="flash"><?= h($ok) ?></div><?php endif; ?>

<h2>變更密碼</h2>
<form method="post" class="form wide">
  <?= csrf_field() ?><input type="hidden" name="act" value="pw">
  <?php if (!$nopass): ?><label>目前的密碼<input type="password" name="cur" autocomplete="current-password" required></label><?php endif; ?>
  <label>新密碼（至少 6 個字元）<input type="password" name="p1" autocomplete="new-password" required></label>
  <label>再輸入一次新密碼<input type="password" name="p2" autocomplete="new-password" required></label>
  <div class="actions"><button class="btn primary">更改密碼</button></div>
</form>
<p class="dim">忘記密碼的話，可以看 README 的說明，用 phpMyAdmin 重設。</p>

<h2>免密碼模式</h2>
<?php if ($nopass): ?>
  <div class="flash err"><b>目前是免密碼模式</b>：任何打得開這個網站的人都是管理員，可以新增、修改、刪除所有資料。</div>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="act" value="nopass_off">
    <div class="actions"><button class="btn primary">關閉免密碼，改回用密碼登入</button></div>
  </form>
<?php else: ?>
  <p>只在自己的電腦上使用、不想每次輸入密碼的話，可以開啟。開啟後，<b>打開網站的人就直接是管理員</b>，不用登入。</p>
  <p class="err-text"><b>不建議在公開網域或對外開放的網路使用。</b>網址被別人知道，他就能修改或刪除你的資料。只在你自己的電腦、家裡網路或 Tailscale 這種私人網路使用時才開。</p>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="act" value="nopass_on">
    <label>目前的密碼（確認是你本人）<input type="password" name="cur" autocomplete="current-password" required></label>
    <div class="actions"><button class="btn" onclick="return confirm('開啟後，打開網站的人都直接是管理員。確定要開啟嗎？')">開啟免密碼</button></div>
  </form>
<?php endif; ?>
<?php page_foot(); ?>
