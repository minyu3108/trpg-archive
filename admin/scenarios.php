<?php
// 後台的劇本／活動：看每個劇本底下所有圖片、影片、故事的日期，並直接改（找出日期怪怪的內容）
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();
$pdo = db();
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
<div class="head-row"><h1>劇本／活動 <small><?= count($rows) ?> 個</small></h1></div>
<p class="dim">點一個劇本／活動，可以看到它底下所有圖片、影片、故事的日期，並直接修改。日期是估計的會用虛線框起來，和其他內容差超過半年的會用實線框起來，方便找出日期怪怪的內容。</p>
<form class="filters fbar" onsubmit="return false">
  <input type="search" class="fq" id="scQ" placeholder="搜尋劇本名稱或角色…" autocomplete="off">
  <label class="check"><input type="checkbox" id="scOdd"> 只看日期可疑的（<?= $nOdd ?>）</label>
  <span class="dim" id="scCount"></span>
</form>
<div class="sc-list">
<?php foreach ($rows as $e):
    $span = !$e['from'] ? '沒有日期' : (($e['to'] - $e['from'] > 40 * 86400) ? date('Y-m', $e['from']) . ' ～ ' . date('Y-m', $e['to']) : date('Y-m-d', $e['from']));
    $info = ['id' => $e['id'], 'name' => $e['name'], 'url' => url('scenario.php?id=' . $e['id']),
        'from' => $e['from'] ? date('Y-m-d', $e['from']) : '', 'to' => $e['to'] > $e['from'] ? date('Y-m-d', $e['to']) : '', 'approx' => $e['approx'],
        'ns' => $e['ns'], 'nv' => $e['nv'], 'n' => $e['n'], 'chars' => $e['chars'], 'ign' => $e['ign']]; ?>
  <button type="button" class="sc-row<?= $e['odd'] ? ' odd' : '' ?>" data-odd="<?= $e['odd'] ? 1 : 0 ?>" data-text="<?= h($e['name'] . ' ' . implode(' ', array_column($e['chars'], 'n'))) ?>" data-info="<?= h(json_encode($info, JSON_UNESCAPED_UNICODE)) ?>">
    <b><?= h($e['name']) ?><?php if ($e['ign']): ?> <span class="sc-ign">已忽略日期差</span><?php endif; ?></b>
    <span class="dim"><?php if ($e['odd']): ?><span class="tl-odd">日期差很多</span> <?php endif; ?><?= $e['approx'] ? '約 ' : '' ?><?= h($span) ?>・<?= $e['ns'] ?> 則故事・<?= $e['nv'] ?> 部影片・<?= $e['n'] ?> 張圖片<?= $e['est'] ? '・' . $e['est'] . ' 筆日期是估計的' : '' ?></span>
  </button>
<?php endforeach; ?>
</div>
<script>
(function () {
  var q = document.getElementById('scQ'), od = document.getElementById('scOdd'), cnt = document.getElementById('scCount');
  var rows = [].slice.call(document.querySelectorAll('.sc-row'));
  function apply() {
    var k = q.value.trim().toLowerCase(), n = 0;
    rows.forEach(function (r) {
      var ok = (!k || r.getAttribute('data-text').toLowerCase().indexOf(k) >= 0) && (!od.checked || r.getAttribute('data-odd') === '1');
      r.hidden = !ok; if (ok) n++;
    });
    cnt.textContent = (q.value || od.checked) ? n + ' 個符合' : '';
  }
  q.addEventListener('input', apply); od.addEventListener('change', apply);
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
