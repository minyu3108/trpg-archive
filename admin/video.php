<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$v = null; $selected = []; $scText = '';
if ($id) {
    $st = db()->prepare('SELECT * FROM videos WHERE id = ?');
    $st->execute([$id]);
    $v = $st->fetch();
    if (!$v) redirect(url('videos.php'));
    $one = [$v];
    attach_video_tags($one);
    $selected = array_map(function ($x) { return $x['id']; }, $one[0]['chars']);
    $scText = implode('、', sc_names($one[0]['sc']));
}
$f = $v ?: ['title' => '', 'url' => '', 'note' => '', 'shot_at' => '', 'sort_order' => 0];
$err = '';
if (!$id && isset($_GET['c'])) $selected = ids([$_GET['c']]);
if (!$id && isset($_GET['sc'])) $scText = mb_substr(trim((string)$_GET['sc']), 0, 300);
$back = back_param();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif (($_POST['action'] ?? '') === 'delete' && $v) {
        db()->prepare('DELETE FROM videos WHERE id = ?')->execute([$id]);
        cleanup_scenarios();
        flash('已刪除影片');
        redirect($back !== '' ? url($back) : url('videos.php'));
    } else {
        $f = ['title' => (string)($_POST['title'] ?? ''), 'url' => (string)($_POST['url'] ?? ''), 'note' => (string)($_POST['note'] ?? ''),
              'shot_at' => (string)($_POST['shot_at'] ?? ''), 'sort_order' => (int)($_POST['sort_order'] ?? 0)];
        $selected = ids($_POST['chars'] ?? []);
        $scText = (string)($_POST['sc'] ?? '');
        list($vid, $verr) = save_video($id, $f + ['chars' => $selected, 'sc' => parse_pl($scText)]);
        if ($verr) $err = $verr;
        else { flash('已儲存'); redirect($back !== '' ? url($back) : url('admin/video.php?id=' . $vid)); }
    }
}

page_head($v ? '編輯影片' : '新增影片', ['admin' => true, 'active' => 'videos']);
?>
<p class="crumb"><a href="<?= h(url($back !== '' ? $back : 'videos.php')) ?>"><?= $back !== '' ? '‹ 返回' : '‹ 影片列表' ?></a></p>
<h1><?= $v ? '編輯影片' : '新增影片' ?></h1>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<form method="post" class="form wide ce-form">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= h($back) ?>">
  <div class="ce-grid">
    <label>YouTube 連結 *<input name="url" value="<?= h($f['url']) ?>" placeholder="https://www.youtube.com/watch?v=…" required></label>
    <label>標題<input name="title" value="<?= h($f['title']) ?>" maxlength="200" placeholder="留空會自動抓 YouTube 的標題"></label>
    <div class="field ce-wide"><span class="lbl">角色</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode(array_values($selected))) ?>"></div></div>
    <label>劇本／活動<input name="sc" value="<?= h($scText) ?>" list="scList" autocomplete="off" maxlength="300" placeholder="多個用「、」分隔"></label>
    <label title="留空會自動抓 YouTube 的發布日，抓不到就用建立日">日期<input name="shot_at" type="date" min="1000-01-01" max="9999-12-31" value="<?= h((string)$f['shot_at']) ?>"></label>
    <label class="ce-wide">備註<textarea name="note" rows="3" placeholder="例如上集／下集、哪一場"><?= h((string)$f['note']) ?></textarea></label>
  </div>
  <details class="ce-more">
    <summary>更多：排序</summary>
    <label class="ce-sort" title="同一天的影片，數字小的在前面">排序<input name="sort_order" type="number" value="<?= (int)$f['sort_order'] ?>"></label>
  </details>
  <div class="actions"><button class="btn primary">儲存</button></div>
</form>
<?php if ($v): ?>
<form method="post" class="inline mt" onsubmit="return confirm('確定刪除這部影片的紀錄？（不會影響 YouTube 上的影片）');">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm icx danger" title="刪除這筆影片紀錄"><?= icon('trash', 15) ?>刪除</button>
</form>
<?php endif; ?>
<?= scenario_datalist() ?>
<?= chars_for_js() ?>
<script>
// 貼上 YouTube 網址後，日期欄是空的就先帶入發布日（可以再改）
(function () {
  var u = document.querySelector('input[name=url]'), d = document.querySelector('input[name=shot_at]');
  if (!u || !d) return;
  var last = '';
  function ask() {
    var v = u.value.trim();
    if (!v || v === last || d.value) return;
    last = v;
    var fd = new FormData(); fd.append('do', 'yt_date'); fd.append('url', v); fd.append('csrf', APP.csrf);
    d.placeholder = '正在抓發布日…';
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) { d.placeholder = ''; if (r && r.date && !d.value) d.value = r.date; })
      .catch(function () { d.placeholder = ''; });
  }
  u.addEventListener('change', ask); u.addEventListener('blur', ask);
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
