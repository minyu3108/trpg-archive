<?php
/** 後台圖片頁：把勾選的圖片打包成一個 zip 下載（原始檔；只存不壓縮，圖片本身已經是壓縮格式） */
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/storezip.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) { http_response_code(400); exit('請從圖片整理頁重新操作'); }
@set_time_limit(600);

$ids = ids($_POST['ids'] ?? []);
if (!$ids) { http_response_code(400); exit('沒有選圖片'); }
$rows = db()->query('SELECT id, title, file, orig_name FROM images WHERE id IN (' . implode(',', array_slice($ids, 0, 5000)) . ') ORDER BY id')->fetchAll();

$tmp = tempnam(sys_get_temp_dir(), 'imgdl');
$zip = new StoreZip($tmp);
$used = []; $remote = [];
foreach ($rows as $r) {
    $f = (string)$r['file'];
    if (preg_match('#^https?://#i', $f)) { $remote[] = $r['title'] . "\t" . $f; continue; }   // 沒存在本機的圖：列在清單裡
    $abs = ROOT . '/' . ltrim($f, '/');
    if (!is_file($abs)) continue;
    // 檔名：用圖片標題，副檔名照實際檔案；同名的自動加 (2)、(3)…
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $base = trim(preg_replace('/[\\\\\\/:*?"<>|\\x00-\\x1F]+/u', '_', (string)$r['title']), ' ._');
    if ($base === '') $base = 'image-' . (int)$r['id'];
    $base = mb_substr($base, 0, 80);
    $name = $base . '.' . $ext; $n = 2;
    while (isset($used[mb_strtolower($name)])) $name = $base . ' (' . $n++ . ').' . $ext;
    $used[mb_strtolower($name)] = true;
    $zip->addFile($abs, $name);
}
if ($remote) $zip->addFromString('沒有存在本機的圖片.txt', "這些圖片只有網址，沒有下載到網站裡：\r\n\r\n" . implode("\r\n", $remote) . "\r\n");
$zip->close();

$fname = '圖片-' . date('Ymd-His') . '-' . count($rows) . '張.zip';
header('Content-Type: application/zip');
header('Content-Length: ' . filesize($tmp));
header("Content-Disposition: attachment; filename=\"images.zip\"; filename*=UTF-8''" . rawurlencode($fname));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
