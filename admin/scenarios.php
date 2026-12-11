<?php
// 後台的劇本／活動：看每個劇本底下所有圖片、影片、故事的日期，並直接改（找出日期怪怪的內容）
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();
$pdo = db();
// 批次：把選取的劇本／活動統一成一個名稱（合併），或只選一個＝改名
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'sc_merge') {
    $sel = ids(explode(',', (string)($_POST['ids'] ?? '')));
    list($tid, $nmerged, $merr) = merge_scenarios($sel, (string)($_POST['name'] ?? ''));
    if ($merr) flash($merr, 'err');
    elseif ($nmerged) flash('已把 ' . ($nmerged + 1) . ' 個劇本／活動統一成「' . trim((string)$_POST['name']) . '」，底下的圖片、故事、影片、角色都已合併。');
    else flash('已改名為「' . trim((string)$_POST['name']) . '」。');
    redirect(url('admin/scenarios.php'));
}
// 刪除選取的劇本／活動標籤（內容本身不會被刪，只是不再有這個標籤）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['action'] ?? '') === 'sc_delete') {
    $n = delete_scenarios(ids(explode(',', (string)($_POST['ids'] ?? ''))));
    flash($n ? '已刪除 ' . $n . ' 個劇本／活動標籤。' : '沒有刪除任何東西。', $n ? 'ok' : 'err');
    redirect(url('admin/scenarios.php'));
}
// 彈出視窗的詳細內容（點開才載入）：這個劇本／活動底下每一筆圖片、影片、故事，和各自的日期
if (isset($_GET['detail'])) {
    $did = (int)$_GET['detail'];
    $pdo0 = db();
    $q = $pdo0->prepare("SELECT i.id, i.title, IF(i.thumb <> '', i.thumb, i.file) AS f, COALESCE(i.taken_at, i.created_at) AS d, (i.taken_src IS NOT NULL AND i.taken_src <> '' AND i.taken_at IS NOT NULL) AS rel, i.date_ok AS ok FROM image_scenarios x JOIN images i ON i.id = x.image_id WHERE x.scenario_id = ? AND " . nsfw_cond('i') . ' ORDER BY d, i.id');
    $q->execute([$did]);
    $imgs = array_map(function ($r) { return ['id' => (int)$r['id'], 't' => $r['title'], 'u' => asset($r['f']), 'd' => substr($r['d'], 0, 10), 'rel' => (int)$r['rel'], 'ok' => (int)$r['ok']]; }, $q->fetchAll());
    $q = $pdo0->prepare("SELECT v.id, v.title, v.yt_id, COALESCE(v.shot_at, v.created_at) AS d, (v.shot_at IS NOT NULL) AS rel, v.date_ok AS ok FROM video_scenarios w JOIN videos v ON v.id = w.video_id WHERE w.scenario_id = ? ORDER BY d, v.id");
    $q->execute([$did]);
    $vids = array_map(function ($r) { return ['id' => (int)$r['id'], 't' => $r['title'], 'u' => $r['yt_id'] !== '' ? 'https://www.youtube.com/watch?v=' . $r['yt_id'] : '', 'd' => substr($r['d'], 0, 10), 'rel' => (int)$r['rel'], 'ok' => (int)$r['ok']]; }, $q->fetchAll());
    $q = $pdo0->prepare("SELECT s.id, s.title, COALESCE(s.written_at, s.created_at) AS d, (s.written_at IS NOT NULL) AS rel, s.date_ok AS ok FROM story_scenarios y JOIN stories s ON s.id = y.story_id WHERE y.scenario_id = ? ORDER BY d, s.id");
    $q->execute([$did]);
    $sts = array_map(function ($r) { return ['id' => (int)$r['id'], 't' => $r['title'], 'u' => url('story.php?id=' . (int)$r['id']), 'd' => substr($r['d'], 0, 10), 'rel' => (int)$r['rel'], 'ok' => (int)$r['ok']]; }, $q->fetchAll());
    json_out(['ok' => true, 'imgs' => $imgs, 'vids' => $vids, 'stories' => $sts, 'admin' => true]);
}

