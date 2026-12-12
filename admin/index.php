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
            (SELECT COUNT(*) FROM videos) AS videos,
            (SELECT COUNT(*) FROM bgms) AS bgms,
            (SELECT COUNT(*) FROM scenarios) AS scens,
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
<?= backup_tabs('dash') ?>
<?php if ($updNew): ?><div class="flash ok">有新版本 <b><?= h($upd['tag']) ?></b>　<a href="<?= h(url('admin/update.php')) ?>">前往更新 ›</a></div><?php endif; ?>
<div class="dashgrid">
<div class="dcol">
<div class="stats">
  <div><b><?= (int)$n['chars'] ?></b><span>角色</span></div>
  <div><b><?= (int)$n['imgs'] ?></b><span>圖片</span></div>
  <div><b><?= (int)$n['stories'] ?></b><span>故事</span></div>
  <div><b><?= (int)$n['videos'] ?></b><span>影片</span></div>
  <div><b><?= (int)$n['bgms'] ?></b><span>BGM</span></div>
  <div><b><?= (int)$n['scens'] ?></b><span>劇本／活動</span></div>
  <div><b><?= (int)$n['untagged'] ?></b><span>未標記角色的圖片</span><?php if ($n['untagged']): ?><a href="<?= h(url('admin/images.php?c=none')) ?>">去整理 ›</a><?php endif; ?></div>
  <div><b><?= (int)$n['nopic'] ?></b><span>還沒有立繪的角色</span></div>
  <div><b><?= (int)$n['nosheet'] ?></b><span>還沒填角色卡連結</span></div>
</div>

<?php
  // 兩個模式各自的全站背景圖層（給下面的程式用）
  $sbgs = []; foreach (['l', 'd'] as $mm) $sbgs[$mm] = bg_layers_js(pers_cfg($mm)['sbgs']);
