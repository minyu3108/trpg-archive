<?php
/**
 * 合併匯入：把「匯出 → 整理成資料夾」做出來的 zip 當成新資料加進網站，不會刪除或覆蓋現有內容。
 * - 圖片：照 images.csv 還原標題、類型、角色、劇本、作者、NSFW、建立日期；網站上已經有的同一張圖（內容指紋相同）就略過
 * - 角色：用名字對應現有角色；找不到的可以選擇新增（新增時套用 characters.csv 裡的別名、PL、角色卡連結、備註）
 * - 故事：照 stories.csv 與 stories/ 裡的全文新增；同標題同日期的已經有了就略過
 * zip 被手動改過、沒有 images.csv 時，改用資料夾名稱當角色、子資料夾當類型。
 */
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require __DIR__ . '/../inc/storezip.php';
require_admin();

$pdo = db();
$bdir = ROOT . '/backups';
$err = '';
$plan = null;

function mg_size($b) { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'; }
function mg_folder_list($dir) {
    $out = [];
    foreach ((array)@glob($dir . '/*.zip') as $f) if (is_file($f)) $out[basename($f)] = [filemtime($f), filesize($f)];
    uasort($out, function ($a, $b) { return $b[0] <=> $a[0]; });
    return $out;
}
function mg_clear() {
    if (!empty($_SESSION['merge']['tmp']) && is_file($_SESSION['merge']['path'])) @unlink($_SESSION['merge']['path']);
    unset($_SESSION['merge']);
}
function mg_open($path) {
    $z = class_exists('ZipArchive') ? new ZipArchive() : new MiniZip();
    return $z->open($path) === true ? $z : null;
}
/** 讀 CSV（會去掉開頭的 BOM；欄位裡可以有換行）→ 以第一列為欄名的陣列 */
function mg_csv($text) {
    if ($text === false || $text === null) return null;
    $text = preg_replace('/^\xEF\xBB\xBF/', '', (string)$text);
    $fh = fopen('php://temp', 'w+'); fwrite($fh, $text); rewind($fh);
    $head = fgetcsv($fh, 0, ',', '"', '');
    if (!$head) { fclose($fh); return []; }
    $out = [];
    while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        if ($r === [null]) continue;
        $row = [];
        foreach ($head as $i => $h) $row[trim((string)$h)] = isset($r[$i]) ? (string)$r[$i] : '';
        $out[] = $row;
    }
    fclose($fh);
    return $out;
}
function mg_names($s) {
    $out = [];
    foreach (preg_split('/[、,，]/u', (string)$s) as $n) { $n = trim($n); if ($n !== '') $out[] = $n; }
    return $out;
}
function mg_key($name) { return mb_strtolower(trim((string)$name)); }

