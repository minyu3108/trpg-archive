<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

/**
 * 一行一支：「[標題] YouTube 網址」。網址前面有文字就當標題，沒有的話新增時自動抓 YouTube 標題。
 * 一行裡有多個網址、或整段貼過來，也會一個一個找出來。
 */
function parse_video_import($text) {
    $rows = [];
    foreach (preg_split('/\R/u', (string)$text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (!preg_match_all('#(?:https?://)?(?:www\.|m\.|music\.)?(?:youtube(?:-nocookie)?\.com/\S+|youtu\.be/\S+)#iu', $line, $m, PREG_OFFSET_CAPTURE)) {
            $rows[] = ['title' => '', 'url' => $line, 'yt' => ''];
            continue;
        }
        $first = true;
        foreach ($m[0] as $hit) {
            $url = rtrim($hit[0], ".,;，、)）");
            if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
            $title = $first && count($m[0]) === 1 ? trim_sep(substr($line, 0, $hit[1])) : '';
            $rows[] = ['title' => mb_substr($title, 0, 200), 'url' => mb_substr($url, 0, 500), 'yt' => youtube_id($url)];
            $first = false;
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
  <p>共 <?= count($plan) ?> 行，其中 <b><?= $nNew ?></b> 支會新增。沒寫標題的，新增時會自動去 YouTube 抓標題，並抓發布日當日期（一支約 2～4 秒，請耐心等一下）。</p>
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
  <p>一行一支：<b>[標題]　YouTube 網址</b>（標題可省略，會自動抓）。也可以直接把一整串網址貼進來。</p>
  <form method="post" class="form wide">
    <?= csrf_field() ?><input type="hidden" name="step" value="preview">
    <textarea name="text" rows="12" placeholder="https://www.youtube.com/watch?v=…&#10;雨夜 https://youtu.be/…" required><?= h($text) ?></textarea>
    <div class="field"><span class="lbl">這批影片都標上哪些角色（選填）</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode(array_values($selChars))) ?>"></div></div>
    <label>劇本／活動標籤（選填，多個用「、」分開）<input name="sc" value="<?= h($scText) ?>" list="scList" autocomplete="off" maxlength="300"></label>
    <div class="actions"><button class="btn primary">預覽</button></div>
  </form>
  <?= scenario_datalist() ?>
  <?= chars_for_js() ?>
<?php endif; ?>
<?php page_foot(['assets/js/admin.js']); ?>
