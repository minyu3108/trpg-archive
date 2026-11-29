<?php
require __DIR__ . '/inc/boot.php';

// 角色共同出現次數（圖片、影片、故事合計）。char_cooccur_map 每個角色只留前 20 名，兩個方向合併取較大者
$map = char_cooccur_map();
$edges = [];
foreach ($map as $a => $list) foreach ($list as $p) {
    $b = $p[0]; $k = min($a, $b) . '-' . max($a, $b);
    if (!isset($edges[$k]) || $edges[$k][2] < $p[1]) $edges[$k] = [min($a, $b), max($a, $b), $p[1]];
}
$edges = array_values($edges);
$used = [];
foreach ($edges as $e) { $used[$e[0]] = true; $used[$e[1]] = true; }
$nodes = [];
if ($used) {
    $rows = db()->query('SELECT id, name, (SELECT COUNT(*) FROM image_characters ic JOIN images ii ON ii.id = ic.image_id WHERE ic.character_id = characters.id AND ' . nsfw_cond('ii') . ') AS n FROM characters WHERE id IN (' . implode(',', array_map('intval', array_keys($used))) . ')')->fetchAll();
    foreach ($rows as $r) $nodes[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'n' => (int)$r['n']];
}
$focus = (int)($_GET['c'] ?? 0);
$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

page_head('角色關係圖');
?>
<p class="crumb"><a href="<?= h(url('')) ?>">‹ 全部角色</a></p>
<div class="head-row"><h1>角色關係圖 <small>一起出現的次數（圖片、影片、故事合計）</small></h1></div>
<?php if (!$edges): ?>
  <p class="empty">還沒有任何兩位角色一起出現的紀錄。</p>
<?php else: ?>
<div class="rg-ctl">
  <label>最少一起出現 <input type="range" id="rgMin" min="1" max="1" value="1"> <b id="rgMinV">1</b> 次</label>
  <span class="dim">拖動節點可以移動；點節點看它的關係；圓越大＝圖越多，線越粗＝一起出現越多次</span>
</div>
<div class="rg-wrap">
  <svg class="rg" id="rg" role="img" aria-label="角色關係圖"></svg>
  <div class="rg-col">
    <aside class="rg-side" id="rgSide"><span class="dim">點一個角色看他和誰常一起出現</span></aside>
  </div>
