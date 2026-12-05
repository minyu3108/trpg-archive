<?php
/** 共用初始化：工作階段、資料庫連線、通用函式、版面 */
define('ROOT', dirname(__DIR__));
const SITE_TITLE = '角色資料庫';
const APP_VERSION = '1.15.0';          // 發新版時改這裡，GitHub Release 的標籤用 v1.2.0 這種格式
const UPDATE_REPO = 'minyu3108/trpg-archive';   // 後台「檢查更新」去這個倉庫找最新版
const KINDS = ['portrait' => '立繪', 'setting' => '角色設定', 'art' => '插圖', 'doodle' => '塗鴉', 'text' => '文字', 'screenshot' => '截圖', 'element' => '元件', 'bg' => '背景', 'other' => '其他'];

require __DIR__ . '/schema.php';
require __DIR__ . '/chars.php';
require __DIR__ . '/stories.php';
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
function is_admin() { return !empty($_SESSION['admin']); }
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
function site_texture() {
    try { $t = (string)setting('site_texture', ''); } catch (Throwable $e) { return ''; }   // 還沒設定資料庫（安裝頁）時就用素色
    return isset(TEXTURES[$t]) ? $t : '';
}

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

/** 全站背景圖（後台總覽設定）。沒有設定時回傳 null；角色頁有自己的背景圖時，CSS 會把這張藏起來 */
function site_bg() {
    static $r = false;
    if ($r !== false) return $r;
    $r = null;
    try {
        $id = (int)setting('site_bg_id', '0');
        if ($id) {
            $st = db()->prepare('SELECT id, file, thumb FROM images WHERE id = ?'); $st->execute([$id]);
            if ($im = $st->fetch()) $r = ['id' => (int)$im['id'], 'url' => asset($im['file']), 'thumb' => asset($im['thumb'] ?: $im['file']), 'op' => max(3, min(100, (int)setting('site_bg_op', '18'))),
                'x' => max(0, min(100, (float)setting('site_bg_x', '50'))), 'y' => max(0, min(100, (float)setting('site_bg_y', '50'))), 'z' => max(10, min(1000, (int)setting('site_bg_z', '100'))),
                'fit' => setting('site_bg_fit', 'cover') === 'contain' ? 'contain' : 'cover', 'file' => $im['file']];
            $r['css'] = bg_css($r['file'], $r['fit'], $r['z'], $r['x'], $r['y'], 2);
        }
    } catch (Throwable $e) { $r = null; }
    return $r;
}

/** <html> 上的個人化設定：介面不透明度、光暈、霧面、主題色（page_head 和播放器外殼 player.php 共用） */
function html_root_attrs() {
    $hs = []; if (($uo = ui_opacity()) < 100) $hs[] = '--ui-op:' . $uo . '%';
    list($gk, $fb) = text_boost_k(); if ($gk > 0 && $gk !== 100) $hs[] = '--gk:' . round($gk / 100, 2); if ($fb > 0 && $fb !== 8) $hs[] = '--fb:' . $fb . 'px';
    if (($acc = site_accent()) !== '') { $hs[] = '--accent-user:' . $acc; $hs[] = '--accent-ink-l:' . accent_ink($acc); $hs[] = '--accent-ink-d:' . accent_ink($acc, 0.22); }
    $pl = panel_color('l'); $pd = panel_color('d');
    if ($pl !== '') $hs[] = '--panel-user-l:' . $pl;
    if ($pd !== '') $hs[] = '--panel-user-d:' . $pd;
    return ($hs ? ' style="' . implode(';', $hs) . '"' : '') . (($tb = text_boost()) !== '' ? ' data-tb="' . $tb . '"' : '') . ($acc !== '' ? ' data-accent' : '')
        . ($pl !== '' ? ' data-panel-l' : '') . ($pd !== '' ? ' data-panel-d' : '');
}

/** 主題色：自己挑的顏色（#rrggbb）；'' 表示用原本的綠色 */
function site_accent() {
    try { $c = strtolower((string)setting('accent', '')); } catch (Throwable $e) { return ''; }
    return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : '';
}
/** 介面色（卡片、按鈕的底色）：淺色、深色模式各存一個；'' 表示用原本的顏色 */
function panel_color($mode) {
    try { $c = strtolower((string)setting($mode === 'd' ? 'panel_dark' : 'panel_light', '')); } catch (Throwable $e) { return ''; }
    return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : '';
}

/** 主題色上面的字要用白字還是深字：看顏色亮度。$mixWhite＝先和白色混合的比例（深色模式會把主題色調亮一點） */
function accent_ink($hex, $mixWhite = 0) {
    $c = array_map(function ($i) use ($hex, $mixWhite) { $v = hexdec(substr($hex, $i, 2)); return $v + (255 - $v) * $mixWhite; }, [1, 3, 5]);
    $l = (0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]) / 255;
    return $l > 0.55 ? '#14201b' : '#fff';
}

/** 文字加強的強度：光暈倍率（%，0–250）、霧面模糊（px，0–30）；0＝不用 */
function text_boost_k() {
    try { return [max(0, min(250, (int)setting('glow_k', '100'))), max(0, min(30, (int)setting('frost_px', '8')))]; } catch (Throwable $e) { return [100, 8]; }
}
/** 由兩個強度決定要開哪些效果：glow／blur／frost（兩個都開）／''（都關） */
function text_boost() {
    list($gk, $fb) = text_boost_k();
    return $gk > 0 ? ($fb > 0 ? 'frost' : 'glow') : ($fb > 0 ? 'blur' : '');
}

