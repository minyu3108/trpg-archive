<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

/**
 * 一行一位角色：「角色名 [Tab 別名] 角色卡網址 [Tab PL]」。
 * 網址之前的文字當名稱（第二欄起當別名），網址之後的文字當 PL（多位用頓號或逗號分隔）。
 */
function parse_import($text) {
    $rows = [];
    foreach (preg_split('/\R/u', (string)$text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $url = ''; $head = $line; $tail = '';
        if (preg_match('#https?://[^\s"\'<>,，]+#iu', $line, $m, PREG_OFFSET_CAPTURE)) {
            $url = $m[0][0];
            $head = substr($line, 0, $m[0][1]);
            $tail = substr($line, $m[0][1] + strlen($m[0][0]));
        }
        $head = trim_sep($head);
        if ($head === '' && $url === '') continue;   // 只有網址的行：名稱稍後從試算表讀
        $parts = preg_split('/\t+/', $head);
        $rows[] = [
            'name' => mb_substr(trim($parts[0]), 0, 100),
            'sub' => mb_substr(trim(implode(' ', array_slice($parts, 1))), 0, 100),
            'url' => mb_substr($url, 0, 500),
            'pl' => parse_one_pl(trim_sep($tail)),
        ];
    }
    return $rows;
}
function norm_list(array $a) { $a = array_map('mb_strtolower', $a); sort($a); return $a; }

$text = (string)($_POST['text'] ?? '');
$step = (string)($_POST['step'] ?? '');
$plan = [];
$pdo = db();
$exRows = $pdo->query('SELECT id, name, sheet_url FROM characters')->fetchAll();
attach_players($exRows);
$exist = [];
foreach ($exRows as $r) $exist[mb_strtolower($r['name'])] = ['sheet_url' => $r['sheet_url'], 'pl' => pl_names($r['pl'])];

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
        $r['from_sheet'] = false;
        if ($r['name'] === '') {   // 只貼了網址：從試算表讀名稱（與 PL，若這行沒寫）
            list($info, $serr) = isset($pre[$r['url']]) ? $pre[$r['url']] : sheet_fetch_info($r['url']);
            if (!$info || $info['name'] === '') { $skipped[] = [$r['url'], $info ? '試算表裡沒找到「角色」欄位' : $serr]; continue; }
            $r['name'] = $info['name']; $r['from_sheet'] = true;
            if (!$r['pl'] && $info['pl'] !== '') $r['pl'] = parse_one_pl($info['pl']);
        }
        $key = mb_strtolower($r['name']);
        if (!isset($seen[$key])) {
            $r['act'] = 'new';
            $seen[$key] = ['sheet_url' => $r['url'], 'pl' => $r['pl']];
        } else {
            $urlChg = $r['url'] !== '' && $seen[$key]['sheet_url'] !== $r['url'];
            $plChg = $r['pl'] && norm_list($r['pl']) !== norm_list(array_slice($seen[$key]['pl'], 0, 1));
            if ($urlChg || $plChg) {
                $r['act'] = 'update';
                if ($urlChg) $seen[$key]['sheet_url'] = $r['url'];
                if ($plChg) $seen[$key]['pl'] = $r['pl'];
            } else {
                $r['act'] = 'same';
            }
        }
        $plan[] = $r;
    }
    if ($step === 'commit') {
        $new = 0; $upd = 0;
        $ins = $pdo->prepare('INSERT INTO characters (name, name_sub, sheet_url) VALUES (?, ?, ?)');
        $find = $pdo->prepare('SELECT id FROM characters WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $up = $pdo->prepare('UPDATE characters SET sheet_url = ? WHERE id = ?');
        $pdo->beginTransaction();
        try {
            foreach ($plan as $r) {
                if ($r['act'] === 'new') {
                    $ins->execute([$r['name'], $r['sub'], $r['url']]);
                    if ($r['pl']) set_character_players((int)$pdo->lastInsertId(), $r['pl']);
                    $new++;
                } elseif ($r['act'] === 'update') {
                    $find->execute([$r['name']]);
                    $cid = (int)$find->fetchColumn();
                    if ($cid) {
                        if ($r['url'] !== '') $up->execute([$r['url'], $cid]);
                        if ($r['pl']) set_character_players($cid, $r['pl']);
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
page_head('新增角色／故事', ['admin' => true, 'active' => 'import']);
?>
<h1>新增角色／故事</h1>
<?= import_tabs('chars') ?>
<?php if ($step === 'preview' && $plan): ?>
  <p>共 <?= count($plan) ?> 行，確認後按「確認新增」。</p>
  <?php foreach ($skipped as $sk): ?><div class="flash err">略過：<?= h($sk[0]) ?>　<?= h($sk[1]) ?></div><?php endforeach; ?>
  <table class="tbl">
    <thead><tr><th>動作</th><th>名稱</th><th>別名</th><th>PL</th><th>角色卡連結</th></tr></thead>
    <?php foreach ($plan as $r): ?>
      <tr class="act-<?= h($r['act']) ?>"><td><?= h($labels[$r['act']]) ?></td><td><?= h($r['name']) ?><?= !empty($r['from_sheet']) ? ' <small class="dim">（自試算表）</small>' : '' ?></td><td><?= h($r['sub']) ?></td>
        <td><?= $r['pl'] ? h(implode('、', $r['pl'])) : '<span class="dim">—</span>' ?></td>
        <td class="url"><?= $r['url'] !== '' ? h($r['url']) : '<span class="dim">（沒有連結）</span>' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <form method="post" class="actions">
    <?= csrf_field() ?><input type="hidden" name="step" value="commit"><input type="hidden" name="text" value="<?= h($text) ?>">
    <button class="btn primary">確認新增</button>
    <a class="btn ghost" href="<?= h(url('admin/import.php')) ?>">返回修改</a>
  </form>
<?php else: ?>
  <?php if ($step === 'preview'): ?><div class="flash err">沒有讀到任何內容，請確認格式。</div><?php foreach ($skipped as $sk): ?><div class="flash err">略過：<?= h($sk[0]) ?>　<?= h($sk[1]) ?></div><?php endforeach; endif; ?>
  <p>把<b>角色卡連結</b>一行一個貼上就行，角色名稱和 PL 會自動從角色卡讀（角色卡要設成知道連結的人可檢視）。</p>
  <pre class="eg">https://docs.google.com/spreadsheets/d/…
https://docs.google.com/spreadsheets/d/…</pre>
  <p class="dim">想自己指定名稱或 PL 時，也可以寫成「名稱　網址　PL」（用 Tab 或空格分開），例如：凌霄　https://docs.google.com/spreadsheets/d/…　小明</p>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="step" value="preview">
    <textarea name="text" rows="14" placeholder="把角色卡連結貼在這裡，一行一個…" required><?= h($text) ?></textarea>
    <p class="dim">同名角色不會重複建立，只會更新連結和 PL。</p>
    <div class="actions"><button class="btn primary" id="prevBtn">預覽</button> <span class="loading" id="prevMsg" hidden><span class="spin"></span>正在讀取角色卡，網址多的話要等一下…</span></div>
  </form>
  <script>
  (function () {
    var f = document.getElementById('prevBtn').form;
    f.addEventListener('submit', function () {
      var n = (f.text.value.match(/https?:\/\/docs\.google\.com\/spreadsheets\//g) || []).length;
      var b = document.getElementById('prevBtn'), m = document.getElementById('prevMsg');
      b.disabled = true; b.textContent = '讀取中…';
      if (n) { m.lastChild.textContent = '正在讀取 ' + n + ' 張角色卡，網址多的話要等一下…'; m.hidden = false; }
    });
  })();
  </script>
<?php endif; ?>
<?php page_foot(); ?>
