<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

/**
 * 一行一則故事：「標題 [Tab] 網址 [Tab] 角色（多位用頓號或逗號分隔）」。
 * 網址之前的文字是標題，網址之後的文字是角色名稱；沒有網址的行整行當標題。
 */
function parse_story_import($text) {
    $rows = [];
    foreach (preg_split('/\R/u', (string)$text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $url = ''; $title = $line; $tail = '';
        if (preg_match('#https?://[^\s"\'<>,，]+#iu', $line, $m, PREG_OFFSET_CAPTURE)) {
            $url = $m[0][0];
            $title = substr($line, 0, $m[0][1]);
            $tail = substr($line, $m[0][1] + strlen($m[0][0]));
        }
        $title = trim_sep($title);
        if ($title === '') continue;
        $rows[] = [
            'title' => mb_substr($title, 0, 200),
            'url' => mb_substr($url, 0, 500),
            'names' => parse_pl(trim_sep($tail)),   // 沿用 PL 的拆分規則（頓號、逗號、分號、換行）
        ];
    }
    return $rows;
}

$text = (string)($_POST['text'] ?? '');
$step = (string)($_POST['step'] ?? '');
$plan = [];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($step === 'preview' || $step === 'commit')) {
    $byName = [];
    foreach ($pdo->query('SELECT id, name FROM characters')->fetchAll() as $c) $byName[mb_strtolower($c['name'])] = (int)$c['id'];
    $have = [];
    foreach ($pdo->query('SELECT title, url FROM stories')->fetchAll() as $s) $have[mb_strtolower($s['title']) . "\n" . $s['url']] = true;

    foreach (parse_story_import($text) as $r) {
        $r['ids'] = []; $r['missing'] = [];
        foreach ($r['names'] as $n) {
            $k = mb_strtolower($n);
            if (isset($byName[$k])) $r['ids'][] = $byName[$k]; else $r['missing'][] = $n;
        }
        $key = mb_strtolower($r['title']) . "\n" . $r['url'];
        if (isset($have[$key])) { $r['act'] = 'same'; } else { $r['act'] = 'new'; $have[$key] = true; }
        $plan[] = $r;
    }
    if ($step === 'commit') {
        $n = 0;
        $pdo->beginTransaction();
        try {
            foreach ($plan as $r) {
                if ($r['act'] !== 'new') continue;
                list($sid, $err) = save_story(0, ['title' => $r['title'], 'url' => $r['url'], 'chars' => $r['ids']]);
                if (!$err) $n++;
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        flash('已新增：新增 ' . $n . ' 則故事。');
        redirect(url('admin/stories.php'));
    }
}

$labels = ['new' => '新增', 'same' => '已存在，略過'];
page_head('新增角色／故事', ['admin' => true, 'active' => 'import']);
?>
<h1>新增角色／故事</h1>
<?= import_tabs('stories') ?>
<?php if ($step === 'preview' && $plan): ?>
  <p>共 <?= count($plan) ?> 行。<span class="bad">紅字</span>的角色還沒建立，不會被標記。</p>
  <table class="tbl">
    <thead><tr><th>動作</th><th>標題</th><th>角色</th><th>連結</th></tr></thead>
    <?php foreach ($plan as $r): ?>
      <tr class="act-<?= h($r['act']) ?>"><td><?= h($labels[$r['act']]) ?></td><td><?= h($r['title']) ?></td>
        <td><?= $r['names'] ? '' : '<span class="dim">—</span>' ?><?php
            foreach ($r['names'] as $n) {
                $miss = in_array($n, $r['missing'], true);
                echo '<span class="' . ($miss ? 'bad' : '') . '">' . h($n) . '</span> ';
            } ?></td>
        <td class="url"><?= $r['url'] !== '' ? h($r['url']) : '<span class="dim">（沒有連結）</span>' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <form method="post" class="actions">
    <?= csrf_field() ?><input type="hidden" name="step" value="commit"><input type="hidden" name="text" value="<?= h($text) ?>">
    <button class="btn primary">確認新增</button>
    <a class="btn ghost" href="<?= h(url('admin/import_stories.php')) ?>">返回修改</a>
  </form>
<?php else: ?>
  <?php if ($step === 'preview'): ?><div class="flash err">沒有讀到任何內容，請確認格式。</div><?php endif; ?>
  <p>一行一則：<b>標題　網址　角色</b>（角色用頓號分隔，網址和角色可省略）。</p>
  <pre class="eg">雨夜之後	https://docs.google.com/document/d/…	凌霄、Anna Holt</pre>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="step" value="preview">
    <textarea name="text" rows="14" placeholder="貼在這裡…" required><?= h($text) ?></textarea>
    <div class="actions"><button class="btn primary">預覽</button></div>
  </form>
<?php endif; ?>
<?php page_foot(); ?>
