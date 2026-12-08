<?php
/**
 * 重複圖片偵測。
 *  - sha1：整個檔案的雜湊，一模一樣的檔案才會相同（新增時只提醒，不擋；統一在「重複圖片」頁處理）
 *  - phash：8×8 差異雜湊（dHash，64 位元），縮放、重新壓縮後的同一張圖仍然很接近（用來找「看起來一樣」的圖）
 */

/** 最近一次 ingest_* 的圖片，內容是否與圖庫裡既有的某張相同（回傳既有那張的 id，否則 0；只是提醒，圖片照常新增） */
function last_ingest_dup($set = null) {
    static $v = 0;
    if ($set !== null) $v = (int)$set;
    return $v;
}

function find_dup_sha($sha) {
    if ($sha === '' || $sha === false) return 0;
    $st = db()->prepare('SELECT id FROM images WHERE sha1 = ? ORDER BY id LIMIT 1');
    $st->execute([$sha]);
    return (int)$st->fetchColumn();
}

/** 外部連結的圖片：網址完全相同就算重複 */
function find_dup_url($url) {
    $st = db()->prepare('SELECT id FROM images WHERE file = ? OR source_url = ? ORDER BY id LIMIT 1');
    $st->execute([$url, $url]);
    return (int)$st->fetchColumn();
}

function is_local_rel($rel) {
    return (bool)preg_match('#^uploads/\d{6}/[^/\\\\:*?"<>|]+\.(jpg|png|gif|webp)$#u', (string)$rel);
}

/** 解碼一次，同時算出 64 位元差異雜湊（16 個十六進位字元）和 16×16 色塊簽章（比對第二道檢查用）。
 *  回傳 [phash, sig]；讀不到或沒有 GD 時是 ['', null]。sig 為 ['ar' => 長寬比, 'px' => [R,G,B,...]] */
function fp_compute($abs) {
    if (!function_exists('imagecreatefromstring') || !is_file($abs)) return ['', null];
    $info = @getimagesize($abs);
    if (!$info || $info[0] < 1 || $info[1] < 1) return ['', null];
    if (!gd_can_decode($info, $abs)) return ['', null];
    $data = @file_get_contents($abs);
    $src = $data ? @imagecreatefromstring($data) : false;
    unset($data);
    if (!$src) return ['', null];
    $sm = imagecreatetruecolor(9, 8);
    imagefill($sm, 0, 0, imagecolorallocate($sm, 255, 255, 255));   // 透明背景當白色，避免透明區域的雜訊
    imagecopyresampled($sm, $src, 0, 0, 0, 0, 9, 8, $info[0], $info[1]);
    $g = [];
    for ($y = 0; $y < 8; $y++) {
        for ($x = 0; $x < 9; $x++) {
            $c = imagecolorat($sm, $x, $y);
            $g[$y][$x] = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
        }
    }
    imagedestroy($sm);
    $hex = '';
    for ($y = 0; $y < 8; $y++) {
        $byte = 0;
        for ($x = 0; $x < 8; $x++) $byte = ($byte << 1) | ($g[$y][$x] > $g[$y][$x + 1] ? 1 : 0);
        $hex .= sprintf('%02x', $byte);
    }
    $sm = imagecreatetruecolor(16, 16);
    imagefill($sm, 0, 0, imagecolorallocate($sm, 255, 255, 255));
    imagecopyresampled($sm, $src, 0, 0, 0, 0, 16, 16, $info[0], $info[1]);
    $px = [];
    for ($y = 0; $y < 16; $y++) for ($x = 0; $x < 16; $x++) { $c = imagecolorat($sm, $x, $y); $px[] = ($c >> 16) & 255; $px[] = ($c >> 8) & 255; $px[] = $c & 255; }
    imagedestroy($sm); imagedestroy($src);
    return [$hex, ['ar' => $info[0] / $info[1], 'px' => $px]];
}

