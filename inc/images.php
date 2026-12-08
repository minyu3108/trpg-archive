<?php
/** 圖片相關：儲存、縮圖、網址下載、標籤、查詢 */
require_once __DIR__ . '/dups.php';
require_once __DIR__ . '/dates.php';

function ini_bytes($v) {
    $v = trim((string)$v);
    if ($v === '' || $v === '-1') return -1;
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int)$n;
}

function image_ext_from_type($t) {
    switch ($t) {
        case IMAGETYPE_JPEG: return 'jpg';
        case IMAGETYPE_PNG: return 'png';
        case IMAGETYPE_GIF: return 'gif';
        case IMAGETYPE_WEBP: return 'webp';
    }
    return '';
}

/** AVIF：PHP 7.3 的 getimagesize 認不得，自己看檔頭。是 AVIF 就回傳 [寬, 高]（讀不到尺寸時是 0），不是就回傳 null */
function avif_size($path) {
    $h = @fopen($path, 'rb');
    if (!$h) return null;
    $head = (string)fread($h, 262144);
    fclose($h);
    if (substr($head, 4, 4) !== 'ftyp') return null;
    $brands = substr($head, 8, max(0, unpack('N', substr($head, 0, 4))[1] - 8));
    if (strpos($brands, 'avif') === false && strpos($brands, 'avis') === false) return null;
    $i = strpos($head, 'ispe');   // 圖片尺寸放在 ispe 區塊：版本(4) 寬(4) 高(4)
    if ($i === false || strlen($head) < $i + 16) return [0, 0];
    return [unpack('N', substr($head, $i + 8, 4))[1], unpack('N', substr($head, $i + 12, 4))[1]];
}

/** 把暫存檔存進 uploads/年月/ ，檔名隨機。回傳 ['path'=>相對路徑, 'err'=>錯誤訊息] */
/** 存檔用的檔名：保留原本的圖片名稱（只留文字、數字與少數符號），後面加 6 碼隨機字尾避免重名 */
function stored_base($orig) {
    $n = u_filename((string)$orig);
    $n = preg_replace('/[^\p{L}\p{N}_\-\(\)（）\s]+/u', '', $n);
    $n = trim(preg_replace('/\s+/u', '_', $n), '_-. ');
    if (function_exists('mb_substr')) $n = mb_substr($n, 0, 60);
    return $n === '' ? '' : $n . '_';
}
function store_image_file($tmp, $isUpload, $orig = '') {
    $info = @getimagesize($tmp);
    if (!$info && avif_size($tmp) !== null) $ext = 'avif';   // AVIF 照原檔存；伺服器做不出縮圖，前台直接顯示原圖
    else {
        if (!$info) return ['path' => null, 'err' => '這不是可辨識的圖片檔'];
        $ext = image_ext_from_type($info[2]);
        if ($ext === '') return ['path' => null, 'err' => '不支援的圖片格式（支援 JPG、PNG、GIF、WebP、AVIF）'];
    }
    $sub = date('Ym');
    $dir = ROOT . '/uploads/' . $sub;
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_dir($dir) || !is_writable($dir)) return ['path' => null, 'err' => 'uploads 資料夾無法寫入'];
    $name = stored_base($orig) . bin2hex(random_bytes(3)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    $ok = $isUpload ? move_uploaded_file($tmp, $dest) : (copy($tmp, $dest) && @unlink($tmp));
    if (!$ok) return ['path' => null, 'err' => '無法儲存檔案'];
    return ['path' => 'uploads/' . $sub . '/' . $name, 'err' => null];
}

/** 是不是動態 WebP（檔頭 VP8X 的動畫旗標）。GD 不支援，解碼會直接當掉，所以要先認出來 */
function webp_animated($abs) {
    $fp = @fopen($abs, 'rb'); if (!$fp) return false;
    $h = (string)fread($fp, 32); fclose($fp);
    return strlen($h) >= 21 && substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP' && substr($h, 12, 4) === 'VP8X' && (ord($h[20]) & 0x02) !== 0;
}

