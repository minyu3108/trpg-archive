<?php
require __DIR__ . '/../inc/boot.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$v = null; $selected = []; $scText = '';
if ($id) {
    $st = db()->prepare('SELECT * FROM bgms WHERE id = ?');
    $st->execute([$id]);
    $v = $st->fetch();
    if (!$v) redirect(url('bgm.php'));
    $one = [$v];
    attach_bgm_tags($one);
    $selected = array_map(function ($x) { return $x['id']; }, $one[0]['chars']);
    $scText = implode('、', sc_names($one[0]['sc']));
}
$f = $v ?: ['title' => '', 'url' => '', 'note' => '', 'sort_order' => 0, 'lyrics' => '', 'lyrics_src' => ''];
$err = '';
if (!$id && isset($_GET['c'])) $selected = ids([$_GET['c']]);
if (!$id && isset($_GET['sc'])) $scText = mb_substr(trim((string)$_GET['sc']), 0, 300);
$back = back_param();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif (($_POST['action'] ?? '') === 'delete' && $v) {
        db()->prepare('DELETE FROM bgms WHERE id = ?')->execute([$id]);
        cleanup_scenarios();
        flash('已刪除 BGM');
        redirect($back !== '' ? url($back) : url('bgm.php'));
    } else {
        $f = ['title' => (string)($_POST['title'] ?? ''), 'url' => (string)($_POST['url'] ?? ''), 'note' => (string)($_POST['note'] ?? ''),
              'sort_order' => (int)($_POST['sort_order'] ?? 0),
              'lyrics' => (string)($_POST['lyrics'] ?? ''), 'lyrics_src' => (string)($_POST['lyrics_src'] ?? '')];
        $selected = ids($_POST['chars'] ?? []);
        $scText = (string)($_POST['sc'] ?? '');
        list($vid, $verr) = save_bgm($id, $f + ['chars' => $selected, 'sc' => parse_pl($scText)]);
        if ($verr) $err = $verr;
        else { flash('已儲存'); redirect($back !== '' ? url($back) : url('admin/bgm_edit.php?id=' . $vid)); }
    }
}

page_head($v ? '編輯 BGM' : '新增 BGM', ['admin' => true, 'active' => 'bgm']);
?>
<p class="crumb"><a href="<?= h(url($back !== '' ? $back : 'bgm.php')) ?>"><?= $back !== '' ? '‹ 返回' : '‹ BGM 列表' ?></a></p>
<h1><?= $v ? '編輯 BGM' : '新增 BGM' ?></h1>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
<form method="post" class="form wide">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= h($back) ?>">
  <label>YouTube 連結 *<input name="url" value="<?= h($f['url']) ?>" placeholder="https://www.youtube.com/watch?v=…" required></label>
  <label>標題（留空會自動抓 YouTube 的標題；抓不到就用影片代號）<input name="title" value="<?= h($f['title']) ?>" maxlength="200"></label>
  <div class="field"><span class="lbl">角色標籤</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode(array_values($selected))) ?>"></div></div>
  <label>劇本／活動標籤（選填，多個用「、」分開；打字會跳出已有的）<input name="sc" value="<?= h($scText) ?>" list="scList" autocomplete="off" maxlength="300"></label>
  <label>備註（選填，例如哪一幕用、哪個角色的主題曲）<textarea name="note" rows="4"><?= h((string)$f['note']) ?></textarea></label>
  <?= rich_editor_field('lyrics', '歌詞（選填；Enter 是換行、空一行是分段。上方工具列可以改粗體、顏色、字級、標題等）', (string)($f['lyrics'] ?? ''), ['class' => 'lyrics', 'sep' => 'div', 'file' => true, 'rows' => 16]) ?>
  <label>歌詞來源（選填，網址或文字都可以，例如歌詞網站、作詞者）<input name="lyrics_src" value="<?= h((string)($f['lyrics_src'] ?? '')) ?>" maxlength="500"></label>
  <label>排序（數字小的在前面，一樣就新加入的在前）<input name="sort_order" type="number" value="<?= (int)$f['sort_order'] ?>" style="width:100px"></label>
  <div class="actions"><button class="btn primary">儲存</button></div>
</form>
<?php if ($v): ?>
<form method="post" class="inline mt" onsubmit="return confirm('確定刪除這首 BGM 的紀錄？（不會影響 YouTube 上的影片）');">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm icx danger" title="刪除這首 BGM"><?= icon('trash', 15) ?>刪除</button>
</form>
<?php endif; ?>
<?= scenario_datalist() ?>
<?= chars_for_js() ?>
<?php page_foot(['assets/js/admin.js', 'assets/js/richedit.js']); ?>