function dhash_file($abs) { return fp_compute($abs)[0]; }

/** 簽章存進資料庫的格式：「長寬比|base64 的 768 位元組」。'-' 代表讀不到、不用再試 */
function sig_encode($sig) {
    return $sig ? sprintf('%.5f', $sig['ar']) . '|' . base64_encode(pack('C*', ...$sig['px'])) : '-';
}
function sig_decode($str) {
    if (!is_string($str) || $str === '' || $str === '-' || strpos($str, '|') === false) return null;
    list($ar, $b) = explode('|', $str, 2);
    $raw = base64_decode($b, true);
    if ($raw === false || strlen($raw) !== 768) return null;
    return ['ar' => (float)$ar, 'px' => array_values(unpack('C*', $raw))];
}

/** 算出某張圖的 sha1 與 phash 並存進資料庫。外部連結或讀不到的圖存成空字串（代表「已處理過，沒有指紋」） */
function fingerprint_image(array $row) {
    $sha = ''; $ph = ''; $sig = null;
    if (is_local_rel($row['file'])) {
        $abs = ROOT . '/' . $row['file'];
        $sha = is_file($abs) ? (string)@sha1_file($abs) : '';
        $src = (is_local_rel($row['thumb']) && is_file(ROOT . '/' . $row['thumb'])) ? ROOT . '/' . $row['thumb'] : $abs;   // 有縮圖就用縮圖算，比較快也比較省記憶體
        list($ph, $sig) = fp_compute($src);
    }
    db()->prepare('UPDATE images SET sha1 = ?, phash = ?, sig = ? WHERE id = ?')->execute([$sha, $ph, sig_encode($sig), (int)$row['id']]);
}

/** 補算尚未有指紋的圖片，一次最多 $n 張。回傳 [這次處理數, 剩餘數] */
function fingerprint_batch($n) {
    $pdo = db();
    $rows = $pdo->query('SELECT id, file, thumb FROM images WHERE sha1 IS NULL ORDER BY id LIMIT ' . (int)$n)->fetchAll();
    foreach ($rows as $r) fingerprint_image($r);
    $left = (int)$pdo->query('SELECT COUNT(*) FROM images WHERE sha1 IS NULL')->fetchColumn();
    return [count($rows), $left];
}

function hamming_hex($a, $b) {
    static $pc = null;
    if ($pc === null) {
        $pc = [];
        for ($i = 0; $i < 256; $i++) { $c = 0; for ($v = $i; $v; $v >>= 1) $c += $v & 1; $pc[$i] = $c; }
    }
    $d = 0;
    for ($i = 0; $i < 16; $i += 2) $d += $pc[hexdec(substr($a, $i, 2)) ^ hexdec(substr($b, $i, 2))];
    return $d;
}

/**
 * 找出重複圖片的群組。$thr：phash 的最大差異位元數（0＝只找檔案完全相同的）。
 * 回傳 [ [id, id, ...], ... ]，每組至少兩張；使用者按過「不是重複」的配對不會再出現。
 */
