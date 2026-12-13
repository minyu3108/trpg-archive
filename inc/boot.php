<?php
/** 共用初始化：工作階段、資料庫連線、通用函式、版面 */
define('ROOT', dirname(__DIR__));
const SITE_TITLE = '角色資料庫';
const APP_VERSION = '1.29.0';          // 發新版時改這裡，GitHub Release 的標籤用 v1.2.0 這種格式
const UPDATE_REPO = 'minyu3108/trpg-archive';   // 後台「檢查更新」去這個倉庫找最新版
const KINDS = ['portrait' => '立繪', 'setting' => '角色設定', 'art' => '插圖', 'doodle' => '塗鴉', 'text' => '文字', 'screenshot' => '截圖', 'element' => '元件', 'bg' => '背景', 'other' => '其他'];

require __DIR__ . '/schema.php';
require __DIR__ . '/chars.php';
require __DIR__ . '/stories.php';
require __DIR__ . '/bglayers.php';
require __DIR__ . '/videos.php';
require __DIR__ . '/bgm.php';
require_once __DIR__ . '/rich.php';
require __DIR__ . '/scenarios.php';
require __DIR__ . '/links.php';
require __DIR__ . '/icons.php';
require __DIR__ . '/sheets.php';
require __DIR__ . '/meta.php';

mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Taipei');
if (session_status() === PHP_SESSION_NONE) {
    session_name('trpg_archive');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ---------- 基本工具 ---------- */
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** 網站所在的網址路徑，例如 /trpg-archive/（由實際資料夾位置推算，改資料夾名稱也不用改設定） */
function base_url() {
    static $b = null;
    if ($b !== null) return $b;
    $doc = str_replace('\\', '/', rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\'));
    $root = str_replace('\\', '/', ROOT);
    $b = ($doc !== '' && stripos($root, $doc) === 0) ? substr($root, strlen($doc)) . '/' : '/trpg-archive/';
    return $b;
}
function url($p = '') { return base_url() . ltrim($p, '/'); }
function asset($p) { $p = (string)$p; return preg_match('#^https?://#i', $p) ? $p : url($p); }
function redirect($to) { header('Location: ' . $to); exit; }
function ids($arr) { return array_values(array_unique(array_filter(array_map('intval', (array)$arr)))); }

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- 登入與 CSRF ---------- */
function is_admin() {
    if (!empty($_SESSION['admin'])) return true;
    static $np = null;   // 免密碼模式（後台「登入密碼」頁開啟）：打開網站的人都是管理員
    if ($np === null) { try { $np = !defined('SETUP_PAGE') && setting('admin_nopass', '0') === '1'; } catch (Throwable $e) { $np = false; } }
    return $np;
}
/** 儲存後要回去的頁面（只接受站內的簡單頁面，例如 scenario.php?id=3），否則回傳空字串 */
function back_param() {
    $b = (string)($_GET['back'] ?? $_POST['back'] ?? '');
    return preg_match('#^[a-z_]+\.php(\?[A-Za-z0-9_=&%.-]*)?$#', $b) ? $b : '';
}

function require_admin() {
    if (!is_admin()) redirect(url('login.php') . '?next=' . urlencode((string)($_SERVER['REQUEST_URI'] ?? '')));
}
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_ok() {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    return is_string($t) && $t !== '' && hash_equals(csrf_token(), $t);
}
function flash($msg, $type = 'ok') { $_SESSION['flash'][] = [$type, $msg]; }
function flash_html() {
    $o = '';
    foreach ((isset($_SESSION['flash']) ? $_SESSION['flash'] : []) as $f) {
        $o .= '<div class="flash ' . h($f[0]) . '">' . h($f[1]) . '</div>';
    }
    unset($_SESSION['flash']);
    return $o;
}

/* ---------- 資料庫 ---------- */
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = require ROOT . '/config.php';
    try {
        $pdo = new PDO('mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4', $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        migrate_schema($pdo);
    } catch (PDOException $e) {
        http_response_code(500);
        exit('資料庫連線失敗。請確認 XAMPP 的 MySQL 已啟動，或重新執行 <a href="' . h(url('setup.php')) . '">setup.php</a>。<br><small>' . h($e->getMessage()) . '</small>');
    }
    return $pdo;
}
/** 網站背景紋理（全部用 CSS 畫，不用圖片）。key＝存在設定裡的值，'' 是素色 */
const TEXTURES = ['' => '素色', 'paper' => '紙紋', 'dots' => '點陣', 'grid' => '方格', 'glow' => '光暈', 'stars' => '星點'];

/** 背景圖的 CSS（角色頁背景、全站背景共用同一套算法，和 assets/js/bgadjust.js 一致）。
 *  $zoom：10–1000（%）；$pm：2＝新位置算法（50＝置中，0／100＝整張圖移出畫面），1＝舊的「完整顯示每格 1.6%」，0＝一般百分比 */
function bg_css($file, $fit, $zoom, $x, $y, $pm) {
    $ar = 0;
    if (preg_match('#^uploads/[A-Za-z0-9_./\-\p{L}\p{N}()（）]+$#u', (string)$file) && is_file(ROOT . '/' . $file)) {
        if (($sz = @getimagesize(ROOT . '/' . $file)) && $sz[1] > 0) $ar = round($sz[0] / $sz[1], 4);
        else {
            if (!function_exists('avif_size')) require_once __DIR__ . '/images.php';
            $av = avif_size(ROOT . '/' . $file);
            if ($av && $av[1] > 0) $ar = round($av[0] / $av[1], 4);
        }
    }
    $fit = $fit === 'contain' ? 'contain' : 'cover';
    $z = round(max(10, min(1000, (int)$zoom)) / 100, 2);
    $x = (float)$x; $y = (float)$y; $pm = (int)$pm;
    $mm = $fit === 'cover' ? 'max' : 'min';
    $size = $ar > 0 ? $mm . '(calc(100% * ' . $z . '), calc(100vh * ' . round($z * $ar, 4) . ')) auto' : $fit;
    if ($pm === 2 && $ar > 0) {
        $W = $mm . '(calc(100vw * ' . $z . '), calc(100vh * ' . round($z * $ar, 4) . '))';
        $H = $mm . '(calc(100vw * ' . round($z / $ar, 4) . '), calc(100vh * ' . $z . '))';
        $pos = 'calc(50% + ' . round(($x - 50) / 100, 4) . ' * (' . $W . ' + 100vw)) calc(50% + ' . round(($y - 50) / 100, 4) . ' * (' . $H . ' + 100vh))';
    } elseif ($pm === 1 && $fit === 'contain') {
        $pos = 'calc(50% + ' . round(($x - 50) * 1.6, 1) . 'vw) calc(50% + ' . round(($y - 50) * 1.6, 1) . 'vh)';
    } else {
        $pos = $x . '% ' . $y . '%';
    }
    return ['ar' => $ar, 'fit' => $fit, 'size' => $size, 'pos' => $pos];
}

/* ---------- 個人化（後台總覽）：淺色、深色模式各自一套 ----------
   設定存成「名稱_l」「名稱_d」；還沒分開設定過的，沿用舊的單一設定。
   頁面把兩套都放在 <html data-pers>，由 <head> 裡的小程式依目前的深淺色套用（切換深淺色時也會重新套用） */
function pers_get($k, $m, $def) {
    static $miss = "\0";
    try {
        $v = setting($k . '_' . $m, $miss);
        if ($v !== $miss) return $v;
        if ($k === 'panel' || $k === 'bg') return setting($k . ($m === 'd' ? '_dark' : '_light'), $def);   // 1.15.0 的介面色、背景色
        return setting($k === 'tex' ? 'site_texture' : $k, $def);
    } catch (Throwable $e) { return $def; }
}
function pers_mode($m) { return $m === 'd' ? 'd' : 'l'; }
function hex_ok($c) { $c = strtolower(trim((string)$c)); return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : ''; }
/** 主題色上面的字要用白字還是深字：看顏色亮度 */
function accent_ink($hex) {
    $c = array_map(function ($i) use ($hex) { return hexdec(substr($hex, $i, 2)); }, [1, 3, 5]);
    return (0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]) / 255 > 0.55 ? '#14201b' : '#fff';
}
/** 某個模式（l／d）的全部個人化設定 */
function pers_cfg($m) {
    static $cache = [];
    if (isset($cache[$m])) return $cache[$m];
    $tex = (string)pers_get('tex', $m, '');
    $acc = hex_ok(pers_get('accent', $m, ''));
    $c = [
        'tex' => isset(TEXTURES[$tex]) ? $tex : '',
        'ui' => max(0, min(100, (int)pers_get('ui_op', $m, '100'))),
        'gk' => max(0, min(250, (int)pers_get('glow_k', $m, '100'))),
        'fb' => max(0, min(30, (int)pers_get('frost_px', $m, '8'))),
        'acc' => $acc, 'ink' => $acc !== '' ? accent_ink($acc) : '',
        'panel' => hex_ok(pers_get('panel', $m, '')), 'bg' => hex_ok(pers_get('bg', $m, '')),
        'fg' => hex_ok(pers_get('fg', $m, '')), 'fg2' => hex_ok(pers_get('fg2', $m, '')),   // 文字主色、次色
        'sbgs' => [],
    ];
    try { $c['sbgs'] = bg_layers_resolve(bg_layers_site_raw($m), 'site'); } catch (Throwable $e) { $c['sbgs'] = []; }   // 資料庫還沒好（安裝頁）就不顯示
    return $cache[$m] = $c;
}
/** <html> 上放兩套設定（page_head 和播放器外殼 player.php 共用） */
function html_root_attrs() {
    $j = ['l' => pers_cfg('l'), 'd' => pers_cfg('d')];
    foreach ($j as &$c) unset($c['sbgs']); unset($c);   // 背景圖另外用 div 一層一層疊
    return ' data-pers="' . h(json_encode($j, JSON_UNESCAPED_SLASHES)) . '"';
}
/** 依深淺色套用個人化的小程式（放在 <head>，要在主題判斷之後） */
function pers_script() {
    return '<script>(function(){var R=document.documentElement,P;try{P=JSON.parse(R.getAttribute("data-pers"))}catch(e){return}'
        . 'function ap(){var m=R.getAttribute("data-theme")==="dark"?"d":"l",c=P[m]||{},s=R.style;'
        . '["--ui-op","--gk","--fb","--accent-user","--accent-ink-user","--panel-user","--bg-user","--fg-user","--fg2-user"].forEach(function(k){s.removeProperty(k)});'
        . 'if(c.ui<100)s.setProperty("--ui-op",c.ui+"%");if(c.gk>0&&c.gk!=100)s.setProperty("--gk",c.gk/100);if(c.fb>0&&c.fb!=8)s.setProperty("--fb",c.fb+"px");'
        . 'var tb=c.gk>0?(c.fb>0?"frost":"glow"):(c.fb>0?"blur":"");function at(n,v){v?R.setAttribute(n,v===true?"":v):R.removeAttribute(n)}'
        . 'at("data-tb",tb);at("data-tex",c.tex);'
        . 'if(c.acc){s.setProperty("--accent-user",c.acc);s.setProperty("--accent-ink-user",c.ink)}at("data-accent",!!c.acc);'
        . 'if(c.panel)s.setProperty("--panel-user",c.panel);at("data-panel",!!c.panel);'
        . 'if(c.bg)s.setProperty("--bg-user",c.bg);at("data-bg",!!c.bg);'
        . 'if(c.fg)s.setProperty("--fg-user",c.fg);at("data-fg",!!c.fg);'
        . 'if(c.fg2)s.setProperty("--fg2-user",c.fg2);at("data-fg2",!!c.fg2)}'
        . 'window.PERS=P;window.applyPers=ap;ap();new MutationObserver(ap).observe(R,{attributes:true,attributeFilter:["data-theme"]})})();</script>';
}
/** 背景圖的霧面（模糊 px）：模糊後邊緣會變淡，所以稍微放大蓋過去（bgadjust.js 用同一個算法） */
function bg_blur_css($px) {
    $px = max(0, min(30, (int)$px));
    return $px ? ';filter:blur(' . $px . 'px);transform:scale(' . round(1 + $px * 0.006, 3) . ')' : '';
}
/** 全站背景圖：淺色、深色模式各一串圖層，CSS 依目前模式只顯示一邊；角色頁有自己的背景圖時都不顯示 */
function site_bg_html() {
    $o = '';
    foreach (['l', 'd'] as $m) $o .= bg_layers_html(pers_cfg($m)['sbgs'], 'sitebg sb-' . $m);
    return $o;
}

function setting($k, $d = '') {
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $r = $st->fetchColumn();
    return $r === false ? $d : $r;
}
/** 列表依年月分組時的標題：$ymd 為 Y-m-d；同一頁同一個月只印一次。$count 是這個月在本頁有幾筆 */
function month_head($ymd, $count, $unit) {
    $t = strtotime((string)$ymd);
    $label = $t ? date('Y', $t) . ' 年 ' . (int)date('n', $t) . ' 月' : '沒有日期';
    return '<h3 class="mhead">' . h($label) . ' <small>' . (int)$count . ' ' . h($unit) . '</small></h3>';
}
function month_counts(array $rows, callable $dateOf) {
    $n = [];
    foreach ($rows as $r) { $k = substr((string)$dateOf($r), 0, 7); $n[$k] = ($n[$k] ?? 0) + 1; }
    return $n;
}
/** 圖片編輯器的網址（後台圖片頁可以改；沒設定就用預設） */
function editor_url() {
    $u = trim((string)setting('editor_url', ''));
    return $u !== '' ? $u : 'https://756y.github.io/image-editor/';
}
function set_setting($k, $v) {
    db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v]);
}

