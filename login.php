<?php
require __DIR__ . '/inc/boot.php';

if (isset($_GET['out'])) {
    if (hash_equals(csrf_token(), (string)($_GET['t'] ?? ''))) {
        unset($_SESSION['admin']);
        session_regenerate_id(true);
    }
    redirect(url(''));
}

try {
    $hash = setting('admin_hash');
} catch (PDOException $e) {
    redirect(url('setup.php'));
}
if ($hash === '') redirect(url('setup.php'));
if (is_admin()) redirect(url('admin/'));

$err = '';
$next = (string)($_REQUEST['next'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif (password_verify((string)($_POST['pw'] ?? ''), $hash)) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $ok = strpos($next, base_url()) === 0 && strpos($next, '//') === false;
        redirect($ok ? $next : url('admin/'));
    } else {
        usleep(600000);
        $err = '密碼不正確';
    }
}

page_head('登入');
?>
<section class="narrow">
  <h1>後台登入</h1>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label>密碼<input type="password" name="pw" autofocus required></label>
    <button class="btn primary">登入</button>
  </form>
</section>
<?php page_foot(); ?>