/** 這張圖現在解得開嗎？GD 解碼太大的圖（尤其 WebP）會直接當掉（Fatal error），而且攔不住，所以解碼前先用尺寸估算記憶體，不夠就不要碰。 */
function gd_can_decode($info, $abs = '') {
    if (!$info || $info[0] < 1 || $info[1] < 1) return false;
    $px = (float)$info[0] * (float)$info[1];
    $webp = ((int)($info[2] ?? 0) === IMAGETYPE_WEBP);
    if ($webp && $abs !== '' && webp_animated($abs)) return false;   // 動態 WebP：GD 解不開，硬解會 Fatal error
    if ($px > ($webp ? 30000000 : 120000000)) return false;   // 3000 萬畫素（WebP）／1.2 億畫素以上不處理
    @ini_set('memory_limit', '768M');
    $lim = ini_bytes(ini_get('memory_limit'));
    $need = $px * ($webp ? 18 : 5) + memory_get_usage();
    return !($lim > 0 && $need > $lim * 0.9);
}

/** 產生縮圖，回傳相對路徑；太小、記憶體不足或沒有 GD 時回傳空字串（前台就直接用原圖） */
function make_thumb($rel, $max = 640) {
    if (!function_exists('imagecreatefromstring')) return '';
    $abs = ROOT . '/' . $rel;
    $info = @getimagesize($abs);
    if (!$info || $info[0] < 1 || $info[1] < 1) return '';
    $w = $info[0]; $h = $info[1];
    if (max($w, $h) <= $max) return '';
    if (image_animated($abs)) return '';   // APNG、動態 GIF：縮圖會變成靜止的，直接用原圖
    if (!gd_can_decode($info, $abs)) return '';   // 太大的圖、動態 WebP 不做縮圖，前台直接用原圖
    $data = @file_get_contents($abs);
    $src = $data ? @imagecreatefromstring($data) : false;
    unset($data);
    if (!$src) return '';
    $scale = $max / max($w, $h);
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    $type = $info[2];
    $out = ($type === IMAGETYPE_JPEG) ? 'jpg' : (($type === IMAGETYPE_WEBP && function_exists('imagewebp')) ? 'webp' : 'png');
    if ($out === 'jpg') {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    } else {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $trel = preg_replace('#\.\w+$#', '', $rel) . '_t.' . $out;
    $tabs = ROOT . '/' . $trel;
    if ($out === 'jpg') imagejpeg($dst, $tabs, 85);
    elseif ($out === 'webp') imagewebp($dst, $tabs, 85);
    else imagepng($dst, $tabs, 6);
    imagedestroy($src); imagedestroy($dst);
    return is_file($tabs) ? $trel : '';
}

function ca_bundle() {
    foreach ([ini_get('curl.cainfo'), ini_get('openssl.cafile')] as $p) {
        if ($p && is_file($p)) return $p;
    }
    $c = [];
    $ini = php_ini_loaded_file();
    if ($ini) $c[] = dirname($ini) . '/extras/ssl/cacert.pem';
    if (PHP_BINARY) $c[] = dirname(PHP_BINARY) . '/curl-ca-bundle.crt';
    foreach ($c as $p) if (is_file($p)) return $p;
    return '';
}

/** 把網址下載到暫存檔。成功回傳暫存檔路徑，失敗回傳 null 並寫入 $err */
function fetch_url_to_tmp($url, &$err) {
    if (!function_exists('curl_init')) { $err = 'PHP 沒有啟用 curl 擴充，無法下載網址圖片'; return null; }
    $max = 40 * 1024 * 1024;
    $tmp = tempnam(sys_get_temp_dir(), 'trpg');
    $fp = fopen($tmp, 'wb');
    $ch = curl_init($url);
    $opt = [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36',
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) use ($max) { return $dlNow > $max ? 1 : 0; },
    ];
    $ca = ca_bundle();
    if ($ca !== '') $opt[CURLOPT_CAINFO] = $ca;
    if (stripos($url, 'pximg.net') !== false) $opt[CURLOPT_REFERER] = 'https://www.pixiv.net/';
    curl_setopt_array($ch, $opt);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    $msg = curl_error($ch);
    curl_close($ch);
    fclose($fp);
    if ($errno === 0 && $code >= 200 && $code < 300 && filesize($tmp) > 0) return $tmp;
    @unlink($tmp);
    if ($errno === 60 || $errno === 77) $err = 'SSL 憑證驗證失敗（PHP 找不到憑證檔）。請在 php.ini 設定 curl.cainfo，或改用上傳檔案';
    elseif ($errno === 6) $err = '找不到這個網站，請檢查網址';
    elseif ($errno === 28) $err = '連線逾時';
    elseif ($errno === 42) $err = '檔案超過 40MB 上限';
    elseif ($errno !== 0) $err = '下載失敗：' . $msg;
    else $err = '對方回應 HTTP ' . $code . '（連結可能已過期，或需要登入才能看）';
    return null;
}

