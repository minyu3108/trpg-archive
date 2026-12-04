<?php
/** 圖片日期：從檔案或網址推測「圖片是什麼時候的」，供時間軸使用。
 *  來源依序為 exif（EXIF 拍攝日）、url（Discord／X 連結裡的時間）、name（檔名裡的日期）、file（上傳時檔案的修改時間）、manual（手動填）。
 *  taken_src：NULL＝還沒找過；空字串＝找過但都沒有（時間軸會退回上傳日，並標示為估計）。 */

function date_ok($ts) {
    return $ts && $ts >= strtotime('2005-01-01') && $ts <= time() + 86400;
}

function guess_date_exif($abs) {
    if (!$abs || !function_exists('exif_read_data') || !is_file($abs) || !preg_match('/\.jpe?g$/i', $abs)) return 0;
    $ex = @exif_read_data($abs, 'EXIF');
    if (!$ex) return 0;
    foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $k) {
        if (empty($ex[$k])) continue;
        $d = DateTime::createFromFormat('Y:m:d H:i:s', trim((string)$ex[$k]));
        if ($d && date_ok($d->getTimestamp())) return $d->getTimestamp();
    }
    return 0;
}

/** Discord 附件網址與 X（Twitter）貼文網址裡的數字是 snowflake，前 42 位元就是毫秒時間 */
function guess_date_url($u) {
    if (PHP_INT_SIZE < 8 || $u === '') return 0;
    if (preg_match('#/attachments/\d+/(\d{17,20})/#', $u, $m)) $ts = (int)(((int)$m[1] >> 22) / 1000) + 1420070400;
    elseif (preg_match('#/status(?:es)?/(\d{15,20})#', $u, $m)) $ts = (int)(((int)$m[1] >> 22) / 1000) + 1288834974;
    else return 0;
    return date_ok($ts) ? $ts : 0;
}

/** 檔名常見格式：20251103、2025-11-03、2025_11_03、20260920214009（年月日時分秒）、13 位數的毫秒時間戳 */
function guess_date_name($s) {
    if ($s === '') return 0;
    // 年月日＋時分（秒）：20260920214009、20260920_2140、2026-09-20 21.40.09、20260920T214009
    if (preg_match('/(?<!\d)(20[12]\d)[-_.]?(0[1-9]|1[0-2])[-_.]?(0[1-9]|[12]\d|3[01])[-_. T]?([01]\d|2[0-3])[-_.:]?([0-5]\d)(?:[-_.:]?([0-5]\d))?(?!\d)/', $s, $m)) {
        $ts = strtotime($m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4] . ':' . $m[5] . ':' . (isset($m[6]) && $m[6] !== '' ? $m[6] : '00'));
        if (date_ok($ts)) return $ts;
    }
    if (preg_match('/(?<!\d)(20[12]\d)[-_.]?(0[1-9]|1[0-2])[-_.]?(0[1-9]|[12]\d|3[01])(?!\d)/', $s, $m)) {
        $ts = strtotime($m[1] . '-' . $m[2] . '-' . $m[3] . ' 12:00:00');
        if (date_ok($ts)) return $ts;
    }
    if (preg_match('/(?<!\d)(1[5-9]\d{8})\d{3}(?!\d)/', $s, $m) && date_ok((int)$m[1])) return (int)$m[1];
    return 0;
}

/** 回傳 ['Y-m-d H:i:s', 來源] 或 [null, '']。$mtimeMs 是瀏覽器給的 File.lastModified（毫秒，0＝沒有） */
function guess_image_date($abs, $name, $source, $mtimeMs = 0) {
    if (($ts = guess_date_exif($abs))) return [date('Y-m-d H:i:s', $ts), 'exif'];
    if (($ts = guess_date_url((string)$source))) return [date('Y-m-d H:i:s', $ts), 'url'];
    if (($ts = guess_date_name((string)$name))) return [date('Y-m-d H:i:s', $ts), 'name'];
    $ts = (int)($mtimeMs / 1000);
    if (date_ok($ts)) return [date('Y-m-d H:i:s', $ts), 'file'];
    return [null, ''];
}

function record_image_date($id, $abs, $name, $source, $mtimeMs = 0) {
    list($d, $src) = guess_image_date($abs, $name, $source, $mtimeMs);
    db()->prepare('UPDATE images SET taken_at = ?, taken_src = ? WHERE id = ?')->execute([$d, $src, (int)$id]);
}

/** 補算還沒找過日期的圖片（舊圖）。一次最多 $n 張，回傳 [這次處理數, 剩餘數, 找到數] */
function date_scan_batch($n) {
    $pdo = db();
    $rows = $pdo->query('SELECT id, file, title, source_url FROM images WHERE taken_src IS NULL ORDER BY id LIMIT ' . (int)$n)->fetchAll();
    $found = 0;
    foreach ($rows as $r) {
        $abs = is_local_rel($r['file']) ? ROOT . '/' . $r['file'] : '';
        list($d, $src) = guess_image_date($abs, (string)$r['title'], (string)$r['source_url'], 0);
        if ($d) $found++;
        $pdo->prepare('UPDATE images SET taken_at = ?, taken_src = ? WHERE id = ?')->execute([$d, $src, (int)$r['id']]);
    }
    $left = (int)$pdo->query('SELECT COUNT(*) FROM images WHERE taken_src IS NULL')->fetchColumn();
    return [count($rows), $left, $found];
}

/** 檔名規則變多時，替還沒從檔名找到日期的舊圖片重新試一次（只改「沒找到」或「用檔案修改時間」的，不動 EXIF、網址、手動填的） */
function date_rescan_names($pdo = null) {
    if (!$pdo) $pdo = db();
    $hasOrig = true;
    try { $pdo->query('SELECT orig_name FROM images LIMIT 1'); } catch (Exception $e) { $hasOrig = false; }
    $rows = $pdo->query("SELECT id, title" . ($hasOrig ? ', orig_name' : '') . " FROM images WHERE taken_src = '' OR taken_src = 'file'")->fetchAll();
    $n = 0;
    foreach ($rows as $r) {
        $ts = guess_date_name((string)($r['orig_name'] ?? '')) ?: guess_date_name((string)$r['title']);
        if (!$ts) continue;
        $pdo->prepare("UPDATE images SET taken_at = ?, taken_src = 'name' WHERE id = ?")->execute([date('Y-m-d H:i:s', $ts), (int)$r['id']]);
        $n++;
    }
    return $n;
}
