<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$c = null;
if ($id) {
    $st = db()->prepare('SELECT c.*, p.file AS p_file, p.thumb AS p_thumb FROM characters c LEFT JOIN images p ON p.id = c.portrait_id WHERE c.id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) redirect(url('admin/characters.php'));
}
$v = $c ?: ['name' => '', 'name_sub' => '', 'sheet_url' => '', 'note' => '', 'sort_order' => 0, 'age' => ''];
$v['pl'] = '';
$v['scs'] = $c ? character_scenario_text($id) : '';
if ($c) { $one = [$c]; attach_players($one); $v['pl'] = pl_first($one[0]['pl']); }
$err = '';
$back = back_param();   // 從前台點進來時，存檔後回到原本那一頁
$self = url('admin/character.php?id=' . $id . ($back !== '' ? '&back=' . rawurlencode($back) : ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } else {
        $a = $_POST['action'] ?? 'save';
        if ($a === 'clear_portrait' && $c) {
            db()->prepare('UPDATE characters SET portrait_id = NULL WHERE id = ?')->execute([$id]);
            flash('已取消立繪（圖片仍在圖庫）');
            redirect($self);
        }
        if ($a === 'set_portrait' && $c) {
            set_portrait($id, (int)($_POST['image_id'] ?? 0));
            flash('已設定立繪');
            redirect($self);
        }
        if ($a === 'save') {
            $v['name'] = trim((string)($_POST['name'] ?? ''));
            $v['name_sub'] = trim((string)($_POST['name_sub'] ?? ''));
            $v['sheet_url'] = trim((string)($_POST['sheet_url'] ?? ''));
            $v['note'] = (string)($_POST['note'] ?? '');
            $v['sort_order'] = (int)($_POST['sort_order'] ?? 0);
            $v['pl'] = (string)($_POST['pl'] ?? '');
            $v['age'] = trim((string)($_POST['age'] ?? ''));
            $v['scs'] = (string)($_POST['scs'] ?? '');
            list($sid, $serr) = save_character($id, $v);
            if ($serr) {
                $err = $serr;
            } else {
                $id = $sid;
                $msg = '已儲存';
                // 立繪：上傳檔案或貼網址
                $iid = null; $perr = null;
                if (isset($_FILES['portrait_file']) && $_FILES['portrait_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                    list($iid, $perr) = ingest_upload($_FILES['portrait_file'], 'portrait', [$id], $v['name'] . ' 立繪');
                } elseif (trim((string)($_POST['portrait_url'] ?? '')) !== '') {
                    list($iid, $perr) = ingest_url((string)$_POST['portrait_url'], !empty($_POST['portrait_dl']), 'portrait', [$id], $v['name'] . ' 立繪');
                }
                if ($iid) set_portrait($id, $iid);
                if (isset($_POST['lk_present'])) save_char_links($id, (array)($_POST['lk_id'] ?? []), (array)($_POST['lk_title'] ?? []), (array)($_POST['lk_url'] ?? []));
                if ($perr) flash($msg . '，但立繪沒有設定成功：' . $perr, 'err');
                else flash($msg);
                redirect($back !== '' ? url($back) : url('admin/character.php?id=' . $id));
            }
        }
    }
}

// 相關連結：這位角色已標的網站，和還沒標的（可以從清單加入）
$myLinks = $c ? links_for('c', $id) : [];
$otherLinks = [];
if ($c) {
    $mineIds = array_map(function ($l) { return (int)$l['id']; }, $myLinks);
    foreach (db()->query('SELECT id, title, url, category FROM links ORDER BY (category = \'\'), category, sort_order, title') as $l) if (!in_array((int)$l['id'], $mineIds, true)) $otherLinks[] = $l;
}

$mine = [];
if ($c) { list($mine, ) = image_query(['c' => $id], 1, 60); }
$players = all_players();

page_head($c ? '編輯 ' . $c['name'] : '新增角色', ['admin' => true, 'active' => 'chars']);
?>
<p class="crumb"><?php if ($back !== ''): ?><a href="<?= h(url($back)) ?>">‹ 返回</a>　<a href="<?= h(url('admin/characters.php')) ?>">角色列表</a><?php else: ?><a href="<?= h(url('admin/characters.php')) ?>">‹ 角色列表</a><?php endif; ?><?php if ($c): ?>　<a href="<?= h(url('character.php?id=' . $id)) ?>">前台頁面 ↗</a><?php endif; ?></p>
<h1><?= $c ? '編輯角色' : '新增角色' ?></h1>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="form wide ce-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="ce-grid">
    <label>名稱 *<input name="name" value="<?= h($v['name']) ?>" maxlength="100" required></label>
    <label>別名<input name="name_sub" value="<?= h($v['name_sub']) ?>" maxlength="100" placeholder="英文名等，可不填"></label>
    <div class="ce-pl">
      <label>PL<input name="pl" id="plInput" value="<?= h($v['pl']) ?>" maxlength="100" placeholder="一位"></label>
      <?php if ($players): ?>
      <div class="plpick" data-for="plInput">
        <?php foreach ($players as $p): ?><button type="button" class="chip<?= $p['name'] === $v['pl'] ? ' on' : '' ?>" data-name="<?= h($p['name']) ?>"><?= h($p['name']) ?></button><?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <label>年齡<input name="age" id="ageInput" value="<?= h($v['age']) ?>" maxlength="30" placeholder="可不填"></label>
    <div class="ce-wide">
      <label>角色卡<span class="ce-inline"><input name="sheet_url" id="sheetUrl" type="url" value="<?= h($v['sheet_url']) ?>" placeholder="Google 試算表網址"><button type="button" class="btn sm" id="sheetRead" title="從試算表讀取名稱、PL、年齡與劇本（試算表要設成「知道連結的任何人可檢視」）">讀取</button></span></label>
      <div class="sheet-read"><span class="dim" id="sheetMsg"></span></div>
    </div>
    <label>經歷過的劇本<textarea name="scs" id="scInput" rows="5" placeholder="一行一個，前面可加日期&#10;例如：2024-02-01 深海旅店"><?= h($v['scs']) ?></textarea></label>
    <label>備註<textarea name="note" rows="5"><?= h($v['note']) ?></textarea></label>
  </div>

  <details class="ce-more"<?= $c ? '' : ' open' ?>>
    <summary>更多：相關連結<?= $myLinks ? '（' . count($myLinks) . '）' : '' ?>、立繪、排序</summary>
  <label class="ce-sort">排序<input name="sort_order" type="number" value="<?= (int)$v['sort_order'] ?>" title="數字小的在前面，相同則依建立順序"></label>

  <fieldset class="lkedit">
    <legend>相關連結 <span class="dim" style="font-weight:normal">（名稱空白會自動抓）</span></legend>
    <input type="hidden" name="lk_present" value="1">
    <div id="lkRows">
      <?php foreach ($myLinks as $l): ?>
      <div class="lkrow"><span class="lkgrip" draggable="true" title="拖曳調整順序">⠿</span><input type="hidden" name="lk_id[]" value="<?= (int)$l['id'] ?>"><input name="lk_title[]" value="<?= h($l['title']) ?>" placeholder="網站名稱" maxlength="100"><input name="lk_url[]" value="<?= h($l['url']) ?>" placeholder="https://…"><button type="button" class="btn sm ghost lkrm" title="移除（只拿掉這位角色的標記，網站本身還在常用網站）" aria-label="移除">✕</button></div>
      <?php endforeach; ?>
    </div>
    <div class="lkadd">
      <button type="button" class="btn sm" id="lkNew">＋ 新增連結</button>
      <?php if ($otherLinks): ?>
      <select id="lkPick"><option value="">或從常用網站加入…</option>
        <?php foreach ($otherLinks as $l): ?><option value="<?= (int)$l['id'] ?>" data-url="<?= h($l['url']) ?>"><?= h(($l['category'] !== '' ? $l['category'] . '｜' : '') . $l['title']) ?></option><?php endforeach; ?>
      </select>
      <?php endif; ?>
    </div>
  </fieldset>

  <fieldset id="portraitBox">
    <legend>立繪 <span class="dim" style="font-weight:normal">（也可以把圖片拖到這頁任何地方）</span></legend>
    <div class="cur-portrait" id="dropPreview" hidden><img alt=""><span class="loading">已選好新立繪，按「儲存」後生效。</span></div>
    <?php if ($c && $c['p_file']): ?>
      <div class="cur-portrait"><img src="<?= h(asset($c['p_thumb'] ?: $c['p_file'])) ?>" alt=""><span class="dim">目前的立繪。上傳或貼網址會取代它。</span></div>
    <?php endif; ?>
    <label>上傳圖片<input type="file" name="portrait_file" id="portraitFile" accept="image/*"></label>
    <label>或貼圖片網址<input name="portrait_url" id="portraitUrl" placeholder="https://…"></label>
    <label class="check"><input type="checkbox" name="portrait_dl" value="1" checked> 網址圖片下載到本機</label>
  </fieldset>
  </details>

  <div class="actions"><button class="btn primary">儲存</button></div>
</form>
<?php if ($c): ?>
<form method="post" action="<?= h(url('admin/characters.php')) ?>" class="inline del-char" onsubmit="return confirm('確定刪除「<?= h(addslashes($c['name'])) ?>」？圖片會保留，只移除標記。');">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
  <button class="btn sm icx ghost danger-t" title="刪除這位角色"><?= icon('trash', 15) ?>刪除</button>
</form>
<?php endif; ?>

<?php if ($c): ?>
  <?php if ($c['p_file']): ?>
  <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="clear_portrait"><button class="btn ghost sm">取消立繪設定</button></form>
  <?php endif; ?>
  <h2>已標記的圖片 <small><?= count($mine) ?><?= count($mine) >= 60 ? '+' : '' ?></small></h2>
  <?php if (!$mine): ?>
    <p class="empty">這位角色還沒有標記任何圖片。到<a href="<?= h(url('admin/images.php?c=none')) ?>">圖片整理</a>幫圖片加上這個角色後，就能在這裡選。</p>
  <?php else: ?>
    <div class="pick-grid">
    <?php foreach ($mine as $im): ?>
      <a class="pickimg <?= (int)$c['portrait_id'] === (int)$im['id'] ? 'on' : '' ?>" href="<?= h(url('admin/image.php?id=' . (int)$im['id'])) ?>" title="<?= (int)$c['portrait_id'] === (int)$im['id'] ? '目前的立繪・' : '' ?>開啟這張圖片"><img src="<?= h(img_url($im)) ?>" alt=""></a>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
<script>
// 點「已有的 PL」按鈕，直接填入（每個角色只有一位 PL）
document.addEventListener('click', function (e) {
  var b = e.target.closest('.plpick .chip');
  if (!b) return;
  document.getElementById(b.parentNode.getAttribute('data-for')).value = b.getAttribute('data-name');
  [].forEach.call(b.parentNode.children, function (x) { x.classList.toggle('on', x === b); });
});
// 拖圖片當立繪、選了檔案或貼了網址時，把「更多」打開，才看得到預覽
(function () {
  var more = document.querySelector('.ce-more'); if (!more) return;
  function open() { more.open = true; }
  document.addEventListener('drop', open);
  ['portraitFile', 'portraitUrl'].forEach(function (id) { var x = document.getElementById(id); if (x) x.addEventListener('change', open); });
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
<script>
AdminKit.pageDrop('放開就設為立繪', function (files, links) {
  var box = document.getElementById('portraitBox'), pv = document.getElementById('dropPreview');
  if (files.length) {
    var dt = new DataTransfer(); dt.items.add(files[0]);
    document.getElementById('portraitFile').files = dt.files;
    document.getElementById('portraitUrl').value = '';
    pv.querySelector('img').src = URL.createObjectURL(files[0]);
  } else {
    var u = links.split('\n')[0];
    document.getElementById('portraitUrl').value = u;
    document.getElementById('portraitFile').value = '';
    pv.querySelector('img').src = u;
  }
  pv.hidden = false;
  box.scrollIntoView({ behavior: 'smooth', block: 'center' });
});
// 相關連結：新增一列、從常用網站加入、移除；貼網址後名稱空白就自動抓
(function () {
  var rows = document.getElementById('lkRows');
  if (!rows) return;
  function row(id, title, url) {
    var d = document.createElement('div'); d.className = 'lkrow';
    d.innerHTML = '<span class="lkgrip" draggable="true" title="拖曳調整順序">⠿</span><input type="hidden" name="lk_id[]"><input name="lk_title[]" placeholder="網站名稱（空白會自動抓）" maxlength="100"><input name="lk_url[]" placeholder="https://…"><button type="button" class="btn sm ghost lkrm" title="移除（只拿掉這位角色的標記，網站本身還在常用網站）" aria-label="移除">✕</button>';
    d.children[1].value = id; d.children[2].value = title; d.children[3].value = url;
    rows.appendChild(d); return d;
  }
  document.getElementById('lkNew').onclick = function () { row('0', '', '').children[3].focus(); };
  // 拖曳 ⠿ 調整順序（儲存後就是角色頁的順序）
  var dragRow = null;
  rows.addEventListener('dragstart', function (e) {
    var g = e.target.closest && e.target.closest('.lkgrip'); if (!g) return;
    dragRow = g.parentNode; e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/x-lk-row', '1'); } catch (er) {}
    e.dataTransfer.setDragImage(dragRow, 12, 12);
    setTimeout(function () { if (dragRow) dragRow.classList.add('lk-moving'); }, 0);
  });
  rows.addEventListener('dragover', function (e) {
    if (!dragRow) return;
    e.preventDefault(); e.stopPropagation();
    var r = e.target.closest && e.target.closest('.lkrow');
    if (!r || r === dragRow) return;
    var b = r.getBoundingClientRect();
    rows.insertBefore(dragRow, e.clientY < b.top + b.height / 2 ? r : r.nextSibling);
  });
  rows.addEventListener('drop', function (e) { if (dragRow) { e.preventDefault(); e.stopPropagation(); } });
  document.addEventListener('dragend', function () { if (dragRow) { dragRow.classList.remove('lk-moving'); dragRow = null; } });
  var pick = document.getElementById('lkPick');
  if (pick) pick.onchange = function () {
    var o = pick.options[pick.selectedIndex]; if (!o.value) return;
    row(o.value, o.text.replace(/^.*｜/, ''), o.getAttribute('data-url'));
    o.remove(); pick.selectedIndex = 0;
  };
  rows.addEventListener('click', function (e) { var b = e.target.closest('.lkrm'); if (b) b.parentNode.remove(); });
  rows.addEventListener('change', function (e) {
    var u = e.target; if (u.name !== 'lk_url[]') return;
    var t = u.previousElementSibling, v = u.value.trim();
    if (!v || t.value.trim()) return;
    var fd = new FormData(); fd.append('do', 'link_title'); fd.append('url', v); fd.append('csrf', APP.csrf);
    t.placeholder = '正在抓網站名稱…';
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (r) { t.placeholder = '網站名稱（空白會自動抓）'; if (!t.value.trim() && r && (r.title || r.host)) t.value = r.title || r.host; })
      .catch(function () { t.placeholder = '網站名稱（空白會自動抓）'; });
  });
})();
AdminKit.bindSheet(document.getElementById('sheetUrl'), document.querySelector('input[name=name]'), document.getElementById('plInput'), document.getElementById('sheetMsg'), document.getElementById('sheetRead'), document.getElementById('ageInput'), document.getElementById('scInput'));
</script>