function find_dup_groups($thr, $madMax = 0) {
    @set_time_limit(180);
    $pdo = db();
    $rows = $pdo->query("SELECT id, sha1, phash, file, thumb, sig FROM images WHERE sha1 IS NOT NULL AND (sha1 <> '' OR phash <> '') ORDER BY id")->fetchAll();
    $ignore = [];
    foreach ($pdo->query('SELECT a, b FROM dup_ignore') as $t) $ignore[$t['a'] . '-' . $t['b']] = true;
    // 不用「A 像 B、B 像 C 就全併成一組」的連鎖法（會把不相干的圖一路串起來）：
    // 每張圖只跟各組的第一張（代表）比，夠像才加入，所以組內每張都直接像代表圖
    $cluster = [];    // 代表圖 id => [成員 id...]
    $reps = [];       // 代表圖資料
    $repH = [];       // 代表圖的指紋，拆成前後各 32 位元的整數（比對時不用再解析文字）
    $shaOf = [];      // sha1 => 代表圖 id（檔案完全相同一定同組）
    // 16 位元的「1 的個數」查表：兩個指紋 XOR 後查 4 次表就知道差幾個位元
    static $pc = null;
    if ($pc === null) { $pc = [0]; for ($i = 1; $i < 65536; $i++) $pc[$i] = $pc[$i >> 1] + ($i & 1); }
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $to = 0;
        $hasPh = strlen((string)$r['phash']) === 16;
        if ($hasPh) { $hi = hexdec(substr($r['phash'], 0, 8)); $lo = hexdec(substr($r['phash'], 8, 8)); }
        if ($r['sha1'] !== '' && isset($shaOf[$r['sha1']])) $to = $shaOf[$r['sha1']];
        elseif ($thr > 0 && $hasPh) {
            $best = 99;
            foreach ($repH as $rid => $h) {
                $x = $hi ^ $h[0]; $y = $lo ^ $h[1];
                $d = $pc[$x >> 16] + $pc[$x & 0xFFFF] + $pc[$y >> 16] + $pc[$y & 0xFFFF];
                if ($d > $thr || $d >= $best) continue;
                if (isset($ignore[$rid . '-' . $id])) continue;
                if (!dup_look_alike($reps[$rid], $r, $madMax)) continue;
                $best = $d; $to = $rid;
            }
        }
        if ($to) { $cluster[$to][] = $id; if ($r['sha1'] !== '' && !isset($shaOf[$r['sha1']])) $shaOf[$r['sha1']] = $to; }
        else {
            $cluster[$id] = [$id]; $reps[$id] = $r;
            if ($hasPh) $repH[$id] = [$hi, $lo];
            if ($r['sha1'] !== '') $shaOf[$r['sha1']] = $id;
        }
    }
    $out = [];
    foreach ($cluster as $g) if (count($g) > 1) { sort($g); $out[] = $g; }
    usort($out, function ($a, $b) { return count($b) - count($a) ?: $a[0] - $b[0]; });
    return $out;
}

/** 縮小成 16×16 的色塊與長寬比，比對時當第二道檢查（64 位元指紋只看明暗構圖，容易把構圖相近的不同圖當成一樣） */
function dup_sig($row) {
    static $cache = [];
    $id = (int)$row['id'];
    if (array_key_exists($id, $cache)) return $cache[$id];
    $stored = $row['sig'] ?? null;
    if (is_string($stored) && $stored !== '') return $cache[$id] = sig_decode($stored);   // 已存過：不用再解碼圖片   // 已存過：不用再解碼圖片
    // 舊圖片還沒有簽章：算一次存起來，之後就不用再算（優先用縮圖）
    $rel = (is_local_rel($row['thumb'] ?? '') && is_file(ROOT . '/' . $row['thumb'])) ? $row['thumb'] : $row['file'];
    $sig = is_local_rel($rel) ? fp_compute(ROOT . '/' . $rel)[1] : null;
    try { db()->prepare('UPDATE images SET sig = ? WHERE id = ?')->execute([sig_encode($sig), $id]); } catch (Exception $e) { /* 存不進去就下次再算 */ }
    return $cache[$id] = $sig;
}

/** 第二道檢查：長寬比要接近（差 8% 以內），且 16×16 色塊的平均色差不超過 $madMax。讀不到圖時放行（只看指紋） */
function dup_look_alike($a, $b, $madMax) {
    if ($madMax <= 0) return true;
    $sa = dup_sig($a); $sb = dup_sig($b);
    if (!$sa || !$sb) return true;
    if (abs($sa['ar'] - $sb['ar']) / max($sa['ar'], $sb['ar']) > 0.08) return false;
    $sum = 0;
    for ($i = 0, $n = count($sa['px']); $i < $n; $i++) $sum += abs($sa['px'][$i] - $sb['px'][$i]);
    return $sum / $n <= $madMax;
}

