<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require __DIR__ . '/../inc/storezip.php';
require __DIR__ . '/../inc/backup.php';
require_admin();

/** 檔名／資料夾名安全化（Windows 不允許 \ / : * ? " < > |） */
function safe_name($s, $max = 60) {
    $s = preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', '_', (string)$s);
    $s = trim(preg_replace('/\s+/u', ' ', $s), ' ._');
    $s = trim(mb_substr($s, 0, $max), ' ._');
    return $s === '' ? '_' : $s;
}
/** 回傳含 BOM 的 CSV 字串（Excel 直接開啟中文不亂碼） */
function csv_string(array $rows) {
    $fh = fopen('php://temp', 'w+');
    fwrite($fh, "\xEF\xBB\xBF");
    foreach ($rows as $r) fputcsv($fh, $r, ',', '"', '');
    rewind($fh);
    $s = stream_get_contents($fh);
    fclose($fh);
    return $s;
}
function img_rel_ok($rel) {
    $rel = (string)$rel;
    return preg_match('#^uploads/[A-Za-z0-9_./-]+$#', $rel) && strpos($rel, '..') === false;
}

$pdo = db();
$chars = $pdo->query('SELECT c.id, c.name, c.name_sub, c.sheet_url, c.note, c.sort_order, pi.file AS portrait,
        (SELECT COUNT(*) FROM image_characters x WHERE x.character_id = c.id) AS img_count
    FROM characters c LEFT JOIN images pi ON pi.id = c.portrait_id WHERE c.is_other = 0 ORDER BY c.sort_order, c.id')->fetchAll();
attach_players($chars);
$totalImgs = (int)$pdo->query('SELECT COUNT(*) FROM images')->fetchColumn();
$totalStories = (int)$pdo->query('SELECT COUNT(*) FROM stories')->fetchColumn();
$err = '';

// 預估大小用：每張圖的檔案大小、類型、標了哪些角色（只算本機檔案）
$estImgs = []; $estOther = [];
$charOk = []; foreach ($chars as $c) $charOk[(int)$c['id']] = true;
$cidOf = [];
foreach ($pdo->query('SELECT image_id, character_id FROM image_characters') as $t) if (isset($charOk[(int)$t['character_id']])) $cidOf[(int)$t['image_id']][] = (int)$t['character_id'];
foreach ($pdo->query('SELECT id, file, kind FROM images') as $r) {
    $rel = (string)$r['file'];
    $sz = (img_rel_ok($rel) && is_file(ROOT . '/' . $rel)) ? (int)filesize(ROOT . '/' . $rel) : 0;
    $estImgs[] = [$sz, $r['kind'], isset($cidOf[(int)$r['id']]) ? $cidOf[(int)$r['id']] : []];
}
$backupBytes = 0;
foreach (backup_upload_files(ROOT) as $rel) $backupBytes += (int)@filesize(ROOT . '/' . $rel);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif (($_POST['mode'] ?? 'backup') === 'backup') {
        session_write_close();
        @set_time_limit(0);
        ignore_user_abort(true);
        $tmp = tempnam(sys_get_temp_dir(), 'trpgb');
        try {
            backup_make_zip($pdo, $tmp, ROOT);
            $name = 'trpg-archive-backup-' . date('Ymd-His') . '.zip';
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/zip');
            header('Content-Length: ' . filesize($tmp));
            header("Content-Disposition: attachment; filename=\"$name\"; filename*=UTF-8''" . rawurlencode($name));
            readfile($tmp);
            @unlink($tmp);
            exit;
        } catch (Exception $e) {
            $err = $e->getMessage();
        }
        @unlink($tmp);
    } else {
        $want = array_flip((array)($_POST['what'] ?? []));
        $scopeAll = ($_POST['scope'] ?? 'all') === 'all';
        $sel = array_flip(ids($_POST['chars'] ?? []));
        $useChars = [];
        foreach ($chars as $c) if ($scopeAll || isset($sel[(int)$c['id']])) $useChars[(int)$c['id']] = $c;
        $kinds = [];
        foreach ((array)($_POST['kinds'] ?? []) as $k) if (isset(KINDS[$k])) $kinds[] = $k;

        if (!$want) {
            $err = '請至少勾選一項要匯出的內容';
        } elseif (!$scopeAll && !$useChars) {
            $err = '選了「只匯出勾選的角色」，但沒有勾選任何角色';
        } elseif (isset($want['images']) && !$kinds) {
            $err = '請至少選一種圖片類型';
        } else {
            session_write_close();
            @set_time_limit(0);
            ignore_user_abort(true);
            $tmp = tempnam(sys_get_temp_dir(), 'trpgx');
            try {
                $zip = new StoreZip($tmp);
                $readme = ["角色資料庫匯出 " . date('Y-m-d H:i'), ''];
                $byKindSub = !empty($_POST['kind_sub']);
                $useOrig = !empty($_POST['orig_name']);

                // --- 圖片 ---
                if (isset($want['images'])) {
                    $kindIn = implode(',', array_map(function ($k) use ($pdo) { return $pdo->quote($k); }, $kinds));
                    $jobs = [];   // [資料夾, image row]
                    // 資料夾名稱：同名角色加上 id 區分
                    $folder = []; $seenNames = [];
                    foreach ($useChars as $cid => $c) {
                        $n = safe_name($c['name']);
                        $k = mb_strtolower($n);
                        if (isset($seenNames[$k])) $n .= '_' . $cid;
                        $seenNames[$k] = true;
                        $folder[$cid] = $n;
                    }
                    if ($useChars) {
                        $st = $pdo->query('SELECT i.*, ic.character_id AS cid FROM images i JOIN image_characters ic ON ic.image_id = i.id JOIN characters cc ON cc.id = ic.character_id
                            WHERE ic.character_id IN (' . implode(',', array_keys($useChars)) . ') AND i.kind IN (' . $kindIn . ') ORDER BY i.id, cc.sort_order, cc.id');
                        $seenImg = [];
                        foreach ($st as $r) {
                            if (!empty($_POST['single'])) { if (isset($seenImg[(int)$r['id']])) continue; $seenImg[(int)$r['id']] = true; }   // 多位角色的圖只放第一位
                            $jobs[] = [$folder[(int)$r['cid']], $r];
                        }
                    }
                    if (!empty($_POST['untagged'])) {
                        $st = $pdo->query('SELECT i.* FROM images i WHERE NOT EXISTS (SELECT 1 FROM image_characters x WHERE x.image_id = i.id) AND i.kind IN (' . $kindIn . ') ORDER BY i.id');
                        foreach ($st as $r) $jobs[] = ['未標記角色', $r];
                    }
                    // 每張圖的角色名稱（寫進 images.csv）
                    $nameOf = [];
                    foreach ($pdo->query('SELECT ic.image_id, c.name FROM image_characters ic JOIN characters c ON c.id = ic.character_id ORDER BY c.sort_order, c.id') as $t) {
                        $nameOf[(int)$t['image_id']][] = $t['name'];
                    }
                    $scOf = [];
                    foreach ($pdo->query('SELECT x.image_id, s.name FROM image_scenarios x JOIN scenarios s ON s.id = x.scenario_id ORDER BY s.name') as $t) $scOf[(int)$t['image_id']][] = $t['name'];
                    $csv = [['壓縮檔內路徑', '圖片編號', '標題', '類型', '角色', '劇本', '作者', 'NSFW', '來源網址', '建立日期', '狀態']];
                    $used = []; $okN = 0; $skipN = 0;
                    foreach ($jobs as $j) {
                        list($dir, $r) = $j;
                        $rel = (string)$r['file'];
                        $status = '';
                        $inZip = '';
                        if (preg_match('#^https?://#i', $rel)) {
                            $status = '外部連結（沒有下載到本機，未匯出檔案）'; $skipN++;
                        } elseif (!img_rel_ok($rel) || !is_file(ROOT . '/' . $rel)) {
                            $status = '檔案遺失'; $skipN++;
                        } else {
                            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                            $title = trim((string)$r['title']);
                            $kl = KINDS[$r['kind']];
                            $sub = $dir . '/' . ($byKindSub ? safe_name($kl) . '/' : '');
                            $orig = trim((string)($r['orig_name'] ?? ''));
                            if ($useOrig && ($orig !== '' || $title !== '')) {
                                // 沿用上傳時的檔名；舊圖片沒有紀錄時，用標題（上傳時標題預設就是檔名）。同一資料夾內撞名時，後面補上圖片編號
                                $oe = $orig !== '' ? strtolower(pathinfo($orig, PATHINFO_EXTENSION)) : '';
                                $base = $orig !== '' ? safe_name(pathinfo($orig, PATHINFO_FILENAME), 120) : safe_name($title, 120);
                                $path = $sub . $base . '.' . ($oe !== '' ? $oe : $ext);
                                if (isset($used[mb_strtolower($path)])) $path = $sub . $base . '_' . (int)$r['id'] . '.' . ($oe !== '' ? $oe : $ext);
                            } else {
                                $base = $byKindSub ? '' : $kl . '_';
                                $base .= ($title !== '' ? safe_name($title, 50) . '_' : '') . (int)$r['id'];
                                $path = $sub . $base . '.' . $ext;
                            }
                            if (isset($used[mb_strtolower($path)])) { $path = preg_replace('/(\.[^.\/]+)$/', '_' . count($used) . '$1', $path); }
                            $used[mb_strtolower($path)] = true;
                            $zip->addFile(ROOT . '/' . $rel, 'images/' . $path);
                            $inZip = 'images/' . $path; $status = '已匯出'; $okN++;
                        }
                        $csv[] = [$inZip, $r['id'], $r['title'], KINDS[$r['kind']], implode('、', isset($nameOf[(int)$r['id']]) ? $nameOf[(int)$r['id']] : []), implode('、', isset($scOf[(int)$r['id']]) ? $scOf[(int)$r['id']] : []), $r['author'], $r['nsfw'] ? '是' : '', $r['source_url'], $r['created_at'], $status];
                    }
                    $zip->addFromString('images.csv', csv_string($csv));
                    $readme[] = "images/：圖片，依角色分資料夾" . ($byKindSub ? '、再依類型分子資料夾' : '，檔名開頭是類型') . "。有多位角色的圖片會複製到每位角色的資料夾。";
                    $readme[] = "images.csv：每張圖的標題、類型、角色、劇本、作者、NSFW 與來源網址。已匯出 {$okN} 個檔案，略過 {$skipN} 個。";
                }

                // --- 角色清單 ---
                if (isset($want['chars'])) {
                    $rows = [['編號', '名稱', '別名', 'PL', '角色卡連結', '備註', '立繪檔案', '圖片數']];
                    foreach ($useChars as $c) $rows[] = [$c['id'], $c['name'], $c['name_sub'], pl_first($c['pl']), $c['sheet_url'], $c['note'], $c['portrait'], $c['img_count']];
                    $zip->addFromString('characters.csv', csv_string($rows));
                    $readme[] = "characters.csv：角色名稱、別名、PL、角色卡連結、備註。";
                }

                // --- 故事 ---
                if (isset($want['stories'])) {
                    $all = $pdo->query('SELECT * FROM stories ORDER BY COALESCE(written_at, DATE(created_at)), id')->fetchAll();
                    attach_story_chars($all);
                    $rows = [['編號', '標題', '日期', '角色', '外部連結', '簡介']];
                    $n = 0;
                    foreach ($all as $s) {
                        $in = $scopeAll;
                        foreach ($s['chars'] as $ch) if (isset($useChars[$ch['id']])) $in = true;
                        if (!$in) continue;
                        $names = array_map(function ($x) { return $x['name']; }, $s['chars']);
                        $rows[] = [$s['id'], $s['title'], story_date($s), implode('、', $names), $s['url'], $s['summary']];
                        if (trim((string)$s['body']) !== '') {
                            $txt = $s['title'] . "\r\n日期：" . story_date($s) . "\r\n角色：" . implode('、', $names) . "\r\n" . ($s['url'] !== '' ? "連結：" . $s['url'] . "\r\n" : '')
                                . (trim((string)$s['summary']) !== '' ? "\r\n" . $s['summary'] . "\r\n" : '') . "\r\n" . str_replace(["\r\n", "\r", "\n"], "\r\n", rich_to_text($s['body'])) . "\r\n";
                            $zip->addFromString('stories/' . story_date($s) . '_' . safe_name($s['title'], 50) . '_' . (int)$s['id'] . '.txt', "\xEF\xBB\xBF" . $txt);
                        }
                        $n++;
                    }
                    $zip->addFromString('stories.csv', csv_string($rows));
                    $readme[] = "stories.csv 與 stories/：共 {$n} 則故事；有站內全文的另存成 .txt。";
                }

                // --- 完整資料 ---
                if (isset($want['json'])) {
                    $dump = [];
                    foreach (backup_tables() as $t) {
                        $dump[$t] = $pdo->query('SELECT * FROM `' . $t . '`')->fetchAll();
                    }
                    $zip->addFromString('data.json', json_encode($dump, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
                    $readme[] = "data.json：所有資料表的完整內容（不含管理密碼），圖片路徑是相對於網站資料夾的 uploads/…。";
                }

                $zip->addFromString('README.txt', "\xEF\xBB\xBF" . implode("\r\n", $readme) . "\r\n");
                $zip->close();

                if ($zip->count <= 1 || !is_file($tmp) || filesize($tmp) === 0) {
                    @unlink($tmp);
                    $err = '沒有可匯出的內容（所選範圍內沒有圖片）';
                } else {
                    $name = 'trpg-archive-' . date('Ymd-His') . '.zip';
                    while (ob_get_level()) ob_end_clean();
                    header('Content-Type: application/zip');
                    header('Content-Length: ' . filesize($tmp));
                    header("Content-Disposition: attachment; filename=\"$name\"; filename*=UTF-8''" . rawurlencode($name));
                    readfile($tmp);
                    @unlink($tmp);
                    exit;
                }
            } catch (Exception $e) {
                $err = $e->getMessage();
            }
            @unlink($tmp);
        }
    }
}

$curMode = ($_POST['mode'] ?? 'backup') === 'folder' ? 'folder' : 'backup';
page_head('匯出（備份）', ['admin' => true, 'active' => 'dash']);
?>
<?= backup_tabs('export') ?>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<form method="post" class="form wide" id="expForm">
  <?= csrf_field() ?>
  <div class="modes">
    <label class="mode"><input type="radio" name="mode" value="backup" <?= $curMode === 'backup' ? 'checked' : '' ?>>
      <b>完整備份</b>
      <span>全部資料和圖片，可以回檔。</span>
      <span class="dim"><?= count($chars) ?> 位角色・<?= $totalImgs ?> 張圖片・<?= $totalStories ?> 則故事</span>
    </label>
    <label class="mode"><input type="radio" name="mode" value="folder" <?= $curMode === 'folder' ? 'checked' : '' ?>>
      <b>整理成資料夾</b>
      <span>圖片依角色分資料夾，方便翻找或分享。不能回檔。</span>
    </label>
  </div>

  <div id="folderOpts" hidden>
    <fieldset>
      <legend>匯出什麼</legend>
      <label class="check"><input type="checkbox" name="what[]" value="images" checked> 圖片（<span id="imgTotal"><?= $totalImgs ?></span> 張），依角色分資料夾</label>
      <label class="check"><input type="checkbox" name="what[]" value="chars" checked> 角色清單（CSV：名稱、別名、PL、角色卡連結、備註）</label>
      <label class="check"><input type="checkbox" name="what[]" value="stories" checked> 故事（<?= $totalStories ?> 則；清單 CSV，有站內全文的另存文字檔）</label>
      <label class="check"><input type="checkbox" name="what[]" value="json"> 完整資料（JSON，所有資料表，給程式處理用）</label>
    </fieldset>

    <fieldset class="fs-scope">
      <legend>範圍</legend>
      <label class="check"><input type="radio" name="scope" value="all" checked> 全部角色</label>
      <label class="check"><input type="radio" name="scope" value="sel"> 只匯出勾選的角色 <b class="exp-selN" id="selN"></b></label>
      <div class="exp-pick" id="expPick">
        <div class="exp-pick-bar">
          <input type="search" id="chQ" placeholder="搜尋角色或 PL…" autocomplete="off">
          <?php $plSet = []; foreach ($chars as $c) foreach ($c['pl'] as $p) $plSet[$p['name']] = ($plSet[$p['name']] ?? 0) + 1; ksort($plSet); ?>
          <select id="chPl" aria-label="PL"><option value="">全部 PL</option><?php foreach ($plSet as $pn => $pc): ?><option value="<?= h($pn) ?>"><?= h($pn) ?>（<?= $pc ?>）</option><?php endforeach; ?></select>
          <a href="#" id="selAll">全選看得到的</a><a href="#" id="selNone">全不選</a>
        </div>
        <div class="exp-chars">
          <?php foreach ($chars as $c): $pln = array_column($c['pl'], 'name'); ?>
            <label class="check" data-q="<?= h(mb_strtolower($c['name'] . ' ' . $c['name_sub'] . ' ' . implode(' ', $pln))) ?>" data-pl="<?= h('|' . implode('|', $pln) . '|') ?>"><input type="checkbox" name="chars[]" value="<?= (int)$c['id'] ?>"> <span class="exp-cn"><?= h($c['name']) ?></span> <span class="dim" data-cnt="<?= (int)$c['id'] ?>"><?= (int)$c['img_count'] ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>
    </fieldset>

    <fieldset class="fs-imgopt">
      <legend>圖片選項</legend>
      <div>類型：
        <?php foreach (KINDS as $k => $lab): ?><label class="check inl"><input type="checkbox" name="kinds[]" value="<?= h($k) ?>" checked> <?= h($lab) ?></label> <?php endforeach; ?>
      </div>
      <label class="check"><input type="checkbox" name="kind_sub" value="1"> 再依類型分子資料夾</label>
      <label class="check" title="舊圖片沒有留下檔名，會用標題代替"><input type="checkbox" name="orig_name" value="1"> 使用原本的檔名</label>
      <label class="check" title="預設會複製到每位角色的資料夾"><input type="checkbox" name="single" value="1"> 多位角色共用的圖只放一份（放在排序最前面的那位角色的資料夾）</label>
      <label class="check"><input type="checkbox" name="untagged" value="1"> 包含未標記角色的圖片</label>
    </fieldset>
  </div>

  <div class="exp-foot">
    <span class="dim" id="estimate"></span>
    <button class="btn primary" id="dlBtn">下載完整備份 .zip</button>
  </div>
</form>
<style>
  #expForm fieldset { background: var(--panel); margin: 0 0 12px; }
  #folderOpts { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 0 12px; align-items: start; }
  #folderOpts[hidden] { display: none; }
  #folderOpts .fs-scope { grid-column: 1 / -1; order: 3; }
  .exp-pick { border: 1px solid var(--line); border-radius: 8px; padding: 8px; }
  .exp-pick-bar { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; margin-bottom: 6px; }
  .exp-pick-bar input { flex: 1 1 180px; min-width: 0; }
  .exp-pick-bar select { flex: 0 1 auto; max-width: 180px; }
  .exp-chars { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 2px 14px; max-height: 300px; overflow-y: auto; padding: 4px 2px; }
  .exp-chars .check { min-width: 0; }
  .exp-chars .exp-cn { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .exp-chars .check:has(input:checked) .exp-cn { font-weight: 600; }
  .exp-chars .check[hidden] { display: none; }
  .exp-pick.off { opacity: .55; }
  .exp-selN { color: var(--accent); font-weight: 600; }
  .exp-foot { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; justify-content: flex-end; gap: 14px; flex-wrap: wrap; margin-top: 8px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; background: color-mix(in srgb, var(--panel-solid) 88%, transparent); -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px); box-shadow: 0 -4px 14px rgba(0,0,0,.12); }   /* 固定在底部，不管介面透明度設多少都要看得清楚 */
  .exp-foot #estimate { flex: 1 1 220px; }
  #folderOpts.noimg .fs-imgopt { opacity: .45; pointer-events: none; }
  .check.inl { display: inline-flex; margin-right: 12px; }
  .modes { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; margin: 0 0 16px; }
  .mode { display: block; border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px 12px 38px; cursor: pointer; position: relative; background: var(--panel); }
  .mode input { position: absolute; left: 14px; top: 16px; }
  .mode b { display: block; margin-bottom: 3px; }
  .mode span { display: block; font-size: .9rem; }
  .mode:has(input:checked) { border-color: var(--accent); box-shadow: 0 0 0 1px var(--accent) inset; }
</style>
<script>
(function () {
  var IMGS = <?= json_encode($estImgs) ?>, BACKUP = <?= (int)$backupBytes ?>, ORDER = <?= json_encode(array_map(function ($c) { return (int)$c['id']; }, $chars)) ?>;
  var form = document.getElementById('expForm'), out = document.getElementById('estimate');
  function fmt(b) { return b >= 1073741824 ? (b / 1073741824).toFixed(2) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function calc() {
    var folder = form.querySelector('input[name=mode][value=folder]').checked;
    if (!folder) { out.textContent = '預估大小：約 ' + fmt(BACKUP + 200 * 1024) + '（圖片與縮圖原樣放入，不壓縮，加上資料）'; return; }
    var what = [].map.call(form.querySelectorAll('input[name="what[]"]:checked'), function (i) { return i.value; });
    var total = 60 * 1024;   // 文字資料大約的份量
    var note = '';
    if (what.indexOf('images') >= 0) {
      var all = form.querySelector('input[name=scope][value=all]').checked;
      var sel = {}; [].forEach.call(form.querySelectorAll('input[name="chars[]"]:checked'), function (i) { sel[i.value] = true; });
      var kinds = {}; [].forEach.call(form.querySelectorAll('input[name="kinds[]"]:checked'), function (i) { kinds[i.value] = true; });
      var single = form.querySelector('input[name=single]').checked, un = form.querySelector('input[name=untagged]').checked, n = 0, dup = 0;
      IMGS.forEach(function (im) {
        if (!kinds[im[1]]) return;
        var cnt = all ? im[2].length : im[2].filter(function (c) { return sel[c]; }).length;
        if (cnt > 1 && single) cnt = 1;
        if (!im[2].length && un) cnt = 1;
        if (cnt > 0) { total += im[0] * cnt; n += cnt; if (cnt > 1) dup += cnt - 1; }
      });
      note = '，共 ' + n + ' 張' + (dup ? '（有多位角色的圖片會在每位角色的資料夾各放一份，已算進去）' : '');
    }
    out.textContent = '預估大小：約 ' + fmt(total) + note;
  }
  // 每位角色旁邊的張數：照目前勾的類型、「共用的圖只放一份」即時重算（就是那位角色資料夾裡會有幾張）
  var rank = {}; ORDER.forEach(function (id, i) { rank[id] = i; });
  var cntEls = {}; [].forEach.call(form.querySelectorAll('[data-cnt]'), function (e) { cntEls[e.getAttribute('data-cnt')] = e; });
  function counts() {
    var kinds = {}; [].forEach.call(form.querySelectorAll('input[name="kinds[]"]:checked'), function (i) { kinds[i.value] = true; });
    var all = form.querySelector('input[name=scope][value=all]').checked, single = form.querySelector('input[name=single]').checked;
    var sel = {}; [].forEach.call(form.querySelectorAll('input[name="chars[]"]:checked'), function (i) { sel[i.value] = true; });
    var per = {}, tot = 0;
    IMGS.forEach(function (im) {
      if (!kinds[im[1]]) return;
      tot++;
      im[2].forEach(function (c) {
        if (single) {   // 只放在「會被匯出的角色」裡排序最前面的那位；還沒勾的角色，當作勾了它來算
          var first = true;
          im[2].forEach(function (o) { if (o !== c && rank[o] < rank[c] && (all || sel[o])) first = false; });
          if (!first) return;
        }
        per[c] = (per[c] || 0) + 1;
      });
    });
    Object.keys(cntEls).forEach(function (id) { cntEls[id].textContent = per[id] || 0; });
    var t = document.getElementById('imgTotal'); if (t) t.textContent = tot;
  }
  form.addEventListener('change', function () { counts(); calc(); }); counts(); calc();
})();
(function () {
  var opts = document.getElementById('folderOpts'), btn = document.getElementById('dlBtn');
  function mode() {
    var folder = document.querySelector('input[name=mode][value=folder]').checked;
    opts.hidden = !folder;
    btn.textContent = folder ? '下載整理好的 .zip' : '下載完整備份 .zip';
  }
  [].forEach.call(document.querySelectorAll('input[name=mode]'), function (r) { r.addEventListener('change', mode); });
  mode();
})();
(function () {
  var labs = [].slice.call(document.querySelectorAll('.exp-chars .check')), form = document.getElementById('expForm');
  var sel = document.querySelector('input[name=scope][value=sel]'), allR = document.querySelector('input[name=scope][value=all]');
  var q = document.getElementById('chQ'), pl = document.getElementById('chPl'), selN = document.getElementById('selN'), pick = document.getElementById('expPick');
  function boxOf(l) { return l.querySelector('input'); }
  function changed() { form.dispatchEvent(new Event('change', { bubbles: true })); }
  // 搜尋、PL 篩選：只是讓清單短一點，已經勾的不會被取消
  function filt() {
    var k = q.value.trim().toLowerCase(), p = pl.value;
    labs.forEach(function (l) { l.hidden = !((!k || l.getAttribute('data-q').indexOf(k) >= 0) && (!p || l.getAttribute('data-pl').indexOf('|' + p + '|') >= 0)); });
  }
  q.addEventListener('input', filt); pl.addEventListener('change', filt);
  function status() {
    var n = labs.filter(function (l) { return boxOf(l).checked; }).length;
    selN.textContent = n ? '（已選 ' + n + ' 位）' : '';
    pick.classList.toggle('off', allR.checked);
    document.getElementById('folderOpts').classList.toggle('noimg', !form.querySelector('input[name="what[]"][value=images]').checked);
  }
  function setVis(v) { labs.forEach(function (l) { if (!l.hidden) boxOf(l).checked = v; }); if (v) sel.checked = true; changed(); }
  document.getElementById('selAll').onclick = function (e) { e.preventDefault(); setVis(true); };
  document.getElementById('selNone').onclick = function (e) { e.preventDefault(); labs.forEach(function (l) { boxOf(l).checked = false; }); changed(); };
  labs.forEach(function (l) { boxOf(l).addEventListener('change', function () { if (boxOf(l).checked) sel.checked = true; }); });
  // 選了「全部角色」又去搜尋或勾角色，就自動切到「只匯出勾選的」
  form.addEventListener('change', status); status();
})();
</script>
<?php page_foot(); ?>
