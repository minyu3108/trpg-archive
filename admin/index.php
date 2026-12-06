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
  // 兩個模式各自的全站背景圖（給下面的程式用）
  $sbgs = []; foreach (['l', 'd'] as $mm) { $b = pers_cfg($mm)['sbg']; $sbgs[$mm] = $b ? ['id' => $b['id'], 'thumb' => $b['thumb'], 'op' => $b['op'], 'x' => $b['x'], 'y' => $b['y'], 'z' => $b['z'], 'bl' => $b['bl'], 'fit' => $b['fit']] : null; }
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
<div class="pers-box" id="persBox">
  <p class="pers-mode dim">正在設定：<b id="persModeName"></b>　淺色、深色模式各自一套，按右上角的 ☀ 切換後就能設定另一個模式。</p>
  <section class="pgroup panel pg-bg">
    <div class="pfield"><span class="pname" title="用 CSS 畫的淡淡紋理，不用圖片">紋理</span>
      <div class="texpick" id="texPick" role="radiogroup" aria-label="背景紋理">
        <?php foreach (TEXTURES as $k => $label): ?><button type="button" role="radio" class="texopt" data-tex-val="<?= h($k) ?>" aria-checked="false" title="<?= h($label) ?>"><span class="texsw" data-tex="<?= h($k) ?>"></span><?= h($label) ?></button><?php endforeach; ?>
      </div>
    </div>
    <div class="pfield"><span class="pname" title="疊在紋理上面，所有頁面共用；角色頁有自己的背景圖時以角色的為主">背景圖</span>
      <div class="pinline">
        <button type="button" class="sbg-cur" id="sbgCur" title="更換背景圖" aria-expanded="false"></button>
        <button type="button" class="btn sm" id="sbgAdj" title="調整明顯程度、位置、縮放（和角色頁的背景調整一樣）">調整</button><button type="button" class="btn sm ghost" id="sbgOff" title="不用背景圖">✕</button><span class="dim" id="sbgNone">點左邊選一張或上傳</span>
      </div>
    </div>
    <div class="sbg-pick" id="sbgPick" hidden>
      <div class="sbg-kinds" role="tablist" aria-label="圖片類型"><?php foreach (array_merge(['bg' => KINDS['bg']], array_diff_key(KINDS, ['bg' => 1])) as $k => $lab): ?><button type="button" role="tab" class="chip sm<?= $k === 'bg' ? ' on' : '' ?>" data-sk="<?= h($k) ?>" aria-selected="<?= $k === 'bg' ? 'true' : 'false' ?>"><?= h($lab) ?></button><?php endforeach; ?></div>
      <div class="sbg-who" hidden><select id="sbgWho" aria-label="用角色篩選"></select></div>
      <div class="sbg-mats sbg-other" hidden></div>
      <div class="sbg-mats sbg-main">
        <span class="sbg-sep">共用</span>
        <label class="sbg-mat sbg-up" title="上傳新的共用背景圖（也可以把圖片拖進這裡）">＋<input type="file" id="sbgFile" accept="image/*" hidden></label>
        <?php $sepDone = false; foreach ($bgImgs as $m): $isShared = $m['who'] === null; ?>
        <?php if (!$isShared && !$sepDone): $sepDone = true; ?><span class="sbg-sep">角色的</span><?php endif; ?>
        <button type="button" draggable="true" data-grp="<?= $m['_g'] ?>" class="sbg-mat" data-sbg="<?= (int)$m['id'] ?>" title="<?= h($m['title'] . ($isShared ? '' : '（' . $m['who'] . '）')) ?>"><img src="<?= h(asset($m['thumb'] ?: $m['file'])) ?>" alt="" loading="lazy"><?php if (!$isShared): ?><i><?= h($m['who']) ?></i><?php endif; ?></button>
        <?php endforeach; ?>
      </div>
      <div class="dim sbg-lab" data-bg="點一張就套用；拖曳可以排順序。把圖片檔或網頁上的圖片拖到這裡就會新增成共用背景。">點一張就套用；拖曳可以排順序。把圖片檔或網頁上的圖片拖到這裡就會新增成共用背景。</div>
    </div>
  </section>
  <section class="pgroup panel">
    <h3>介面 <small class="dim">背景比較花、字不好讀時調整</small></h3>
    <label class="pslider" title="卡片、按鈕底色的不透明度；選單和彈出視窗維持不透明"><span>不透明度<b id="uiV"></b></span><input type="range" id="uiR" data-k="ui" min="0" max="100"></label>
    <label class="pslider" title="字周圍那圈底色有多寬；拉到最左就是不用"><span>光暈<b id="gkV"></b></span><input type="range" id="gkR" data-k="gk" min="0" max="250"></label>
    <label class="pslider" title="半透明卡片後面的背景模糊多少；拉到最左就是不用"><span>霧面<b id="fbV"></b></span><input type="range" id="fbR" data-k="fb" min="0" max="30"></label>
  </section>
  <section class="pgroup panel pg-theme">
    <h3>顏色</h3>
    <div class="accdemo" title="調色時看這裡的變化">
      <div class="accdemo-card"><b>卡片標題</b><span>一般文字</span><span class="dim">次要文字・3 筆</span></div>
      <span class="btn sm primary">按鈕</span><span class="pl">角色標籤</span><a href="javascript:void(0)">連結文字</a>
    </div>
    <div class="mgrid">
    <?php foreach (['acc' => ['主題色', '按鈕、標籤、連結的顏色'], 'fg' => ['文字主色', '一般文字的顏色'], 'fg2' => ['文字次色', '日期、數量、說明這類比較淡的字'], 'panel' => ['介面色', '卡片、按鈕的底色'], 'bg' => ['背景色', '頁面最底層的顏色（紋理、背景圖底下）']] as $w => $lab): ?>
    <div class="mitem"><span class="pname" title="<?= h($lab[1]) ?>"><?= h($lab[0]) ?></span>
    <div class="accpick mpick" data-what="<?= $w ?>">
      <button type="button" class="accsw accown" title="點一下挑顏色"></button>
      <span class="dim mhex"></span>
      <button type="button" class="btn sm ghost mreset" hidden>回到預設</button>
    </div></div>
    <?php endforeach; ?>
    </div>
    <input type="color" id="ceInput" class="ce-input" tabindex="-1" aria-hidden="true">
  </section>
  <div class="dim pmsg" id="persMsg"></div>