/** 合併：把 $others 的標籤（角色、劇本、作者、NSFW）併進 $keep、立繪改指向 $keep，然後刪除 $others。回傳刪除張數 */
function merge_images($keep, array $others) {
    $keep = (int)$keep;
    $others = array_values(array_diff(ids($others), [$keep]));
    if (!$keep || !$others) return 0;
    $pdo = db();
    $in = implode(',', $others);
    $pdo->beginTransaction();
    try {
        $pdo->exec('INSERT IGNORE INTO image_characters (image_id, character_id) SELECT ' . $keep . ', character_id FROM image_characters WHERE image_id IN (' . $in . ')');
        $pdo->exec('INSERT IGNORE INTO image_scenarios (image_id, scenario_id) SELECT ' . $keep . ', scenario_id FROM image_scenarios WHERE image_id IN (' . $in . ')');
        $pdo->exec('UPDATE characters SET portrait_id = ' . $keep . ' WHERE portrait_id IN (' . $in . ')');
        $a = $pdo->query("SELECT author FROM images WHERE id IN ($in) AND author <> '' ORDER BY id LIMIT 1")->fetchColumn();
        $nsfw = (int)$pdo->query("SELECT MAX(nsfw) FROM images WHERE id IN ($in)")->fetchColumn();
        $pdo->prepare("UPDATE images SET author = IF(author = '', ?, author), nsfw = GREATEST(nsfw, ?) WHERE id = ?")->execute([(string)$a, $nsfw, $keep]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return delete_images($others);
}

/** 標記這一組不是重複：之後不再把這些圖兩兩配成重複 */
function ignore_dup_group(array $imgIds) {
    $imgIds = ids($imgIds);
    sort($imgIds);
    $st = db()->prepare('INSERT IGNORE INTO dup_ignore (a, b) VALUES (?, ?)');
    for ($i = 0; $i < count($imgIds); $i++) for ($j = $i + 1; $j < count($imgIds); $j++) $st->execute([$imgIds[$i], $imgIds[$j]]);
}

/** 「不是重複」的配對，依連在一起的圖分成組（只保留還存在的圖，至少兩張才算一組） */
function ignored_dup_groups() {
    $pdo = db();
    $exist = array_flip(array_map('intval', $pdo->query('SELECT id FROM images')->fetchAll(PDO::FETCH_COLUMN)));
    $parent = [];
    $find = function ($x) use (&$parent, &$find) { while ($parent[$x] !== $x) { $parent[$x] = $parent[$parent[$x]]; $x = $parent[$x]; } return $x; };
    foreach ($pdo->query('SELECT a, b FROM dup_ignore') as $t) {
        $a = (int)$t['a']; $b = (int)$t['b'];
        if (!isset($exist[$a]) || !isset($exist[$b])) continue;
        if (!isset($parent[$a])) $parent[$a] = $a;
        if (!isset($parent[$b])) $parent[$b] = $b;
        $ra = $find($a); $rb = $find($b);
        if ($ra !== $rb) $parent[$ra] = $rb;
    }
    $groups = [];
    foreach ($parent as $id => $_) $groups[$find($id)][] = $id;
    $out = [];
    foreach ($groups as $g) if (count($g) > 1) { sort($g); $out[] = $g; }
    usort($out, function ($a, $b) { return $b[0] <=> $a[0]; });   // 最近標示的在前
    return $out;
}

/** 取消「不是重複」：刪掉這幾張之間的所有配對，它們之後又會出現在待檢查清單 */
function unignore_dup_group(array $imgIds) {
    $imgIds = ids($imgIds);
    if (count($imgIds) < 2) return 0;
    $in = implode(',', $imgIds);
    return db()->exec("DELETE FROM dup_ignore WHERE a IN ($in) AND b IN ($in)");
}
