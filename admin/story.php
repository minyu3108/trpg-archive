<?php
require __DIR__ . '/../inc/boot.php';
require_once __DIR__ . '/../inc/images.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$s = null;
$selected = [];
if ($id) {
    $st = db()->prepare('SELECT * FROM stories WHERE id = ?');
    $st->execute([$id]);
    $s = $st->fetch();
    if (!$s) redirect(url('admin/stories.php'));
    $one = [$s];
    attach_story_chars($one);
    attach_story_scenarios($one);
    $scText = implode('、', sc_names($one[0]['sc']));
    $selected = array_map(function ($x) { return $x['id']; }, $one[0]['chars']);
}
$simInit = $id ? array_map(function ($r) { return ['image_id' => (int)$r['image_id'], 'pos' => $r['pos'], 'para' => (int)$r['para'], 'size' => (int)$r['size'], 'thumb' => img_url($r), 'title' => $r['title']]; }, story_images_get($id)) : [];
$v = $s ?: ['title' => '', 'url' => '', 'summary' => '', 'body' => '', 'written_at' => ''];
$err = '';
if (!isset($scText)) $scText = '';

// 從角色頁帶過來的「新增故事」會預選該角色
if (!$id && isset($_GET['c'])) $selected = ids([$_GET['c']]);
if (!$id && isset($_GET['sc'])) $scText = mb_substr(trim((string)$_GET['sc']), 0, 300);
$back = back_param();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } elseif (($_POST['action'] ?? '') === 'delete' && $s) {
        db()->prepare('DELETE FROM stories WHERE id = ?')->execute([$id]);
        cleanup_scenarios();
        flash('已刪除故事');
        redirect($back !== '' && $back !== 'story.php?id=' . $id ? url($back) : url('admin/stories.php'));
    } else {
        $v = [
            'title' => (string)($_POST['title'] ?? ''), 'url' => (string)($_POST['url'] ?? ''),
            'summary' => (string)($_POST['summary'] ?? ''), 'body' => (string)($_POST['body'] ?? ''),
            'written_at' => (string)($_POST['written_at'] ?? ''), 'chars' => ids($_POST['chars'] ?? []),
            'sc' => parse_pl((string)($_POST['sc'] ?? '')),
            'sim' => (string)($_POST['sim'] ?? '[]'),
        ];
        $scText = (string)($_POST['sc'] ?? '');
        $selected = $v['chars'];
        list($sid, $serr) = save_story($id, $v);
        if ($serr) {
            $err = $serr;
        } else {
            flash('已儲存');
            redirect($back !== '' ? url($back) : url('admin/story.php?id=' . $sid));
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sim'])) { $d = json_decode((string)$_POST['sim'], true); if (is_array($d) && $err !== '') $simInit = $d; }
page_head($s ? '編輯故事' : '新增故事', ['admin' => true, 'active' => 'stories']);
?>
<p class="crumb"><?php if ($back !== ''): ?><a href="<?= h(url($back)) ?>">‹ 返回</a>　<a href="<?= h(url('admin/stories.php')) ?>">故事列表</a><?php else: ?><a href="<?= h(url('admin/stories.php')) ?>">‹ 故事列表</a><?php endif; ?><?php if ($s): ?>　<a href="<?= h(url('story.php?id=' . $id)) ?>">前台頁面 ↗</a><?php endif; ?></p>
<h1><?= $s ? '編輯故事' : '新增故事' ?></h1>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>

<form method="post" class="form wide">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= h($back) ?>">
  <label>標題 *<input name="title" value="<?= h($v['title']) ?>" maxlength="200" required></label>
  <div class="field"><span class="lbl">角色標籤</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode(array_values($selected))) ?>"></div></div>
  <label>劇本／活動標籤（選填，多個用「、」分開；打字會跳出已有的劇本／活動）<input name="sc" value="<?= h($scText) ?>" list="scList" autocomplete="off" maxlength="300"></label>
  <label>外部連結（Google 文件、噗浪、AO3 等，選填）<input name="url" type="url" value="<?= h($v['url']) ?>" placeholder="https://…"></label>
  <label>日期（選填，列表依日期排序；沒填就用建立日）<input name="written_at" type="date" min="1000-01-01" max="9999-12-31" value="<?= h((string)$v['written_at']) ?>"></label>
  <label>簡介（選填，會顯示在列表上）<textarea name="summary" rows="3"><?= h($v['summary']) ?></textarea></label>
  <div class="field simbox" id="simBox" data-init="<?= h(json_encode($simInit, JSON_UNESCAPED_UNICODE)) ?>" data-story="<?= $s ? h(url('story.php?id=' . $id)) : '' ?>">
    <span class="lbl">背景（選填）：鋪在整頁後面，和角色頁的背景一樣可以調整明顯程度、位置、縮放、霧面</span>
    <div class="sim-bg"></div>
    <span class="lbl">上方／右側的配圖（選填）</span>
    <div class="siml sim-col"></div>
    <div class="actions"><button type="button" class="btn sm" id="simAdd">＋ 加一張圖</button></div>
    <span class="lbl">插入圖片（選填）：挑一張就插到下面內文游標的位置</span>
    <div class="actions"><button type="button" class="btn sm" id="simIns">＋ 插入圖片到內文</button></div>
    <div class="siml sim-in"></div>
    <input type="hidden" name="sim" value="[]">
  </div>
  <?= rich_editor_field('body', '站內全文（選填；有填的話，列表會連到站內閱讀頁。上方工具列可以改粗體、顏色、字級、標題等）', $v['body'], ['class' => 'story-body', 'sep' => 'p', 'file' => true, 'rows' => 18]) ?>
  <div class="actions"><button class="btn primary">儲存</button></div>
</form>

<?php if ($s): ?>
<form method="post" class="inline mt" onsubmit="return confirm('確定刪除這則故事？');">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm icx danger" title="刪除這則故事"><?= icon('trash', 15) ?>刪除</button>
</form>
<?php endif; ?>
<?= scenario_datalist() ?>
<?= chars_for_js() ?>
<?php page_foot(['assets/js/admin.js', 'assets/js/richedit.js', 'assets/js/storyimg.js']); ?>
