<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

/**
 * 只收網址，一個網址一則故事；標題新增時自動去網頁讀取。網址以外的文字會被忽略。
 */
function parse_story_import($text) {
    $rows = [];
    $seen = [];
    if (preg_match_all('#https?://(?:(?!https?://)[^\s,，、;；"\'<>])+#iu', (string)$text, $m)) {
        foreach ($m[0] as $raw) {
            $url = rtrim($raw, ".,;，、)）");
            if (isset($seen[$url])) continue;
            $seen[$url] = true;
            $rows[] = ['title' => '', 'url' => mb_substr($url, 0, 500)];
        }
    }
    return $rows;
}

$text = (string)($_POST['text'] ?? '');
$step = (string)($_POST['step'] ?? '');
$selChars = ids($_POST['chars'] ?? []);
$scText = mb_substr(trim((string)($_POST['sc'] ?? '')), 0, 300);
$plan = [];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($step === 'preview' || $step === 'commit')) {
    $have = [];
    foreach ($pdo->query('SELECT url FROM stories')->fetchAll(PDO::FETCH_COLUMN) as $u) $have[$u] = true;
    foreach (parse_story_import($text) as $r) {
        if (isset($have[$r['url']])) { $r['act'] = 'same'; } else { $r['act'] = 'new'; $have[$r['url']] = true; }
        $plan[] = $r;
    }
    if ($step === 'commit') {
        @set_time_limit(900);   // 每個網址要去讀網頁標題，約 1～10 秒
        $n = 0;
        foreach ($plan as $r) {
            if ($r['act'] !== 'new') continue;
            $title = link_page_title($r['url']);
            if ($title === '') $title = (string)parse_url($r['url'], PHP_URL_HOST) ?: '故事';
            list($sid, $err) = save_story(0, ['title' => $title, 'url' => $r['url'], 'chars' => $selChars, 'sc' => parse_pl($scText)]);
            if (!$err) $n++;
        }
        flash('已新增 ' . $n . ' 則故事。標題是從網頁讀取的，不對的可以到故事頁修改。');
        redirect(url('admin/stories.php'));
    }
}

$labels = ['new' => '新增', 'same' => '已存在，略過'];
page_head('匯入', ['admin' => true, 'active' => 'import']);
?>
<h1>匯入</h1>
<?= import_tabs('stories') ?>
<?php if ($step === 'preview' && $plan): ?>
  <?php $nNew = count(array_filter($plan, function ($r) { return $r['act'] === 'new'; })); ?>
  <p>共 <?= count($plan) ?> 行，其中 <b><?= $nNew ?></b> 則會新增。新增時會自動讀取網頁標題（一個約 1～10 秒，請耐心等一下）。</p>
  <table class="tbl">
    <thead><tr><th>動作</th><th>標題</th><th>連結</th></tr></thead>
    <?php foreach ($plan as $r): ?>
      <tr class="act-<?= h($r['act']) ?>"><td><?= h($labels[$r['act']]) ?></td><td><span class="dim">（自動讀取）</span></td><td class="url"><?= h($r['url']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <form method="post" class="actions">
    <?= csrf_field() ?><input type="hidden" name="step" value="commit"><input type="hidden" name="text" value="<?= h($text) ?>"><input type="hidden" name="sc" value="<?= h($scText) ?>">
    <?php foreach ($selChars as $c): ?><input type="hidden" name="chars[]" value="<?= (int)$c ?>"><?php endforeach; ?>
    <button class="btn primary"<?= $nNew ? '' : ' disabled' ?>>確認新增</button>
    <a class="btn ghost" href="<?= h(url('admin/import_stories.php')) ?>">返回修改</a>
  </form>
<?php else: ?>
  <?php if ($step === 'preview'): ?><div class="flash err">沒有讀到任何網址，請確認內容。</div><?php endif; ?>
  <p>只要貼<b>故事的網址</b>，標題會自動讀取。貼上或打完一個網址，會自動換到下一行。</p>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="step" value="preview">
    <textarea name="text" data-linkbreak rows="12" placeholder="把故事網址貼在這裡…" required><?= h($text) ?></textarea>
    <div class="field"><span class="lbl">這批故事都標上哪些角色（選填）</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode(array_values($selChars))) ?>"></div></div>
    <label>劇本／活動標籤（選填，多個用「、」分開）<input name="sc" value="<?= h($scText) ?>" list="scList" autocomplete="off" maxlength="300"></label>
    <div class="actions"><button class="btn primary">預覽</button></div>
  </form>
  <?= scenario_datalist() ?>
  <?= chars_for_js() ?>
<?php endif; ?>
<?php page_foot(['assets/js/admin.js', 'assets/js/linkbreak.js']); ?>