function title_from_url($url) {
    $p = (string)parse_url($url, PHP_URL_PATH);
    $n = u_filename(urldecode($p));
    return $n !== '' ? $n : '未命名';
}

/** 取檔名（UTF-8 安全）。PHP 內建的 basename()／pathinfo() 會依系統語系處理，Windows 上遇到中文檔名可能變亂碼 */
function u_basename($p) {
    $p = str_replace('\\', '/', (string)$p);
    $i = strrpos($p, '/');
    return $i === false ? $p : substr($p, $i + 1);
}
function u_filename($p) {
    $b = u_basename($p);
    $i = strrpos($b, '.');
    return ($i === false || $i === 0) ? $b : substr($b, 0, $i);
}

/** 新增一筆圖片資料並貼上角色標籤，回傳新 id */
function add_image($rel, $thumb, $title, $kind, $source, array $chars, $orig = '') {
    if (!isset(KINDS[$kind])) $kind = 'art';
    $pdo = db();
    $pdo->prepare('INSERT INTO images (file, thumb, title, kind, source_url, orig_name) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$rel, $thumb, mb_substr($title, 0, 200), $kind, mb_substr($source, 0, 500), mb_substr(u_basename($orig), 0, 255)]);
    $id = (int)$pdo->lastInsertId();
    if ($chars) tag_images([$id], $chars, 'add');
    return $id;
}

/** 處理一個上傳檔案。回傳 [圖片id|null, 錯誤訊息|null] */
function ingest_upload($f, $kind, array $chars, $title = '', $mtimeMs = 0) {
    if (!isset($f['error']) || is_array($f['error'])) return [null, '上傳資料格式不正確'];
    if ($f['error'] === UPLOAD_ERR_NO_FILE) return [null, '沒有選擇檔案'];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        return [null, '檔案超過 PHP 的上傳上限（upload_max_filesize = ' . ini_get('upload_max_filesize') . '）'];
    }
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, '上傳失敗（錯誤碼 ' . (int)$f['error'] . '）'];
    last_ingest_dup(0);
    $same = find_dup_sha((string)@sha1_file($f['tmp_name']));   // 只是提醒：照常存進來，之後到「重複圖片」頁統一處理
    $r = store_image_file($f['tmp_name'], true, (string)$f['name']);
    if ($r['err']) return [null, $r['err']];
    $thumb = make_thumb($r['path']);
    if ($title === '') $title = u_filename((string)$f['name']);
    $id = add_image($r['path'], $thumb, $title, $kind, '', $chars, (string)$f['name']);
    fingerprint_image(['id' => $id, 'file' => $r['path'], 'thumb' => $thumb]);
    record_image_date($id, ROOT . '/' . $r['path'], (string)$f['name'], '', (int)$mtimeMs);
    last_ingest_dup($same);
    return [$id, null];
}

