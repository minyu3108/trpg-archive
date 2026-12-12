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
// 「建議合併」按了「不用合併」：記下這組，以後不再建議（用各自的編號記，改名後仍認得）
$mgIgn = json_decode((string)setting('sc_merge_ignore', '[]'), true) ?: [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && in_array($_POST['action'] ?? '', ['sc_merge_ignore', 'sc_merge_unignore'], true)) {
    if ($_POST['action'] === 'sc_merge_unignore') $mgIgn = [];
    else foreach (explode(';', (string)($_POST['keys'] ?? '')) as $k) {
        $k = implode(',', ids(explode(',', $k)));
        if ($k !== '' && !in_array($k, $mgIgn, true)) $mgIgn[] = $k;
    }
    set_setting('sc_merge_ignore', json_encode(array_values($mgIgn)));
    flash($_POST['action'] === 'sc_merge_unignore' ? '已恢復所有略過的合併建議。' : '好，這些就不再建議合併。');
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
$mgKey = function ($g) { $a = array_map(function ($x) { return (int)$x['id']; }, $g['items']); sort($a); return implode(',', $a); };
$mgAll = scenario_merge_groups($rows);
$mg = array_values(array_filter($mgAll, function ($g) use ($mgKey, $mgIgn) { return !in_array($mgKey($g), $mgIgn, true); }));
$nIgn = count($mgAll) - count($mg);
$fmtSpan = function ($e) { return !$e['from'] ? '' : (($e['to'] - $e['from'] > 40 * 86400) ? date('Y-m', $e['from']) . ' ～ ' . date('Y-m', $e['to']) : date('Y-m-d', $e['from'])); };
?>
<div class="head-row">
  <h1>劇本／活動 <small><?= count($rows) ?> 個</small></h1>
  <div class="actions">
    <?php if ($mg || $nIgn): ?><button type="button" class="btn" id="mgBtn" aria-expanded="false">建議合併<?= $mg ? '（' . count($mg) . '）' : '' ?></button><?php endif; ?>
    <a class="btn" href="<?= h(url('timeline.php')) ?>">前台時間線</a>
  </div>
</div>
<form method="post" id="scActForm" hidden><?= csrf_field() ?><input type="hidden" name="action" id="scActAct"><input type="hidden" name="ids" id="scActIds"><input type="hidden" name="name" id="scActName"></form>
<datalist id="scNames"><?php foreach ($rows as $e): ?><option value="<?= h($e['name']) ?>"><?php endforeach; ?></datalist>
<form class="filters" id="scFilt" onsubmit="return false">
  <select id="scOdd" aria-label="日期">
    <option value="">全部日期</option>
    <option value="1">只看日期可疑的（<?= $nOdd ?>）</option>
  </select>
  <select id="scZ" aria-label="內容數量">
    <option value="">全部內容數量</option>
    <option value="hide0">隱藏沒有內容的</option>
    <option value="only0">只看沒有內容的</option>
  </select>
  <select id="scSort" aria-label="排序">
    <option value="">排序：日期可疑的在前</option>
    <option value="new">排序：日期新→舊</option>
    <option value="old">排序：日期舊→新</option>
    <option value="name">排序：名稱</option>
  </select>
  <input type="search" id="scQ" placeholder="搜尋劇本名稱或角色…" autocomplete="off">
  <a class="fclear" id="scClear" href="#" hidden>✕ 清除篩選</a>
  <span class="dim" id="scCount"></span>
</form>
<?php if ($mg || $nIgn): ?>
<div class="panel sc-merge" id="mgBox" hidden>
  <div class="sc-merge-h"><b>建議合併</b>（<?= count($mg) ?> 組）<span class="dim">　名稱很像的劇本，確認後才會合併；不需要的按「不用合併」就不會再出現</span></div>
  <form method="post" id="mgIgnForm" hidden><?= csrf_field() ?><input type="hidden" name="action" id="mgIgnAct" value="sc_merge_ignore"><input type="hidden" name="keys" id="mgIgnKeys"></form>
  <div class="sc-merge-tools">
    <?php if ($mg): ?><button type="button" class="btn sm" onclick="if(confirm('這 <?= count($mg) ?> 組都不用合併，以後不再建議？')){document.getElementById('mgIgnKeys').value=<?= h(json_encode(implode(';', array_map($mgKey, $mg)))) ?>;document.getElementById('mgIgnForm').submit();}">全部不用合併</button><?php endif; ?>
    <?php if ($nIgn): ?><button type="button" class="btn sm ghost" onclick="document.getElementById('mgIgnAct').value='sc_merge_unignore';document.getElementById('mgIgnForm').submit();">恢復已略過的（<?= $nIgn ?>）</button><?php endif; ?>
  </div>
  <?php foreach ($mg as $g): ?>
  <form method="post" class="tlp-edit sc-merge-g">
    <?= csrf_field() ?><input type="hidden" name="action" value="sc_merge"><input type="hidden" name="ids" value="<?= h(implode(',', array_map(function ($x) { return (int)$x['id']; }, $g['items']))) ?>">
    <div class="sc-merge-n">
      <?php foreach ($g['items'] as $x): ?><div><b><?= h($x['name']) ?></b> <span class="dim"><?= (int)$x['ns'] + (int)$x['nv'] + (int)$x['n'] ?> 筆內容<?= $x['from'] ? '・' . date('Y-m-d', $x['from']) : '' ?></span></div><?php endforeach; ?>
      <div class="dim"><?= h(implode('；', $g['why'])) ?></div>
    </div>
    <select name="name" aria-label="合併成"><?php foreach ($g['items'] as $x): ?><option value="<?= h($x['name']) ?>">合併成「<?= h($x['name']) ?>」</option><?php endforeach; ?></select>
    <button class="btn sm primary" onclick="return confirm('要把這 <?= count($g['items']) ?> 個劇本合併成一個嗎？')">合併</button>
    <button type="button" class="btn sm ghost" onclick="document.getElementById('mgIgnKeys').value='<?= h($mgKey($g)) ?>';document.getElementById('mgIgnForm').submit();">不用合併</button>
  </form>
  <?php endforeach; ?>
</div>
<script>
// 「建議合併」平常收起來，按頁首的按鈕才打開；開關狀態記在這個分頁
(function () {
  var b = document.getElementById('mgBtn'), box = document.getElementById('mgBox'); if (!b || !box) return;
  function set(on) { box.hidden = !on; b.setAttribute('aria-expanded', on ? 'true' : 'false'); b.classList.toggle('on', on); try { sessionStorage.setItem('mgOpen', on ? '1' : ''); } catch (e) {} }
  b.addEventListener('click', function () { set(box.hidden); });
  try { if (sessionStorage.getItem('mgOpen')) set(true); } catch (e) {}
})();
</script>
<?php endif; ?>

<?php if (!$rows): ?>
  <p class="empty">還沒有劇本／活動。</p>
<?php else: ?>
<table class="tbl sc-tbl" id="scTbl">
  <thead><tr><th>名稱</th><th>日期</th><th>角色</th><th>內容</th><th></th></tr></thead>
  <tbody>
  <?php $ord = 0; foreach ($rows as $e):
      $cnt = (int)$e['ns'] + (int)$e['nv'] + (int)$e['n'];
      $info = ['id' => $e['id'], 'name' => $e['name'], 'url' => url('scenario.php?id=' . $e['id']),
          'from' => $e['from'] ? date('Y-m-d', $e['from']) : '', 'to' => $e['to'] > $e['from'] ? date('Y-m-d', $e['to']) : '', 'approx' => $e['approx'],
          'ns' => $e['ns'], 'nv' => $e['nv'], 'n' => $e['n'], 'chars' => $e['chars'], 'ign' => $e['ign']]; ?>
  <tr data-bid="<?= (int)$e['id'] ?>" data-odd="<?= $e['odd'] ? 1 : 0 ?>" data-from="<?= (int)$e['from'] ?>" data-cnt="<?= $cnt ?>" data-name="<?= h($e['name']) ?>" data-ord="<?= $ord++ ?>" data-text="<?= h($e['name'] . ' ' . implode(' ', array_column($e['chars'], 'n'))) ?>" data-info="<?= h(json_encode($info, JSON_UNESCAPED_UNICODE)) ?>">
    <td><a class="sc-open" href="<?= h(url('scenario.php?id=' . (int)$e['id'])) ?>"><b><?= h($e['name']) ?></b></a><?php if ($e['ign']): ?> <span class="sc-ign">已忽略日期差</span><?php endif; ?><?php if ($e['odd']): ?> <span class="tl-odd">日期差很多</span><?php endif; ?></td>
    <td class="dim nowrap"><?php $sp = $fmtSpan($e); ?><?= $sp === '' ? '沒有日期' : ($e['approx'] ? '約 ' : '') . h($sp) ?></td>
    <td><?php if ($e['chars']): $cn = implode('、', array_column($e['chars'], 'n')); ?><span class="sc-chars" title="<?= h($cn) ?>"><?= h($cn) ?></span><?php else: ?><span class="dim">—</span><?php endif; ?></td>
    <td class="dim sc-cnt"><?php if ($cnt): ?><span title="故事・影片・圖片"><?= $e['ns'] ?> 故事・<?= $e['nv'] ?> 影片・<?= $e['n'] ?> 圖片</span><?= $e['est'] ? '<small>' . (int)$e['est'] . ' 筆日期是估計的</small>' : '' ?><?php else: ?><span class="bad">沒有內容</span><?php endif; ?></td>
    <td class="right">
      <span class="ibar sm">
        <button type="button" class="ib sc-edit" title="檢查日期、改名" aria-label="編輯"><?= icon('pen') ?></button>
        <a class="ib" href="<?= h(url('scenario.php?id=' . (int)$e['id'])) ?>" target="_blank" rel="noopener" title="在前台開啟" aria-label="在前台開啟"><?= icon('ext') ?></a>
        <button type="button" class="ib ib-danger sc-del" title="刪除這個標籤" aria-label="刪除"><?= icon('trash') ?></button>
      </span>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<script>
/* 批次面板：和故事、圖片頁一樣——每列左邊有勾選框（Shift 連選、空白處框選、Esc 取消），面板寬螢幕在右側、窄螢幕在上方，可收合 */
document.addEventListener('DOMContentLoaded', function () {   // 等 admin.js（AdminKit）載入
  var tbl = document.getElementById('scTbl'), K = window.AdminKit; if (!tbl || !K) return;
  var rows = [].slice.call(tbl.querySelectorAll('tr[data-bid]'));
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
  function actSubmit(act, ids, name) {
    document.getElementById('scActAct').value = act; document.getElementById('scActIds').value = ids.join(','); document.getElementById('scActName').value = name || '';
    document.getElementById('scActForm').submit();
  }
  window.scActSubmit = actSubmit;
  function nameOf(r) { return r.getAttribute('data-name'); }
  // 每列的刪除鈕
  rows.forEach(function (r) {
    r.querySelector('.sc-del').addEventListener('click', function () {
      if (confirm('要刪除「' + nameOf(r) + '」這個標籤嗎？\n圖片、故事、影片本身不會被刪，只是不再有這個標籤。')) actSubmit('sc_delete', [r.getAttribute('data-bid')]);
    });
  });

  var wrap = el('div', 'imgs-layout bulk-layout'); tbl.parentNode.insertBefore(wrap, tbl);
  var bar = el('div', 'batchbar'); wrap.appendChild(bar); wrap.appendChild(tbl);
  var sel = {}, last = null, shiftDown = false;
  document.addEventListener('keydown', function (e) { if (e.key === 'Shift') shiftDown = true; });
  document.addEventListener('keyup', function (e) { if (e.key === 'Shift') shiftDown = false; });
  rows.forEach(function (r) { var c = el('input', 'bchk'); c.type = 'checkbox'; c.title = '選取（Shift 可連選）'; r.cells[0].insertBefore(c, r.cells[0].firstChild); });
  function visible() { return rows.filter(function (r) { return !r.hidden && r.offsetParent !== null; }); }
  function picked() { return rows.filter(function (r) { return sel[r.getAttribute('data-bid')]; }); }
  function count() { return Object.keys(sel).length; }
  var cnt = el('b', '', '0');
  function refresh() {
    rows.forEach(function (r) { var on = !!sel[r.getAttribute('data-bid')]; r.classList.toggle('bsel', on); r.querySelector('.bchk').checked = on; });
    cnt.textContent = count(); bar.classList.toggle('on', count() > 0);
    // 建議名稱：選到的裡面內容最多的那個
    var best = null, bn = -1;
    picked().forEach(function (r) { var n = +r.getAttribute('data-cnt'); if (n > bn) { bn = n; best = nameOf(r); } });
    ni.placeholder = best ? '新的名稱（例如：' + best + '）' : '新的名稱';
  }
  function toggleRange(r, val) {
    if ((shiftDown) && last && last !== r) {
      var all = visible(), a = all.indexOf(last), z = all.indexOf(r);
      if (a >= 0 && z >= 0) for (var i = Math.min(a, z); i <= Math.max(a, z); i++) { var k = all[i].getAttribute('data-bid'); if (val) sel[k] = true; else delete sel[k]; }
    } else { var id = r.getAttribute('data-bid'); if (val) sel[id] = true; else delete sel[id]; }
    last = r; refresh();
  }
  tbl.addEventListener('click', function (e) {
    var t = e.target;
    if (t.classList && t.classList.contains('bchk')) { e.stopPropagation(); toggleRange(t.closest('tr'), t.checked); return; }
    if (t.closest('a, button, input, select, label')) return;
    var r = t.closest('tr[data-bid]'); if (!r) return;
    if (window.getSelection && String(window.getSelection())) return;
    toggleRange(r, !sel[r.getAttribute('data-bid')]);
  }, true);
  K.bandSelect({ skip: '[data-bid], .batchbar', items: visible,
    get: function (r) { return !!sel[r.getAttribute('data-bid')]; },
    set: function (r, v) { var k = r.getAttribute('data-bid'); if (v) sel[k] = true; else delete sel[k]; },
    done: refresh });

  // 面板：選取資訊列
  var info = el('div', 'sel-info');
  info.appendChild(cnt); info.appendChild(document.createTextNode(' 個已選　'));
  var all = el('button', 'link', '全選本頁'); all.type = 'button';
  all.onclick = function () { visible().forEach(function (r) { sel[r.getAttribute('data-bid')] = true; }); refresh(); };
  var none = el('button', 'btn sm', '取消選取'); none.type = 'button'; none.title = '快捷鍵 Esc';
  none.onclick = function () { sel = {}; refresh(); };
  var tgl = el('button', 'btn sm', '收合 ▴'); tgl.type = 'button';
  info.appendChild(all); info.appendChild(document.createTextNode('　')); info.appendChild(none); info.appendChild(tgl);
  bar.appendChild(info);
  var tools = el('div', 'batch-tools'); bar.appendChild(tools);
  // 統一名稱（選一個＝改名；選多個＝合併）
  var r1 = el('div', 'brow'); r1.appendChild(el('span', 'blab', '名稱'));
  var ni = el('input'); ni.maxLength = 100; ni.autocomplete = 'off'; ni.setAttribute('list', 'scNames'); ni.placeholder = '新的名稱';
  var go = el('button', 'btn sm primary', '統一成這個名稱'); go.type = 'button';
  r1.appendChild(ni); r1.appendChild(go); tools.appendChild(r1);
  var r2 = el('div', 'brow'); r2.appendChild(el('span', 'blab', ''));
  var pk = el('select'); pk.appendChild(new Option('或從現有劇本選…', ''));
  rows.slice().sort(function (a, b) { return nameOf(a).localeCompare(nameOf(b), 'zh-Hant'); }).forEach(function (r) { pk.appendChild(new Option(nameOf(r) + '（' + r.getAttribute('data-cnt') + '）', nameOf(r))); });
  pk.onchange = function () { if (pk.value) { ni.value = pk.value; ni.focus(); } pk.value = ''; };
  r2.appendChild(pk); tools.appendChild(r2);
  var r3 = el('div', 'brow'); r3.appendChild(el('span', 'blab', ''));
  var db = el('button', 'btn sm danger', '刪除選取的標籤'); db.type = 'button';
  r3.appendChild(db); tools.appendChild(r3);
  var msg = el('div', 'dim bb-msg', '選一個＝改名；選好幾個＝合併成同一個（底下的圖片、故事、影片、角色會一起合併）。刪除只拿掉標籤，內容本身不會被刪。');
  tools.appendChild(msg);
  go.onclick = function () {
    var p = picked(), nm = ni.value.trim();
    if (!p.length) { alert('請先勾選劇本／活動'); return; }
    if (!nm) { alert('請輸入要統一成的名稱'); ni.focus(); return; }
    var names = p.slice(0, 6).map(function (r) { return '「' + nameOf(r) + '」'; }).join('、') + (p.length > 6 ? ' 等 ' + p.length + ' 個' : '');
    var q = p.length === 1 ? '把 ' + names + ' 改名為「' + nm + '」？' : '把 ' + names + ' 統一成「' + nm + '」？\n\n它們底下的圖片、故事、影片、角色會全部合併到「' + nm + '」，舊的名稱會消失，無法復原。';
    if (confirm(q)) actSubmit('sc_merge', p.map(function (r) { return r.getAttribute('data-bid'); }), nm);
  };
  db.onclick = function () {
    var ids = picked().map(function (r) { return r.getAttribute('data-bid'); });
    if (!ids.length) { alert('請先勾選劇本／活動'); return; }
    if (confirm('要刪除選取的 ' + ids.length + ' 個劇本／活動標籤嗎？\n圖片、故事、影片本身不會被刪，只是不再有這個標籤。')) actSubmit('sc_delete', ids);
  };
  // 收合：和其他後台頁共用同一個設定
  var isOpen = null; try { isOpen = localStorage.getItem('bulkOpen'); } catch (e) {}
  isOpen = isOpen === null ? window.innerWidth >= 1100 : isOpen === '1';
  function applyOpen() { wrap.classList.toggle('collapsed', !isOpen); tgl.textContent = isOpen ? '收合 ▴' : '批次編輯 ▾'; }
  tgl.onclick = function () { isOpen = !isOpen; applyOpen(); try { localStorage.setItem('bulkOpen', isOpen ? '1' : '0'); } catch (e) {} };
  applyOpen(); refresh();
});
</script>
<script>
/* 篩選與排序：只在這一頁裡切換，不重新載入；記在這個分頁裡，改名、合併、刪除後條件不變 */
(function () {
  var tbl = document.getElementById('scTbl'); if (!tbl) return;
  var body = tbl.tBodies[0], rows = [].slice.call(body.rows);
  var q = document.getElementById('scQ'), od = document.getElementById('scOdd'), zs = document.getElementById('scZ'), so = document.getElementById('scSort');
  var cnt = document.getElementById('scCount'), clr = document.getElementById('scClear');
  function sort() {
    var v = so.value, f = function (r) { return parseInt(r.getAttribute('data-from'), 10) || 0; };
    rows.slice().sort(function (a, b) {
      if (v === 'name') return a.getAttribute('data-name').localeCompare(b.getAttribute('data-name'), 'zh-Hant');
      if (v === 'new' || v === 'old') { var x = f(a), y = f(b); if (!x !== !y) return x ? -1 : 1; if (x !== y) return v === 'new' ? y - x : x - y; }
      return a.getAttribute('data-ord') - b.getAttribute('data-ord');
    }).forEach(function (r) { body.appendChild(r); });
  }
  function apply() {
    var k = q.value.trim().toLowerCase(), n = 0, zv = zs.value;
    rows.forEach(function (r) {
      var c = parseInt(r.getAttribute('data-cnt'), 10) || 0;
      var ok = (!k || r.getAttribute('data-text').toLowerCase().indexOf(k) >= 0) && (!od.value || r.getAttribute('data-odd') === '1') && (zv !== 'hide0' || c > 0) && (zv !== 'only0' || c === 0);
      r.hidden = !ok; if (ok) n++;
    });
    var act = !!(q.value || od.value || zv || so.value);
    cnt.textContent = (q.value || od.value || zv) ? n + ' 個符合' : ''; clr.hidden = !act;
    try { sessionStorage.setItem('scFilters', JSON.stringify({ q: q.value, odd: od.value, z: zv, s: so.value })); } catch (e) {}
  }
  q.addEventListener('input', apply); [od, zs].forEach(function (x) { x.addEventListener('change', apply); });
  so.addEventListener('change', function () { sort(); apply(); });
  clr.addEventListener('click', function (e) { e.preventDefault(); q.value = ''; od.value = ''; zs.value = ''; so.value = ''; sort(); apply(); });
  try { var st = JSON.parse(sessionStorage.getItem('scFilters') || 'null'); if (st) { q.value = st.q || ''; od.value = st.odd ? '1' : ''; zs.value = st.z || ''; so.value = st.s || ''; } } catch (e) {}
  sort(); apply();
})();
</script>
<script>
/* 點時間軸的方塊：看這個劇本／活動底下每一筆內容的日期；登入後可以直接改，用來找出日期怪怪的內容 */
(function () {
  var ADMIN = true;
  var items = [].slice.call(document.querySelectorAll('#scTbl tr[data-info]'));
  if (!items.length) return;
  var ov = null, last = null, dirty = false;
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
  function link(href, txt, blank) { var a = el('a', '', txt); a.href = href; if (blank) { a.target = '_blank'; a.rel = 'noopener'; } return a; }
  function range(f, t) { return t && t !== f ? f + ' ～ ' + t : f; }
  function close() {
    if (!ov) return;
    ov.remove(); ov = null; document.removeEventListener('keydown', onKey);
    if (dirty) { dirty = false; location.reload(); return; }   // 改過日期：重新整理，時間軸才會照新日期排
    if (last) { var f = last.querySelector('.sc-open'); if (f) f.focus(); }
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

  items.forEach(function (row) {
    // 點名稱或筆的圖示：開檢查日期、改名的視窗；按 Ctrl／中鍵點名稱則照常在新分頁開前台頁
    row.querySelector('.sc-open').addEventListener('click', function (e) {
      if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
      e.preventDefault(); open(row);
    });
    row.querySelector('.sc-edit').addEventListener('click', function () { open(row); });
  });
})();
</script>
<?php page_foot(['assets/js/admin.js']); ?>
