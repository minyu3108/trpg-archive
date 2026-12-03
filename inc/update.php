<?php
/** 線上更新：從 GitHub Release 下載新版，只換程式檔，不碰 config.php、uploads、backups */

/** 版本字串補成三段再比較（v1.1 → 1.1.0） */
function ver_norm($v) {
    $p = explode('.', preg_replace('/[^0-9.]/', '', ltrim((string)$v, 'vV')));
    while (count($p) < 3) $p[] = '0';
    return implode('.', array_map('intval', array_slice($p, 0, 3)));
}
function ver_newer($a, $b) { return version_compare(ver_norm($a), ver_norm($b), '>'); }

/** 不經過 API，直接從 GitHub 網頁的轉址找出最新版本的標籤（API 被限流時用）。找不到回傳空字串 */
function update_latest_tag_web() {
    if (!function_exists('curl_init')) return '';
    $ch = curl_init('https://github.com/' . UPDATE_REPO . '/releases/latest');
    $opt = [CURLOPT_NOBODY => true, CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) trpg-archive'];
    $ca = function_exists('ca_bundle') ? ca_bundle() : '';
    if ($ca !== '') $opt[CURLOPT_CAINFO] = $ca;
    curl_setopt_array($ch, $opt);
    $head = (string)curl_exec($ch);
    curl_close($ch);
    return preg_match('~^location:\s*\S*/releases/tag/([^\s/?#]+)~mi', $head, $m) ? urldecode($m[1]) : '';
}

/** 查最新版。回傳 [['tag','name','notes','zip','url']|null, 錯誤訊息|null]。成功的結果暫存 6 小時，失敗的 30 分鐘；$force 時重查 */
function update_latest($force = false) {
    if (!$force) {
        $c = json_decode(setting('upd_cache', ''), true);
        if (is_array($c) && isset($c['t']) && time() - $c['t'] < ($c['r'] ? 6 * 3600 : 1800)) return [$c['r'], $c['e'] ?? null];
    }
    $save = function ($r, $e) { set_setting('upd_cache', json_encode(['t' => time(), 'r' => $r, 'e' => $e], JSON_UNESCAPED_UNICODE)); return [$r, $e]; };
    $base = 'https://github.com/' . UPDATE_REPO;
    // 1. 先用 API：有更新說明，也找得到附加的 zip
    $err = '';
    $tmp = fetch_url_to_tmp('https://api.github.com/repos/' . UPDATE_REPO . '/releases/latest', $err);
    if ($tmp) {
        $d = json_decode((string)file_get_contents($tmp), true);
        @unlink($tmp);
        if (is_array($d) && !empty($d['tag_name'])) {
            $zip = '';
            foreach ((array)($d['assets'] ?? []) as $a) {
                if (preg_match('/\.zip$/i', (string)($a['name'] ?? '')) && !empty($a['browser_download_url'])) { $zip = $a['browser_download_url']; break; }
            }
            if ($zip === '') $zip = $base . '/archive/refs/tags/' . rawurlencode($d['tag_name']) . '.zip';
            return $save(['tag' => (string)$d['tag_name'], 'name' => (string)($d['name'] ?? ''), 'notes' => (string)($d['body'] ?? ''), 'zip' => $zip, 'url' => (string)($d['html_url'] ?? '')], null);
        }
    }
    // 2. API 不能用（常見是 403：同一個網路一小時內查太多次）：改從網頁轉址找標籤，下載該版本的原始碼 zip
    $tag = update_latest_tag_web();
    if ($tag !== '') {
        return $save(['tag' => $tag, 'name' => $tag, 'notes' => '', 'zip' => $base . '/archive/refs/tags/' . rawurlencode($tag) . '.zip', 'url' => $base . '/releases/tag/' . rawurlencode($tag)], null);
    }
    if (strpos($err, '404') !== false) return $save(null, '這個倉庫還沒有發布任何版本');
    return $save(null, '查不到最新版本：' . ($err !== '' ? $err : '連不上 GitHub') . '。請確認電腦有連上網路，過一陣子再按「重新檢查」');
}

/** zip 裡的這個路徑要不要更新（相對網站資料夾） */
function update_path_ok($rel) {
    if ($rel === '' || substr($rel, -1) === '/') return false;
    if (strpos($rel, '..') !== false || $rel[0] === '/' || preg_match('#^[A-Za-z]:#', $rel) || strpos($rel, '\\') !== false) return false;
    if ($rel === 'config.php' || preg_match('#^(uploads|backups|\.git)(/|$)#', $rel) || preg_match('#(^|/)\.git#', $rel)) return false;
    return true;
}

/** 下載並套用更新。回傳 [更新的檔案數, 錯誤訊息|null] */
function update_apply($zipUrl) {
    if (!preg_match('#^https://(github\.com|api\.github\.com|codeload\.github\.com|objects\.githubusercontent\.com)/#', $zipUrl)) return [0, '下載網址不是 GitHub'];
    $err = '';
    $tmp = fetch_url_to_tmp($zipUrl, $err);
    if (!$tmp) return [0, '下載失敗：' . $err];
    $r = update_apply_file($tmp, ROOT);
    @unlink($tmp);
    if (!$r[1]) set_setting('upd_cache', '');
    return $r;
}

/** 把更新 zip 套用到 $root。回傳 [更新的檔案數, 錯誤訊息|null] */
function update_apply_file($tmp, $root) {
    $z = class_exists('ZipArchive') ? new ZipArchive() : new MiniZip();
    if ($z->open($tmp) !== true) { return [0, '下載的檔案不是正確的 zip']; }
    // 找出共同的最上層資料夾（例如 trpg-archive/），拿掉它
    $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) { $n = (string)$z->getNameIndex($i); if ($n !== '' && substr($n, -1) !== '/') $names[] = $n; }
    $prefix = '';
    if ($names) {
        $first = explode('/', $names[0])[0] . '/';
        $all = true; foreach ($names as $n) if (strpos($n, $first) !== 0) { $all = false; break; }
        if ($all) $prefix = $first;
    }
    $map = [];
    foreach ($names as $n) { $rel = (string)substr($n, strlen($prefix)); if (update_path_ok($rel)) $map[$n] = $rel; }
    if (!in_array('inc/boot.php', $map, true) || !in_array('index.php', $map, true)) { $z->close(); return [0, '這個 zip 看起來不是角色資料庫的程式']; }
    // 先全部解到暫存資料夾，確定都讀得出來才蓋過去，避免更新到一半壞掉
    $stage = sys_get_temp_dir() . '/trpgupd_' . bin2hex(random_bytes(4));
    foreach ($map as $n => $rel) {
        $in = $z->getStream($n);
        if (!$in) { $z->close(); return [0, '解壓縮失敗：' . $rel]; }
        $dest = $stage . '/' . $rel;
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
        $out = @fopen($dest, 'wb');
        if (!$out) { fclose($in); $z->close(); return [0, '無法寫入暫存資料夾']; }
        stream_copy_to_stream($in, $out); fclose($in); fclose($out);
    }
    $z->close();
    $n = 0; $fail = [];
    foreach ($map as $rel) {
        $dest = $root . '/' . $rel;
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
        if (@copy($stage . '/' . $rel, $dest)) $n++; else $fail[] = $rel;
        @unlink($stage . '/' . $rel);
    }
    if ($fail) return [$n, '有 ' . count($fail) . ' 個檔案無法覆蓋（可能被其他程式鎖住）：' . implode('、', array_slice($fail, 0, 5))];
    return [$n, null];
}
