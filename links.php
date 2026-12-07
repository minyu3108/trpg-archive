<?php
require_once __DIR__ . '/inc/boot.php';

$admin = is_admin();
$bulk = $admin && defined('ADMIN_VIEW');   // 後台的常用網站：可以勾選、框選，批次改標籤、分類或刪除
$err = '';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$admin) {
        redirect(url('login.php?next=' . rawurlencode(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'))));
    } elseif (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } else {
        $a = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($a === 'delete' && $id) {
            $pdo->prepare('DELETE FROM links WHERE id = ?')->execute([$id]);
            cleanup_scenarios();
            flash('已刪除');
            redirect(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'));
        } elseif ($a === 'save') {
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 100);
            $u = trim((string)($_POST['url'] ?? ''));
            if ($u !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $u)) $u = 'https://' . $u;   // 沒寫 https:// 就自動補
            $cat = mb_substr(trim((string)($_POST['category'] ?? '')), 0, 50);
            $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300);
            $sort = (int)($_POST['sort_order'] ?? 0);
            $autoChars = [];
            if ($title === '' && preg_match('#^https?://\S+$#i', $u)) {   // 名稱空白：抓網頁標題，抓不到就用網域；標題裡有角色名字就順便標上
                $title = link_page_title($u);
                if ($title === '') $title = link_host_name($u);
                else list($autoChars) = link_detect_chars($title);
            }
            if ($title === '') {
                $err = '請填網站名稱';
            } elseif (!preg_match('#^https?://\S+$#i', $u)) {
                $err = '網址格式不正確（要以 http:// 或 https:// 開頭）';
            } elseif ($id) {
                $pdo->prepare('UPDATE links SET title = ?, url = ?, category = ?, note = ?, sort_order = ? WHERE id = ?')->execute([$title, mb_substr($u, 0, 500), $cat, $note, $sort, $id]);
                save_link_tags($id, array_merge((array)($_POST['chars'] ?? []), $autoChars), (string)($_POST['sc'] ?? ''));
                cleanup_scenarios();
                flash('已儲存');
                if (!empty($_POST['back']) && strpos((string)$_POST['back'], url('')) === 0) redirect((string)$_POST['back']);
                redirect(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'));
            } else {
                $pdo->prepare('INSERT INTO links (title, url, category, note, sort_order) VALUES (?, ?, ?, ?, ?)')->execute([$title, mb_substr($u, 0, 500), $cat, $note, $sort]);
                save_link_tags((int)$pdo->lastInsertId(), array_merge((array)($_POST['chars'] ?? []), $autoChars), (string)($_POST['sc'] ?? ''));
                flash('已新增');
                if (!empty($_POST['back']) && strpos((string)$_POST['back'], url('')) === 0) redirect((string)$_POST['back']);   // 從角色頁、劇本頁來的，存好就回去
                redirect(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'));
            }
        }
    }
}

$rows = $pdo->query('SELECT * FROM links ORDER BY (category = \'\'), category, sort_order, id')->fetchAll();
$groups = [];
foreach ($rows as $r) $groups[$r['category'] !== '' ? $r['category'] : '未分類'][] = $r;
// 分類順序：後台拖曳排好的順序優先；還沒排過的分類照名稱排在後面，「未分類」最後
$catOrder = json_decode(setting('link_cat_order', '[]'), true);
if (is_array($catOrder) && $catOrder) {
    $keys = array_keys($groups); $rank = [];
    foreach ($keys as $i => $k) { $real = $groups[$k][0]['category']; $p = array_search($real, $catOrder, true); $rank[$k] = $p === false ? 10000 + $i : $p; }
    uksort($groups, function ($a, $b) use ($rank) { return $rank[$a] - $rank[$b]; });
}
$tags = link_tags(array_map(function ($r) { return (int)$r['id']; }, $rows));
// 從角色頁／劇本頁按「＋ 新增連結」過來：先幫忙填好那個角色或劇本
$pre = ['chars' => [], 'sc' => ''];
if (!empty($_GET['c'])) { $pre['chars'] = [(int)$_GET['c']]; }
if (!empty($_GET['sc'])) { $q = $pdo->prepare('SELECT name FROM scenarios WHERE id = ?'); $q->execute([(int)$_GET['sc']]); $pre['sc'] = (string)$q->fetchColumn(); }
$back = '';
if (!empty($_GET['back']) && strpos((string)$_GET['back'], url('')) === 0) $back = (string)$_GET['back'];
$cats = array_values(array_filter(array_unique(array_map(function ($r) { return $r['category']; }, $rows)), function ($c) { return $c !== ''; }));

function link_form($r, $cats, $tag = null, $back = '') {
    $isNew = empty($r['id']);
    $selC = $tag ? array_map(function ($c) { return (int)$c['id']; }, $tag['chars']) : [];
    $scTxt = $tag ? implode('、', array_map(function ($s) { return $s['name']; }, $tag['sc'])) : '';
    ob_start(); ?>
    <form method="post" class="lform">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($isNew ? 0 : $r['id']) ?>">
      <input name="url" value="<?= h($isNew ? '' : $r['url']) ?>" placeholder="網址 *（https://…）" required>
      <input name="title" value="<?= h($isNew ? '' : $r['title']) ?>" placeholder="網站名稱（空白會自動抓）" maxlength="100">
      <input name="category" value="<?= h($isNew ? '' : $r['category']) ?>" placeholder="分類（選填）" list="catList" maxlength="50">
      <input name="note" value="<?= h($isNew ? '' : $r['note']) ?>" placeholder="簡短說明（選填）" maxlength="300">
      <input name="sort_order" type="number" value="<?= (int)($isNew ? 0 : $r['sort_order']) ?>" title="排序，數字小的在前面" style="width:90px">
      <div class="lf-tags">
        <span class="dim">相關角色、劇本／活動（選填，沒有就是一般網站）</span>
        <div class="picker" data-name="chars[]" data-selected="<?= h(json_encode($selC)) ?>"></div>
        <input name="sc" value="<?= h($scTxt) ?>" list="scList" placeholder="劇本／活動（多個用「、」分隔）" autocomplete="off">
      </div>
      <?php if ($back !== ''): ?><input type="hidden" name="back" value="<?= h($back) ?>"><?php endif; ?>
      <div class="lf-act">
        <button class="btn primary sm"><?= $isNew ? '新增' : '儲存' ?></button>
        <?php if (!$isNew): ?><button class="btn sm ghost lc-x" type="button">取消</button><button class="btn sm danger" form="lkdel<?= (int)$r['id'] ?>">刪除</button><?php endif; ?>
      </div>
    </form>
    <?php return ob_get_clean();
}

page_head('常用網站', ['active' => 'links']);
?>
<div class="head-row">
  <h1>常用網站 <small><?= count($rows) ?> 個</small></h1>
  <?php if ($rows): ?><div class="actions"><span class="viewsw" data-for=".lk-all" data-key="linksView" role="group" aria-label="顯示方式">
    <button type="button" data-view="" title="卡片" class="on">▦</button><button type="button" data-view="icon" title="圖示（像手機桌面）">▪▪</button><button type="button" data-view="list" title="一行一個">☰</button>
  </span></div><?php endif; ?>
</div>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>

<?php if ($admin): ?>
<details class="qup-wrap" <?= (!$rows || $err || $back !== '' || $pre['chars'] || $pre['sc'] !== '') ? 'open' : '' ?>>
  <summary>＋ 新增網站</summary>
  <?= link_form([], $cats, ($pre['chars'] || $pre['sc'] !== '') ? ['chars' => array_map(function ($i) { return ['id' => $i]; }, $pre['chars']), 'sc' => $pre['sc'] !== '' ? [['name' => $pre['sc']]] : []] : null, $back) ?>
</details>
<datalist id="catList"><?php foreach ($cats as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
<?= scenario_datalist() ?>
<?php endif; ?>

<?php if (!$rows): ?>
  <p class="empty">還沒有任何網站。<?= $admin ? '用上方「新增網站」加入，或直接把網址拖進這一頁。' : '請先<a href="' . h(url('login.php')) . '">登入後台</a>新增。' ?></p>
<?php else: ?><div class="lk-all"><?php foreach ($groups as $cat => $list): ?>
  <section class="lk-grp" data-cat="<?= h($list[0]['category']) ?>">
  <h2 class="lk-h" title="點一下收起／展開"><span class="lk-car" aria-hidden="true">▾</span><?php if ($admin): ?><span class="lk-grip" draggable="true" title="拖曳調整分類順序">⠿</span><?php endif; ?><?= h($cat) ?> <small><?= count($list) ?></small></h2>
  <div class="linkgrid">
    <?php foreach ($list as $r): ?>
    <div class="linkcard"<?= $admin ? ' data-lid="' . (int)$r['id'] . '"' : '' ?><?= $bulk ? ' data-bid="' . (int)$r['id'] . '" data-ch="' . h(implode(',', array_map(function ($x) { return (int)$x['id']; }, ($tags[(int)$r['id']]['chars'] ?? [])))) . '" data-sc="' . h(implode('、', array_map(function ($x) { return $x['name']; }, ($tags[(int)$r['id']]['sc'] ?? [])))) . '"' : '' ?>>
      <?= link_card_html($r, $tags[(int)$r['id']] ?? null) ?>
      <?php if ($admin): ?>
      <details class="lc-edit">
        <summary title="編輯">✎</summary>
        <div class="lc-pop" role="dialog" aria-label="編輯網站">
          <div class="lc-pop-h"><b>編輯網站</b><button type="button" class="lc-x" title="關閉（Esc）">✕</button></div>
          <?= link_form($r, $cats, $tags[(int)$r['id']] ?? null) ?>
          <form method="post" id="lkdel<?= (int)$r['id'] ?>" hidden onsubmit="return confirm('確定刪除「<?= h(addslashes($r['title'])) ?>」？');">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          </form>
        </div>
      </details>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  </section>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($admin): ?>
<script>
// 貼上網址後，名稱欄空白就自動抓網站名稱（抓不到用網域）。自己改過名稱就不會被蓋掉
(function () {
  function ask(u) {
    var f = u.form, t = f && f.querySelector('input[name=title]'), v = u.value.trim();
    if (!t || !v || v === u.dataset.asked) return;
    if (t.value.trim() && t.dataset.auto !== t.value) return;
    u.dataset.asked = v;
    var fd = new FormData(); fd.append('do', 'link_title'); fd.append('url', v); fd.append('csrf', APP.csrf);
    var ph = t.placeholder; t.placeholder = '正在抓網站名稱…';
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        t.placeholder = ph;
        var name = r && (r.title || r.host);
        if (name && u.value.trim() === v && (!t.value.trim() || t.dataset.auto === t.value)) {
          t.value = name; t.dataset.auto = name;
          var pk = f.querySelector('.picker');   // 名稱裡有角色名字：幫忙勾上（可以再點 × 拿掉）
          if (r.chars && r.chars.length && pk && pk.addIds) pk.addIds(r.chars);
        }
      })
      .catch(function () { t.placeholder = ph; });
  }
  var timer;
  document.addEventListener('input', function (e) {
    var u = e.target;
    if (!u.matches || !u.matches('.lform input[name=url]')) return;
    clearTimeout(timer); timer = setTimeout(function () { ask(u); }, 700);
  });
  document.addEventListener('change', function (e) { if (e.target.matches && e.target.matches('.lform input[name=url]')) ask(e.target); });
  // 編輯視窗：一次只開一個；按 ✕、取消、Esc 或旁邊的暗處就關掉
  function closeAll(except) { [].forEach.call(document.querySelectorAll('.lc-edit[open]'), function (d) { if (d !== except) d.open = false; }); }
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!d.classList || !d.classList.contains('lc-edit') || !d.open) return;
    closeAll(d);
    var u = d.querySelector('input[name=url]'); if (u) u.focus();
  }, true);
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.lc-x')) { e.preventDefault(); closeAll(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.querySelector('.lc-edit[open]')) { e.stopPropagation(); closeAll(); } }, true);

  // 分類順序：拖曳分類標題左邊的 ⠿ 上下移動，放開就儲存
  var dragGrp = null;
  document.addEventListener('dragstart', function (e) {
    var g = e.target.closest && e.target.closest('.lk-grip');
    if (!g) return;
    dragGrp = g.closest('.lk-grp');
    e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/x-lk-cat', dragGrp.getAttribute('data-cat')); } catch (er) {}
    e.dataTransfer.setDragImage(dragGrp.querySelector('.lk-h'), 10, 10);
    setTimeout(function () { if (dragGrp) dragGrp.classList.add('lk-moving'); }, 0);
  });
  document.addEventListener('dragover', function (e) {
    if (!dragGrp) return;
    var g = e.target.closest && e.target.closest('.lk-grp');
    e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    if (!g || g === dragGrp) return;
    var r = g.getBoundingClientRect();
    g.parentNode.insertBefore(dragGrp, e.clientY < r.top + r.height / 2 ? g : g.nextSibling);
  });
  document.addEventListener('drop', function (e) { if (dragGrp) e.preventDefault(); });
  document.addEventListener('dragend', function () {
    if (!dragGrp) return;
    dragGrp.classList.remove('lk-moving'); dragGrp = null;
    var order = [].map.call(document.querySelectorAll('.lk-grp'), function (g) { return g.getAttribute('data-cat'); });
    var fd = new FormData(); fd.append('do', 'link_cat_order'); fd.append('order', JSON.stringify(order)); fd.append('csrf', APP.csrf);
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
  });

  // 把網站拖到另一個分類：框選或勾選好幾個後，拖其中一個就一起移過去；沒選取時只移拖的那一個
  var dragIds = null, dragFrom = null, ghost = null;
  document.addEventListener('dragstart', function (e) {
    var card = e.target.closest && e.target.closest('.linkcard');
    if (!card || (e.target.closest && e.target.closest('.lk-grip, .lc-edit'))) return;
    if (!card.getAttribute('data-lid')) return;
    var cards = card.classList.contains('bsel') ? [].slice.call(document.querySelectorAll('.linkcard.bsel[data-bid]')) : [card];
    dragIds = cards.map(function (c) { return c.getAttribute('data-lid'); });
    dragFrom = cards.map(function (c) { var g = c.closest('.lk-grp'); return g ? g.getAttribute('data-cat') : ''; });
    if (cards.length > 1) {   // 拖曳時顯示「移動 N 個網站」
      ghost = document.createElement('div'); ghost.className = 'lk-ghost'; ghost.textContent = '移動 ' + cards.length + ' 個網站';
      document.body.appendChild(ghost); e.dataTransfer.setDragImage(ghost, 10, 10);
    }
    cards.forEach(function (c) { c.classList.add('lk-dragging'); });
  });
  document.addEventListener('dragover', function (e) {
    if (!dragIds) return;
    var g = e.target.closest && e.target.closest('.lk-grp');
    [].forEach.call(document.querySelectorAll('.lk-grp.lk-hot'), function (x) { if (x !== g) x.classList.remove('lk-hot'); });
    if (!g) return;
    e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    g.classList.add('lk-hot');
    say('放開就移到「' + (g.getAttribute('data-cat') || '未分類') + '」');
  });
  document.addEventListener('drop', function (e) {
    if (!dragIds) return;
    var g = e.target.closest && e.target.closest('.lk-grp');
    if (!g) return;
    e.preventDefault();
    var cat = g.getAttribute('data-cat'), ids = dragIds;
    if (dragFrom.every(function (c) { return c === cat; })) return;   // 本來就在這個分類
    say('移動中…'); tip.dataset.busy = '1';
    var fd = new FormData(); fd.append('do', 'link_bulk'); fd.append('mode', 'category'); fd.append('cat', cat); fd.append('csrf', APP.csrf);
    ids.forEach(function (i) { fd.append('ids[]', i); });
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) { if (r && r.ok) location.reload(); else { say((r && r.msg) || '移動失敗'); setTimeout(function () { delete tip.dataset.busy; clear(); }, 2000); } })
      .catch(function () { say('移動失敗'); setTimeout(function () { delete tip.dataset.busy; clear(); }, 2000); });
  });
  document.addEventListener('dragend', function () {
    if (!dragIds) return;
    dragIds = null;
    [].forEach.call(document.querySelectorAll('.lk-dragging, .lk-grp.lk-hot'), function (x) { x.classList.remove('lk-dragging', 'lk-hot'); });
    if (ghost) { ghost.remove(); ghost = null; }
    if (tip && !tip.dataset.busy) clear();
  });

  // 把網址（瀏覽器網址列、書籤、頁面上的連結）拖進這一頁就新增。拖到某個分類上就放進那個分類，其他地方是「未分類」
  var inner = false, tip = null, hot = null;
  document.addEventListener('dragstart', function () { inner = true; });
  document.addEventListener('dragend', function () { inner = false; });
  function wanted(e) {
    if (inner || !e.dataTransfer) return false;
    if (e.target && e.target.closest && e.target.closest('input, textarea')) return false;   // 拖進輸入框就照一般方式填字
    var t = [].slice.call(e.dataTransfer.types || []);
    return t.indexOf('Files') < 0 && (t.indexOf('text/uri-list') > -1 || t.indexOf('text/plain') > -1);
  }
  function grp(e) { var t = document.elementFromPoint(e.clientX, e.clientY); return t && t.closest ? t.closest('.lk-grp') : null; }
  function say(txt) { if (!tip) { tip = document.createElement('div'); tip.className = 'lk-droptip'; document.body.appendChild(tip); } tip.textContent = txt; }
  function setHot(g) { if (hot === g) return; if (hot) hot.classList.remove('lk-hot'); hot = g; if (g) g.classList.add('lk-hot'); }
  function clear() { setHot(null); if (tip && !tip.dataset.busy) { tip.remove(); tip = null; } }
  window.addEventListener('dragover', function (e) {
    if (!wanted(e)) { if (!dragIds && tip && !tip.dataset.busy) clear(); return; }
    e.preventDefault(); e.dataTransfer.dropEffect = 'copy';
    var g = grp(e); setHot(g);
    var c = g ? g.getAttribute('data-cat') : '';
    say(c ? '放開就新增到「' + c + '」' : '放開就新增網站（未分類）');
  });
  window.addEventListener('dragleave', function (e) { if (!e.relatedTarget) clear(); });
  window.addEventListener('drop', function (e) {
    if (!wanted(e)) { if (!dragIds && tip && !tip.dataset.busy) clear(); return; }
    e.preventDefault();
    var g = grp(e), cat = g ? g.getAttribute('data-cat') : '';
    var raw = e.dataTransfer.getData('text/uri-list') || e.dataTransfer.getData('text/plain') || '';
    var urls = raw.split(/\r?\n/).map(function (x) { return x.trim(); }).filter(function (x) { return /^https?:\/\/\S+$/i.test(x); });
    urls = urls.filter(function (x, i) { return urls.indexOf(x) === i; });
    setHot(null);
    if (!urls.length) { clear(); return; }
    tip.dataset.busy = '1';
    var added = 0, dup = 0, fail = 0, i = 0, tagged = [];
    (function next() {
      if (i >= urls.length) {
        say('新增了 ' + added + ' 個' + (tagged.length ? '（自動標了 ' + tagged.join('、') + '）' : '') + (dup ? '，' + dup + ' 個已經有了' : '') + (fail ? '，' + fail + ' 個失敗' : ''));
        if (added) setTimeout(function () { location.reload(); }, tagged.length ? 1500 : 600);
        else setTimeout(function () { delete tip.dataset.busy; clear(); }, 2500);
        return;
      }
      say('正在新增 ' + (i + 1) + '／' + urls.length + '（抓網站名稱中）…');
      var fd = new FormData(); fd.append('do', 'link_add'); fd.append('url', urls[i]); fd.append('cat', cat); fd.append('csrf', APP.csrf);
      i++;
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) { if (r && r.ok) { if (r.dup) dup++; else { added++; (r.names || []).forEach(function (n) { if (tagged.indexOf(n) < 0) tagged.push(n); }); } } else fail++; next(); })
        .catch(function () { fail++; next(); });
    })();
  });
})();
</script>
<?php endif; ?>
<?php if ($bulk && $rows): ?><script>window.BULK = { type: 'link', unit: '個', cat: true, del: true };</script><?php endif; ?>
<?php page_foot($bulk ? ['assets/js/bulktag.js'] : []); ?>
