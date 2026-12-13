<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM images WHERE id = ?');
$st->execute([$id]);
$im = $st->fetch();
if (!$im) redirect(url('admin/images.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $a = $_POST['action'] ?? 'save';
    if ($a === 'delete') {
        delete_images([$id]);
        flash('已刪除圖片');
        redirect(url('admin/images.php'));
    }
    if ($a === 'portrait') {
        set_portrait((int)($_POST['char'] ?? 0), $id);
        flash('已設為立繪');
        redirect(url('admin/image.php?id=' . $id));
    }
    if ($a === 'save') {
        $kind = isset(KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'art';
        $src = trim((string)($_POST['source_url'] ?? ''));
        if ($src !== '' && !preg_match('#^https?://\S+$#i', $src)) $src = '';
        db()->prepare('UPDATE images SET title = ?, kind = ?, note = ?, source_url = ?, nsfw = ?, author = ?, variant = ? WHERE id = ?')
            ->execute([mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200), $kind, (string)($_POST['note'] ?? ''), mb_substr($src, 0, 500), empty($_POST['nsfw']) ? 0 : 1, author_norm($_POST['author'] ?? ''), mb_substr(trim((string)($_POST['variant'] ?? '')), 0, 60), $id]);
        // 日期：欄位值和原本一樣就不動（保留自動擷取的來源）；改了就記為手動，清空則視為沒有日期
        $tk = trim((string)($_POST['taken'] ?? ''));
        $cur = $im['taken_at'] ? substr($im['taken_at'], 0, 10) : '';
        if ($tk !== $cur) {
            if ($tk !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tk) && strtotime($tk)) db()->prepare("UPDATE images SET taken_at = ?, taken_src = 'manual' WHERE id = ?")->execute([$tk . ' 00:00:00', $id]);
            elseif ($tk === '') db()->prepare("UPDATE images SET taken_at = NULL, taken_src = '' WHERE id = ?")->execute([$id]);
        }
        tag_images([$id], ids($_POST['chars'] ?? []), 'set');
        tag_scenarios([$id], (string)($_POST['sc'] ?? ''), 'set');
        flash('已儲存');
        redirect(url('admin/image.php?id=' . $id));
    }
}

$rows = [$im];
attach_chars($rows);
attach_scenarios($rows);
$im = $rows[0];
$selected = array_map(function ($x) { return $x['id']; }, $im['chars']);
$external = preg_match('#^https?://#i', $im['file']);