/** 檢查 zip，做出「會匯入什麼」的計畫 */
function mg_plan($z) {
    $kindOf = array_flip(KINDS);
    $files = [];
    for ($i = 0; $i < $z->numFiles; $i++) { $n = (string)$z->getNameIndex($i); if ($n !== '' && substr($n, -1) !== '/') $files[$n] = true; }
    if (isset($files['backup.json'])) return [null, '這是「完整備份」的檔案。要整份還原請用「匯入（回檔）」；這裡只接受「整理成資料夾」匯出的 zip'];
    $imgCsv = mg_csv($z->getFromName('images.csv'));
    $chCsv = mg_csv($z->getFromName('characters.csv'));
    $stCsv = mg_csv($z->getFromName('stories.csv'));

    // 圖片清單
    $imgs = []; $byKey = [];
    if ($imgCsv !== null) {
        foreach ($imgCsv as $r) {
            $p = $r['壓縮檔內路徑'] ?? '';
            if ($p === '' || !isset($files[$p])) continue;   // 外部連結、檔案遺失的那幾列沒有檔案
            $k = ($r['圖片編號'] ?? '') !== '' ? 'id' . $r['圖片編號'] : 'p' . $p;   // 同一張圖放在好幾個角色資料夾：只匯入一次
            if (isset($byKey[$k])) continue;
            $byKey[$k] = count($imgs);
            $imgs[] = ['path' => $p, 'title' => (string)($r['標題'] ?? ''), 'kind' => $kindOf[$r['類型'] ?? ''] ?? 'art',
                'chars' => mg_names($r['角色'] ?? ''), 'scs' => mg_names($r['劇本'] ?? ''), 'author' => (string)($r['作者'] ?? ''),
                'nsfw' => ($r['NSFW'] ?? '') === '是' ? 1 : 0, 'created' => (string)($r['建立日期'] ?? '')];
        }
    } else {
        // 沒有 images.csv：images/角色/[類型/]檔名
        foreach (array_keys($files) as $p) {
            if (!preg_match('#^images/([^/]+)/(?:([^/]+)/)?([^/]+)$#u', $p, $m)) continue;
            if (!in_array(strtolower(pathinfo($m[3], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) continue;
            $imgs[] = ['path' => $p, 'title' => pathinfo($m[3], PATHINFO_FILENAME), 'kind' => $kindOf[$m[2]] ?? 'art',
                'chars' => $m[1] === '未標記角色' ? [] : [$m[1]], 'scs' => [], 'author' => '', 'nsfw' => 0, 'created' => ''];
        }
    }
    // 內容指紋：網站上已經有的、zip 裡重複放的，都只算一次
    $seen = []; $dup = 0; $dupZip = 0; $bytes = 0;
    foreach ($imgs as $i => $im) {
        $data = $z->getFromName($im['path']);
        if ($data === false) { $imgs[$i]['skip'] = 'gone'; continue; }
        $sha = sha1($data); $bytes += strlen($data); unset($data);
        if (isset($seen[$sha])) {   // 沒有 csv 時，同一張圖會在每位角色的資料夾各一份：合併成一張、角色都標上
            $j = $seen[$sha]; $imgs[$j]['chars'] = array_values(array_unique(array_merge($imgs[$j]['chars'], $im['chars'])));
            $imgs[$i]['skip'] = 'zipdup'; $dupZip++; continue;
        }
        $seen[$sha] = $i; $imgs[$i]['sha'] = $sha;
        if (find_dup_sha($sha)) { $imgs[$i]['skip'] = 'exists'; $dup++; }
    }
    // 角色：名字對應
    $have = [];
    foreach (db()->query('SELECT id, name FROM characters') as $c) { $k = mg_key($c['name']); if (!isset($have[$k])) $have[$k] = (int)$c['id']; }
    $chInfo = [];
    foreach ((array)$chCsv as $r) { $n = trim((string)($r['名稱'] ?? '')); if ($n !== '') $chInfo[mg_key($n)] = $r; }
    $need = [];
    foreach ($imgs as $im) if (empty($im['skip'])) foreach ($im['chars'] as $n) $need[mg_key($n)] = $n;
    foreach ($chInfo as $k => $r) $need[$k] = trim($r['名稱']);
    // 故事
    $stories = [];
    if ($stCsv) {
        $txt = [];
        foreach (array_keys($files) as $p) if (preg_match('#^stories/.*_(\d+)\.txt$#u', $p, $m)) $txt[$m[1]] = $p;
        $ex = db()->prepare('SELECT 1 FROM stories WHERE title = ? AND COALESCE(written_at, DATE(created_at)) = ? LIMIT 1');
        foreach ($stCsv as $r) {
            $t = trim((string)($r['標題'] ?? '')); if ($t === '') continue;
            $d = (string)($r['日期'] ?? '');
            $ex->execute([$t, $d]);
            $chs = mg_names($r['角色'] ?? '');
            $s = ['title' => $t, 'date' => $d, 'url' => (string)($r['外部連結'] ?? ''), 'summary' => (string)($r['簡介'] ?? ''), 'chars' => $chs,
                  'txt' => $txt[$r['編號'] ?? ''] ?? '', 'exists' => (bool)$ex->fetchColumn()];
            if (!$s['exists']) foreach ($chs as $n) $need[mg_key($n)] = $n;
            $stories[] = $s;
        }
    }
    $match = []; $new = [];
    foreach ($need as $k => $n) { if (isset($have[$k])) $match[$n] = $have[$k]; else $new[] = $n; }
    sort($new);
    $nImg = 0; foreach ($imgs as $im) if (empty($im['skip'])) $nImg++;
    return [['imgs' => $imgs, 'stories' => $stories, 'match' => $match, 'new' => $new, 'chInfo' => $chInfo,
             'nImg' => $nImg, 'dup' => $dup, 'dupZip' => $dupZip, 'bytes' => $bytes, 'csv' => $imgCsv !== null], null];
}

/** 故事全文：匯出的文字檔前面有標題、日期、角色、連結、簡介，去掉後剩下的才是內文 */
function mg_story_body($txt, $summary) {
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", (string)$txt));
    $lines = explode("\n", $txt);
    $i = 1;   // 第一行是標題
    while ($i < count($lines) && preg_match('/^(日期|角色|連結)：/u', $lines[$i])) $i++;
    if ($i < count($lines) && trim($lines[$i]) === '') $i++;
    if (trim($summary) !== '') { $i += count(explode("\n", str_replace(["\r\n", "\r"], "\n", $summary))); if ($i < count($lines) && trim($lines[$i]) === '') $i++; }
    $body = trim(implode("\n", array_slice($lines, $i)));
    if ($body === '') return '';
    $html = '';
    foreach (preg_split('/\n{2,}/', $body) as $p) $html .= '<p>' . nl2br(h(trim($p))) . '</p>';
    return $html;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } else {
        $step = (string)($_POST['step'] ?? '');
        @set_time_limit(0);
        if ($step === 'check') {
            mg_clear();
            $path = ''; $tmp = false; $name = '';
            if (($_POST['src'] ?? '') === 'folder') {
                $pick = basename((string)($_POST['pick'] ?? ''));
                if ($pick === '' || !is_file($bdir . '/' . $pick) || strtolower(pathinfo($pick, PATHINFO_EXTENSION)) !== 'zip') $err = '找不到你選的檔案';
                else { $path = $bdir . '/' . $pick; $name = $pick; }
            } else {
                $f = $_FILES['zip'] ?? null;
                if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $err = '請先選擇 zip 檔';
                elseif ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) $err = '檔案超過上傳上限（' . ini_get('upload_max_filesize') . '）。請把 zip 放進網站的 backups 資料夾，再從下面的清單選';
                elseif ($f['error'] !== UPLOAD_ERR_OK) $err = '上傳失敗（錯誤碼 ' . (int)$f['error'] . '）';
                else {
                    $path = tempnam(sys_get_temp_dir(), 'trpgm');
                    if (!move_uploaded_file($f['tmp_name'], $path)) { $err = '無法儲存上傳的檔案'; $path = ''; }
                    else { $tmp = true; $name = (string)$f['name']; }
                }
            }
            if ($path !== '') {
                $z = mg_open($path);
                if (!$z) { $err = '打不開這個檔案，它可能不是 zip 或已損毀'; if ($tmp) @unlink($path); }
                else {
                    list($p, $e) = mg_plan($z); $z->close();
                    if ($e) { $err = $e; if ($tmp) @unlink($path); }
                    elseif (!$p['nImg'] && !array_filter($p['stories'], function ($s) { return !$s['exists']; }) && !$p['new']) { $err = '這個 zip 裡沒有新的東西可以加（圖片和故事網站上都已經有了）'; if ($tmp) @unlink($path); }
                    else { $_SESSION['merge'] = ['path' => $path, 'tmp' => $tmp, 'name' => $name, 'plan' => $p]; $plan = $p; }
                }
            }
        } elseif ($step === 'do') {
            $m = $_SESSION['merge'] ?? null;
            if (!$m || !is_file($m['path'])) { $err = 'zip 檔已經不在了，請重新選擇'; }
            else {
                $p = $m['plan']; $z = mg_open($m['path']);
                if (!$z) { $err = '打不開這個檔案'; }
                else {
                    $makeNew = !empty($_POST['make_new']); $doStories = !empty($_POST['stories']);
                    $ids = [];
                    foreach ($p['match'] as $n => $id) $ids[mg_key($n)] = (int)$id;
                    $nChar = 0;
                    if ($makeNew) foreach ($p['new'] as $n) {
                        $r = $p['chInfo'][mg_key($n)] ?? [];
                        list($cid, $e) = save_character(0, ['name' => $n, 'name_sub' => $r['別名'] ?? '', 'sheet_url' => preg_match('#^https?://\S+$#i', $r['角色卡連結'] ?? '') ? $r['角色卡連結'] : '', 'note' => $r['備註'] ?? '', 'pl' => $r['PL'] ?? '']);
                        if ($cid) { $ids[mg_key($n)] = $cid; $nChar++; }
                    }
                    $nImg = 0; $fail = 0;
                    $meta = $pdo->prepare('UPDATE images SET author = ?, nsfw = ? WHERE id = ?');
                    $cre = $pdo->prepare('UPDATE images SET created_at = ? WHERE id = ?');
                    foreach ($p['imgs'] as $im) {
                        if (!empty($im['skip'])) continue;
                        $data = $z->getFromName($im['path']);
                        if ($data === false) { $fail++; continue; }
                        $tmpf = tempnam(sys_get_temp_dir(), 'trpgi'); file_put_contents($tmpf, $data); unset($data);
                        $base = basename($im['path']);
                        $r = store_image_file($tmpf, false, $base);
                        if ($r['err']) { @unlink($tmpf); $fail++; continue; }
                        $chars = [];
                        foreach ($im['chars'] as $n) if (isset($ids[mg_key($n)])) $chars[] = $ids[mg_key($n)];
                        $thumb = make_thumb($r['path']);
                        $id = add_image($r['path'], $thumb, $im['title'] !== '' ? $im['title'] : pathinfo($base, PATHINFO_FILENAME), $im['kind'], '', $chars, $base);
                        $meta->execute([author_norm($im['author']), (int)$im['nsfw'], $id]);
                        if (preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', $im['created'])) $cre->execute([$im['created'], $id]);
                        if ($im['scs']) tag_scenarios([$id], $im['scs'], 'add');
                        fingerprint_image(['id' => $id, 'file' => $r['path'], 'thumb' => $thumb]);
                        auto_portrait($id, $im['kind'], $chars);
                        $nImg++;
                    }
                    $nSt = 0;
                    if ($doStories) foreach ($p['stories'] as $s) {
                        if ($s['exists']) continue;
                        $chars = [];
                        foreach ($s['chars'] as $n) if (isset($ids[mg_key($n)])) $chars[] = $ids[mg_key($n)];
                        $body = $s['txt'] !== '' ? mg_story_body($z->getFromName($s['txt']), $s['summary']) : '';
                        list($sid, $e) = save_story(0, ['title' => $s['title'], 'url' => preg_match('#^https?://\S+$#i', $s['url']) ? $s['url'] : '', 'summary' => $s['summary'], 'body' => $body, 'written_at' => $s['date'], 'chars' => $chars]);
                        if ($sid) $nSt++;
                    }
                    $z->close(); mg_clear();
                    cleanup_scenarios();
                    flash('合併完成：新增 ' . $nImg . ' 張圖片' . ($nChar ? '、' . $nChar . ' 位角色' : '') . ($nSt ? '、' . $nSt . ' 則故事' : '') . ($fail ? '（' . $fail . ' 張讀取失敗，已略過）' : '') . '。');
                    redirect(url('admin/merge.php'));
                }
            }
        } elseif ($step === 'cancel') {
            mg_clear();
            redirect(url('admin/merge.php'));
        }
    }
}
if ($plan === null && $err === '') mg_clear();

page_head('合併匯入', ['admin' => true, 'active' => 'dash']);
?>
<?= backup_tabs('merge') ?>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>

<?php if ($plan): $nSt = count(array_filter($plan['stories'], function ($s) { return !$s['exists']; })); $nStOld = count($plan['stories']) - $nSt; ?>
<h2>確認要加入的內容 <small><?= h($_SESSION['merge']['name']) ?></small></h2>
<?php if (!$plan['csv']): ?><p class="flash err">這個 zip 沒有 images.csv，改用資料夾名稱當角色、子資料夾當類型；標題用檔名，劇本、作者、NSFW 沒辦法還原。</p><?php endif; ?>
<form method="post" class="form wide">
  <?= csrf_field() ?><input type="hidden" name="step" value="do">
  <div class="panel mg-sum">
    <div><b><?= $plan['nImg'] ?></b> 張新圖片 <span class="dim">（約 <?= h(mg_size($plan['bytes'])) ?>）</span></div>
    <?php if ($plan['dup']): ?><div class="dim">略過 <?= $plan['dup'] ?> 張：網站上已經有同一張圖</div><?php endif; ?>
    <?php if ($plan['dupZip']): ?><div class="dim">略過 <?= $plan['dupZip'] ?> 張：zip 裡重複放的同一張圖（角色標籤已合併）</div><?php endif; ?>
    <?php if ($plan['stories']): ?><div><b><?= $nSt ?></b> 則新故事<?php if ($nStOld): ?> <span class="dim">（<?= $nStOld ?> 則同標題同日期的已經有了，會略過）</span><?php endif; ?></div><?php endif; ?>
  </div>

  <fieldset>
    <legend>角色</legend>
    <?php if ($plan['match']): ?><div><span class="dim">對應到現有角色（<?= count($plan['match']) ?>）：</span><?= h(implode('、', array_keys($plan['match']))) ?></div><?php endif; ?>
    <?php if ($plan['new']): ?>
      <div><span class="dim">網站上沒有的角色（<?= count($plan['new']) ?>）：</span><b><?= h(implode('、', $plan['new'])) ?></b></div>
      <label class="check"><input type="checkbox" name="make_new" value="1" checked> 新增這些角色<span class="dim">（不勾的話，圖片和故事就不標這幾位）</span></label>
    <?php else: ?><div class="dim">所有角色都對應得到，不會新增角色。</div><?php endif; ?>
    <p class="dim">角色是用名字對應的：名字一樣就算同一位。如果有同名但其實不同人的角色，請先取消，到原網站或這裡改名後再匯入。</p>
  </fieldset>
  <?php if ($nSt): ?><label class="check"><input type="checkbox" name="stories" value="1" checked> 加入故事</label><?php endif; ?>

  <div class="actions">
    <button class="btn primary" onclick="this.textContent='加入中，請稍候…';this.form.submit();this.disabled=true;return false;">加入網站</button>
    <button class="btn" form="mgCancel">取消</button>
  </div>
</form>
<form method="post" id="mgCancel"><?= csrf_field() ?><input type="hidden" name="step" value="cancel"></form>

<?php else: $list = mg_folder_list($bdir); ?>
<p class="dim">把「匯出 → 整理成資料夾」做的 zip 加進這個網站。只會<b>新增</b>，不會刪除或改動現有的東西；網站上已經有的圖片和故事會自動略過。加入前會先列出內容讓你確認。</p>
<form method="post" enctype="multipart/form-data" class="form wide">
  <?= csrf_field() ?><input type="hidden" name="step" value="check">
  <label class="check"><input type="radio" name="src" value="upload" checked> 上傳 zip <span class="dim">（上限 <?= h(ini_get('upload_max_filesize')) ?>）</span></label>
  <input type="file" name="zip" accept=".zip">
  <label class="check"><input type="radio" name="src" value="folder" <?= $list ? '' : 'disabled' ?>> 從網站的 backups 資料夾選 <span class="dim">（檔案很大時，先把 zip 複製進去）</span></label>
  <?php if ($list): ?>
  <select name="pick"><?php foreach ($list as $n => $info): ?><option value="<?= h($n) ?>"><?= h($n) ?>（<?= h(mg_size($info[1])) ?>，<?= h(date('Y-m-d H:i', $info[0])) ?>）</option><?php endforeach; ?></select>
  <?php endif; ?>
  <div class="actions"><button class="btn primary" onclick="this.textContent='檢查中…';this.form.submit();this.disabled=true;return false;">檢查內容</button></div>
</form>
<script>
(function () {
  var f = document.querySelector('input[name=zip]'), p = document.querySelector('select[name=pick]');
  if (f) f.addEventListener('change', function () { document.querySelector('input[name=src][value=upload]').checked = true; });
  if (p) p.addEventListener('change', function () { document.querySelector('input[name=src][value=folder]').checked = true; });
})();
</script>
<?php endif; ?>
<style>
  .mg-sum { display: flex; flex-direction: column; gap: 4px; margin: 0 0 12px; }
  .mg-sum b { font-size: 1.15rem; }
</style>
<?php page_foot(); ?>
