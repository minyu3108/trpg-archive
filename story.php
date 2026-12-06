<?php
require __DIR__ . '/inc/boot.php';
require_once __DIR__ . '/inc/images.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM stories WHERE id = ?');
$st->execute([$id]);
$s = $st->fetch();
if (!$s) {
    http_response_code(404);
    page_head('找不到故事', ['active' => 'stories']);
    echo '<p class="empty">找不到這則故事。<a href="' . h(url('stories.php')) . '">回到故事列表</a></p>';
    page_foot();
    exit;
}
$one = [$s];
attach_story_chars($one);
attach_story_scenarios($one);
$s = $one[0];

list($sbg, $bodyHtml, $colT, $colR, $lvT, $lvR) = story_render_with_images($s, story_images_get($id));

page_head($s['title'], ['active' => 'stories']);
echo $sbg;
?>
<p class="crumb"><a href="<?= h(url('stories.php')) ?>">‹ 全部故事</a></p>
<div class="swrap">
<div class="smain">
<?php if ($colT !== ''): ?><div class="stop h<?= $lvT ?>"><?= $colT ?></div><?php endif; ?>
<article class="reader">
  <h1><?= h($s['title']) ?></h1>
  <div class="smeta">
    <span class="dim"><?= h(story_date($s)) ?></span>
    <?php foreach ($s['chars'] as $ch): ?><a class="pl" href="<?= h(url('character.php?id=' . (int)$ch['id'])) ?>"><?= h($ch['name']) ?></a><?php endforeach; ?>
    <?php foreach ($s['sc'] as $x): ?><a class="sc-tag" href="<?= h(url('scenario.php?id=' . (int)$x['id'])) ?>"># <?= h($x['name']) ?></a><?php endforeach; ?>
  </div>
  <?php if ($s['url'] !== '' || is_admin()): ?><div class="actions cacts">
    <?php if ($s['url'] !== ''): ?><a class="btn primary csheet" href="<?= h($s['url']) ?>" target="_blank" rel="noopener noreferrer" title="開啟外部連結（新分頁）" aria-label="開啟外部連結"><?= icon('ext') ?></a><?php endif; ?>
    <?php if (is_admin()): ?><span class="ibar"><a class="ib" href="<?= h(url('admin/story.php?id=' . $id)) ?>" title="編輯" aria-label="編輯"><?= icon('pen', 17) ?></a><button type="button" class="ib" id="sbgPick" title="<?= $sbg !== '' ? '換故事背景' : '選故事背景' ?>" aria-label="選故事背景">🖼</button><?php if ($sbg !== ''): ?><button type="button" class="ib" id="sbgAdjust" title="調整背景：明顯程度、位置、縮放、霧面" aria-label="調整背景"><?= icon('sliders', 17) ?></button><?php endif; ?></span><?php endif; ?>
  </div><?php endif; ?>
  <?php if (trim((string)$s['summary']) !== ''): ?><div class="note"><?= nl2br(h($s['summary'])) ?></div><?php endif; ?>
  <?php if ($bodyHtml !== ''): ?>
  <div class="story-body">
    <?= $bodyHtml ?>
  </div>
  <?php endif; ?>