$sql = "SELECT x.scenario_id AS sid, COALESCE(i.taken_at, i.created_at) AS d, (i.taken_src IS NOT NULL AND i.taken_src <> '' AND i.taken_at IS NOT NULL) AS rel, i.date_ok AS ok FROM image_scenarios x JOIN images i ON i.id = x.image_id WHERE " . nsfw_cond('i') . "
        UNION ALL
        SELECT w.scenario_id, COALESCE(v.shot_at, v.created_at), (v.shot_at IS NOT NULL), v.date_ok FROM video_scenarios w JOIN videos v ON v.id = w.video_id
        UNION ALL
        SELECT y.scenario_id, COALESCE(s.written_at, s.created_at), (s.written_at IS NOT NULL), s.date_ok FROM story_scenarios y JOIN stories s ON s.id = y.story_id";
$per = [];
foreach ($pdo->query($sql) as $r) $per[(int)$r['sid']][] = [strtotime($r['d']), (int)$r['rel'], (int)$r['ok']];
$charName = [];
foreach ($pdo->query('SELECT id, name FROM characters') as $r) $charName[(int)$r['id']] = $r['name'];
$scChars = scenario_char_map();
$ign = array_flip(array_map('intval', $pdo->query('SELECT id FROM scenarios WHERE ignore_span = 1')->fetchAll(PDO::FETCH_COLUMN)));
$rows = [];
foreach (all_scenarios() as $sc) {
    $sid = (int)$sc['id']; $list = $per[$sid] ?? [];
    $from = $to = 0; $approx = false;
    $base = array_filter($list, function ($x) { return !$x[2]; }) ?: $list;   // 標了「略過」的內容不算進日期範圍（全部都略過時才照算）
    if ($base) {
        $real = array_filter($base, function ($x) { return $x[1]; });
        $approx = !$real; $ts = array_map(function ($x) { return $x[0]; }, $real ?: $base);
        $from = min($ts); $to = max($ts);
    }
    $chk = array_filter($list, function ($x) { return !$x[2]; });   // 標了「日期是故意的」的不算
    $cr = array_filter($chk, function ($x) { return $x[1]; });
    $cts = array_map(function ($x) { return $x[0]; }, $cr ?: $chk);
    $oddSpan = $cts && (max($cts) - min($cts)) > 180 * 86400;
    $nEst = count(array_filter($chk, function ($x) { return !$x[1]; }));
    $rows[] = ['id' => $sid, 'name' => $sc['name'], 'from' => $from, 'to' => $to, 'approx' => $approx, 'est' => $nEst,
        'ign' => isset($ign[$sid]), 'odd' => !isset($ign[$sid]) && $oddSpan, 'ns' => (int)$sc['ns'], 'nv' => (int)$sc['nv'], 'n' => (int)$sc['n'],
        'chars' => array_values(array_filter(array_map(function ($cid) use ($charName) { return isset($charName[(int)$cid]) ? ['n' => $charName[(int)$cid], 'u' => url('character.php?id=' . (int)$cid)] : null; }, $scChars[$sc['name']] ?? [])))];
}
usort($rows, function ($a, $b) { return ($b['odd'] <=> $a['odd']) ?: ($b['from'] <=> $a['from']); });
$nOdd = count(array_filter($rows, function ($r) { return $r['odd']; }));

page_head('劇本／活動', ['admin' => true, 'active' => 'scenarios']);
?>
<div class="head-row"><h1>劇本／活動 <small><?= count($rows) ?> 個</small></h1>
  <div class="actions"><button type="button" class="btn ghost" id="bulkToggle">批次選取</button></div></div>