if (!defined('SETUP_PAGE') && !is_file(ROOT . '/config.php')) redirect(url('setup.php'));

/** 網頁圖示（分頁上的小圖）。想換圖就直接替換 assets/ 裡的 favicon.svg、favicon-32.png、apple-touch-icon.png */
function favicon_tags() {
    return '<link rel="icon" type="image/svg+xml" href="' . h(url('assets/favicon.svg')) . '">'
        . '<link rel="icon" type="image/png" sizes="32x32" href="' . h(url('assets/favicon-32.png')) . '">'
        . '<link rel="apple-touch-icon" href="' . h(url('assets/apple-touch-icon.png')) . '">';
}

/* ---------- 版面 ---------- */
function page_head($title, $opt = []) {
    $admin = !empty($opt['admin']) || defined('ADMIN_VIEW');   // admin/ 底下包裝的前台頁面也用後台頂列
    $GLOBALS['admin_page'] = $admin;
    $active = isset($opt['active']) ? $opt['active'] : '';
    $full = ($title === '' ? '' : $title . '｜') . SITE_TITLE;
    $nav = function ($key, $href, $label) use ($active) {
        return '<a href="' . h(url($href)) . '"' . ($active === $key ? ' class="on"' : '') . '>' . h($label) . '</a>';
    };
    echo '<!doctype html><html lang="zh-Hant"' . html_root_attrs() . '><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($full) . '</title>'
        . favicon_tags()
        // 直接開到網站頁面（不在外殼裡）時，轉進 player.php 外殼，浮動播放器才不會因換頁中斷。設定 localStorage.shell = "off" 可關閉
        . '<script>(function(){try{if(window.top===window.self&&localStorage.getItem("shell")!=="off"&&!/[?&]noshell=1/.test(location.search)){location.replace(' . json_encode(url('player.php')) . '+"?u="+encodeURIComponent(location.pathname+location.search+location.hash))}}catch(e){}})();</script>'
        . '<script>(function(){try{var t=localStorage.getItem("theme");if(t!=="dark"&&t!=="light")t=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";'
        // 這一頁自己記住的亮暗（例如角色頁）優先於全站設定
        . (in_array($opt['theme'] ?? '', ['light', 'dark'], true) ? 't=' . json_encode($opt['theme']) . ';document.documentElement.setAttribute("data-page-theme",t);' : '')
        . 'document.documentElement.setAttribute("data-theme",t);if(localStorage.getItem("nsfwBlur")==="0")document.documentElement.setAttribute("data-blur","off");if(localStorage.getItem("nsfwNoHover")==="1")document.documentElement.setAttribute("data-hover","off")}catch(e){}})();</script>'
        . pers_script()
        . '<link rel="stylesheet" href="' . h(url('assets/css/style.css')) . '?v=' . asset_v('assets/css/style.css') . '">'
        . '</head><body' . ($admin ? ' class="is-admin"' : '') . '>' . site_bg_html();
    echo '<header class="top"><div class="wrap bar"><a class="brand" href="' . h(url('')) . '">' . h(SITE_TITLE) . '</a><nav>';
    if ($admin) {
        $sep = '<span class="sep"></span>';
        echo $nav('dash', 'admin/', '總覽') . $sep
            . $nav('chars', 'admin/characters.php', '角色') . $nav('images', 'admin/images.php', '圖片') . $nav('stories', 'admin/stories.php', '故事') . $nav('videos', 'admin/videos.php', '影片') . $nav('bgm', 'admin/bgm.php', 'BGM') . $nav('scenarios', 'admin/scenarios.php', '劇本／活動') . $sep
            . $nav('import', 'admin/add.php', '＋匯入') . $sep
            . $nav('dups', 'admin/duplicates.php', '重複圖片') . $nav('links', 'admin/links.php', '常用網站');
        $np = empty($_SESSION['admin']) && is_admin();   // 免密碼模式：沒有登入這回事，不顯示登出
        $right = '<a href="' . h(url('')) . '">回前台</a>'
            . ($np ? '' : '<a href="' . h(url('login.php')) . '?out=1&amp;t=' . h(csrf_token()) . '">登出</a>');
    } else {
        echo $nav('home', '', '角色') . $nav('gallery', 'gallery.php', '圖庫') . $nav('stories', 'stories.php', '故事') . $nav('videos', 'videos.php', '影片') . $nav('bgm', 'bgm.php', 'BGM') . $nav('scenarios', 'timeline.php', '劇本／活動') . $nav('links', 'links.php', '常用網站');
        $right = is_admin() ? '<a href="' . h(url('admin/')) . '">後台</a>' : '<a href="' . h(url('login.php')) . '">登入</a>';
    }
    // 右側固定區：回前台／登出（前台是 後台／登入）和亮暗切換，不會被擠到第二行
    echo '</nav><nav class="navr">' . $right . '<button type="button" class="themebtn" id="themeBtn" title="切換亮／暗模式" aria-label="切換亮／暗模式"><span class="tmoon">' . icon('moon', 18) . '</span><span class="tsun">' . icon('sun', 18) . '</span></button></nav></div></header><main class="wrap">' . flash_html();
}
/** NSFW 篩選條件（目前不隱藏任何圖片，NSFW 只靠縮圖模糊）。$alias 是 images 資料表的別名 */
function nsfw_cond($alias) {
    return '1';  // 不再隱藏 NSFW，只靠縮圖模糊
}