?>
<details class="envbox pers" data-remember="pers" open>
<summary><h2 class="first">個人化</h2></summary>
<div class="pers-box" id="persBox">
  <p class="pers-mode dim">正在設定：<b id="persModeName"></b>　淺色、深色模式各自一套，按右上角的亮暗切換鈕後就能設定另一個模式。</p>
  <section class="pgroup panel pg-bg">
    <h3>背景</h3>
    <div class="pfield"><span class="pname" title="用 CSS 畫的淡淡紋理，不用圖片">紋理</span>
      <div class="texpick" id="texPick" role="radiogroup" aria-label="背景紋理">
        <?php foreach (TEXTURES as $k => $label): ?><button type="button" role="radio" class="texopt" data-tex-val="<?= h($k) ?>" aria-checked="false" title="<?= h($label) ?>"><span class="texsw" data-tex="<?= h($k) ?>"></span><?= h($label) ?></button><?php endforeach; ?>
      </div>
    </div>
    <div class="pfield"><span class="pname" title="疊在紋理上面，所有頁面共用；角色頁有自己的背景圖時以角色的為主">背景圖</span>
      <div class="pinline">
        <button type="button" class="sbg-cur" id="sbgCur" title="編輯背景圖層"></button>
        <button type="button" class="btn sm" id="sbgAdj" title="新增、排序、調整每一層的明顯程度、位置、縮放、霧面">編輯圖層…</button><button type="button" class="btn sm ghost" id="sbgOff" title="清空所有背景圖">✕</button><span class="dim" id="sbgNone">背景可以疊很多層，每層各自調整</span>
      </div>
    </div>
  </section>
  <section class="pgroup panel">
    <h3>介面 <small class="dim">背景比較花、字不好讀時調整</small></h3>
    <label class="pslider" title="卡片、按鈕底色的不透明度；選單和彈出視窗維持不透明"><span>不透明度<b><input type="number" class="pnum" data-nk="ui" min="0" max="100" step="1"><i id="uiU">%</i></b></span><input type="range" id="uiR" data-k="ui" min="0" max="100"></label>
    <label class="pslider" title="字周圍那圈底色有多寬；拉到最左就是不用"><span>光暈<b><input type="number" class="pnum" data-nk="gk" min="0" max="250" step="1"><i id="gkU">%</i></b></span><input type="range" id="gkR" data-k="gk" min="0" max="250"></label>
    <label class="pslider" title="半透明卡片後面的背景模糊多少；拉到最左就是不用"><span>霧面<b><input type="number" class="pnum" data-nk="fb" min="0" max="30" step="1"><i id="fbU">px</i></b></span><input type="range" id="fbR" data-k="fb" min="0" max="30"></label>
  </section>
  <section class="pgroup panel pg-fb">
    <h3><label class="fbtog" title="每一頁角落的小光點"><input type="checkbox" id="fbOn"<?= setting('furball_on', '1') === '1' ? ' checked' : '' ?>><i class="fbdot"></i>？<i class="fbdot"></i>！</label></h3>
    <?php $fbc = furball_cfg(); ?>
    <div class="fblook" title="毛球的外觀">
      <canvas id="fbPrev" width="128" height="128" aria-hidden="true"></canvas>
      <div class="fbl-body">
        <div class="fbl-row fbl-colors">
          <label>內色<input type="color" id="fbIn" value="<?= h($fbc['inner']) ?>"></label>
          <label>外色<input type="color" id="fbOut" value="<?= h($fbc['outer']) ?>"></label>
          <label title="點開後中間放圖片的面板，也是吞東西時那團液體的顏色">面板<input type="color" id="fbBel" value="<?= h($fbc['belly']) ?>"></label>
          <button type="button" class="btn sm" id="fbReset">預設</button>
        </div>
        <label class="fbl-row"><span>毛量</span><input type="range" id="fbFluff" min="0" max="500" step="10" value="<?= (int)$fbc['fluff'] ?>"><output id="fbFluffV"><?= (int)$fbc['fluff'] ?></output></label>
        <label class="fbl-row"><span>毛長</span><input type="range" id="fbLen" min="0" max="100" step="5" value="<?= (int)$fbc['flen'] ?>"><output id="fbLenV"><?= (int)$fbc['flen'] ?></output></label>
        <label class="fbl-row" title="中間發亮的核心被毛蓋住多少；0 是完全露出來"><span>蓋住</span><input type="range" id="fbCov" min="0" max="100" step="5" value="<?= (int)$fbc['cover'] ?>"><output id="fbCovV"><?= (int)$fbc['cover'] ?></output></label>
        <label class="fbl-row"><span>發光</span><input type="range" id="fbGlow" min="0" max="100" step="5" value="<?= (int)$fbc['glow'] ?>"><output id="fbGlowV"><?= (int)$fbc['glow'] ?></output></label>
      </div>
    </div>
    <script>
    (function () {
      var fi = document.getElementById('fbIn'), fo = document.getElementById('fbOut'), ff = document.getElementById('fbFluff'), fv = document.getElementById('fbFluffV'), pv = document.getElementById('fbPrev'), fg = document.getElementById('fbGlow'), gv = document.getElementById('fbGlowV'), fl = document.getElementById('fbLen'), lv = document.getElementById('fbLenV'), fb = document.getElementById('fbBel'), fc = document.getElementById('fbCov'), cv2 = document.getElementById('fbCovV'), tm = 0;
      function cfg() { return { inner: fi.value, outer: fo.value, belly: fb.value, fluff: +ff.value, glow: +fg.value, flen: +fl.value, cover: +fc.value }; }
      function changed() {
        fv.textContent = ff.value; gv.textContent = fg.value; lv.textContent = fl.value; cv2.textContent = fc.value;
        if (window.furballStyle) window.furballStyle(cfg());   // 這一頁的毛球立刻換樣子
        clearTimeout(tm); tm = setTimeout(function () {
          var fd = new FormData(), c = cfg(); fd.append('do', 'furball_look'); fd.append('csrf', APP.csrf);
          fd.append('inner', c.inner); fd.append('outer', c.outer); fd.append('belly', c.belly); fd.append('fluff', c.fluff); fd.append('glow', c.glow); fd.append('flen', c.flen); fd.append('cover', c.cover);
          fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        }, 300);
      }
      [fi, fo, fb, ff, fg, fl, fc].forEach(function (x) { x.addEventListener('input', changed); });
      document.getElementById('fbReset').addEventListener('click', function () { fi.value = '#ffffff'; fo.value = '#ffe07a'; fb.value = '#ffffff'; ff.value = 500; fg.value = 50; fl.value = 35; fc.value = 0; changed(); });
      (function loop() { if (window.furballPaintTo && !document.hidden) window.furballPaintTo(pv); requestAnimationFrame(loop); })();
    })();
    // 個人化的每一塊都能折疊，折疊狀態記在這個瀏覽器
    document.addEventListener('DOMContentLoaded', function () {
      var st = {}; try { st = JSON.parse(localStorage.getItem('persFold') || '{}'); } catch (e) {}
      [].forEach.call(document.querySelectorAll('#persBox > .pgroup'), function (sec, i) {
        var h = sec.querySelector(':scope > h3'); if (!h) return;
        var key = (h.textContent.trim() || 'g') + i;
        var b = document.createElement('button'); b.type = 'button'; b.className = 'pfold'; b.setAttribute('aria-label', '折疊或展開');
        h.insertBefore(b, h.firstChild);
        function set(f) { sec.classList.toggle('folded', f); b.setAttribute('aria-expanded', f ? 'false' : 'true'); }
        set(!!st[key]);
        h.addEventListener('click', function (e) {
          if (e.target.closest('input,label,select,a') && e.target !== b) return;   // 標題裡的勾選框（毛球開關）照常用
          var f = !sec.classList.contains('folded'); set(f); st[key] = f ? 1 : 0;
          try { localStorage.setItem('persFold', JSON.stringify(st)); } catch (er) {}
        });
      });
    });
    document.getElementById('fbOn').addEventListener('change', function () {
      var on = this.checked, fd = new FormData(); fd.append('do', 'furball'); fd.append('on', on ? '1' : ''); fd.append('csrf', APP.csrf);
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
      if (window.furballShow) window.furballShow(on);
      else if (on) { var s = document.createElement('script'); s.src = APP.base + 'assets/js/furball.js?v=' + Date.now(); document.body.appendChild(s); }
    });
    </script>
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

  // 背景圖：可以疊很多層；面板在 bglayers.js，每層各自調整，按儲存才寫入目前這個模式
  var cur = document.getElementById('sbgCur'), KINDS = <?= json_encode(KINDS, JSON_UNESCAPED_UNICODE) ?>;
  function openLayers() {
    var m = M();
    if (!window.BgLayers) return;
    window.BgLayers({
      title: '網站背景（' + (m === 'd' ? '深色' : '淺色') + '模式）', sel: '.sitebg.sb-' + m, cls: 'sitebg sb-' + m,
      layers: SBG[m], kinds: KINDS, defaults: { op: 18, fit: 'cover' },
      saved: function (full) { SBG[m] = full; refresh(); },
      save: function (list) {
        return post({ do: 'bgs_save', type: 'site', mode: m, layers: JSON.stringify(list) }).then(function (r) { said(r, '已儲存背景（' + (m === 'd' ? '深色' : '淺色') + '模式）'); return r; });
      }
    });
  }
  cur.onclick = document.getElementById('sbgAdj').onclick = openLayers;
  document.getElementById('sbgOff').onclick = function () {
    var m = M();
    if (!confirm('清空這個模式的所有背景圖？（圖片本身不會被刪除）')) return;
    post({ do: 'bgs_save', type: 'site', mode: m, layers: '[]' }).then(function (r) {
      if (r.ok) { SBG[m] = []; [].forEach.call(document.querySelectorAll('.sitebg.sb-' + m), function (n) { n.remove(); }); refresh(); }
      said(r, '已清空背景圖（' + (m === 'd' ? '深色' : '淺色') + '模式）');
    });
  };

  // 三條拉桿：拖的時候先預覽，放開才儲存
  var UNIT = { ui: '%', gk: '%', fb: 'px' };
  [].forEach.call(document.querySelectorAll('.pslider .pnum'), function (n) {   // 右邊的數字框：輸入後等同拖拉桿
    var k = n.getAttribute('data-nk'), r = document.getElementById(k + 'R');
    n.addEventListener('change', function () {
      var v = parseFloat(n.value);
      if (isNaN(v)) { refresh(); return; }
      r.value = Math.max(+r.min, Math.min(+r.max, Math.round(v)));
      r.dispatchEvent(new Event('input')); r.dispatchEvent(new Event('change'));
    });
  });
  [].forEach.call(document.querySelectorAll('.pslider input[type=range]'), function (r) {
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
    var top = b && b.length ? b[b.length - 1] : null;
    cur.innerHTML = top ? '<img src="' + top.thumb.replace(/"/g, '&quot;') + '" alt="">' : '<span class="dim">無</span>';
    cur.title = top ? '編輯背景圖層（目前 ' + b.length + ' 層）' : '編輯背景圖層';
    document.getElementById('sbgOff').hidden = !top;
    document.getElementById('sbgNone').hidden = !!top;
    [].forEach.call(document.querySelectorAll('.pslider input[type=range]'), function (r) {
      var k = r.getAttribute('data-k'), v = c[k] == null ? { ui: 100, gk: 100, fb: 8 }[k] : c[k];
      if (document.activeElement !== r) r.value = v;
      var nb = document.querySelector('.pnum[data-nk="' + k + '"]');
      if (nb && document.activeElement !== nb) nb.value = v;
      document.getElementById(k + 'U').textContent = (k !== 'ui' && !+v) ? '（關）' : UNIT[k];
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

<h2>相關工具</h2>
<ul class="tools">
  <li>立繪差分命名器：<a href="https://minyu3108.github.io/sprite-namer/" target="_blank" rel="noopener">開啟</a>　<a href="https://github.com/minyu3108/sprite-namer" target="_blank" rel="noopener">專案頁面</a></li>
  <li>圖片編輯器：<a href="https://756y.github.io/image-editor/" target="_blank" rel="noopener">開啟</a>　<a href="https://github.com/756y/image-editor" target="_blank" rel="noopener">專案頁面</a></li>
  <li>TRPG 角色檔案站（本站）：<a href="https://github.com/minyu3108/trpg-archive" target="_blank" rel="noopener">專案頁面</a></li>
</ul>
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
<?php page_foot(['assets/js/bglayers.js']); ?>