<p class="dim">點一個劇本／活動，可以看到它底下所有圖片、影片、故事的日期，並直接修改。日期是估計的會用虛線框起來，和其他內容差超過半年的會用實線框起來，方便找出日期怪怪的內容。</p>
<form method="post" id="scActForm" hidden><?= csrf_field() ?><input type="hidden" name="action" id="scActAct"><input type="hidden" name="ids" id="scActIds"><input type="hidden" name="name" id="scActName"></form>
<form method="post" id="bulkForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="sc_merge"><input type="hidden" name="ids" id="bulkIds">
  <div class="bulkbar" id="bulkbar" hidden>
    <span>已選 <b id="selCount">0</b> 個</span>
    <button type="button" class="btn ghost sm" id="selAllC">全選</button>
    <button type="button" class="btn ghost sm" id="selNoneC">取消選取</button>
    <span class="dim">統一改成</span><input name="name" id="bulkName" list="scNames" maxlength="100" placeholder="新的名稱" autocomplete="off">
    <select id="bulkPick" aria-label="從現有劇本選一個">
      <option value="">或從現有劇本選…</option>
      <?php foreach ($rows as $e): ?><option value="<?= h($e['name']) ?>"><?= h($e['name']) ?>（<?= (int)$e['ns'] + (int)$e['nv'] + (int)$e['n'] ?>）</option><?php endforeach; ?>
    </select>
    <datalist id="scNames"><?php foreach ($rows as $e): ?><option value="<?= h($e['name']) ?>"><?php endforeach; ?></datalist>
    <button class="btn primary sm" id="bulkGo">套用</button>
    <button type="button" class="btn ghost sm" id="bulkDel">刪除選取的</button>
    <button type="button" class="btn ghost sm" id="bulkClose">完成</button>
  </div>
</form>
<?php $mg = scenario_merge_groups($rows); if ($mg): ?>
<details class="panel" style="margin-bottom:12px">
  <summary><b>建議合併</b>（<?= count($mg) ?> 組）<span class="dim">　名稱很像的劇本，確認後才會合併</span></summary>
  <?php foreach ($mg as $g): ?>
  <form method="post" class="tlp-edit" style="align-items:center;border-top:1px solid var(--line,#ddd);padding-top:8px">
    <?= csrf_field() ?><input type="hidden" name="action" value="sc_merge"><input type="hidden" name="ids" value="<?= h(implode(',', array_map(function ($x) { return (int)$x['id']; }, $g['items']))) ?>">
    <div style="flex:1 1 260px">
      <?php foreach ($g['items'] as $x): ?><div><b><?= h($x['name']) ?></b> <span class="dim"><?= (int)$x['ns'] + (int)$x['nv'] + (int)$x['n'] ?> 筆內容<?= $x['from'] ? '・' . date('Y-m-d', $x['from']) : '' ?></span></div><?php endforeach; ?>
      <div class="dim"><?= h(implode('；', $g['why'])) ?></div>
    </div>
    <select name="name" aria-label="合併成"><?php foreach ($g['items'] as $x): ?><option value="<?= h($x['name']) ?>">合併成「<?= h($x['name']) ?>」</option><?php endforeach; ?></select>
    <button class="btn sm primary" onclick="return confirm('要把這 <?= count($g['items']) ?> 個劇本合併成一個嗎？')">合併</button>
  </form>
  <?php endforeach; ?>
</details>
<?php endif; ?>
<form class="filters fbar" onsubmit="return false">
  <input type="search" class="fq" id="scQ" placeholder="搜尋劇本名稱或角色…" autocomplete="off">
  <label class="check"><input type="checkbox" id="scOdd"> 只看日期可疑的（<?= $nOdd ?>）</label>
  <select id="scZ" aria-label="內容數量篩選">
    <option value="">全部事件</option>
    <option value="hide0">隱藏沒有內容的</option>
    <option value="only0">只看沒有內容的</option>
  </select>
  <select id="scSort" aria-label="排序">
    <option value="">預設（日期可疑的在前）</option>
    <option value="new">日期：新→舊</option>
    <option value="old">日期：舊→新</option>
    <option value="name">名稱順序</option>
  </select>
  <span class="dim" id="scCount"></span>