// 毛球外觀（後台總覽可改）：內色、外色、毛量 0～500、毛長和發光程度 0～100
function furball_cfg(): array
{
    $hex = function ($v, $d) { return preg_match('/^#[0-9a-f]{6}$/i', (string)$v) ? strtolower($v) : $d; };
    return [
        'inner' => $hex(setting('furball_inner', ''), '#ffffff'),
        'outer' => $hex(setting('furball_outer', ''), '#ffe07a'),
        'belly' => $hex(setting('furball_belly', ''), '#ffffff'),
        'fluff' => max(0, min(500, (int)setting('furball_fluff', '500'))),
        'glow'  => max(0, min(100, (int)setting('furball_glow', '50'))),
        'flen'  => max(0, min(100, (int)setting('furball_flen', '35'))),
        'cover' => max(0, min(100, (int)setting('furball_cover', '0'))),
    ];
}

function page_foot($scripts = []) {
    echo '</main>';
    echo '<script>window.APP=' . json_encode(['base' => base_url(), 'csrf' => csrf_token(), 'admin' => is_admin(), 'kinds' => KINDS, 'editor' => editor_url()], JSON_UNESCAPED_UNICODE) . ';</script>';
    // 自動備份：登入狀態下打開網站，到期了就在背景備份一次（頁面載入完成後才送出，不會拖慢畫面）
    if (is_admin() && !defined('SETUP_PAGE')) {
        require_once __DIR__ . '/autobk.php';
        if (autobk_due()) echo '<script>window.addEventListener("load",function(){setTimeout(function(){var f=new FormData();f.append("do","autobk_run");f.append("csrf",APP.csrf);fetch(APP.base+"admin/api.php",{method:"POST",body:f,credentials:"same-origin",keepalive:true}).catch(function(){});},3000);});</script>';
    }
    // 登入狀態下，前台頁面也載入快速編輯所需的資料與腳本
    if (is_admin() && (empty($GLOBALS['admin_page']) || defined('ADMIN_VIEW'))) {
        echo chars_for_js();
        $scripts = array_merge(['assets/js/admin.js', 'assets/js/bgadjust.js', 'assets/js/bglayers.js', 'assets/js/authorpick.js', 'assets/js/editorlink.js', 'assets/js/quick.js'], $scripts);
    }
    echo '<script src="' . h(url('assets/js/app.js')) . '?v=' . asset_v('assets/js/app.js') . '"></script>';
    foreach ($scripts as $s) {
        echo '<script src="' . h(url($s)) . '?v=' . asset_v($s) . '"></script>';
    }
    if (!defined('SETUP_PAGE') && setting('furball_on', '1') === '1') echo '<script>window.FB_CFG=' . json_encode(furball_cfg()) . '</script>';
    if (!defined('SETUP_PAGE') && setting('furball_on', '1') === '1') echo '<script src="' . h(url('assets/js/furball.js')) . '?v=' . asset_v('assets/js/furball.js') . '"></script>';
    echo '</body></html>';
}

