<?php
/** 自動備份：打開網站（登入狀態）時，若距離上次備份已超過設定的天數，就在背景做一份完整備份到指定資料夾，並刪掉超過保留天數的舊備份。
 *  預設關閉，開啟時由使用者自己指定資料夾。檔名固定是 trpg-archive-auto-日期時間.zip，只會刪這種檔名的檔案，不會動資料夾裡其他東西。 */
const AUTOBK_PREFIX = 'trpg-archive-auto-';

function autobk_cfg() {
    $iv = max(1, min(365, (int)setting('autobk_days', '1')));
    $kp = max(0, min(3650, (int)setting('autobk_keep', '14')));   // 0＝不自動刪除
    return ['on' => setting('autobk_on', '0') === '1', 'dir' => (string)setting('autobk_dir', ''), 'days' => $iv, 'keep' => $kp,
            'last' => (int)setting('autobk_last', '0'), 'try' => (int)setting('autobk_try', '0'), 'msg' => (string)setting('autobk_msg', ''), 'err' => (string)setting('autobk_err', '')];
}
/** 該不該備份了：已開啟、有資料夾、距離上次成功超過設定天數（留 1 小時餘裕）、而且最近 1 小時內沒失敗過 */
function autobk_due() {
    $c = autobk_cfg();
    if (!$c['on'] || $c['dir'] === '') return false;
    $now = time();
    if ($now - $c['last'] < $c['days'] * 86400 - 3600) return false;
    if ($now - $c['try'] < 3600) return false;
    $lock = (int)setting('autobk_lock', '0');
    return !($lock && $now - $lock < 1800);
}
function autobk_norm_path($p) { return rtrim(str_replace('\\', '/', $p), '/'); }
/** 檢查資料夾：要是完整路徑、不能在網站資料夾裡面、要能建立並寫入。回傳 [true, 整理後的路徑] 或 [false, 錯誤訊息] */
function autobk_check_dir($dir) {
    $dir = trim((string)$dir, " \t\n\r\0\x0B\"'");
    if ($dir === '') return [false, '請填備份資料夾的完整路徑'];
    $win = DIRECTORY_SEPARATOR === '\\';
    if (!preg_match($win ? '#^([A-Za-z]:[\\\\/]|\\\\\\\\)#' : '#^/#', $dir)) return [false, '請填完整路徑，例如 E:\\TRPGBackup（要有磁碟代號）'];
    if (strpos($dir, '..') !== false) return [false, '路徑裡不能有 ..'];
    $n = autobk_norm_path($dir);
    $root = autobk_norm_path(realpath(ROOT) ?: ROOT);
    if (strcasecmp($n, $root) === 0 || stripos($n . '/', $root . '/') === 0) return [false, '備份不能放在網站資料夾裡面（那樣網站壞掉時備份也會一起不見，也可能被別人下載）。請選網站資料夾以外的位置'];
    // 用實際路徑再比對一次（資料夾已存在時；擋掉短檔名、捷徑、大小寫不同等繞過方式）
    $rp = @realpath($dir);
    if ($rp !== false) {
        $m = autobk_norm_path($rp);
        if (strcasecmp($m, $root) === 0 || stripos($m . '/', $root . '/') === 0) return [false, '備份不能放在網站資料夾裡面。請選網站資料夾以外的位置'];
    }
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return [false, '資料夾不存在，也無法建立。請確認磁碟或路徑存在，且 Apache 有權限寫入'];
    $t = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . '.write-test-' . bin2hex(random_bytes(3));
    if (@file_put_contents($t, 'ok') === false) return [false, '這個資料夾無法寫入。請確認 Apache（XAMPP）有權限寫入這個位置'];
    @unlink($t);
    return [true, $dir];
}
/** 資料夾裡的自動備份（新到舊）：[檔名 => [mtime, size]] */
function autobk_list($dir) {
    $out = [];
    foreach ((array)@glob(rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . AUTOBK_PREFIX . '*.zip') as $f) if (is_file($f)) $out[basename($f)] = [filemtime($f), filesize($f)];
    uasort($out, function ($a, $b) { return $b[0] <=> $a[0]; });
    return $out;
}
/** 刪掉超過保留天數的自動備份（永遠至少留最新一份）。回傳刪了幾份 */
function autobk_prune($dir, $keepDays) {
    $n = 0; $d = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR;
    foreach ((array)@glob($d . AUTOBK_PREFIX . '*.zip.part') as $f) if (is_file($f) && filemtime($f) < time() - 86400) @unlink($f);
    if ($keepDays <= 0) return 0;
    $list = autobk_list($dir); $i = 0;
    foreach ($list as $name => $info) {
        if ($i++ === 0) continue;
        if ($info[0] < time() - $keepDays * 86400 && @unlink($d . $name)) $n++;
    }
    return $n;
}
function autobk_size($b) { return $b >= 1073741824 ? round($b / 1073741824, 2) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'); }
/** 立刻做一份備份。回傳 [成功?, 訊息] */
function autobk_run() {
    $c = autobk_cfg();
    if ($c['dir'] === '') return [false, '還沒有設定備份資料夾'];
    $lock = (int)setting('autobk_lock', '0');
    if ($lock && time() - $lock < 1800) return [false, '正在備份中，請稍後再看結果'];
    set_setting('autobk_lock', (string)time());
    set_setting('autobk_try', (string)time());
    @set_time_limit(0); ignore_user_abort(true);
    $part = '';
    try {
        list($ok, $dir) = autobk_check_dir($c['dir']);
        if (!$ok) throw new Exception($dir);
        require_once __DIR__ . '/storezip.php';
        require_once __DIR__ . '/backup.php';
        $final = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . AUTOBK_PREFIX . date('Ymd-His') . '.zip';
        $part = $final . '.part';
        backup_make_zip(db(), $part, ROOT);
        if (!@rename($part, $final)) throw new Exception('備份做好了，但無法放進資料夾');
        $part = '';
        $gone = autobk_prune($dir, $c['keep']);
        $msg = '已備份（' . autobk_size((int)filesize($final)) . '）' . ($gone ? '，刪除 ' . $gone . ' 份過期備份' : '');
        set_setting('autobk_last', (string)time()); set_setting('autobk_msg', $msg); set_setting('autobk_err', '');
        $res = [true, $msg];
    } catch (Throwable $e) {
        if ($part !== '') @unlink($part);
        set_setting('autobk_err', $e->getMessage());
        $res = [false, $e->getMessage()];
    }
    set_setting('autobk_lock', '0');
    return $res;
}
