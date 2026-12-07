<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

/**
 * 只收 YouTube 連結，一個連結一筆；標題和發布日新增時自動去 YouTube 抓。連結以外的文字會被忽略。
 */
function parse_video_import($text) {
    $rows = [];
    $seen = [];
    if (preg_match_all('#(?:https?://)?(?:www\.|m\.|music\.)?(?:youtube(?:-nocookie)?\.com/(?:(?!https?://)[^\s,，、])+|youtu\.be/(?:(?!https?://)[^\s,，、])+)#iu', (string)$text, $m)) {
        foreach ($m[0] as $raw) {
            $url = rtrim($raw, ".,;，、)）");
            if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
            if (isset($seen[$url])) continue;
            $seen[$url] = true;
            $rows[] = ['title' => '', 'url' => mb_substr($url, 0, 500), 'yt' => youtube_id($url)];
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
    foreach ($pdo->query('SELECT yt_id FROM videos')->fetchAll(PDO::FETCH_COLUMN) as $y) $have[$y] = true;
    foreach (parse_video_import($text) as $r) {
        if ($r['yt'] === '') $r['act'] = 'bad';
        elseif (isset($have[$r['yt']])) $r['act'] = 'same';
        else { $r['act'] = 'new'; $have[$r['yt']] = true; }
        $plan[] = $r;
    }
    if ($step === 'commit') {
        @set_time_limit(900);   // 每支影片要去 YouTube 抓標題和發布日，約 2～4 秒
        $n = 0;
        foreach ($plan as $r) {
            if ($r['act'] !== 'new') continue;
            list($id, $err) = save_video(0, ['url' => $r['url'], 'title' => $r['title'], 'chars' => $selChars, 'sc' => parse_pl($scText)]);
            if (!$err) $n++;
        }
        flash('已新增 ' . $n . ' 支影片。');
        redirect(url('admin/videos.php'));
    }
}

$labels = ['new' => '新增', 'same' => '已存在，略過', 'bad' => '不是 YouTube 連結，略過'];
page_head('整批匯入', ['admin' => true, 'active' => 'import']);
?>
<h1>整批匯入</h1>
<?= import_tabs('videos') ?>
<?php if ($step === 'preview' && $plan): ?>
  <?php $nNew = count(array_filter($plan, function ($r) { return $r['act'] === 'new'; })); ?>
  <p>共 <?= count($plan) ?> 行，其中 <b><?= $nNew ?></b> 支會新增。新增時會自動去 YouTube 抓標題，並抓發布日當日期（一支約 2～4 秒，請耐心等一下）。</p>
  <table class="tbl">
    <thead><tr><th>動作</th><th>標題</th><th>連結</th></tr></thead>
    <?php foreach ($plan as $r): ?>
      <tr class="act-<?= h($r['act']) ?>"><td><?= h($labels[$r['act']]) ?></td><td><?= $r['title'] !== '' ? h($r['title']) : '<span class="dim">（自動抓取）</span>' ?></td><td class="url"><?= h($r['url']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <form method="post" class="actions">
    <?= csrf_field() ?><input type="hidden" name="step" value="commit"><input type="hidden" name="text" value="<?= h($text) ?>"><input type="hidden" name="sc" value="<?= h($scText) ?>">
    <?php foreach ($selChars as $c): ?><input type="hidden" name="chars[]" value="<?= (int)$c ?>"><?php endforeach; ?>
    <button class="btn primary"<?= $nNew ? '' : ' disabled' ?>>確認新增</button>
    <a class="btn ghost" href="<?= h(url('admin/import_videos.php')) ?>">返回修改</a>
  </form>
<?php else: ?>
  <?php if ($step === 'preview'): ?><div class="flash err">沒有讀到任何內容，請確認格式。</div><?php endif; ?>
  <p>只要貼 <b>YouTube 連結</b>，標題和發布日會自動抓。貼上或打完一個連結，會自動換到下一行。</p>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="step" value="preview">
    <textarea name="text" data-linkbreak rows="12" placeholder="把 YouTube 連結貼在這裡…" required><?= h($text) ?></textarea>
    <div class="field"><span class="lbl">這批影片都標上哪些角色（選填）</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode(array_values($selChars))) ?>"></div></div>
    <label>劇本／活動標籤（選填，多個用「、」分開）<input name="sc" value="<?= h($scText) ?>" list="scList" autocomplete="off" maxlength="300"></label>
    <div class="actions"><button class="btn primary">預覽</button></div>
  </form>
  <?= scenario_datalist() ?>
  <?= chars_for_js() ?>
<?php endif; ?>
<?php page_foot(['assets/js/admin.js', 'assets/js/linkbreak.js']); ?>