page_head('編輯圖片', ['admin' => true, 'active' => 'images']);
?>
<p class="crumb"><a href="javascript:history.back()">‹ 返回</a></p>
<h1>編輯圖片</h1>
<div class="two-col">
  <div class="preview"><a href="<?= h(img_url($im, false)) ?>" target="_blank" rel="noopener"><img src="<?= h(img_url($im, false)) ?>" alt=""></a>
    <?php $edShown = editor_url(); ?>
    <p class="mt"><button type="button" class="btn sm icx" id="openEditor" data-id="<?= (int)$im['id'] ?>" data-src="<?= h(img_url($im, false)) ?>" data-name="<?= h(basename(parse_url($im['file'], PHP_URL_PATH) ?: 'image.png')) ?>" ><?= icon('pen', 15) ?>用編輯器開啟</button>
      <span class="dim" id="edStatus" title="編輯完成按「送回網站」，會另存成一張新圖片，原圖不變"></span></p>
    <details class="mt"><summary class="dim">編輯器網址設定</summary>
      <p><input id="edUrl" value="<?= h($edShown) ?>" style="width:100%"> <button type="button" class="btn sm" id="edUrlSave">儲存</button></p>
      <p class="dim">預設是 https://756y.github.io/image-editor/（需是有加上連動功能的版本）。</p>
      <p class="dim">編輯器專案頁面：<a href="https://github.com/756y/image-editor" target="_blank" rel="noopener">github.com/756y/image-editor</a></p></details>
    <p class="dim small"><?= $external ? '外部連結（對方刪除後會看不到）' : h($im['file']) ?></p>
  </div>
  <div>
    <form method="post" class="form ce-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="ce-grid">
        <label class="ce-wide">標題<input name="title" value="<?= h($im['title']) ?>" maxlength="200"></label>
        <label>類型<select name="kind"><?php foreach (KINDS as $k => $label): ?><option value="<?= h($k) ?>" <?= $im['kind'] === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
        <label class="check ce-check" title="縮圖會模糊顯示"><input type="checkbox" name="nsfw" value="1" <?= $im['nsfw'] ? 'checked' : '' ?>> NSFW</label>
        <div class="field ce-wide"><span class="lbl">角色</span><div class="picker" data-name="chars[]" data-selected="<?= h(json_encode($selected)) ?>"></div></div>
        <label>劇本／活動<input name="sc" value="<?= h(implode('、', sc_names($im['sc']))) ?>" list="scList" maxlength="200" autocomplete="off" placeholder="多個用「、」分隔"></label>
        <label>作者<input name="author" value="<?= h($im['author']) ?>" list="aList" maxlength="255" autocomplete="off" placeholder="多位用「、」分隔"></label>
      </div>
      <?php $srcLabel = ['exif' => 'EXIF 拍攝日', 'url' => '網址裡的時間', 'name' => '檔名裡的日期', 'file' => '上傳時檔案的修改日', 'manual' => '手動填寫'];
            $moreHas = array_filter([$im['taken_src'] === 'manual' ? '日期' : '', ($im['variant'] ?? '') !== '' ? '版本' : '', trim((string)$im['note']) !== '' ? '備註' : '', $im['source_url'] !== '' ? '來源' : '']); ?>
      <details class="ce-more">
        <summary>更多：日期、版本、備註、來源網址<?= $moreHas ? '<span class="ce-has">（有填：' . h(implode('、', $moreHas)) . '）</span>' : '' ?></summary>
        <div class="ce-grid">
          <label>日期<input type="date" name="taken" min="1000-01-01" max="9999-12-31" value="<?= h($im['taken_at'] ? substr($im['taken_at'], 0, 10) : '') ?>">
            <span class="dim small"><?= $im['taken_at'] ? '來源：' . h(isset($srcLabel[$im['taken_src']]) ? $srcLabel[$im['taken_src']] : '自動') : '沒有日期，時間軸用上傳日（' . h(substr($im['created_at'], 0, 10)) . '）' ?></span></label>
          <label title="立繪差分用，例如 制服、便服；@1、@2 這種＝沒有名稱的版本">版本<input name="variant" maxlength="60" value="<?= h($im['variant'] ?? '') ?>" placeholder="立繪差分用，例如 制服"></label>
          <label class="ce-wide">備註<textarea name="note" rows="3"><?= h($im['note']) ?></textarea></label>
          <label class="ce-wide">來源網址<input name="source_url" value="<?= h($im['source_url']) ?>"></label>
        </div>
      </details>
      <div class="actions"><button class="btn primary">儲存</button></div>
    </form>

    <?php if ($im['chars']): ?>
    <h3 class="dim small">看這些角色的其他圖片</h3>
    <div class="actions">
      <?php foreach ($im['chars'] as $ch): ?>
        <a class="btn sm" href="<?= h(url('admin/images.php?c=' . (int)$ch['id'] . '&kind=')) ?>"><?= h($ch['name']) ?> ↗</a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <form method="post" class="inline mt" onsubmit="return confirm('確定刪除這張圖片？本機檔案也會一併刪除。');">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm icx danger" title="刪除這張圖片"><?= icon('trash', 15) ?>刪除</button>
    </form>
  </div>
</div>
<?= scenario_datalist() ?>
<?= author_datalist() ?>
<?= chars_for_js() ?>
<?php page_foot(['assets/js/admin.js', 'assets/js/authorpick.js', 'assets/js/editorlink.js']); ?>
