<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require __DIR__ . '/../inc/storezip.php';
require __DIR__ . '/../inc/update.php';
require_admin();
list($upd) = update_latest(false);   // 6 小時內查過就用暫存，不會每次都連 GitHub
$updNew = $upd && ver_newer($upd['tag'], APP_VERSION);

$n = db()->query(
    'SELECT (SELECT COUNT(*) FROM characters WHERE is_other = 0) AS chars,
            (SELECT COUNT(*) FROM images) AS imgs,
            (SELECT COUNT(*) FROM stories) AS stories,
            (SELECT COUNT(*) FROM images i WHERE i.kind NOT IN (\'bg\', \'element\') AND NOT EXISTS (SELECT 1 FROM image_characters x WHERE x.image_id = i.id)) AS untagged,
            (SELECT COUNT(*) FROM characters WHERE is_other = 0 AND portrait_id IS NULL) AS nopic,
            (SELECT COUNT(*) FROM characters WHERE is_other = 0 AND sheet_url = \'\') AS nosheet'
)->fetch();

$upDir = ROOT . '/uploads';
$checks = [
    ['GD 圖片擴充（產生縮圖）', function_exists('imagecreatefromstring'), '沒有 GD 時不會產生縮圖，列表頁會直接載入原圖，較慢'],
    ['WebP 縮圖支援', function_exists('imagewebp'), '沒有時，WebP 圖片的縮圖會存成 PNG，不影響使用'],
    ['curl 擴充（網址下載圖片）', function_exists('curl_init'), '沒有時只能用上傳檔案，或把網址存成外部連結'],
    ['curl 憑證檔', ca_bundle() !== '' || ini_get('curl.cainfo') !== '', '找不到時，https 網址下載可能失敗（錯誤 60），需在 php.ini 設定 curl.cainfo'],
    ['uploads 資料夾可寫入', is_dir($upDir) && is_writable($upDir), '請確認 ' . $upDir . ' 存在且可寫入'],
];

page_head('總覽', ['admin' => true, 'active' => 'dash']);
?>
<h1>總覽</h1>
<?php if ($updNew): ?><div class="flash ok">有新版本 <b><?= h($upd['tag']) ?></b>　<a href="<?= h(url('admin/update.php')) ?>">前往更新 ›</a></div><?php endif; ?>
<div class="dashgrid">
<div class="dcol">
<div class="stats">
  <div><b><?= (int)$n['chars'] ?></b><span>角色</span></div>
  <div><b><?= (int)$n['imgs'] ?></b><span>圖片</span></div>
  <div><b><?= (int)$n['stories'] ?></b><span>故事</span></div>
  <div><b><?= (int)$n['untagged'] ?></b><span>未標記角色的圖片</span><?php if ($n['untagged']): ?><a href="<?= h(url('admin/images.php?c=none')) ?>">去整理 ›</a><?php endif; ?></div>
  <div><b><?= (int)$n['nopic'] ?></b><span>還沒有立繪的角色</span></div>
  <div><b><?= (int)$n['nosheet'] ?></b><span>還沒填角色卡連結</span></div>
</div>

<?php
  $curTex = site_texture(); $sbg = site_bg(); $uo = ui_opacity();
  // 全部「背景」圖片：共用（沒標角色）的排前面，標了角色的接在後面並寫上是誰的
  $bgImgs = db()->query("SELECT i.id, i.file, i.thumb, i.title, (SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR '、') FROM image_characters ic JOIN characters c ON c.id = ic.character_id WHERE ic.image_id = i.id) AS who
                         FROM images i WHERE i.kind = 'bg' ORDER BY (who IS NOT NULL), i.id DESC LIMIT 80")->fetchAll();
  // 選擇區的排列：先分「共用／角色的」，同一組裡照拖曳排好的順序，沒排過的新圖放在該組最前面
  $bgOrder = json_decode(setting('site_bg_order', '[]'), true); $bgOrder = is_array($bgOrder) ? array_flip(array_map('intval', $bgOrder)) : [];
  foreach ($bgImgs as $i => &$m) { $m['_g'] = $m['who'] === null ? 0 : 1; $m['_o'] = isset($bgOrder[(int)$m['id']]) ? $bgOrder[(int)$m['id']] + 1 : 0; $m['_i'] = $i; } unset($m);
  usort($bgImgs, function ($a, $b) { return [$a['_g'], $a['_o'], $a['_i']] <=> [$b['_g'], $b['_o'], $b['_i']]; });
?>
<details class="envbox pers" data-remember="pers" open>
<summary><h2 class="first">個人化</h2></summary>
<?php list($gkNow, $fbNow) = text_boost_k(); $accNow = site_accent(); ?>
<div class="pers-box" id="persBox">
  <section class="pgroup panel pg-bg">
    <div class="pfield"><span class="pname" title="用 CSS 畫的淡淡紋理，不用圖片">紋理</span>
      <div class="texpick" id="texPick" role="radiogroup" aria-label="背景紋理">
        <?php foreach (TEXTURES as $k => $label): ?><button type="button" role="radio" class="texopt<?= $k === $curTex ? ' on' : '' ?>" data-tex-val="<?= h($k) ?>" aria-checked="<?= $k === $curTex ? 'true' : 'false' ?>" title="<?= h($label) ?>"><span class="texsw" data-tex="<?= h($k) ?>"></span><?= h($label) ?></button><?php endforeach; ?>
      </div>
    </div>
    <div class="pfield"><span class="pname" title="疊在紋理上面，所有頁面共用；角色頁有自己的背景圖時以角色的為主">背景圖</span>
      <div class="pinline">
        <button type="button" class="sbg-cur" id="sbgCur" title="更換背景圖" aria-expanded="false"><?php if ($sbg): ?><img src="<?= h($sbg['thumb']) ?>" alt=""><?php else: ?><span class="dim">無</span><?php endif; ?></button>
        <?php if ($sbg): ?><button type="button" class="btn sm" id="sbgAdj" title="調整明顯程度、位置、縮放（和角色頁的背景調整一樣）">調整</button><button type="button" class="btn sm ghost" id="sbgOff" title="不用背景圖">✕</button><?php else: ?><span class="dim">點左邊選一張或上傳</span><?php endif; ?>
      </div>
    </div>
    <div class="sbg-pick" id="sbgPick" hidden>
      <div class="sbg-mats">
        <span class="sbg-sep">共用</span>
        <label class="sbg-mat sbg-up" title="上傳新的共用背景圖（也可以把圖片拖進這裡）">＋<input type="file" id="sbgFile" accept="image/*" hidden></label>
        <?php $sepDone = false; foreach ($bgImgs as $m): $isShared = $m['who'] === null; ?>
        <?php if (!$isShared && !$sepDone): $sepDone = true; ?><span class="sbg-sep">角色的</span><?php endif; ?>
        <button type="button" draggable="true" data-grp="<?= $m['_g'] ?>" class="sbg-mat<?= $sbg && $sbg['id'] === (int)$m['id'] ? ' on' : '' ?>" data-sbg="<?= (int)$m['id'] ?>" title="<?= h($m['title'] . ($isShared ? '' : '（' . $m['who'] . '）')) ?>"><img src="<?= h(asset($m['thumb'] ?: $m['file'])) ?>" alt="" loading="lazy"><?php if (!$isShared): ?><i><?= h($m['who']) ?></i><?php endif; ?></button>
        <?php endforeach; ?>
      </div>
      <div class="dim sbg-lab">點一張就套用；拖曳可以排順序。把圖片檔或網頁上的圖片拖到這裡就會新增成共用背景。</div>
    </div>
  </section>
  <section class="pgroup panel pg-theme">
    <h3>顏色</h3>
    <span class="pname" title="按鈕、標籤、連結的顏色">主題色</span>
    <div class="accpick" id="accPick">
      <label class="accsw accown<?= $accNow !== '' ? ' on' : '' ?>" title="點一下挑顏色"<?= $accNow !== '' ? ' style="background:' . h($accNow) . '"' : '' ?>><input type="color" id="accOwn" value="<?= h($accNow !== '' ? $accNow : '#3b6a5b') ?>"></label>
      <span class="dim" id="accHex"><?= $accNow !== '' ? h($accNow) : '預設（綠）' ?></span>
      <button type="button" class="btn sm ghost" id="accReset"<?= $accNow === '' ? ' hidden' : '' ?>>回到預設</button>
    </div>
    <span class="pname" title="卡片、按鈕的底色。淺色模式和深色模式各自設定，改的是現在看到的這個模式">介面色<span class="dim" id="panMode"></span></span>
    <div class="accpick" id="panPick" data-l="<?= h(panel_color('l')) ?>" data-d="<?= h(panel_color('d')) ?>">
      <label class="accsw accown" id="panSw" title="點一下挑顏色"><input type="color" id="panOwn"></label>
      <span class="dim" id="panHex"></span>
      <button type="button" class="btn sm ghost" id="panReset" hidden>回到預設</button>
    </div>
    <div class="accdemo"><span class="btn sm primary">按鈕</span><span class="pl">角色標籤</span><a href="javascript:void(0)">連結文字</a></div>
  </section>
  <section class="pgroup panel">
    <h3>介面 <small class="dim">背景比較花、字不好讀時調整</small></h3>
    <label class="pslider" title="卡片、按鈕底色的不透明度；選單和彈出視窗維持不透明"><span>不透明度<b id="uiOpV"><?= $uo ?>%</b></span><input type="range" id="uiOp" min="0" max="100" value="<?= $uo ?>"></label>
    <label class="pslider" title="字周圍那圈底色有多寬；拉到最左就是不用"><span>光暈<b id="gkRV"><?= $gkNow ? $gkNow . '%' : '關' ?></b></span><input type="range" id="gkR" min="0" max="250" value="<?= $gkNow ?>"></label>
    <label class="pslider" title="半透明卡片後面的背景模糊多少；拉到最左就是不用"><span>霧面<b id="fbRV"><?= $fbNow ? $fbNow . 'px' : '關' ?></b></span><input type="range" id="fbR" min="0" max="30" value="<?= $fbNow ?>"></label>
  </section>
  <div class="dim pmsg" id="persMsg"></div>
</div>
</details>
<script>
(function () {
  var box = document.getElementById('persBox'), msg = document.getElementById('persMsg');
  function post(data) { var fd = new FormData(); for (var k in data) fd.append(k, data[k]); fd.append('csrf', APP.csrf); return fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function said(r, ok) { msg.textContent = r && r.ok ? ok : ((r && r.msg) || '儲存失敗'); }
  // 紋理：點了這頁先換，同時儲存
  var tp = document.getElementById('texPick');
  tp.addEventListener('click', function (e) {
    var b = e.target.closest('[data-tex-val]'); if (!b) return;
    var v = b.getAttribute('data-tex-val');
    [].forEach.call(tp.children, function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
    if (v) document.body.setAttribute('data-tex', v); else document.body.removeAttribute('data-tex');
    post({ do: 'site_texture', tex: v }).then(function (r) { said(r, '已套用「' + b.textContent.trim() + '」紋理。'); });
  });
  // 背景圖：點縮圖展開選擇區；選一張、上傳或拖進來就套用
  var pick = document.getElementById('sbgPick'), cur = document.getElementById('sbgCur');
  cur.onclick = function () { pick.hidden = !pick.hidden; cur.setAttribute('aria-expanded', pick.hidden ? 'false' : 'true'); };
  function setBg(id) { msg.textContent = '套用中…'; post({ do: 'site_bg', id: id }).then(function (r) { if (r.ok) location.reload(); else said(r); }); }
  function upload(f) {
    // 有些圖片格式（例如 .jfif、.avif）瀏覽器給不出類型，改看副檔名
    if (!f || !(/^image\//.test(f.type) || /\.(jpe?g|jfif|png|gif|webp|avif|bmp)$/i.test(f.name))) { msg.textContent = '請選擇圖片檔'; return; }
    msg.textContent = '上傳中…';
    var fd = new FormData(); fd.append('do', 'upload'); fd.append('kind', 'bg'); fd.append('file', f); fd.append('csrf', APP.csrf);
    // 總覽頁沒有載入 admin.js，這裡自己送；回應不是 JSON（PHP 錯誤頁）時把原因擷取出來顯示
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, msg: '伺服器錯誤' + (r.status >= 400 ? '（HTTP ' + r.status + '）' : '') + '：' + t.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200) }; } }); })
      .then(function (r) { if (r.ok && r.id) setBg(r.id); else msg.textContent = r.msg || '上傳失敗'; },
            function (e) { msg.textContent = '連線失敗（' + e + '）'; });
  }
  // 選檔：change／input 事件都接；有些瀏覽器選完不會觸發事件，所以回到頁面時也檢查一次有沒有選到檔案
  var fileIn = document.getElementById('sbgFile'), waiting = false;
  function took() { waiting = false; var f = fileIn.files && fileIn.files[0]; if (!f) return; fileIn.value = ''; upload(f); }
  fileIn.addEventListener('change', took);
  fileIn.addEventListener('input', took);
  fileIn.addEventListener('click', function () { waiting = true; msg.textContent = '請在視窗裡選一張圖片…'; });
  window.addEventListener('focus', function () {
    if (!waiting) return;
    setTimeout(function () { if (!waiting) return; if (fileIn.files && fileIn.files[0]) took(); else { waiting = false; msg.textContent = '沒有收到檔案（如果有選卻沒反應，可以改把圖片拖進這個框）。'; } }, 400);
  });
  var off = document.getElementById('sbgOff'); if (off) off.onclick = function () { setBg(0); };
  pick.addEventListener('click', function (e) { var b = e.target.closest('[data-sbg]'); if (b) setBg(b.getAttribute('data-sbg')); });
  // 拖進來新增：圖片檔直接上傳；網頁上的圖片（網址）就下載回來。選擇區裡自己拖曳排序時不算
  var sorting = null, upTile = box.querySelector('.sbg-up');
  function outside(e) { var t = e.dataTransfer && [].slice.call(e.dataTransfer.types || []); return !sorting && t && (t.indexOf('Files') > -1 || t.indexOf('text/uri-list') > -1); }
  box.addEventListener('dragover', function (e) {
    if (!outside(e)) return;
    e.preventDefault(); e.stopPropagation(); e.dataTransfer.dropEffect = 'copy';
    box.classList.add('over'); if (upTile) upTile.classList.toggle('hot', !!(e.target.closest && e.target.closest('.sbg-up')));
    if (pick.hidden) { pick.hidden = false; cur.setAttribute('aria-expanded', 'true'); }
    msg.textContent = '放開就新增成共用背景';
  });
  box.addEventListener('dragleave', function (e) { if (!box.contains(e.relatedTarget)) { box.classList.remove('over'); if (upTile) upTile.classList.remove('hot'); if (msg.textContent === '放開就新增成共用背景') msg.textContent = ''; } });
  box.addEventListener('drop', function (e) {
    if (!outside(e)) return;
    e.preventDefault(); e.stopPropagation(); box.classList.remove('over'); if (upTile) upTile.classList.remove('hot');
    if (e.dataTransfer.files.length) { upload(e.dataTransfer.files[0]); return; }
    var u = (e.dataTransfer.getData('text/uri-list') || '').split(/\r?\n/).filter(function (x) { return /^https?:\/\//i.test(x); })[0];
    if (!u) { msg.textContent = '沒有拿到圖片'; return; }
    msg.textContent = '下載中…';
    post({ do: 'add_url', url: u, download: 1, kind: 'bg' }).then(function (r) { if (r.ok && r.id) setBg(r.id); else said(r); }, function () { msg.textContent = '下載失敗'; });
  });
  // 選擇區：拖曳排序（只在同一組裡移動），放開就儲存
  var mats = pick.querySelector('.sbg-mats');
  mats.addEventListener('dragstart', function (e) {
    var b = e.target.closest && e.target.closest('[data-sbg]'); if (!b) return;
    sorting = b; e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/x-sbg', b.getAttribute('data-sbg')); } catch (er) {}
    setTimeout(function () { if (sorting) sorting.classList.add('moving'); }, 0);
  });
  mats.addEventListener('dragover', function (e) {
    if (!sorting) return;
    e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    var t = e.target.closest && e.target.closest('[data-sbg]');
    if (!t || t === sorting || t.getAttribute('data-grp') !== sorting.getAttribute('data-grp')) return;
    var r = t.getBoundingClientRect();
    mats.insertBefore(sorting, e.clientX < r.left + r.width / 2 ? t : t.nextSibling);
  });
  mats.addEventListener('drop', function (e) { if (sorting) e.preventDefault(); });
  document.addEventListener('dragend', function () {
    if (!sorting) return;
    sorting.classList.remove('moving'); sorting = null;
    var ids = [].map.call(mats.querySelectorAll('[data-sbg]'), function (b) { return +b.getAttribute('data-sbg'); });
    post({ do: 'site_bg', order: JSON.stringify(ids) }).then(function (r) { said(r, '已儲存順序。'); });
  });
  // 調整：開啟和角色頁一樣的背景調整面板
  var adj = document.getElementById('sbgAdj');
  if (adj) adj.onclick = function () {
    window.BgAdjust({
      bg: document.querySelector('.sitebg'), title: '調整網站背景', pm: 2,
      v: <?= json_encode($sbg ? ['op' => $sbg['op'], 'x' => $sbg['x'], 'y' => $sbg['y'], 'z' => $sbg['z'], 'fit' => $sbg['fit']] : new stdClass()) ?>,
      defaults: { op: 18, x: 50, y: 50, z: 100, fit: 'cover' }, defaultsTip: '明顯程度 18%、置中、填滿、縮放 100%（按儲存才會生效）',
      save: function (v) { return post({ do: 'site_bg', op: Math.round(v.op), x: v.x, y: v.y, z: Math.round(v.z), fit: v.fit }).then(function (r) { said(r, '已儲存背景設定。'); return r; }); }
    });
  };
  // 兩條滑桿：拖的時候這頁先預覽，放開才儲存
  var layer = document.querySelector('.sitebg');
  function slider(id, onInput, save) {
    var r = document.getElementById(id), v = document.getElementById(id + 'V');
    r.addEventListener('input', function () { v.textContent = r.value + '%'; onInput(r.value); });
    r.addEventListener('change', function () { save(r.value); });
  }
  slider('uiOp', function (x) { document.documentElement.style.setProperty('--ui-op', x + '%'); }, function (x) { post({ do: 'ui_op', v: x }).then(function (r) { said(r, '已儲存介面不透明度。'); }); });
  // 主題色：點色塊或自己挑，這頁先換，同時儲存
  var ap = document.getElementById('accPick'), own = document.getElementById('accOwn'), root = document.documentElement;
  function ink(hex, w) { var c = [1, 3, 5].map(function (i) { var v = parseInt(hex.substr(i, 2), 16); return v + (255 - v) * w; }); return (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255 > 0.55 ? '#14201b' : '#fff'; }
  function setAcc(hex, btn) {
    if (btn) btn.classList.add('on');
    if (hex) { root.style.setProperty('--accent-user', hex); root.style.setProperty('--accent-ink-l', ink(hex, 0)); root.style.setProperty('--accent-ink-d', ink(hex, 0.22)); root.setAttribute('data-accent', ''); }
    else root.removeAttribute('data-accent');
  }
  function saveAcc(hex) { post({ do: 'accent', v: hex }).then(function (r) { said(r, hex ? '已換成主題色 ' + hex + '。' : '已回到預設主題色。'); }); }
  var accHex = document.getElementById('accHex'), accReset = document.getElementById('accReset');
  own.addEventListener('input', function () { var l = own.parentNode; l.style.background = own.value; setAcc(own.value, l); accHex.textContent = own.value; });
  own.addEventListener('change', function () { saveAcc(own.value); accReset.hidden = false; });
  accReset.onclick = function () { var l = own.parentNode; l.style.background = ''; l.classList.remove('on'); setAcc('', null); accHex.textContent = '預設（綠）'; accReset.hidden = true; saveAcc(''); };
  // 介面色：淺色、深色模式各存一個，改的是目前這個模式
  var pp = document.getElementById('panPick'), pOwn = document.getElementById('panOwn'), pSw = document.getElementById('panSw'), pHex = document.getElementById('panHex'), pReset = document.getElementById('panReset');
  var DEF = { l: '#fbfaf7', d: '#1f2224' };
  function pmode() { return root.getAttribute('data-theme') === 'dark' ? 'd' : 'l'; }
  function pShow() {
    var m = pmode(), v = pp.getAttribute('data-' + m);
    document.getElementById('panMode').textContent = m === 'd' ? '（深色模式）' : '（淺色模式）';
    pOwn.value = v || DEF[m]; pSw.style.background = v || ''; pSw.classList.toggle('on', !!v);
    pHex.textContent = v || '預設'; pReset.hidden = !v;
  }
  function pApply(m, v) {
    if (v) { root.style.setProperty('--panel-user-' + m, v); root.setAttribute('data-panel-' + m, ''); }
    else { root.style.removeProperty('--panel-user-' + m); root.removeAttribute('data-panel-' + m); }
  }
  pOwn.addEventListener('input', function () { var m = pmode(); pSw.style.background = pOwn.value; pHex.textContent = pOwn.value; pApply(m, pOwn.value); });
  pOwn.addEventListener('change', function () { var m = pmode(); pp.setAttribute('data-' + m, pOwn.value); pShow(); post({ do: 'panel_color', mode: m, v: pOwn.value }).then(function (r) { said(r, '已儲存介面色。'); }); });
  pReset.onclick = function () { var m = pmode(); pp.setAttribute('data-' + m, ''); pApply(m, ''); pShow(); post({ do: 'panel_color', mode: m, v: '' }).then(function (r) { said(r, '介面色已回到預設。'); }); };
  new MutationObserver(pShow).observe(root, { attributes: true, attributeFilter: ['data-theme'] });   // 切換深淺色時，顯示那個模式的設定
  pShow();
  // 光暈、霧面強度：拖的時候這頁先預覽，放開才儲存
  [['gkR', '--gk', function (x) { return x / 100; }, '%', 'gk', '光暈'], ['fbR', '--fb', function (x) { return x + 'px'; }, 'px', 'fb', '霧面']].forEach(function (c) {
    var r = document.getElementById(c[0]), out = document.getElementById(c[0] + 'V');
    r.addEventListener('input', function () {
      out.textContent = +r.value ? r.value + c[3] : '關';
      if (+r.value) document.documentElement.style.setProperty(c[1], c[2](r.value));
      // 拉到 0 就關掉那個效果：依兩條拉桿決定 html 的 data-tb
      var g = +document.getElementById('gkR').value, f = +document.getElementById('fbR').value, t = g ? (f ? 'frost' : 'glow') : (f ? 'blur' : '');
      if (t) document.documentElement.setAttribute('data-tb', t); else document.documentElement.removeAttribute('data-tb');
    });
    r.addEventListener('change', function () { var d = { do: 'text_boost_k' }; d[c[4]] = r.value; post(d).then(function (x) { said(x, '已儲存' + c[5] + '。'); }); });
  });
})();
</script>

<?php
  // 快速開始：做過的步驟畫刪除線；資料已經有了、或點過那一步，都算做過。全部做過整塊就消失
  $qsDone = json_decode(setting('qs_done', '[]'), true); $qsDone = is_array($qsDone) ? $qsDone : [];
  $steps = [
      ['chars', $n['chars'] > 0, 'admin/import.php', '整批新增角色', '把角色卡連結整批貼上'],
      ['imgs', $n['imgs'] > 0, 'admin/add.php', '新增圖片', '拖曳上傳或貼網址，同時指定這批圖是哪些角色'],
      ['tidy', $n['imgs'] > 0 && !$n['untagged'], 'admin/images.php?c=none', '整理圖片', '勾選多張圖，一次加上或移除角色（背景、元件不需要標角色）'],
      ['stories', $n['stories'] > 0, 'admin/import_stories.php', '整批新增故事', '貼上「標題、連結、角色」，或到故事頁手動新增'],
  ];
  foreach ($steps as &$st) $st[1] = $st[1] || in_array($st[0], $qsDone, true); unset($st);
  $allDone = !in_array(false, array_column($steps, 1), true);
?>
<?php if (!$allDone): ?>
<h2>快速開始</h2>
<ol class="steps" id="qsList"><?php foreach ($steps as $st): ?><li<?= $st[1] ? ' class="done"' : '' ?>><a href="<?= h(url($st[2])) ?>" data-qs="<?= h($st[0]) ?>"><?= h($st[3]) ?></a>：<?= h($st[4]) ?></li><?php endforeach; ?></ol>
<script>
// 點了某一步就記成做過（下次回總覽會畫刪除線）
document.getElementById('qsList').addEventListener('click', function (e) {
  var a = e.target.closest('[data-qs]'); if (!a) return;
  var fd = new FormData(); fd.append('do', 'qs_done'); fd.append('k', a.getAttribute('data-qs')); fd.append('csrf', APP.csrf);
  if (navigator.sendBeacon) navigator.sendBeacon(APP.base + 'admin/api.php', fd);
  else fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true });
});
</script>
<?php endif; ?>

</div>
<div class="dcol">
<?php $bad = count(array_filter($checks, function ($c) { return !$c[1]; })); ?>
<details class="envbox" data-remember="env"<?= $bad ? ' open data-force' : '' ?>>
<summary><h2 class="first">環境檢查 <small class="<?= $bad ? 'bad' : 'ok' ?>"><?= $bad ? $bad . ' 項需注意' : '全部正常' ?></small></h2></summary>
<table class="tbl">
  <?php foreach ($checks as $c): ?>
    <tr><td><?= h($c[0]) ?></td><td><?= $c[1] ? '<span class="ok">正常</span>' : '<span class="bad">需注意</span>' ?></td><td class="dim"><?= $c[1] ? '' : h($c[2]) ?></td></tr>
  <?php endforeach; ?>
  <tr><td>單檔上傳上限</td><td><?= h(ini_get('upload_max_filesize')) ?></td><td class="dim">單次請求上限 <?= h(ini_get('post_max_size')) ?>；超過時改用網址匯入，或調高 php.ini 的 upload_max_filesize 與 post_max_size</td></tr>
</table>
</details>

<h2>版本</h2>
<p>目前 v<?= h(APP_VERSION) ?>　<a href="<?= h(url('admin/update.php')) ?>">檢查更新 ›</a></p>

<h2>備份</h2>
<p>到<a href="<?= h(url('admin/export.php')) ?>">匯出／回檔</a>下載完整備份，包含資料和圖片。</p>
</div>
</div>
<style>.steps li.done, .steps li.done a { text-decoration: line-through; color: var(--dim); }
.steps li.done::marker { content: "✓  "; color: var(--ok); }
.dashgrid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 8px 32px; align-items: start; }
.dcol h2.first { margin-top: 0; }
.envbox > summary { cursor: pointer; list-style: none; }
.envbox > summary::-webkit-details-marker { display: none; }
.envbox > summary h2::before { content: '▸ '; color: var(--dim); }
.envbox[open] > summary h2::before { content: '▾ '; }
.envbox > summary small { font-size: .8rem; font-weight: normal; }
@media (max-width: 900px) { .dashgrid { grid-template-columns: 1fr; } .dcol h2.first { margin-top: 1.2em; } }</style>
<?php page_foot(['assets/js/bgadjust.js']); ?>