/** 處理一個圖片網址。$download 為 true 時下載存到本機，false 時只記錄外部連結 */
/** Dropbox 的分享連結（?dl=0）打開是預覽網頁，不是圖片本身：換成 raw=1 才能直接顯示或下載 */
function share_url_fix($url) {
    $p = parse_url($url);
    if (empty($p['host']) || !preg_match('/(^|\.)dropbox\.com$/i', $p['host'])) return $url;
    parse_str($p['query'] ?? '', $q);
    unset($q['dl']);
    $q['raw'] = '1';
    return $p['scheme'] . '://' . $p['host'] . ($p['path'] ?? '') . '?' . http_build_query($q) . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
}

function ingest_url($url, $download, $kind, array $chars, $title = '') {
    $url = share_url_fix(trim($url));
    if (!preg_match('#^https?://\S+$#i', $url)) return [null, '網址格式不正確（要以 http:// 或 https:// 開頭）'];
    if ($title === '') $title = title_from_url($url);
    last_ingest_dup(0);
    if (!$download) {
        $same = find_dup_url($url);
        $id = add_image($url, '', $title, $kind, $url, $chars);
        db()->prepare("UPDATE images SET sha1 = '', phash = '' WHERE id = ?")->execute([$id]);
        record_image_date($id, '', $title, $url, 0);
        last_ingest_dup($same);
        return [$id, null];
    }
    $err = '';
    $tmp = fetch_url_to_tmp($url, $err);
    if (!$tmp) return [null, $err];
    $same = find_dup_sha((string)@sha1_file($tmp));
    $r = store_image_file($tmp, false, title_from_url($url));
    if ($r['err']) { @unlink($tmp); return [null, $r['err'] === '這不是可辨識的圖片檔' ? '網址的內容不是圖片（可能是網頁或需要登入）' : $r['err']]; }
    $thumb = make_thumb($r['path']);
    $id = add_image($r['path'], $thumb, $title, $kind, $url, $chars, urldecode(u_basename((string)parse_url($url, PHP_URL_PATH))));
    fingerprint_image(['id' => $id, 'file' => $r['path'], 'thumb' => $thumb]);
    record_image_date($id, ROOT . '/' . $r['path'], $title, $url, 0);
    last_ingest_dup($same);
    return [$id, null];
}