</div>
</details>
<script>
// 個人化：淺色、深色模式各自一套。設定放在 window.PERS（<head> 的小程式負責套用），這裡改了就直接預覽，同時存到目前這個模式
(function () {
  var box = document.getElementById('persBox'), msg = document.getElementById('persMsg'), root = document.documentElement;
  var P = window.PERS || { l: {}, d: {} }, SBG = <?= json_encode($sbgs, JSON_UNESCAPED_SLASHES) ?>;
  var DEF = { acc: { l: '#3b6a5b', d: '#6fb39d' }, fg: { l: '#222623', d: '#e6e4de' }, fg2: { l: '#636862', d: '#9a9e98' }, panel: { l: '#fbfaf7', d: '#1f2224' }, bg: { l: '#f3f1ec', d: '#16181a' } };
  function M() { return root.getAttribute('data-theme') === 'dark' ? 'd' : 'l'; }
  function C() { return P[M()]; }
  function post(data) { var fd = new FormData(); for (var k in data) fd.append(k, data[k]); fd.append('csrf', APP.csrf); return fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function said(r, ok) { msg.textContent = r && r.ok ? ok : ((r && r.msg) || '儲存失敗'); }
  function save(data, ok) { data.mode = M(); return post(data).then(function (r) { said(r, ok + '（' + (data.mode === 'd' ? '深色' : '淺色') + '模式）'); return r; }); }
  function apply() { if (window.applyPers) window.applyPers(); }
  function ink(hex) { var c = [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); }); return (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255 > 0.55 ? '#14201b' : '#fff'; }

  // 紋理
  var tp = document.getElementById('texPick');
  tp.addEventListener('click', function (e) {
    var b = e.target.closest('[data-tex-val]'); if (!b) return;
    C().tex = b.getAttribute('data-tex-val'); apply(); refresh();
    save({ do: 'site_texture', tex: C().tex }, '已套用「' + b.textContent.trim() + '」紋理');
  });

  // 背景圖：點縮圖展開選擇區；選一張、上傳或拖進來就套用到目前這個模式
  var pick = document.getElementById('sbgPick'), cur = document.getElementById('sbgCur');
  cur.onclick = function () { pick.hidden = !pick.hidden; cur.setAttribute('aria-expanded', pick.hidden ? 'false' : 'true'); };
  function setBg(id) { msg.textContent = '套用中…'; post({ do: 'site_bg', id: id, mode: M() }).then(function (r) { if (r.ok) location.reload(); else said(r); }); }
  document.getElementById('sbgOff').onclick = function () { setBg(0); };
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
  var mats = pick.querySelector('.sbg-main');
  // 類型頁籤：預設是「背景」（可上傳、排序）；其他類型的圖片也能直接拿來當網站背景，點了才去載入
  // 其他類型：先選角色（或「沒標角色」），再列出圖片
  var other = pick.querySelector('.sbg-other'), lab = pick.querySelector('.sbg-lab'), whoBox = pick.querySelector('.sbg-who'), who = document.getElementById('sbgWho'), cache = {}, curK = 'bg', whoSel = {}, NAMES = {};
  function cell(m) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'sbg-mat'; b.setAttribute('data-sbg', m.id);
    b.title = (m.title || '') + (m.who ? '（' + m.who + '）' : '');
    var im = document.createElement('img'); im.src = m.thumb; im.alt = ''; im.loading = 'lazy'; b.appendChild(im);
    if (m.who) { var i = document.createElement('i'); i.textContent = m.who; b.appendChild(i); }
    return b;
  }
  function msgIn(t) { other.innerHTML = '<span class="sbg-sep">' + t + '</span>'; }
  function showWho() {   // 依選到的角色列圖片
    var list = cache[curK] || [], v = who.value;
    whoSel[curK] = v;
    if (v === '') { msgIn('先在上面選一位角色（或「沒標角色」）'); return; }
    var pick2 = list.filter(function (m) { return v === 'all' ? true : v === 'none' ? !m.cids.length : m.cids.indexOf(+v) > -1; });
    other.innerHTML = '';
    if (!pick2.length) { msgIn('沒有圖片'); return; }
    pick2.forEach(function (m) { other.appendChild(cell(m)); });
    refresh();
  }
  function fillWho(list) {
    // 角色選單：沒標角色、全部，接著是有這個類型圖片的角色（圖片多的在前）
    var cnt = {}, names = NAMES, none = 0;
    list.forEach(function (m) { if (!m.cids.length) none++; else m.cids.forEach(function (id) { cnt[id] = (cnt[id] || 0) + 1; }); });
    var ids = Object.keys(cnt).sort(function (a, b) { return cnt[b] - cnt[a] || String(names[a]).localeCompare(String(names[b]), 'zh-Hant'); });
    who.innerHTML = '<option value="">選擇角色…</option>' + (none ? '<option value="none">沒標角色（' + none + '）</option>' : '') + '<option value="all">全部（' + list.length + '）</option>'
      + ids.map(function (id) { return '<option value="' + id + '">' + String(names[id] || ('#' + id)).replace(/[<&]/g, '') + '（' + cnt[id] + '）</option>'; }).join('');
    who.value = whoSel[curK] || '';
    showWho();
  }
  who.addEventListener('change', showWho);
  pick.querySelector('.sbg-kinds').addEventListener('click', function (e) {
    var t = e.target.closest('[data-sk]'); if (!t) return;
    var k = t.getAttribute('data-sk'); curK = k;
    [].forEach.call(this.children, function (x) { x.classList.toggle('on', x === t); x.setAttribute('aria-selected', x === t ? 'true' : 'false'); });
    mats.hidden = k !== 'bg'; other.hidden = whoBox.hidden = k === 'bg';
    lab.textContent = k === 'bg' ? lab.getAttribute('data-bg') : '先選角色再挑圖，點一張就套用成網站背景。圖片本身的類型不會改變。';
    if (k === 'bg') return;
    if (cache[k]) { fillWho(cache[k]); return; }
    who.innerHTML = ''; msgIn('載入中…');
    post({ do: 'img_list', kind: k }).then(function (r) { if (r.ok) { cache[k] = r.imgs; NAMES = r.names || NAMES; if (curK === k) fillWho(r.imgs); } else msgIn(r.msg || '載入失敗'); },
                                          function () { msgIn('載入失敗'); });
  });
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
  document.getElementById('sbgAdj').onclick = function () {
    var m = M(), b = SBG[m]; if (!b) return;
    window.BgAdjust({
      bg: document.querySelector('.sitebg.sb-' + m), title: '調整網站背景（' + (m === 'd' ? '深色' : '淺色') + '模式）', pm: 2,
      v: { op: b.op, x: b.x, y: b.y, z: b.z, fit: b.fit, bl: b.bl || 0 },
      defaults: { op: 18, x: 50, y: 50, z: 100, fit: 'cover', bl: 0 }, defaultsTip: '明顯程度 18%、置中、填滿、縮放 100%、不模糊（按儲存才會生效）',
      save: function (v) {
        return post({ do: 'site_bg', mode: m, op: Math.round(v.op), x: v.x, y: v.y, z: Math.round(v.z), bl: Math.round(v.bl), fit: v.fit }).then(function (r) {
          if (r.ok) { b.op = Math.round(v.op); b.x = v.x; b.y = v.y; b.z = Math.round(v.z); b.bl = Math.round(v.bl); b.fit = v.fit; }
          said(r, '已儲存背景設定（' + (m === 'd' ? '深色' : '淺色') + '模式）'); return r;
        });
      }
    });
  };

  // 三條拉桿：拖的時候先預覽，放開才儲存
  var UNIT = { ui: '%', gk: '%', fb: 'px' };
  [].forEach.call(document.querySelectorAll('.pslider input'), function (r) {
    var k = r.getAttribute('data-k');
    r.addEventListener('input', function () { C()[k] = +r.value; apply(); refresh(); });
    r.addEventListener('change', function () {
      if (k === 'ui') save({ do: 'ui_op', v: r.value }, '已儲存介面不透明度');
      else { var d = { do: 'text_boost_k' }; d[k] = r.value; save(d, k === 'gk' ? '已儲存光暈' : '已儲存霧面'); }
    });
  });

  // 主題色、介面色、背景色
  var NAME = { acc: '主題色', fg: '文字主色', fg2: '文字次色', panel: '介面色', bg: '背景色' };
  // 調色：用瀏覽器的調色盤，但固定從畫面右側、預覽的下方打開，才不會蓋住預覽
  var SET = {}, STORE = {}, EW = null, ceIn = document.getElementById('ceInput'), demo = document.querySelector('.pg-theme .accdemo');
  function edPlace() {
    var r = demo.getBoundingClientRect();
    // 定位點放在「顏色」框的右邊緣外側；右邊空間不夠（約 240px）就貼著框內右側
    var sec = demo.closest('.pg-theme').getBoundingClientRect(), x = sec.right + 6;
    if (x + 240 > innerWidth) x = Math.max(0, sec.right - 240);
    ceIn.style.left = Math.round(x) + 'px'; ceIn.style.right = 'auto';
    ceIn.style.top = Math.round(r.bottom + 8) + 'px';
  }
  function edOpen(w) {
    EW = w; ceIn.value = C()[w] || DEF[w][M()];
    [].forEach.call(document.querySelectorAll('.mpick'), function (x) { x.classList.toggle('editing', x.getAttribute('data-what') === w); });
    // 先把定位點擺好並強制重排，等瀏覽器真的用新位置畫出來（約 0.1 秒）才打開；
    // 第一次若直接打開，瀏覽器會用舊的預設位置（右上角），之後才會是對的
    function show() { edPlace(); void ceIn.offsetWidth; try { ceIn.showPicker(); } catch (e) { ceIn.click(); } }
    edPlace();
    var scrolled = demo.getBoundingClientRect().bottom > innerHeight * 0.45;
    // 預覽太靠下面時，先把顏色區捲到上方（預覽會黏在頂端），再定位
    if (scrolled) demo.closest('.pg-theme').scrollIntoView({ block: 'start' });
    edPlace(); void ceIn.offsetWidth;
    setTimeout(show, scrolled ? 160 : 90);
  }
  ceIn.addEventListener('input', function () { if (EW) SET[EW](ceIn.value); });
  ceIn.addEventListener('change', function () { if (EW) STORE[EW](ceIn.value); [].forEach.call(document.querySelectorAll('.mpick.editing'), function (x) { x.classList.remove('editing'); }); });
  [].forEach.call(document.querySelectorAll('.mpick'), function (pp) {
    var w = pp.getAttribute('data-what');
    SET[w] = function (v) { C()[w] = v; if (w === 'acc') C().ink = v ? ink(v) : ''; apply(); refresh(); };
    STORE[w] = function (v) { save(w === 'acc' ? { do: 'accent', v: v } : { do: 'panel_color', what: w, v: v }, v ? '已儲存' + NAME[w] : NAME[w] + '已回到預設'); };
    pp.querySelector('.accsw').addEventListener('pointerdown', edPlace);
    pp.querySelector('.accsw').onclick = function () { edOpen(w); };
    pp.querySelector('.mreset').onclick = function () { SET[w](''); STORE[w](''); };
  });

  // 依目前模式把所有控制項的值顯示出來（切換深淺色時也會重新顯示）
  function refresh() {
    var m = M(), c = C(), b = SBG[m];
    document.getElementById('persModeName').textContent = m === 'd' ? '深色模式' : '淺色模式';
    [].forEach.call(tp.children, function (x) { var on = x.getAttribute('data-tex-val') === (c.tex || ''); x.classList.toggle('on', on); x.setAttribute('aria-checked', on ? 'true' : 'false'); });
    cur.innerHTML = b ? '<img src="' + b.thumb.replace(/"/g, '&quot;') + '" alt="">' : '<span class="dim">無</span>';
    document.getElementById('sbgAdj').hidden = document.getElementById('sbgOff').hidden = !b;
    document.getElementById('sbgNone').hidden = !!b;
    [].forEach.call(pick.querySelectorAll('[data-sbg]'), function (x) { x.classList.toggle('on', !!b && +x.getAttribute('data-sbg') === b.id); });
    [].forEach.call(document.querySelectorAll('.pslider input'), function (r) {
      var k = r.getAttribute('data-k'), v = c[k] == null ? { ui: 100, gk: 100, fb: 8 }[k] : c[k];
      if (document.activeElement !== r) r.value = v;
      document.getElementById(k + 'V').textContent = (k !== 'ui' && !+v) ? '關' : v + UNIT[k];
    });
    [].forEach.call(document.querySelectorAll('.mpick'), function (pp) {
      var w = pp.getAttribute('data-what'), v = c[w] || '', sw = pp.querySelector('.accsw');
      sw.style.background = v; sw.classList.toggle('on', !!v);
      pp.querySelector('.mhex').textContent = v || '預設'; pp.querySelector('.mreset').hidden = !v;
    });
  }
  new MutationObserver(refresh).observe(root, { attributes: true, attributeFilter: ['data-theme'] });
  refresh();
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
