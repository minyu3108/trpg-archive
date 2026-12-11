<?php
/** 完整備份（匯出）與回檔（匯入）。備份檔 = backup.json（所有資料表）+ uploads/（圖片與縮圖原樣） */
const BACKUP_FORMAT = 'trpg-archive-backup';
const BACKUP_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

/** 要備份的資料表（不含 settings：後台密碼與資料庫版本不跟著走） */
function backup_tables() {
    return ['images', 'characters', 'image_characters', 'players', 'character_players', 'stories', 'story_characters', 'links',
            'scenarios', 'image_scenarios', 'story_scenarios', 'dup_ignore', 'videos', 'video_characters', 'video_scenarios',
            'bgms', 'bgm_characters', 'bgm_scenarios', 'story_images', 'character_stickers', 'link_characters', 'link_scenarios', 'character_scenarios'];
}
function backup_upload_ok($name) {
    return preg_match('#^uploads/([A-Za-z0-9_.\- ]+/)*[^/\\\\:*?"<>|\x00-\x1f]+$#u', $name) && strpos($name, '..') === false
        && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), BACKUP_EXTS, true);
}
/** uploads/ 底下所有圖片檔（相對路徑） */
function backup_upload_files($root) {
    $out = []; $base = $root . '/uploads';
    if (!is_dir($base)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $rel = 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
        if (backup_upload_ok($rel)) $out[] = $rel;
    }
    sort($out);
    return $out;
}
function backup_table_exists(PDO $pdo, $t) {
    try { $pdo->query('SELECT 1 FROM `' . $t . '` LIMIT 1'); return true; } catch (Exception $e) { return false; }
}
function backup_table_cols(PDO $pdo, $t) {
    $cols = [];
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        foreach ($pdo->query('PRAGMA table_info(`' . $t . '`)') as $r) $cols[] = $r['name'];
    } else {
        foreach ($pdo->query('SHOW COLUMNS FROM `' . $t . '`') as $r) $cols[] = $r['Field'];
    }
    return $cols;
}

/** 建立完整備份 zip。回傳 ['tables'=>各表筆數, 'files'=>檔案數] */
function backup_make_zip(PDO $pdo, $zipPath, $root) {
    $zip = new StoreZip($zipPath);
    $dump = ['format' => BACKUP_FORMAT, 'schema_ver' => defined('SCHEMA_VER') ? SCHEMA_VER : 0, 'created' => date('Y-m-d H:i:s'), 'tables' => []];
    $counts = [];
    foreach (backup_tables() as $t) {
        if (!backup_table_exists($pdo, $t)) continue;
        $rows = $pdo->query('SELECT * FROM `' . $t . '`')->fetchAll(PDO::FETCH_ASSOC);
        $dump['tables'][$t] = $rows; $counts[$t] = count($rows);
    }
    $files = backup_upload_files($root);
    $added = 0; $failed = [];
    foreach ($files as $rel) {
        try { $zip->addFile($root . '/' . $rel, $rel); $added++; } catch (Exception $e) { $failed[] = $rel; }   // 單一檔案讀不到就跳過，記在 README
    }
    $dump['files'] = $added;
    $zip->addFromString('backup.json', json_encode($dump, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR));
    $zip->addFromString('README.txt', "\xEF\xBB\xBF" . "角色資料庫完整備份 " . date('Y-m-d H:i') . "\r\n\r\n"
        . "backup.json：所有資料表（角色、圖片、故事、影片、BGM、標籤等；不含後台密碼）。\r\n"
        . "uploads/：圖片與縮圖，原樣備份。\r\n\r\n"
        . "還原方法：後台 → 匯出／回檔 → 匯入（回檔），選這個 .zip。\r\n"
        . ($failed ? "\r\n以下 " . count($failed) . " 個圖片檔讀不到，沒有放進備份：\r\n" . implode("\r\n", array_slice($failed, 0, 200)) . "\r\n" : ''));
    $zip->close();
    return ['tables' => $counts, 'files' => $added, 'failed' => count($failed)];
}