</form>
<div class="sc-list">
<?php $ord = 0; foreach ($rows as $e):
    $span = !$e['from'] ? '沒有日期' : (($e['to'] - $e['from'] > 40 * 86400) ? date('Y-m', $e['from']) . ' ～ ' . date('Y-m', $e['to']) : date('Y-m-d', $e['from']));
    $info = ['id' => $e['id'], 'name' => $e['name'], 'url' => url('scenario.php?id=' . $e['id']),
        'from' => $e['from'] ? date('Y-m-d', $e['from']) : '', 'to' => $e['to'] > $e['from'] ? date('Y-m-d', $e['to']) : '', 'approx' => $e['approx'],
        'ns' => $e['ns'], 'nv' => $e['nv'], 'n' => $e['n'], 'chars' => $e['chars'], 'ign' => $e['ign']]; ?>
  <button type="button" class="sc-row<?= $e['odd'] ? ' odd' : '' ?>" data-id="<?= (int)$e['id'] ?>" data-odd="<?= $e['odd'] ? 1 : 0 ?>" data-from="<?= (int)$e['from'] ?>" data-cnt="<?= (int)$e['ns'] + (int)$e['nv'] + (int)$e['n'] ?>" data-name="<?= h($e['name']) ?>" data-ord="<?= $ord++ ?>" data-text="<?= h($e['name'] . ' ' . implode(' ', array_column($e['chars'], 'n'))) ?>" data-info="<?= h(json_encode($info, JSON_UNESCAPED_UNICODE)) ?>">
    <b><?= h($e['name']) ?><?php if ($e['ign']): ?> <span class="sc-ign">已忽略日期差</span><?php endif; ?></b>
    <span class="dim"><?php if ($e['odd']): ?><span class="tl-odd">日期差很多</span> <?php endif; ?><?= $e['approx'] ? '約 ' : '' ?><?= h($span) ?>・<?= $e['ns'] ?> 則故事・<?= $e['nv'] ?> 部影片・<?= $e['n'] ?> 張圖片<?= $e['est'] ? '・' . $e['est'] . ' 筆日期是估計的' : '' ?></span>
  </button>