/** mode: add（加上）、remove（移除）、set（取代為這些角色） */
function tag_images(array $imgIds, array $charIds, $mode) {
    $imgIds = ids($imgIds); $charIds = ids($charIds);
    if (!$imgIds) return;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($mode === 'set') {
            $d = $pdo->prepare('DELETE FROM image_characters WHERE image_id = ?');
            foreach ($imgIds as $i) $d->execute([$i]);
            $mode = 'add';
        }
        if ($mode === 'add') {
            $s = $pdo->prepare('INSERT IGNORE INTO image_characters (image_id, character_id) SELECT i.id, c.id FROM images i, characters c WHERE i.id = ? AND c.id = ?');
            foreach ($imgIds as $i) foreach ($charIds as $c) $s->execute([$i, $c]);
        } elseif ($mode === 'remove') {
            $s = $pdo->prepare('DELETE FROM image_characters WHERE image_id = ? AND character_id = ?');
            foreach ($imgIds as $i) foreach ($charIds as $c) $s->execute([$i, $c]);
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** 角色頁的小貼紙 */
function char_stickers($charId) {
    $st = db()->prepare('SELECT s.id, s.image_id, s.x, s.y, s.w, s.rot, s.z, s.movable, i.file, i.thumb, i.nsfw FROM character_stickers s JOIN images i ON i.id = s.image_id WHERE s.character_id = ? ORDER BY s.z, s.id');
    $st->execute([(int)$charId]);
    return $st->fetchAll();
}
/** 整批換掉某位角色的貼紙。$list 每筆：image_id、x、y、w、rot、movable（z 依清單順序） */
function save_char_stickers($charId, array $list) {
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM character_stickers WHERE character_id = ?')->execute([(int)$charId]);
    $ok = $pdo->prepare('SELECT 1 FROM images WHERE id = ?');
    $ins = $pdo->prepare('INSERT INTO character_stickers (character_id, image_id, x, y, w, rot, z, movable) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $n = 0;
    foreach (array_slice($list, 0, 60) as $z => $s) {
        $img = (int)($s['image_id'] ?? 0);
        $ok->execute([$img]); if (!$ok->fetchColumn()) continue;
        $ins->execute([(int)$charId, $img, max(-50, min(150, round((float)($s['x'] ?? 50), 3))), max(-500, min(100000, (int)($s['y'] ?? 0))),
            max(8, min(4000, (int)($s['w'] ?? 120))), ((int)($s['rot'] ?? 0) + 540) % 360 - 180, (int)$z, empty($s['movable']) ? 0 : 1]);
        $n++;
    }
    $pdo->commit();
    return $n;
}

function set_portrait($charId, $imageId) {
    if ((int)$imageId <= 0) {   // 0＝不使用立繪（圖片仍留在圖庫）
        db()->prepare('UPDATE characters SET portrait_id = NULL WHERE id = ?')->execute([(int)$charId]);
        return;
    }
    tag_images([(int)$imageId], [(int)$charId], 'add');
    db()->prepare('UPDATE characters SET portrait_id = ? WHERE id = ?')->execute([(int)$imageId, (int)$charId]);
}

/** 新增的是「立繪」類型時，把它設成還沒有立繪的角色的立繪 */
function auto_portrait($imageId, $kind, array $chars) {
    $chars = ids($chars);
    if ($kind !== 'portrait' || !$imageId || !$chars) return;
    db()->prepare('UPDATE characters SET portrait_id = ? WHERE portrait_id IS NULL AND id IN (' . implode(',', $chars) . ')')->execute([(int)$imageId]);
}

function delete_image_files($row) {
    foreach ([$row['file'], $row['thumb']] as $p) {
        if ($p !== '' && preg_match('#^uploads/\d{6}/[^/\\\\:*?"<>|]+\.(jpg|png|gif|webp|avif)$#u', $p)) {
            $abs = ROOT . '/' . $p;
            if (is_file($abs)) @unlink($abs);
        }
    }
}

function delete_images(array $imgIds) {
    $imgIds = ids($imgIds);
    if (!$imgIds) return 0;
    $pdo = db();
    $in = implode(',', $imgIds);
    $rows = $pdo->query('SELECT file, thumb FROM images WHERE id IN (' . $in . ')')->fetchAll();
    $pdo->exec('DELETE FROM images WHERE id IN (' . $in . ')');
    foreach ($rows as $r) delete_image_files($r);
    return count($rows);
}

/** 替每張圖附上角色清單（一次查詢） */
function attach_chars(array &$rows) {
    foreach ($rows as $k => $r) $rows[$k]['chars'] = [];
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $in = implode(',', array_keys($idx));
    $st = db()->query('SELECT ic.image_id, c.id, c.name FROM image_characters ic JOIN characters c ON c.id = ic.character_id WHERE ic.image_id IN (' . $in . ') ORDER BY c.sort_order, c.id');
    foreach ($st as $t) $rows[$idx[(int)$t['image_id']]]['chars'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

/** 篩選圖片：c = 角色 id 或 'none'（未標記），kind，q。回傳 [圖片列, 總數] */
/** 讀取網址上的角色篩選：c = 'none'、單一 id、或「1,2,3」；cm = all（預設，同時出現）/ any（任一）。回傳 ['none'|id 陣列, 模式] */
function parse_char_filter() {
    $raw = (string)($_GET['c'] ?? '');
    $c = $raw === 'none' ? 'none' : ids(explode(',', $raw));
    return [$c, (($_GET['cm'] ?? '') === 'any') ? 'any' : 'all'];
}
function char_filter_param($c) { return $c === 'none' ? 'none' : (is_array($c) ? implode(',', $c) : (string)$c); }

/** 類型篩選：用逗號分隔的多個類型，只留有效的 */
function kind_list($v) {
    $out = [];
    foreach (explode(',', (string)$v) as $k) { $k = trim($k); if (isset(KINDS[$k]) && !in_array($k, $out, true)) $out[] = $k; }
    return $out;
}
function kind_norm($v) { return trim((string)$v) === 'none' ? 'none' : implode(',', kind_list($v)); }
/** 類型的多選下拉（打勾）。送出時用一個隱藏欄位 kind=立繪,插圖 */
function kind_select($sel, $scope = '') {   // $scope：'admin'／'front'＝顯示「設為頁面預設」按鈕，存到各自的設定
    $none = $sel === 'none';
    $ks = kind_list($sel);
    $all = !$none && (!$ks || count($ks) === count(KINDS));   // 沒有篩選＝全部都打勾
    $lab = $none ? '未選類型' : ($all ? '全部類型' : implode('、', array_map(function ($k) { return KINDS[$k]; }, $ks)));
    $o = '<span class="kindsel" data-kindsel><details><summary>' . h($lab) . '</summary><div class="kindbox"><button type="button" class="link" data-kindall>' . ($all ? '取消全選' : '全選') . '</button>';
    foreach (KINDS as $k => $label) $o .= '<label class="check"><input type="checkbox" value="' . h($k) . '"' . ($all || in_array($k, $ks, true) ? ' checked' : '') . '> ' . h($label) . '</label>';
    $o .= '<button type="button" class="btn sm primary" data-kindgo>套用</button>' . ($scope !== '' ? '<button type="button" class="link" data-kinddef="' . h($scope) . '" title="以後打開這一頁，預設只顯示現在勾選的類型（前台、後台分開設定）">設為頁面預設</button><span class="dim" data-kindmsg></span>' : '') . '</div></details><input type="hidden" name="kind" value="' . h($none ? 'none' : ($all ? '' : implode(',', $ks))) . '"></span>';
    return $o;
}

function image_query(array $f, $page, $per) {
    $where = []; $args = [];
    if (!empty($f['ids'])) {
        $in = array_values(array_filter(array_map('intval', explode(',', (string)$f['ids']))));
        $where[] = $in ? 'i.id IN (' . implode(',', array_slice($in, 0, 2000)) . ')' : '0 = 1';
    }
    if (isset($f['c']) && $f['c'] === 'none') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM image_characters x WHERE x.image_id = i.id)';
    } elseif (!empty($f['c'])) {
        $cs = is_array($f['c']) ? ids($f['c']) : [(int)$f['c']];
        if (count($cs) > 1 && (($f['cm'] ?? 'all') === 'any')) {
            $where[] = 'EXISTS (SELECT 1 FROM image_characters x WHERE x.image_id = i.id AND x.character_id IN (' . implode(',', $cs) . '))';
        } else {   // 每位角色都要出現在這張圖
            foreach ($cs as $cid) {
                $where[] = 'EXISTS (SELECT 1 FROM image_characters x WHERE x.image_id = i.id AND x.character_id = ?)';
                $args[] = $cid;
            }
        }
    }
    if (!empty($f['pl'])) {
        $where[] = 'EXISTS (SELECT 1 FROM image_characters y JOIN character_players cp ON cp.character_id = y.character_id WHERE y.image_id = i.id AND cp.player_id = ?)';
        $args[] = (int)$f['pl'];
    }
    if (isset($f['sc']) && $f['sc'] === 'none') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM image_scenarios z WHERE z.image_id = i.id)';
    } elseif (!empty($f['sc'])) {
        $where[] = 'EXISTS (SELECT 1 FROM image_scenarios z WHERE z.image_id = i.id AND z.scenario_id = ?)';
        $args[] = (int)$f['sc'];
    }
    if (isset($f['au']) && $f['au'] === '-') {
        $where[] = "i.author = ''";
    } elseif (!empty($f['au'])) {
        $where[] = "CONCAT('、', i.author, '、') LIKE ?";   // 多位作者時，只要其中一位符合
        $args[] = '%、' . addcslashes((string)$f['au'], '%_\\') . '、%';
    }
    if (($f['nsfw'] ?? '') === 'only') $where[] = 'i.nsfw = 1';
    elseif (($f['nsfw'] ?? '') === 'hide') $where[] = 'i.nsfw = 0';
    $ks = kind_list($f['kind'] ?? '');
    if (($f['kind'] ?? '') === 'none') $where[] = '0 = 1';   // 類型全部取消勾選：不顯示任何圖片
    elseif ($ks) { $where[] = 'i.kind IN (' . implode(',', array_fill(0, count($ks), '?')) . ')'; foreach ($ks as $k) $args[] = $k; }
    if (isset($f['q']) && $f['q'] !== '') {
        // 搜尋標題、備註，也搜檔名（原始檔名和存在網站裡的檔名），所以打「.gif」就能找出所有 GIF
        $where[] = '(i.title LIKE ? OR i.note LIKE ? OR i.orig_name LIKE ? OR i.file LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        array_push($args, $like, $like, $like, $like);
    }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM images i' . $w);
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $off = max(0, ((int)$page - 1) * (int)$per);
    $st = $pdo->prepare('SELECT i.* FROM images i' . $w . ' ORDER BY i.id DESC LIMIT ' . (int)$per . ' OFFSET ' . (int)$off);
    $st->execute($args);
    $rows = $st->fetchAll();
    attach_chars($rows);
    attach_scenarios($rows);
    return [$rows, $total];
}

/**
 * 從文字（網址檔名、標題）找出提到的角色，回傳 [id 陣列, 名稱陣列]。
 * 比對角色名稱與別名（別名欄以空白分隔）；不分大小寫，少於 2 個字的名字太容易誤判，會略過；
 * 較長的名字優先，被長名字蓋掉的部分不會再被短名字重複比對。
 */
function detect_characters($text) {
    $text = mb_strtolower(rawurldecode((string)$text));
    if ($text === '') return [[], []];
    $cands = [];
    foreach (db()->query('SELECT id, name, name_sub FROM characters WHERE is_other = 0')->fetchAll() as $c) {
        $keys = array_merge([$c['name']], preg_split('/[\s、,，]+/u', (string)$c['name_sub'], -1, PREG_SPLIT_NO_EMPTY));
        foreach ($keys as $k) {
            $k = mb_strtolower(trim($k));
            if (mb_strlen($k) >= 2) $cands[] = [$k, (int)$c['id'], $c['name']];
        }
    }
    usort($cands, function ($a, $b) { return mb_strlen($b[0]) - mb_strlen($a[0]); });
    $ids = []; $names = [];
    foreach ($cands as $c) {
        if (mb_strpos($text, $c[0]) === false) continue;
        $text = str_replace($c[0], ' ', $text);
        if (!isset($ids[$c[1]])) { $ids[$c[1]] = true; $names[] = $c[2]; }
    }
    return [array_keys($ids), $names];
}

function img_url($row, $thumb = true) {
    return asset($thumb && $row['thumb'] !== '' ? $row['thumb'] : $row['file']);
}

/** 前台縮圖格（點開看大圖，資料放在 data-lb） */
function tile_html($im) {
    $data = [
        'id' => (int)$im['id'],
        'full' => img_url($im, false),
        'title' => $im['title'],
        'kind' => isset(KINDS[$im['kind']]) ? KINDS[$im['kind']] : '',
        'source' => $im['source_url'],
        'chars' => $im['chars'],
        'sc' => isset($im['sc']) ? $im['sc'] : [],
        'author' => (string)$im['author'],
        'nsfw' => (int)$im['nsfw'],
        'variant' => (string)($im['variant'] ?? ''),
    ];
    $var = (string)($im['variant'] ?? '');
    return '<a class="tile' . ($im['nsfw'] ? ' nsfw' : '') . '" href="' . h(img_url($im, false)) . '"' . ($var !== '' ? ' data-var="' . h($var) . '"' : '') . ' data-lb="' . h(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">'
        . '<img src="' . h(img_url($im)) . '" alt="' . h($im['title']) . '" loading="lazy"></a>';
}