/** 供後台／快速編輯使用的角色清單與 PL 名單（輸出成 JS 變數，已避免 </script> 截斷） */
function chars_for_js() {
    $rows = db()->query('SELECT id, name, name_sub, sheet_url, note, (SELECT COUNT(*) FROM image_characters ic WHERE ic.character_id = characters.id) AS n FROM characters ORDER BY sort_order, id')->fetchAll();
    attach_players($rows);
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'sub' => $r['name_sub'], 'url' => $r['sheet_url'],
                  'note' => (string)$r['note'], 'pl' => pl_first($r['pl']), 'n' => (int)$r['n']];
    }
    $players = array_map(function ($p) { return $p['name']; }, all_players());
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    return '<script>window.CHARS=' . json_encode($out, $flags) . ';window.PLAYERS=' . json_encode($players, $flags) . ';window.AUTHORS=' . json_encode(array_map(function ($a) { return $a['name']; }, all_authors()), $flags) . ';window.SCENARIOS=' . json_encode(array_map(function ($s) { return $s['name']; }, all_scenarios()), $flags) . ';window.SC_CHARS=' . json_encode((object)scenario_char_map(), $flags) . ';window.CO=' . json_encode((object)char_cooccur_map(), $flags) . ';window.SC_IDS=' . json_encode((object)array_column(all_scenarios(), 'id', 'name'), $flags) . ';</script>';
}

