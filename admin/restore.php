<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/storezip.php';
require __DIR__ . '/../inc/backup.php';
require_admin();

$pdo = db();
$bdir = ROOT . '/backups';
$err = '';
$sum = null;      // 檢查通過後的備份摘要
$srcName = '';

function fmt_size($b) { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'; }
/** backups 資料夾裡的 .zip（新到舊） */
function backup_folder_list($dir) {
    $out = [];
    foreach ((array)@glob($dir . '/*.zip') as $f) if (is_file($f)) $out[basename($f)] = [filemtime($f), filesize($f)];
    uasort($out, function ($a, $b) { return $b[0] <=> $a[0]; });
    return $out;
}
function clear_restore_tmp() {
    if (!empty($_SESSION['restore']['tmp']) && is_file($_SESSION['restore']['path'])) @unlink($_SESSION['restore']['path']);
    unset($_SESSION['restore']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } else {
        $step = (string)($_POST['step'] ?? '');
        @set_time_limit(0);
        if ($step === 'check') {
            clear_restore_tmp();
            $path = ''; $tmp = false;
            if (($_POST['src'] ?? '') === 'folder') {
                $pick = basename((string)($_POST['pick'] ?? ''));
                if ($pick === '' || !is_file($bdir . '/' . $pick) || strtolower(pathinfo($pick, PATHINFO_EXTENSION)) !== 'zip') $err = '找不到你選的檔案';
                else { $path = $bdir . '/' . $pick; $srcName = $pick; }
            } else {
                $f = $_FILES['zip'] ?? null;
                if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $err = '請先選擇備份檔（.zip）';
                elseif ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) $err = '檔案超過 PHP 的上傳上限（upload_max_filesize = ' . ini_get('upload_max_filesize') . '）。請改把檔案放進網站的 backups 資料夾，再從下面的清單選';
                elseif ($f['error'] !== UPLOAD_ERR_OK) $err = '上傳失敗（錯誤碼 ' . (int)$f['error'] . '）';
                else {
                    $path = tempnam(sys_get_temp_dir(), 'trpgr');
                    if (!move_uploaded_file($f['tmp_name'], $path)) { $err = '無法儲存上傳的檔案'; $path = ''; }
                    else { $tmp = true; $srcName = (string)$f['name']; }
                }
            }
            if ($path !== '') {
                list($s, $e, $z) = backup_open($path);
                if ($e) { $err = $e; if ($tmp) @unlink($path); }
                else { $z->close(); $sum = $s; unset($sum['data']); $_SESSION['restore'] = ['path' => $path, 'tmp' => $tmp, 'name' => $srcName, 'sum' => $sum]; }
            }
        } elseif ($step === 'do') {
            $r = $_SESSION['restore'] ?? null;
            if (!$r || !is_file($r['path'])) {
                $err = '備份檔已經不在了，請重新選擇';
            } elseif (trim((string)($_POST['confirm'] ?? '')) !== '還原') {
                $err = '請在確認欄輸入「還原」兩個字'; $sum = $r['sum']; $srcName = $r['name'];
            } else {
                list($s, $e, $z) = backup_open($r['path']);
                if ($e) { $err = $e; } else {
                    try {
                        $res = backup_restore($pdo, $z, $s['data'], ROOT);
                        $z->close(); clear_restore_tmp();
                        flash('已還原：寫入 ' . $res['rows'] . ' 筆資料、' . $res['files'] . ' 個圖片檔' . ($res['skipped'] ? '（略過 ' . $res['skipped'] . ' 個不合規的檔案）' : '') . '。');
                        redirect(url('admin/'));
                    } catch (Exception $ex) {
                        $err = '還原失敗，資料沒有被改動：' . $ex->getMessage(); $sum = $r['sum']; $srcName = $r['name'];
                    }
                }
            }
        } elseif ($step === 'cancel') {
            clear_restore_tmp();
            redirect(url('admin/restore.php'));
        }
    }
}
if ($sum === null && $err === '') clear_restore_tmp();

$cur = $pdo->query('SELECT (SELECT COUNT(*) FROM characters WHERE is_other = 0) AS chars, (SELECT COUNT(*) FROM images) AS imgs, (SELECT COUNT(*) FROM stories) AS stories')->fetch();
$folder = backup_folder_list($bdir);
$label = ['characters' => '角色', 'images' => '圖片', 'stories' => '故事', 'videos' => '影片', 'bgms' => 'BGM', 'scenarios' => '劇本／活動'];

page_head('匯入（回檔）', ['admin' => true, 'active' => 'export']);
?>
<h1>匯出／回檔</h1>
<?= backup_tabs('restore') ?>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>

<?php if ($sum): ?>
<div class="panel">
  <h2 style="margin-top:0">確認還原這份備份</h2>
  <p>檔案：<b><?= h($srcName) ?></b><?= $sum['created'] ? '　備份時間：' . h($sum['created']) : '' ?></p>
  <table class="tbl">
    <thead><tr><th></th><th>備份裡</th><th>目前網站</th></tr></thead>
    <?php foreach ($label as $t => $lab): ?>
      <tr><td><?= h($lab) ?></td><td><b><?= (int)($sum['counts'][$t] ?? 0) ?></b></td><td class="dim"><?= $t === 'characters' ? (int)$cur['chars'] : ($t === 'images' ? (int)$cur['imgs'] : ($t === 'stories' ? (int)$cur['stories'] : '')) ?></td></tr>
    <?php endforeach; ?>
    <tr><td>圖片檔</td><td><b><?= (int)$sum['files'] ?></b></td><td></td></tr>
  </table>
  <div class="flash err" style="margin:14px 0">
    <b>目前網站的資料會全部被備份取代，無法復原。</b>後台密碼和現有圖片檔不受影響。
  </div>
  <form method="post" class="inline" style="display:block">
    <?= csrf_field() ?><input type="hidden" name="step" value="do">
    <div class="field"><span class="lbl">輸入「還原」確認</span><input name="confirm" autocomplete="off" placeholder="還原" style="max-width:200px"></div>
    <div class="actions">
      <button class="btn danger">開始還原</button>
      <button class="btn ghost" name="step" value="cancel" formnovalidate>取消</button>
    </div>
  </form>
</div>
<?php else: ?>
<p class="dim">選「完整備份」的 .zip，還原整個網站。</p>

<div class="panel">
  <h2 style="margin-top:0">選擇備份檔</h2>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="step" value="check"><input type="hidden" name="src" value="upload">
    <input type="file" name="zip" accept=".zip">
    <button class="btn primary">檢查備份檔</button>
  </form>
  <p class="dim">上限 <?= h(ini_get('upload_max_filesize')) ?>，太大的話用下面的資料夾。</p>
</div>

<div class="panel">
  <h2 style="margin-top:0">或從 backups 資料夾選</h2>
  <?php if ($folder): ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="step" value="check"><input type="hidden" name="src" value="folder">
      <?php $first = true; foreach ($folder as $n => $m): ?>
        <label class="check"><input type="radio" name="pick" value="<?= h($n) ?>" <?= $first ? 'checked' : '' ?>> <?= h($n) ?> <span class="dim"><?= h(fmt_size($m[1])) ?>・<?= h(date('Y-m-d H:i', $m[0])) ?></span></label>
      <?php $first = false; endforeach; ?>
      <button class="btn primary" style="margin-top:8px">檢查備份檔</button>
    </form>
  <?php else: ?>
    <p class="dim">把 .zip 放進這個資料夾後重新整理：</p>
    <p><code><?= h($bdir) ?></code></p>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php page_foot(); ?>