</div>
<script>
(function () {
  var NODES = <?= json_encode($nodes, $flags) ?>, EDGES = <?= json_encode($edges) ?>, FOCUS = <?= (int)$focus ?>, BASE = <?= json_encode(url('character.php?id='), $flags) ?>;
  var svg = document.getElementById('rg'), side = document.getElementById('rgSide'), rng = document.getElementById('rgMin'), rv = document.getElementById('rgMinV');
  var NS = 'http://www.w3.org/2000/svg', W = 800, H = 520;
  var maxN = EDGES.reduce(function (m, e) { return Math.max(m, e[2]); }, 1);
  rng.max = Math.min(maxN, 20);
  // 預設把只出現過一次的連線藏起來（不然線太多看不清楚）；從角色頁進來時全部顯示，才看得到那位角色的所有關係
  rng.value = (!FOCUS && EDGES.filter(function (e) { return e[2] >= 2; }).length >= 8) ? 2 : 1;
  var byId = {}; NODES.forEach(function (n) { byId[n.id] = n; });
  var nodes = [], edges = [], sel = FOCUS || 0, raf = 0, drag = null, alpha = 1;
  var gE = document.createElementNS(NS, 'g'), gN = document.createElementNS(NS, 'g'), gT = document.createElementNS(NS, 'g');
  svg.appendChild(gE); svg.appendChild(gN); svg.appendChild(gT);
  function mk(tag, attrs, parent) { var e = document.createElementNS(NS, tag); for (var k in attrs) e.setAttribute(k, attrs[k]); parent.appendChild(e); return e; }
  function size() { var r = svg.getBoundingClientRect(); W = r.width || 800; H = r.height || 520; svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H); }

  function build() {
    var min = +rng.value; rv.textContent = min;
    var keep = EDGES.filter(function (e) { return e[2] >= min && byId[e[0]] && byId[e[1]]; });
    var ids = {}; keep.forEach(function (e) { ids[e[0]] = ids[e[1]] = true; });
    var old = {}; nodes.forEach(function (n) { old[n.id] = n; });
    nodes = NODES.filter(function (n) { return ids[n.id]; }).map(function (n) {
      var o = old[n.id];
      return o || { id: n.id, name: n.name, n: n.n, x: W / 2 + (Math.random() - .5) * W * .6, y: H / 2 + (Math.random() - .5) * H * .6, vx: 0, vy: 0 };
    });
    var idx = {}; nodes.forEach(function (n, i) { idx[n.id] = i; });
    edges = keep.map(function (e) { return { a: nodes[idx[e[0]]], b: nodes[idx[e[1]]], w: e[2] }; });
    gE.textContent = gN.textContent = gT.textContent = '';
    edges.forEach(function (e) { e.el = mk('line', { 'class': 'e', 'stroke-width': Math.min(1 + Math.sqrt(e.w) * .9, 7), 'stroke-opacity': .35 }, gE); });
    nodes.forEach(function (n) {
      n.r = 5 + Math.sqrt(n.n) * 1.3;
      n.el = mk('circle', { 'class': 'n', r: n.r }, gN);
      n.t = mk('text', { 'text-anchor': 'middle' }, gT); n.t.textContent = n.name;
      n.el.addEventListener('pointerdown', function (ev) { drag = n; n.moved = false; n.el.setPointerCapture(ev.pointerId); alpha = Math.max(alpha, .3); kick(); });
      n.el.addEventListener('pointermove', function (ev) { if (drag !== n) return; var p = pt(ev); n.x = p.x; n.y = p.y; n.vx = n.vy = 0; n.moved = true; alpha = Math.max(alpha, .3); });
      n.el.addEventListener('pointerup', function () { if (!n.moved) pick(n.id); drag = null; });
    });
    var st = {}; edges.forEach(function (e) { st[e.a.id] = (st[e.a.id] || 0) + e.w; st[e.b.id] = (st[e.b.id] || 0) + e.w; });
    var order = nodes.slice().sort(function (x, y) { return (st[y.id] || 0) - (st[x.id] || 0); }), keepN = nodes.length;
    order.forEach(function (n, i) { n.lo = i >= keepN; });
    nodes.forEach(function (n) {
      n.el.addEventListener('pointerenter', function () { n.hov = true; labels(); });
      n.el.addEventListener('pointerleave', function () { n.hov = false; labels(); });
    });
    alpha = 1; kick(); paint();
    if (sel && !ids[sel]) sel = 0;
    pick(sel, true);
  }
  function pt(ev) { var r = svg.getBoundingClientRect(); return { x: (ev.clientX - r.left) * (W / r.width), y: (ev.clientY - r.top) * (H / r.height) }; }

  function step() {
    var i, j, a, b, dx, dy, d, f;
    for (i = 0; i < nodes.length; i++) for (j = i + 1; j < nodes.length; j++) {
      a = nodes[i]; b = nodes[j]; dx = b.x - a.x; dy = b.y - a.y; d = Math.sqrt(dx * dx + dy * dy) || .01;
      f = 4200 / (d * d) * alpha; if (d > 320) f = 0;
      a.vx -= dx / d * f; a.vy -= dy / d * f; b.vx += dx / d * f; b.vy += dy / d * f;
    }
    edges.forEach(function (e) {
      dx = e.b.x - e.a.x; dy = e.b.y - e.a.y; d = Math.sqrt(dx * dx + dy * dy) || .01;
      var len = 175 - Math.min(Math.sqrt(e.w) * 14, 100);
      f = (d - len) * .02 * alpha * (1 + Math.min(e.w, 10) * .05);
      e.a.vx += dx / d * f; e.a.vy += dy / d * f; e.b.vx -= dx / d * f; e.b.vy -= dy / d * f;
    });
    nodes.forEach(function (n) {
      n.vx += (W / 2 - n.x) * .003 * alpha; n.vy += (H / 2 - n.y) * .005 * alpha;
      if (n !== drag) { n.x += n.vx; n.y += n.vy; }
      n.vx *= .82; n.vy *= .82;
      n.x = Math.max(n.r + 4, Math.min(W - n.r - 4, n.x)); n.y = Math.max(n.r + 18, Math.min(H - n.r - 8, n.y));
    });
    alpha *= .985;
  }
  function paint() {
    edges.forEach(function (e) { e.el.setAttribute('x1', e.a.x); e.el.setAttribute('y1', e.a.y); e.el.setAttribute('x2', e.b.x); e.el.setAttribute('y2', e.b.y); });
    nodes.forEach(function (n) { n.el.setAttribute('cx', n.x); n.el.setAttribute('cy', n.y); n.t.setAttribute('x', n.x); n.t.setAttribute('y', n.y - n.r - 3); });
  }
  function loop() { step(); paint(); raf = (alpha > .02 || drag) ? requestAnimationFrame(loop) : 0; }
  function kick() { if (!raf) raf = requestAnimationFrame(loop); }

  var NB = {};
  // 人太多時，只有比較「熱門」的角色一直顯示名字；其他的在被選到、是被選角色的關係人、或滑鼠移上去時才顯示
  function labels() {
    nodes.forEach(function (n) { n.t.classList.toggle('lo', !!n.lo && !n.hov && !(sel && (n.id === sel || NB[n.id]))); });
  }
  function pick(id, quiet) {
    sel = id || 0;
    var nb = {}; if (sel) edges.forEach(function (e) { if (e.a.id === sel) nb[e.b.id] = e.w; else if (e.b.id === sel) nb[e.a.id] = e.w; });
    NB = nb;
    nodes.forEach(function (n) { n.el.classList.toggle('sel', n.id === sel); var on = !sel || n.id === sel || nb[n.id]; n.el.classList.toggle('dim', !on); n.t.classList.toggle('dim', !on); });
    edges.forEach(function (e) { var on = !sel || e.a.id === sel || e.b.id === sel; e.el.classList.toggle('dim', !on); e.el.classList.toggle('hl', !!sel && on); });
    labels();
    side.textContent = '';
    if (!sel) { side.appendChild(document.createTextNode('點一個角色看他和誰常一起出現')); side.className = 'rg-side dim'; return; }
    side.className = 'rg-side';
    var me = byId[sel], h = document.createElement('h3'), a = document.createElement('a'); a.href = BASE + sel; a.textContent = me.name + ' ›'; h.appendChild(a); side.appendChild(h);
    var ul = document.createElement('ul'), list = Object.keys(nb).map(Number).sort(function (x, y) { return nb[y] - nb[x]; });
    list.forEach(function (id) { var li = document.createElement('li'), l = document.createElement('a'); l.href = BASE + id; l.textContent = byId[id].name; var s = document.createElement('span'); s.className = 'dim'; s.textContent = nb[id] + ' 次'; li.appendChild(l); li.appendChild(s); ul.appendChild(li); });
    if (!list.length) side.appendChild(document.createTextNode('在目前的門檻下沒有連線')); else side.appendChild(ul);
  }
  svg.addEventListener('click', function (e) { if (e.target === svg) pick(0); });
  rng.addEventListener('input', build);
  window.addEventListener('resize', function () { size(); alpha = Math.max(alpha, .3); kick(); });
  size(); build();
})();
</script>
<?php endif; ?>
<?php page_foot(); ?>