<?php endforeach; ?>
</div>
<script>
/* 批次選取：跟角色頁一樣——按「批次選取」後，點一下選取、Shift 連選、空白處拖曳框選；選好後在上面輸入新名稱，按「套用」統一改名（合併） */
(function () {
  var list = document.querySelector('.sc-list'); if (!list) return;
  var rows = [].slice.call(list.querySelectorAll('.sc-row'));
  var bar = document.getElementById('bulkbar'), cnt = document.getElementById('selCount'), nameIn = document.getElementById('bulkName');
  function actSubmit(act, ids, name) {
    document.getElementById('scActAct').value = act; document.getElementById('scActIds').value = ids.join(','); document.getElementById('scActName').value = name || '';
    document.getElementById('scActForm').submit();
  }
  window.scActSubmit = actSubmit;
  var bd = document.getElementById('bulkDel');
  if (bd) bd.addEventListener('click', function () {
    var ids = picked().map(function (r) { return r.getAttribute('data-id'); });
    if (!ids.length) { alert('還沒選取任何劇本／活動'); return; }
    if (confirm('要刪除選取的 ' + ids.length + ' 個劇本／活動標籤嗎？\n圖片、故事、影片本身不會被刪，只是不再有這個標籤。')) actSubmit('sc_delete', ids);
  });
  var pick = document.getElementById('bulkPick');
  if (pick) pick.addEventListener('change', function () { if (pick.value) { nameIn.value = pick.value; nameIn.focus(); } pick.value = ''; });   // 選了就填進名稱欄，按「套用」會併進那個劇本
  var last = null, shiftDown = false;
  document.addEventListener('keydown', function (e) { if (e.key === 'Shift') shiftDown = true; });
  document.addEventListener('keyup', function (e) { if (e.key === 'Shift') shiftDown = false; });
  function vis() { return rows.filter(function (r) { return !r.hidden && r.offsetParent !== null; }); }
  function picked() { return rows.filter(function (r) { return r.classList.contains('sel'); }); }
  function upd() {
    var p = picked(); cnt.textContent = p.length;
    // 建議名稱：選到的裡面內容最多的那個
    var best = null, bn = -1;
    p.forEach(function (r) { var d = {}; try { d = JSON.parse(r.getAttribute('data-info')); } catch (e) {} var n = (d.n || 0) + (d.ns || 0) + (d.nv || 0); if (n > bn) { bn = n; best = d.name; } });
    nameIn.placeholder = best ? '新的名稱（例如：' + best + '）' : '新的名稱';
  }
  function on() { return list.classList.contains('bulk'); }
  function setBulk(v) { list.classList.toggle('bulk', v); bar.hidden = !v; if (!v) { rows.forEach(function (r) { r.classList.remove('sel'); }); last = null; upd(); } }
  document.getElementById('bulkToggle').onclick = function () { setBulk(!on()); };
  document.getElementById('bulkClose').onclick = function () { setBulk(false); };
  document.getElementById('selAllC').onclick = function () { vis().forEach(function (r) { r.classList.add('sel'); }); upd(); };
  document.getElementById('selNoneC').onclick = function () { rows.forEach(function (r) { r.classList.remove('sel'); }); upd(); };
  // 批次模式下，點一下是選取，不開詳細視窗（用 capture 先攔下來）
  list.addEventListener('click', function (e) {
    if (!on()) return;
    var row = e.target.closest ? e.target.closest('.sc-row') : null; if (!row) return;
    e.preventDefault(); e.stopPropagation();
    var val = !row.classList.contains('sel');
    if ((e.shiftKey || shiftDown) && last && last !== row) {
      var all = vis(), x = all.indexOf(last), y = all.indexOf(row);
      if (x >= 0 && y >= 0) for (var i = Math.min(x, y); i <= Math.max(x, y); i++) all[i].classList.toggle('sel', val);
    } else row.classList.toggle('sel', val);
    last = row; upd();
  }, true);
  document.addEventListener('DOMContentLoaded', function () {
    window.AdminKit.bandSelect({
      skip: '.sc-row, .bulkbar', enabled: on, items: vis,
      get: function (r) { return r.classList.contains('sel'); },
      set: function (r, v) { r.classList.toggle('sel', v); },
      done: upd
    });
  });
  document.getElementById('bulkForm').addEventListener('submit', function (e) {
    var p = picked(), nm = nameIn.value.trim();
    if (!p.length) { e.preventDefault(); alert('請先選取劇本／活動'); return; }
    if (!nm) { e.preventDefault(); alert('請輸入要統一成的名稱'); nameIn.focus(); return; }
    var names = p.slice(0, 6).map(function (r) { return '「' + JSON.parse(r.getAttribute('data-info')).name + '」'; }).join('、') + (p.length > 6 ? ' 等 ' + p.length + ' 個' : '');
    var msg = p.length === 1 ? '把 ' + names + ' 改名為「' + nm + '」？' : '把 ' + names + ' 統一成「' + nm + '」？\n\n它們底下的圖片、故事、影片、角色會全部合併到「' + nm + '」，舊的名稱會消失，無法復原。';
    if (!confirm(msg)) { e.preventDefault(); return; }
    document.getElementById('bulkIds').value = p.map(function (r) { return r.getAttribute('data-id'); }).join(',');
  });
})();
</script>
<script>
(function () {
  var q = document.getElementById('scQ'), od = document.getElementById('scOdd'), cnt = document.getElementById('scCount');
  var so = document.getElementById('scSort'), zs = document.getElementById('scZ');
  if (so) so.addEventListener('change', function () {
    var box = document.querySelector('.sc-list'), rs = [].slice.call(box.querySelectorAll('.sc-row')), v = so.value;
    var f = function (r) { return parseInt(r.getAttribute('data-from'), 10) || 0; };
    rs.sort(function (a, b) {
      if (v === 'name') return a.getAttribute('data-name').localeCompare(b.getAttribute('data-name'), 'zh-Hant');
      if (v === 'new' || v === 'old') {
        var x = f(a), y = f(b);
        if (!x !== !y) return x ? -1 : 1;                       // 沒有日期的排最後
        if (x !== y) return v === 'new' ? y - x : x - y;
      }
      return a.getAttribute('data-ord') - b.getAttribute('data-ord');
    });
    rs.forEach(function (r) { box.appendChild(r); });
  });
  var rows = [].slice.call(document.querySelectorAll('.sc-row'));
  function apply() {
    var k = q.value.trim().toLowerCase(), n = 0;
    rows.forEach(function (r) {
      var c = parseInt(r.getAttribute('data-cnt'), 10) || 0, zv = zs ? zs.value : '';
      var ok = (!k || r.getAttribute('data-text').toLowerCase().indexOf(k) >= 0) && (!od.checked || r.getAttribute('data-odd') === '1') && (zv !== 'hide0' || c > 0) && (zv !== 'only0' || c === 0);
      r.hidden = !ok; if (ok) n++;
    });
    cnt.textContent = (q.value || od.checked || (zs && zs.value)) ? n + ' 個符合' : '';
  }
  q.addEventListener('input', apply); od.addEventListener('change', apply); if (zs) zs.addEventListener('change', apply);
  // 篩選與排序記在這個分頁裡：按「套用」（改名、合併、刪除）重新載入後，條件維持不變
  var KEY = 'scFilters', SORTED = false;
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify({ q: q.value, odd: od.checked, z: zs ? zs.value : '', s: so ? so.value : '' })); } catch (e) {} }
  [q, od, zs, so].forEach(function (x) { if (x) { x.addEventListener('input', save); x.addEventListener('change', save); } });
  try {
    var st = JSON.parse(sessionStorage.getItem(KEY) || 'null');
    if (st) {
      q.value = st.q || ''; od.checked = !!st.odd;
      if (zs) zs.value = st.z || '';
      if (so) { so.value = st.s || ''; if (so.value) so.dispatchEvent(new Event('change')); }
      apply();
    }
  } catch (e) {}
})();
</script>
<script>
/* 點時間軸的方塊：看這個劇本／活動底下每一筆內容的日期；登入後可以直接改，用來找出日期怪怪的內容 */
(function () {
  var ADMIN = true;
  var items = [].slice.call(document.querySelectorAll('.sc-row[data-info]'));
  if (!items.length) return;
  var ov = null, last = null, dirty = false;
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
  function link(href, txt, blank) { var a = el('a', '', txt); a.href = href; if (blank) { a.target = '_blank'; a.rel = 'noopener'; } return a; }
  function range(f, t) { return t && t !== f ? f + ' ～ ' + t : f; }
  function close() {
    if (!ov) return;
    ov.remove(); ov = null; document.removeEventListener('keydown', onKey);
    if (dirty) { dirty = false; location.reload(); return; }   // 改過日期：重新整理，時間軸才會照新日期排
    if (last) last.focus();
  }
  function onKey(e) { if (e.key === 'Escape') close(); }
  function markIgn(row, on) {
    var b = row && row.querySelector('b'); if (!b) return;
    var t = b.querySelector('.sc-ign');
    if (on && !t) { t = el('span', 'sc-ign', '已忽略日期差'); b.appendChild(document.createTextNode(' ')); b.appendChild(t); }
    else if (!on && t) t.remove();
  }
  function section(title) { var d = el('div', 'tlp-sec'); d.appendChild(el('h3', '', title)); return d; }
  function day(s) { return Date.parse(s + 'T00:00:00') / 86400000; }

  // 一筆內容的日期欄：登入後可以直接改（改完馬上存），空白＝改回自動
  function okBox(type, it, flag, refresh) {
    var l = el('label', 'tlp-ok'), c = el('input'); c.type = 'checkbox'; c.checked = !!it.ok;
    l.title = '這筆的日期是故意的（例如回頭畫以前的東西），不要標成怪怪的';
    l.appendChild(c); l.appendChild(document.createTextNode('略過'));
    c.onchange = function () {
      var fd = new FormData(); fd.append('do', 'item_date_ok'); fd.append('csrf', APP.csrf); fd.append('type', type); fd.append('id', it.id); fd.append('on', c.checked ? '1' : '');
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        if (!r.ok) { c.checked = !c.checked; return; }
        it.ok = c.checked ? 1 : 0; dirty = true; l.classList.toggle('on', !!it.ok);
        flag.classList.remove('est', 'odd'); var k = refresh(it); if (k) flag.classList.add(k);
      }, function () { c.checked = !c.checked; });
    };
    l.classList.toggle('on', !!it.ok);
    return l;
  }
  function dateField(type, it, flag) {
    var box = el('span', 'tlp-d');
    if (!ADMIN) { box.appendChild(el('span', '', it.d)); return box; }
    var inp = el('input'); inp.type = 'date'; inp.value = it.d; inp.setAttribute('aria-label', '日期');
    var st = el('span', 'tlp-st');
    inp.onchange = function () {
      st.textContent = '…';
      var fd = new FormData(); fd.append('do', 'item_date'); fd.append('csrf', APP.csrf);
      fd.append('type', type); fd.append('id', it.id); fd.append('date', inp.value);
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        if (!r.ok) { st.textContent = r.msg || '失敗'; return; }
        dirty = true; st.textContent = inp.value ? '✓' : '已改回自動';
        if (flag) flag.classList.remove('odd', 'est');
      }, function () { st.textContent = '連線失敗'; });
    };
    box.appendChild(inp); box.appendChild(st);
    return box;
  }

  function open(a) {
    var d; try { d = JSON.parse(a.getAttribute('data-info')); } catch (e) { return; }
    close(); last = a; dirty = false;
    ov = el('div', 'tlp-ov');
    ov.addEventListener('mousedown', function (e) { if (e.target === ov) close(); });
    var card = el('div', 'tlp'); card.setAttribute('role', 'dialog'); card.setAttribute('aria-modal', 'true');
    var head = el('div', 'tlp-h');
    head.appendChild(el('h2', '', d.name));
    var x = el('button', 'tlp-x', '✕'); x.type = 'button'; x.setAttribute('aria-label', '關閉'); x.onclick = close; head.appendChild(x);
    card.appendChild(head);
    var when = el('p', 'tlp-when');
    when.appendChild(el('b', '', (d.approx ? '約 ' : '') + range(d.from, d.to)));
    when.appendChild(el('span', 'dim', d.approx ? '　（沒有可靠日期，用上傳日估計）' : ''));
    card.appendChild(when);
    card.appendChild(el('p', 'dim', d.ns + ' 則故事・' + d.nv + ' 部影片・' + d.n + ' 張圖片'));
    if (d.chars.length) {
      var cw = el('div', 'tlp-chips');
      d.chars.forEach(function (c) { cw.appendChild(link(c.u, c.n)); });
      card.appendChild(cw);
    }
    var igl = el('label', 'check tlp-ign'), igc = el('input'); igc.type = 'checkbox'; igc.checked = !!d.ign;
    igl.appendChild(igc); igl.appendChild(document.createTextNode(' 忽略「日期差很多」（這個劇本／活動本來就跨很久）'));
    igc.onchange = function () {
      var fd = new FormData(); fd.append('do', 'scenario_ignore_span'); fd.append('csrf', APP.csrf); fd.append('id', d.id); fd.append('on', igc.checked ? '1' : '');
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        if (r.ok) { d.ign = igc.checked; dirty = true; markIgn(last, d.ign); } else { igc.checked = !igc.checked; }
      }, function () { igc.checked = !igc.checked; });
    };
    card.appendChild(igl);
    var ed = el('div', 'tlp-edit');
    var ni = el('input'); ni.type = 'text'; ni.value = d.name; ni.maxLength = 100; ni.setAttribute('aria-label', '劇本名稱'); ni.setAttribute('list', 'scNames');
    var rb = el('button', 'btn sm primary', '改名'); rb.type = 'button';
    rb.onclick = function () {
      var nn = ni.value.trim(); if (!nn || nn === d.name) return;
      window.scActSubmit('sc_merge', [d.id], nn);   // 新名稱如果已經存在，會自動合併過去
    };
    var db = el('button', 'btn sm ghost', '刪除這個標籤'); db.type = 'button';
    db.onclick = function () { if (confirm('要刪除「' + d.name + '」這個標籤嗎？\n圖片、故事、影片本身不會被刪，只是不再有這個標籤。')) window.scActSubmit('sc_delete', [d.id]); };
    ed.appendChild(ni); ed.appendChild(rb); ed.appendChild(db);
    card.appendChild(ed);
    card.appendChild(el('p', 'dim', '改成已經存在的名稱，會把兩個合併在一起。'));
    var go = link(d.url, '前往這個劇本／活動 →'); go.className = 'btn sm tlp-go';
    card.appendChild(go);
    var body = el('div', 'tlp-body', '載入內容…'); body.className = 'tlp-body dim';
    card.appendChild(body);
    ov.appendChild(card); document.body.appendChild(ov);
    document.addEventListener('keydown', onKey);
    x.focus();

    fetch(APP.base + 'admin/scenarios.php?detail=' + d.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      body.textContent = ''; body.className = 'tlp-body';
      var all = r.imgs.concat(r.vids, r.stories);
      // 找出怪怪的日期：日期是估計的（沒有可靠來源），或和其他內容的日期差超過半年
      var good = all.filter(function (z) { return z.rel && !z.ok; }).map(function (z) { return day(z.d); }).sort(function (p, q) { return p - q; });
      var med = good.length ? good[Math.floor(good.length / 2)] : null;
      function cls(z) { return z.ok ? '' : !z.rel ? 'est' : (!d.ign && med !== null && Math.abs(day(z.d) - med) > 180 ? 'odd' : ''); }
      var nOdd = all.filter(function (z) { return cls(z); }).length;
      if (ADMIN || nOdd) {
        var tip = el('p', 'dim tlp-note');
        tip.textContent = nOdd
          ? '有 ' + nOdd + ' 筆的日期是估計的，或和其他內容差很多（框起來的），可以確認一下。' + (ADMIN ? '直接改日期就會存起來，日期欄清空＝改回自動。' : '')
          : (ADMIN ? '這裡每一筆的日期都可以直接改，改完會自動儲存；日期欄清空＝改回自動。' : '');
        if (tip.textContent) body.appendChild(tip);
      }
      if (r.imgs.length) {
        var si = section('圖片（' + r.imgs.length + '）'), g = el('div', 'tlp-grid');
        r.imgs.forEach(function (z) {
          var c = el('div', 'tlp-cell ' + cls(z)); c.title = z.t + (z.rel ? '' : '（日期是估計的）');
          var im = el('img'); im.src = z.u; im.alt = ''; im.loading = 'lazy';
          if (ADMIN) { var lk = link(APP.base + 'admin/image.php?id=' + z.id, '', true); lk.appendChild(im); c.appendChild(lk); } else c.appendChild(im);
          c.appendChild(dateField('image', z, c)); c.appendChild(okBox('image', z, c, cls)); g.appendChild(c);
        });
        si.appendChild(g); body.appendChild(si);
      }
      [['影片', r.vids, 'video'], ['故事', r.stories, 'story']].forEach(function (k) {
        if (!k[1].length) return;
        var sec = section(k[0] + '（' + k[1].length + '）'), ul = el('ul', 'tlp-list');
        k[1].forEach(function (z) {
          var li = el('li', cls(z));
          li.appendChild(z.u ? link(z.u, z.t, k[2] === 'video') : el('span', '', z.t));
          li.appendChild(dateField(k[2], z, li)); li.appendChild(okBox(k[2], z, li, cls)); ul.appendChild(li);
        });
        sec.appendChild(ul); body.appendChild(sec);
      });
      if (!all.length) body.appendChild(el('p', 'dim', '這個劇本／活動底下還沒有內容。'));
    }, function () { body.textContent = '載入失敗'; });
  }

  items.forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;   // 開新分頁等照常
      e.preventDefault(); open(a);
    });
  });
})();
</script>
<?php page_foot(); ?>