</article>
</div>
<?php if ($colR !== ''): ?><aside class="sside r w<?= $lvR ?>"><?= $colR ?></aside><?php endif; ?>
</div>
<?php if (is_admin()): ?>
<script>
// 在故事頁直接選背景：預設列出和這則故事標籤相關的圖片，也可以切到全部圖片
(function () {
  var btn = document.getElementById('sbgPick'); if (!btn) return;
  var K, el, STORY = <?= $id ?>, HAS = <?= $sbg !== '' ? 'true' : 'false' ?>;
  var CH = <?= json_encode(array_map(function ($c) { return (int)$c['id']; }, $s['chars'])) ?>, SC = <?= json_encode(implode(',', array_map(function ($x) { return $x['name']; }, $s['sc'])), JSON_UNESCAPED_UNICODE) ?>;
  STORY = <?= $id ?>;
  var modal = null;
  function close() { if (modal) { modal.remove(); modal = null; document.body.style.overflow = ''; } }
  btn.onclick = function () {
    K = window.AdminKit; if (!K) return; el = K.el;
    close();
    modal = el('div', 'qmodal'); var box = el('div', 'qbox');
    box.appendChild(el('h3', '', HAS ? '換故事背景' : '選故事背景'));
    var msg = el('div', 'dim', '載入中…'); box.appendChild(msg);
    var bar = el('div', 'vertabs pk-tabs'), grid = el('div', 'pgrid'), all = false;
    [['相關圖片', false], ['全部圖片', true]].forEach(function (t, i) {
      var b = el('button', 'vtab sm' + (i === 0 ? ' on' : ''), t[0]); b.type = 'button';
      b.onclick = function () { all = t[1]; [].forEach.call(bar.children, function (x) { x.classList.toggle('on', x === b); }); load(); };
      bar.appendChild(b);
    });
    box.appendChild(bar); box.appendChild(grid);
    function load() {
      msg.textContent = '載入中…'; grid.innerHTML = '';
      K.post({ do: 'story_pick', chars: CH.join(','), sc: SC, all: all ? 1 : 0 }).then(function (r) {
        if (!r.ok) { msg.textContent = r.msg || '讀取失敗'; return; }
        msg.textContent = r.imgs.length ? '點一張圖就設為背景（共 ' + r.imgs.length + ' 張）。' : (all ? '還沒有任何圖片。' : '這則故事的標籤還沒有圖片，切到「全部圖片」看看。');
        r.imgs.forEach(function (im) {
          var b = el('button', 'pcell' + (im.nsfw ? ' nsfw' : '')); b.type = 'button';
          var i = el('img'); i.src = im.thumb; i.alt = im.title; i.loading = 'lazy';
          b.appendChild(i); b.appendChild(el('span', '', im.kind)); b.title = im.title;
          b.onclick = function () {
            msg.textContent = '處理中…';
            K.post({ do: 'story_bgset', story: STORY, id: im.id }).then(function (x) {
              if (x.ok) { location.hash = '#bgadj'; location.reload(); } else msg.textContent = x.msg || '設定失敗';
            });
          };
          grid.appendChild(b);
        });
      });
    }
    var act = el('div', 'actions');
    if (HAS) { var rm = el('span', 'dim', '要移除背景請到編輯頁。'); act.appendChild(rm); }
    var cl = el('button', 'btn ghost sm', '關閉'); cl.type = 'button'; cl.onclick = close; act.appendChild(cl);
    box.appendChild(act); modal.appendChild(box);
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') { close(); document.removeEventListener('keydown', esc); } });
    document.body.appendChild(modal); document.body.style.overflow = 'hidden';
    load();
  };
})();
</script>
<?php endif; ?>
<?php if (is_admin() && $sbg !== ''): $sa = story_bg_cfg($id); ?>
<script>
// 故事背景調整：和角色頁背景同一個面板；從編輯頁的「到故事頁調整」連過來（#bgadj）時自動打開
(function () {
  var V = <?= json_encode($sa) ?>, btn = document.getElementById('sbgAdjust');
  function open() {
    var bg = document.querySelector('.sbg'); if (!bg || !window.BgAdjust) return;
    window.BgAdjust({
      bg: bg, title: '調整故事背景', pm: 2, v: V,
      defaults: { op: 18, x: 50, y: 50, z: 100, fit: 'cover', bl: 0 }, defaultsTip: '明顯程度 18%、置中、填滿、縮放 100%、不模糊（按儲存才會生效）',
      save: function (v) {
        var d = { do: 'story_bg', story: <?= $id ?>, op: Math.round(v.op), x: v.x, y: v.y, z: Math.round(v.z), bl: Math.round(v.bl), fit: v.fit };
        return window.AdminKit.post(d).then(function (r) { if (r.ok) V = { op: d.op, x: d.x, y: d.y, z: d.z, bl: d.bl, fit: d.fit }; return r; });
      }
    });
  }
  if (btn) btn.onclick = open;
  if (location.hash === '#bgadj') setTimeout(open, 300);
})();
</script>
<?php endif; ?>
<?php page_foot(); ?>
