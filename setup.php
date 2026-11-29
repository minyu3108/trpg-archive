<?php
/** 第一次使用：建立資料庫與資料表，設定後台密碼 */
define('SETUP_PAGE', true);
require __DIR__ . '/inc/boot.php';

function setup_page($body) {
    echo '<!doctype html><html lang="zh-Hant"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>初始設定｜' . h(SITE_TITLE) . '</title>' . favicon_tags() . '<link rel="stylesheet" href="' . h(url('assets/css/style.css')) . '"></head>'
        . '<body class="narrow"><main class="wrap"><h1>' . h(SITE_TITLE) . '　初始設定</h1>' . $body . '</main></body></html>';
    exit;
}
function make_server_pdo($c) {
    return new PDO('mysql:host=' . $c['db_host'] . ';charset=utf8mb4', $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function create_database($c) {
    make_server_pdo($c)->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $c['db_name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}

$cfgFile = ROOT . '/config.php';
$err = '';

/* 步驟 1：沒有 config.php 時，請使用者填資料庫帳密 */
if (!is_file($cfgFile)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
        $c = [
            'db_host' => trim((string)($_POST['host'] ?? '')) ?: 'localhost',
            'db_name' => 'trpg_archive',
            'db_user' => trim((string)($_POST['user'] ?? '')) ?: 'root',
            'db_pass' => (string)($_POST['pass'] ?? ''),
        ];
        try {
            create_database($c);
            file_put_contents($cfgFile, "<?php\nreturn " . var_export($c, true) . ";\n");
            redirect(url('setup.php'));
        } catch (PDOException $e) {
            $err = '連不上資料庫：' . $e->getMessage();
        }
    }
    setup_page(($err ? '<div class="flash err">' . h($err) . '</div>' : '')
        . '<p>找不到 config.php，請填入 XAMPP 的 MySQL 帳號（預設通常是 root、密碼留空）。資料庫 <code>trpg_archive</code> 會自動建立。</p>'
        . '<form method="post" class="form">' . csrf_field()
        . '<label>主機<input name="host" value="localhost"></label>'
        . '<label>使用者<input name="user" value="root"></label>'
        . '<label>密碼<input name="pass" type="password" autocomplete="off"></label>'
        . '<button class="btn primary">建立</button></form>');
}

/* 步驟 2：建立資料庫與資料表 */
$c = require $cfgFile;
try {
    create_database($c);
    $pdo = db();
    run_schema($pdo);
} catch (PDOException $e) {
    setup_page('<div class="flash err">資料庫設定失敗：' . h($e->getMessage()) . '</div><p>請確認 XAMPP 的 MySQL 已啟動。若帳號密碼有誤，刪除網站資料夾裡的 config.php 後重新整理本頁即可重填。</p>');
}
@mkdir(ROOT . '/uploads', 0755, true);

/* 步驟 3：設定後台密碼 */
if (setting('admin_hash') !== '') redirect(url('login.php'));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $p1 = (string)($_POST['p1'] ?? ''); $p2 = (string)($_POST['p2'] ?? '');
    if (mb_strlen($p1) < 6) $err = '密碼至少 6 個字元';
    elseif ($p1 !== $p2) $err = '兩次輸入的密碼不一樣';
    else {
        set_setting('admin_hash', password_hash($p1, PASSWORD_DEFAULT));
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        flash('設定完成，可以開始新增角色了。');
        redirect(url('admin/'));
    }
}
setup_page(($err ? '<div class="flash err">' . h($err) . '</div>' : '')
    . '<p>資料表已建立。請設定後台登入密碼（只有後台需要密碼，前台不用）。</p>'
    . '<form method="post" class="form">' . csrf_field()
    . '<label>密碼<input name="p1" type="password" autocomplete="new-password" required></label>'
    . '<label>再輸入一次<input name="p2" type="password" autocomplete="new-password" required></label>'
    . '<button class="btn primary">完成設定</button></form>');