/** 開啟並檢查備份 zip。回傳 [摘要陣列|null, 錯誤訊息|null, ZipArchive|null] */
function backup_open($path) {
    $z = class_exists('ZipArchive') ? new ZipArchive() : new MiniZip();   // 沒開 zip 擴充時用內建的讀取器
    if ($z->open($path) !== true) return [null, '打不開這個檔案，它可能不是 .zip 或已損毀', null];
    $json = $z->getFromName('backup.json');
    if ($json === false) { $z->close(); return [null, '這個 zip 裡沒有 backup.json。回檔只接受「匯出 → 完整備份」做出來的檔案', null]; }
    $d = json_decode($json, true);
    if (!is_array($d) || ($d['format'] ?? '') !== BACKUP_FORMAT || !isset($d['tables']) || !is_array($d['tables'])) { $z->close(); return [null, 'backup.json 的格式不正確', null]; }
    $ver = (int)($d['schema_ver'] ?? 0);
    if (defined('SCHEMA_VER') && $ver > SCHEMA_VER) { $z->close(); return [null, '這份備份是比較新版的網站做的（資料庫版本 ' . $ver . '），請先把網站程式更新到最新版再回檔', null]; }
    $nFiles = 0;
    for ($i = 0; $i < $z->numFiles; $i++) if (backup_upload_ok((string)$z->getNameIndex($i))) $nFiles++;
    $counts = [];
    foreach ($d['tables'] as $t => $rows) $counts[$t] = is_array($rows) ? count($rows) : 0;
    return [['created' => (string)($d['created'] ?? ''), 'ver' => $ver, 'counts' => $counts, 'files' => $nFiles, 'data' => $d], null, $z];
}

/** 回檔：清空目前資料表後寫入備份內容，並還原圖片檔。回傳 ['rows'=>筆數, 'files'=>檔案數, 'skipped'=>略過的檔案數] */
function backup_restore(PDO $pdo, $z, array $data, $root) {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $rowsN = 0;
    if ($mysql) $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        $pdo->beginTransaction();
        $tables = backup_tables();
        foreach ($tables as $t) if (backup_table_exists($pdo, $t)) $pdo->exec('DELETE FROM `' . $t . '`');
        foreach ($tables as $t) {
            if (empty($data['tables'][$t]) || !backup_table_exists($pdo, $t)) continue;
            $have = backup_table_cols($pdo, $t); $stmt = null; $stmtCols = '';
            foreach ($data['tables'][$t] as $row) {
                if (!is_array($row)) continue;
                $cols = array_values(array_filter(array_keys($row), function ($c) use ($have) { return in_array($c, $have, true); }));
                if (!$cols) continue;
                $key = implode(',', $cols);
                if ($key !== $stmtCols) {
                    $stmt = $pdo->prepare('INSERT INTO `' . $t . '` (' . implode(',', array_map(function ($c) { return '`' . $c . '`'; }, $cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
                    $stmtCols = $key;
                }
                $stmt->execute(array_map(function ($c) use ($row) { return $row[$c]; }, $cols));
                $rowsN++;
            }
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($mysql) $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        throw $e;
    }
    if ($mysql) $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $files = 0; $skipped = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = (string)$z->getNameIndex($i);
        if (substr($name, -1) === '/') continue;
        if (!backup_upload_ok($name)) { if (strpos($name, 'uploads/') === 0) $skipped++; continue; }
        $dest = $root . '/' . $name; $dir = dirname($dest);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $in = $z->getStream($name);
        $out = $in ? @fopen($dest, 'wb') : false;
        if (!$in || !$out) { $skipped++; if ($in) fclose($in); continue; }
        stream_copy_to_stream($in, $out); fclose($in); fclose($out); $files++;
    }
    return ['rows' => $rowsN, 'files' => $files, 'skipped' => $skipped];
}
