<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

/**
 * 只收角色卡連結，一個連結一筆；角色名稱和 PL 之後從角色卡讀。連結以外的文字會被忽略。
 */
function parse_import($text) {
    $rows = [];
    $seen = [];
    if (preg_match_all('#https?://(?:(?!https?://)[^\s"\'<>,，、;；])+#iu', (string)$text, $m)) {
        foreach ($m[0] as $u) {
            if (isset($seen[$u])) continue;
            $seen[$u] = true;
            $rows[] = ['name' => '', 'sub' => '', 'url' => mb_substr($u, 0, 500), 'pl' => []];
        }
    }
    return $rows;
}
/** 劇本清單 → [小寫名稱 => 日期]，比對用 */
function sc_map(array $entries) { $m = []; foreach ($entries as $e) { $k = mb_strtolower($e['name']); if (!isset($m[$k]) || $m[$k] === '') $m[$k] = $e['date']; } return $m; }
function norm_list(array $a) { $a = array_map('mb_strtolower', $a); sort($a); return $a; }

// 清除所有角色的「經歷過的劇本」資料（角色卡上讀來或手動填的）；沒有別處在用的劇本標籤會一起清掉
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['do'] ?? '') === 'clear_sc') {
    $n = (int)db()->query('SELECT COUNT(*) FROM character_scenarios')->fetchColumn();
    db()->exec('DELETE FROM character_scenarios');
    cleanup_scenarios();
    flash('已清除所有角色的「經歷過的劇本」資料（' . $n . ' 筆）。');
    redirect(url('admin/import.php'));
}
$text = (string)($_POST['text'] ?? '');
$withSc = !empty($_POST['with_sc']);   // 預設不匯入；要勾選才會讀   // 要不要匯入「經歷過的劇本」
$step = (string)($_POST['step'] ?? '');
$plan = [];
$pdo = db();
$exRows = $pdo->query('SELECT id, name, sheet_url, age FROM characters')->fetchAll();
$byUrl = [];   // 角色卡連結 → 既有角色名稱（同一個連結視為同一位角色，就算試算表裡的名字改過）
foreach ($exRows as $r) if ($r['sheet_url'] !== '') $byUrl[$r['sheet_url']] = $r['name'];
if (($_GET['refresh'] ?? '') === '1' && $text === '') $text = implode("\n", array_keys($byUrl));   // 「重新讀取現有角色」：把已有的連結全部放進來
attach_players($exRows);
$exist = [];
foreach ($exRows as $r) $exist[mb_strtolower($r['name'])] = ['sheet_url' => $r['sheet_url'], 'pl' => pl_names($r['pl']), 'age' => (string)$r['age'], 'sc' => sc_map(character_scenario_entries((int)$r['id']))];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($step === 'preview' || $step === 'commit')) {
    $seen = $exist;
    $skipped = [];
    @set_time_limit(180);
    $parsed = parse_import($text);
    // 只貼網址的行：先一次同時讀完所有角色卡（結果會存起來，下面逐行再取時不用重讀）
    $need = [];
    foreach ($parsed as $r) if ($r['name'] === '' && $r['url'] !== '') $need[] = $r['url'];
    $pre = $need ? sheet_fetch_many($need) : [];
    foreach ($parsed as $r) {
        $r['from_sheet'] = false; $r['age'] = ''; $r['sc'] = []; $r['sc_err'] = '';
        if ($r['name'] === '') {   // 只貼了網址：從試算表讀名稱（與 PL，若這行沒寫）
            list($info, $serr) = isset($pre[$r['url']]) ? $pre[$r['url']] : sheet_fetch_info($r['url']);
            if (!$info || $info['name'] === '') { $skipped[] = [$r['url'], $info ? '試算表裡沒找到「角色」欄位' : $serr]; continue; }
            $r['name'] = isset($byUrl[$r['url']]) ? $byUrl[$r['url']] : $info['name']; $r['from_sheet'] = true;
            if (!$r['pl'] && $info['pl'] !== '') $r['pl'] = parse_one_pl($info['pl']);
            $r['age'] = (string)$info['age']; $r['sc'] = $withSc ? parse_scenario_list($info['sc']) : []; $r['sc_err'] = $withSc ? $info['sc_err'] : '';
        }
        $key = mb_strtolower($r['name']);
        if (!isset($seen[$key])) {
            $r['act'] = 'new';
            $seen[$key] = ['sheet_url' => $r['url'], 'pl' => $r['pl'], 'age' => $r['age'], 'sc' => sc_map($r['sc'])];
        } else {
            $urlChg = $r['url'] !== '' && $seen[$key]['sheet_url'] !== $r['url'];
            $plChg = false;   // 既有角色不更新 PL（自己改過的不要被蓋掉）
            $ageChg = $r['age'] !== '' && $seen[$key]['age'] === '';   // 年齡只補空白，不蓋掉自己填的
            $newSc = array_values(array_filter($r['sc'], function ($e) use ($seen, $key) { $k = mb_strtolower($e['name']); return !array_key_exists($k, $seen[$key]['sc']) || ($seen[$key]['sc'][$k] === '' && $e['date'] !== ''); }));   // 劇本只補還沒有的（已有的只補日期）
            if ($urlChg || $plChg || $ageChg || $newSc) {
                $r['act'] = 'update';
                if ($urlChg) $seen[$key]['sheet_url'] = $r['url'];
                if ($plChg) $seen[$key]['pl'] = $r['pl'];
                if ($ageChg) $seen[$key]['age'] = $r['age'];
                foreach ($newSc as $e) $seen[$key]['sc'][mb_strtolower($e['name'])] = $e['date'];
                $r['sc_new'] = $newSc;
            } else {
                $r['act'] = 'same';
            }
        }
        $plan[] = $r;
    }
    if ($step === 'commit') {
        $new = 0; $upd = 0;
        $ins = $pdo->prepare('INSERT INTO characters (name, name_sub, sheet_url, age) VALUES (?, ?, ?, ?)');
        $upAge = $pdo->prepare("UPDATE characters SET age = ? WHERE id = ? AND age = ''");
        $find = $pdo->prepare('SELECT id FROM characters WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $up = $pdo->prepare('UPDATE characters SET sheet_url = ? WHERE id = ?');
        $pdo->beginTransaction();
        try {
            foreach ($plan as $r) {
                if ($r['act'] === 'new') {
                    $ins->execute([$r['name'], $r['sub'], $r['url'], mb_substr($r['age'], 0, 30)]);
                    $newId = (int)$pdo->lastInsertId();
                    if ($r['pl']) set_character_players($newId, $r['pl']);
                    if ($r['sc']) set_character_scenarios($newId, $r['sc'], false);
                    $new++;
                } elseif ($r['act'] === 'update') {
                    $find->execute([$r['name']]);
                    $cid = (int)$find->fetchColumn();
                    if ($cid) {
                        if ($r['url'] !== '') $up->execute([$r['url'], $cid]);
                        if ($r['age'] !== '') $upAge->execute([mb_substr($r['age'], 0, 30), $cid]);
                        if ($r['sc']) set_character_scenarios($cid, $r['sc'], false);
                        $upd++;
                    }
                }
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        flash('已新增：新增 ' . $new . ' 位，更新既有角色 ' . $upd . ' 位。');
        redirect(url('admin/characters.php'));
    }
}

$labels = ['new' => '新增', 'update' => '更新', 'same' => '已存在，略過'];
page_head('匯入', ['admin' => true, 'active' => 'import']);
?>
<h1>匯入</h1>
<?= import_tabs('chars') ?>
<?php if ($step === 'preview' && $plan): ?>
  <p>共 <?= count($plan) ?> 行，確認後按「確認新增」。</p>
  <?php foreach ($skipped as $sk): ?><div class="flash err">略過：<?= h($sk[0]) ?>　<?= h($sk[1]) ?></div><?php endforeach; ?>
  <table class="tbl">
    <thead><tr><th>動作</th><th>名稱</th><th>別名</th><th>PL</th><th>年齡</th><th>劇本</th><th>角色卡連結</th></tr></thead>
    <?php foreach ($plan as $r): ?>
      <tr class="act-<?= h($r['act']) ?>"><td><?= h($labels[$r['act']]) ?></td><td><?= h($r['name']) ?><?= !empty($r['from_sheet']) ? ' <small class="dim">（自試算表）</small>' : '' ?></td><td><?= h($r['sub']) ?></td>
        <td><?= $r['pl'] ? h(implode('、', $r['pl'])) : '<span class="dim">—</span>' ?></td>
        <td><?= $r['age'] !== '' ? h($r['age']) : '<span class="dim">—</span>' ?></td>
        <td><?php if ($r['sc']): ?><span title="<?= h(implode('、', array_column($r['sc'], 'name'))) ?>"><?= count($r['sc']) ?> 個<?= isset($r['sc_new']) ? '（新增 ' . count($r['sc_new']) . '）' : '' ?></span><?php elseif ($r['sc_err'] !== ''): ?><span class="dim" title="<?= h($r['sc_err']) ?>">讀不到</span><?php else: ?><span class="dim">—</span><?php endif; ?></td>
        <td class="url"><?= $r['url'] !== '' ? h($r['url']) : '<span class="dim">（沒有連結）</span>' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <form method="post" class="actions">
    <?= csrf_field() ?><input type="hidden" name="step" value="commit"><input type="hidden" name="text" value="<?= h($text) ?>"><input type="hidden" name="with_sc" value="<?= $withSc ? 1 : 0 ?>">
    <button class="btn primary">確認新增</button>
    <a class="btn ghost" href="<?= h(url('admin/import.php')) ?>">返回修改</a>
  </form>
<?php else: ?>
  <?php if ($step === 'preview'): ?><div class="flash err">沒有讀到任何內容，請確認格式。</div><?php foreach ($skipped as $sk): ?><div class="flash err">略過：<?= h($sk[0]) ?>　<?= h($sk[1]) ?></div><?php endforeach; endif; ?>
  <p>只要貼<b>角色卡連結</b>，角色名稱、PL、年齡和經歷過的劇本會自動從角色卡讀（角色卡要設成知道連結的人可檢視）。貼上或打完一個連結，會自動換到下一行。</p>
  <pre class="eg">https://docs.google.com/spreadsheets/d/…
https://docs.google.com/spreadsheets/d/…</pre>
  <?php if ($byUrl && ($_GET['refresh'] ?? '') !== '1'): ?><p><a class="btn sm" href="<?= h(url('admin/import.php?refresh=1')) ?>">重新讀取現有角色（<?= count($byUrl) ?> 張角色卡）</a> <span class="dim">把現有角色的連結全放進來，補上年齡和劇本</span></p><?php endif; ?>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="step" value="preview">
    <textarea name="text" data-linkbreak rows="14" placeholder="把角色卡連結貼在這裡…" required><?= h($text) ?></textarea>
    <label class="check"><input type="checkbox" name="with_sc" value="1"> 同時匯入「經歷過的劇本」</label>
    <p class="dim">提醒：每個人填劇本名稱的寫法不一樣，匯入後可能讓時間線變得雜亂。預設不勾選；要用時再勾，之後也可以用「重新讀取現有角色」補。</p>
    <p class="dim">同名角色不會重複建立，只會更新連結；PL 不會動；年齡只補空白，劇本只補還沒有的。</p>
    <div class="actions"><button class="btn primary" id="prevBtn">預覽</button> <span class="loading" id="prevMsg" hidden><span class="spin"></span>正在讀取角色卡，網址多的話要等一下…</span></div>
  </form>
  <?php $nScAll = (int)$pdo->query('SELECT COUNT(*) FROM character_scenarios')->fetchColumn(); if ($nScAll): ?>
  <form method="post" class="panel" style="margin-top:18px" onsubmit="return confirm('要清除所有角色的「經歷過的劇本」資料嗎？（共 <?= $nScAll ?> 筆）\n圖片、故事、影片本身的劇本標籤不會受影響。')">
    <?= csrf_field() ?><input type="hidden" name="do" value="clear_sc">
    <b>清除經歷過的劇本資料</b> <span class="dim">目前有 <?= $nScAll ?> 筆。只清掉角色卡讀來的資料，圖片、故事、影片的標籤不動；沒有別處在用的劇本標籤會一起刪掉。單一角色可到該角色的編輯頁清空欄位。</span>
    <div class="actions"><button class="btn ghost sm">全部清除</button></div>
  </form>
  <?php endif; ?>
  <script>
  (function () {
    var f = document.getElementById('prevBtn').form;
    // 記住「同時匯入經歷過的劇本」的選擇（存在這個瀏覽器）
    var cb = f.querySelector('input[name=with_sc]');
    if (cb) {
      try { var sv = localStorage.getItem('importWithSc'); if (sv !== null) cb.checked = sv === '1'; } catch (e) {}
      cb.addEventListener('change', function () { try { localStorage.setItem('importWithSc', cb.checked ? '1' : '0'); } catch (e) {} });
    }
    f.addEventListener('submit', function () {
      var n = (f.text.value.match(/https?:\/\/docs\.google\.com\/spreadsheets\//g) || []).length;
      var b = document.getElementById('prevBtn'), m = document.getElementById('prevMsg');
      b.disabled = true; b.textContent = '讀取中…';
      if (n) { m.lastChild.textContent = '正在讀取 ' + n + ' 張角色卡，網址多的話要等一下…'; m.hidden = false; }
    });
  })();
  </script>
<?php endif; ?>
<?php page_foot(['assets/js/linkbreak.js']); ?>