/** 分頁連結 */
function pager($total, $page, $per, $query = []) {
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $link = function ($p, $label, $cls = '') use ($query) {
        $q = $query; $q['page'] = $p;
        return '<a class="' . $cls . '" href="?' . h(http_build_query($q)) . '">' . $label . '</a>';
    };
    $o = '<nav class="pager">';
    if ($page > 1) $o .= $link($page - 1, '‹ 上一頁');
    $from = max(1, $page - 3); $to = min($pages, $page + 3);
    if ($from > 1) $o .= $link(1, '1') . ($from > 2 ? '<span>…</span>' : '');
    for ($i = $from; $i <= $to; $i++) $o .= $link($i, (string)$i, $i === $page ? 'on' : '');
    if ($to < $pages) $o .= ($to < $pages - 1 ? '<span>…</span>' : '') . $link($pages, (string)$pages);
    if ($page < $pages) $o .= $link($page + 1, '下一頁 ›');
    return $o . '</nav>';
}

/** ＋匯入頁上方的切換 */
function import_tabs($active) {
    $t = function ($key, $href, $label) use ($active) {
        return '<a href="' . h(url($href)) . '"' . ($active === $key ? ' class="on"' : '') . '>' . h($label) . '</a>';
    };
    return '<div class="tabs">' . $t('add', 'admin/add.php', '新增圖片') . $t('chars', 'admin/import.php', '整批新增角色') . $t('stories', 'admin/import_stories.php', '整批新增故事') . $t('bgm', 'admin/import_bgm.php', '整批新增 BGM') . $t('videos', 'admin/import_videos.php', '整批新增影片') . '</div>';
}

/** 總覽區上方的分頁（一排）：總覽｜匯出、匯入、自動備份｜登入密碼 */
function backup_tabs($active) {
    $t = function ($key, $href, $label) use ($active) {
        return '<a href="' . h(url($href)) . '"' . ($active === $key ? ' class="on"' : '') . '>' . h($label) . '</a>';
    };
    $sp = '<span class="tsep"></span>';
    return '<div class="tabs">' . $t('dash', 'admin/', '總覽') . $sp . $t('export', 'admin/export.php', '匯出') . $t('restore', 'admin/restore.php', '匯入（回檔）') . $t('merge', 'admin/merge.php', '合併匯入') . $t('auto', 'admin/autobackup.php', '自動備份') . $sp . $t('pw', 'admin/account.php', '登入密碼') . '</div>';
}

/** 去掉頭尾的空白與常見分隔符號（UTF-8 安全；內建 trim 以位元組處理，會破壞全形字元） */
function trim_sep($s) {
    return preg_replace('/^[\s,，;；|"\'）)]+|[\s,，;；|"\'（(]+$/u', '', (string)$s);
}

/** 靜態檔的版本字串：修改時間＋檔案大小，內容一變瀏覽器就會重新下載 */
function asset_v($rel) {
    $f = ROOT . '/' . $rel;
    return (int)@filemtime($f) . '-' . (int)@filesize($f);
}