/** 介面不透明度（%）：卡片、按鈕的底色；100＝完全不透明 */
function ui_opacity() {
    try { return max(0, min(100, (int)setting('ui_op', '100'))); } catch (Throwable $e) { return 100; }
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
        . '<script>(function(){try{var t=localStorage.getItem("theme");if(t!=="dark"&&t!=="light")t=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);if(localStorage.getItem("nsfwBlur")==="0")document.documentElement.setAttribute("data-blur","off");if(localStorage.getItem("nsfwNoHover")==="1")document.documentElement.setAttribute("data-hover","off")}catch(e){}})();</script>'
        . '<link rel="stylesheet" href="' . h(url('assets/css/style.css')) . '?v=' . asset_v('assets/css/style.css') . '">'
        . '</head><body' . ($admin ? ' class="is-admin"' : '') . (($tex = site_texture()) !== '' ? ' data-tex="' . $tex . '"' : '') . '>'
        . (($sbg = site_bg()) ? '<div class="sitebg' . ($sbg['fit'] === 'contain' ? ' contain' : '') . '" data-ar="' . $sbg['css']['ar'] . '" style="background-image:url(\'' . h(str_replace("'", '%27', $sbg['url'])) . '\');opacity:' . round($sbg['op'] / 100, 2)
            . ';background-size:' . $sbg['css']['size'] . ';background-position:' . $sbg['css']['pos'] . '"></div>' : '');
    echo '<header class="top"><div class="wrap bar"><a class="brand" href="' . h(url('')) . '">' . h(SITE_TITLE) . '</a><nav>';
    if ($admin) {
        $sep = '<span class="sep"></span>';
        echo $nav('dash', 'admin/', '總覽') . $sep
            . $nav('chars', 'admin/characters.php', '角色') . $nav('images', 'admin/images.php', '圖片') . $nav('stories', 'admin/stories.php', '故事') . $nav('videos', 'admin/videos.php', '影片') . $nav('bgm', 'admin/bgm.php', 'BGM') . $sep
            . $nav('add', 'admin/add.php', '＋新增圖片') . $nav('import', 'admin/import.php', '＋整批匯入') . $sep
            . $nav('dups', 'admin/duplicates.php', '重複圖片') . $nav('export', 'admin/export.php', '匯出／回檔') . $nav('links', 'admin/links.php', '常用網站');
        $right = '<a href="' . h(url('')) . '">回前台</a>'
            . '<a href="' . h(url('login.php')) . '?out=1&amp;t=' . h(csrf_token()) . '">登出</a>';
    } else {
        echo $nav('home', '', '角色') . $nav('gallery', 'gallery.php', '圖庫') . $nav('stories', 'stories.php', '故事') . $nav('videos', 'videos.php', '影片') . $nav('bgm', 'bgm.php', 'BGM') . $nav('scenarios', 'timeline.php', '劇本／活動') . $nav('links', 'links.php', '常用網站');
        $right = is_admin() ? '<a href="' . h(url('admin/')) . '">後台</a>' : '<a href="' . h(url('login.php')) . '">登入</a>';
    }
    // 右側固定區：回前台／登出（前台是 後台／登入）和亮暗切換，不會被擠到第二行
    echo '</nav><nav class="navr">' . $right . '<button type="button" class="themebtn" id="themeBtn" title="切換亮／暗模式" aria-label="切換亮／暗模式">◐</button></nav></div></header><main class="wrap">' . flash_html();
}
/** NSFW 篩選條件（目前不隱藏任何圖片，NSFW 只靠縮圖模糊）。$alias 是 images 資料表的別名 */
function nsfw_cond($alias) {
    return '1';  // 不再隱藏 NSFW，只靠縮圖模糊
}

function page_foot($scripts = []) {
    echo '</main>';
    echo '<script>window.APP=' . json_encode(['base' => base_url(), 'csrf' => csrf_token(), 'admin' => is_admin(), 'kinds' => KINDS], JSON_UNESCAPED_UNICODE) . ';</script>';
    // 登入狀態下，前台頁面也載入快速編輯所需的資料與腳本
    if (is_admin() && (empty($GLOBALS['admin_page']) || defined('ADMIN_VIEW'))) {
        echo chars_for_js();
        $scripts = array_merge(['assets/js/admin.js', 'assets/js/bgadjust.js', 'assets/js/quick.js'], $scripts);
    }
    echo '<script src="' . h(url('assets/js/app.js')) . '?v=' . asset_v('assets/js/app.js') . '"></script>';
    foreach ($scripts as $s) {
        echo '<script src="' . h(url($s)) . '?v=' . asset_v($s) . '"></script>';
    }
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

/** 整批匯入頁上方的切換 */
function import_tabs($active) {
    $t = function ($key, $href, $label) use ($active) {
        return '<a href="' . h(url($href)) . '"' . ($active === $key ? ' class="on"' : '') . '>' . h($label) . '</a>';
    };
    return '<div class="tabs">' . $t('chars', 'admin/import.php', '整批新增角色') . $t('stories', 'admin/import_stories.php', '整批新增故事') . $t('bgm', 'admin/import_bgm.php', '整批新增 BGM') . '</div>';
}

/** 匯出／回檔頁上方的切換 */
function backup_tabs($active) {
    $t = function ($key, $href, $label) use ($active) {
        return '<a href="' . h(url($href)) . '"' . ($active === $key ? ' class="on"' : '') . '>' . h($label) . '</a>';
    };
    return '<div class="tabs">' . $t('export', 'admin/export.php', '匯出（備份）') . $t('restore', 'admin/restore.php', '匯入（回檔）') . '</div>';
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
