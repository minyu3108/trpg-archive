<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/images.php';

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT c.*, p.file AS p_file, p.thumb AS p_thumb, p.nsfw AS p_nsfw, b.file AS bg_file FROM characters c LEFT JOIN images p ON p.id = c.portrait_id LEFT JOIN images b ON b.id = c.bg_id WHERE c.id = ?');
$st->execute([$id]);
$c = $st->fetch();
if (!$c) {
    http_response_code(404);
    page_head('找不到角色');
    echo '<p class="empty">找不到這位角色。<a href="' . h(url('')) . '">回到角色列表</a></p>';
    page_foot();
    exit;
}

$one = [$c];
attach_players($one);
$c = $one[0];

list($imgs, $total) = image_query(['c' => $id], 1, 1000);
list($stories, ) = story_query(['c' => $id], 1, 200);
list($videos, ) = video_query(['c' => $id], 1, 200);
list($bgms, ) = bgm_query(['c' => $id], 1, 200);
$groups = [];
foreach ($imgs as $im) $groups[isset(KINDS[$im['kind']]) ? $im['kind'] : 'other'][] = $im;
// 立繪差分的版本：有版本的立繪依版本分組（版本照最早上傳的順序、組內照上傳順序），沒有版本的接在後面
$pVers = [];
if (!empty($groups['portrait'])) {
    $first = [];
    foreach ($groups['portrait'] as $im) { $v = (string)($im['variant'] ?? ''); if ($v !== '' && (!isset($first[$v]) || $im['id'] < $first[$v])) $first[$v] = (int)$im['id']; }
    if ($first) {
        asort($first);
        $pVers = array_keys($first);
        $rank = array_flip($pVers);
        $orig = array_flip(array_map(function ($im) { return (int)$im['id']; }, $groups['portrait']));
        usort($groups['portrait'], function ($a, $b) use ($rank, $orig) {
            $va = (string)($a['variant'] ?? ''); $vb = (string)($b['variant'] ?? '');
            $ra = $va !== '' ? $rank[$va] : PHP_INT_MAX; $rb = $vb !== '' ? $rank[$vb] : PHP_INT_MAX;
            if ($ra !== $rb) return $ra < $rb ? -1 : 1;
            if ($va !== '') return (int)$a['id'] - (int)$b['id'];
            return $orig[(int)$a['id']] - $orig[(int)$b['id']];
        });
    }
}
// 預設顯示目前立繪所在的版本
$pVerDefault = '';
if ($pVers) foreach ($groups['portrait'] as $im) if ((int)$im['id'] === (int)$c['portrait_id']) { $pVerDefault = (string)($im['variant'] ?? ''); break; }
if ($pVers && $pVerDefault === '') $pVerDefault = $pVers[0];
$hasSheet = preg_match('#^https?://#i', $c['sheet_url']);
$coRows = (char_cooccur_map($id)[$id] ?? []);
$coChars = [];
if ($coRows) {
    $in = implode(',', array_map(function ($r) { return (int)$r[0]; }, $coRows));
    $nm = [];
    foreach (db()->query('SELECT id, name FROM characters WHERE id IN (' . $in . ')')->fetchAll() as $r) $nm[(int)$r['id']] = $r['name'];
    foreach (array_slice($coRows, 0, 8) as $r) if (isset($nm[$r[0]])) $coChars[] = ['id' => $r[0], 'name' => $nm[$r[0]], 'n' => $r[1]];
}
$scList = char_scenarios($id, 10);
$tl = char_timeline($id);
// 上一位／下一位（跟首頁同一個順序，頭尾相接）
$order = db()->query('SELECT id, name FROM characters WHERE is_other = 0 ORDER BY sort_order, id')->fetchAll();
$prevC = $nextC = null;
foreach ($order as $i => $o) if ((int)$o['id'] === $id) {
    if (count($order) > 1) { $prevC = $order[($i - 1 + count($order)) % count($order)]; $nextC = $order[($i + 1) % count($order)]; }
    break;
}

$pageTheme = setting('char_theme_' . $id, '');   // 這位角色頁自己的亮暗（空白＝跟隨全站）
page_head($c['name'], ['theme' => $pageTheme]);
?>
<?php $bgLayers = bg_layers_resolve(bg_layers_char_raw($c), 'char'); echo bg_layers_html($bgLayers, 'cbg'); ?>
<div class="crumb crumb-nav"><a href="<?= h(url('')) ?>">‹ 全部角色</a>
<?php if ($prevC): ?><span class="cn-arrows">
  <a class="cn-prev" id="cnPrev" href="<?= h(url('character.php?id=' . (int)$prevC['id'])) ?>" aria-label="上一位" title="上一位：<?= h($prevC['name']) ?>（鍵盤 ←）"><span class="cn-ar">‹</span></a>
  <a class="cn-next" id="cnNext" href="<?= h(url('character.php?id=' . (int)$nextC['id'])) ?>" aria-label="下一位" title="下一位：<?= h($nextC['name']) ?>（鍵盤 →）"><span class="cn-ar">›</span></a>
</span><?php endif; ?></div>
<section class="profile">
  <div class="portrait<?= !empty($c['p_nsfw']) ? ' nsfw' : '' ?>">
    <?php if ($c['p_file']): ?>
      <a href="<?= h(asset($c['p_file'])) ?>" data-lb="<?= h(json_encode(['full' => asset($c['p_file']), 'title' => $c['name'], 'kind' => '立繪', 'source' => '', 'chars' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"><img src="<?= h(asset($c['p_file'])) ?>" alt="<?= h($c['name']) ?>"></a>
    <?php else: ?><span class="ph big"><?= h(mb_substr($c['name'], 0, 1)) ?></span><?php endif; ?>
    <?php if (is_admin()): ?><div class="pbtns"><button type="button" class="pchange" id="pchange" title="從這位角色的圖片中挑一張當立繪，或上傳新的"><?= icon('pen', 15) ?> 立繪</button><button type="button" class="pchange" id="bgchange" title="挑一張圖片當這一頁的背景"><?= icon('images', 15) ?> 背景</button><button type="button" class="pchange" id="stkchange" title="把圖片當小貼紙放在這一頁任何地方"><?= icon('sparkle', 15) ?> 貼紙</button><button type="button" class="pchange" id="thchange" data-v="<?= h($pageTheme) ?>" title="這一頁的亮暗：跟隨全站／固定淺色／固定深色（各自套用總覽 › 個人化裡那個模式的設定）"><?= icon('half', 15) ?></button></div><?php endif; ?>
  </div>
  <div class="info">
    <h1><?= h($c['name']) ?></h1>
    <?php if ($c['name_sub'] !== ''): ?><p class="sub"><?= h($c['name_sub']) ?></p><?php endif; ?>
    <?php $ageTxt = trim((string)$c['age']); if ($c['pl'] || $ageTxt !== ''): ?><p class="pls"><?php if ($c['pl']): ?><span class="dim">PL</span> <?php foreach ($c['pl'] as $p): ?><a class="pl" href="<?= h(url('?pl=' . (int)$p['id'])) ?>"><?= h($p['name']) ?></a><?php endforeach; ?><?php endif; ?><?php if ($ageTxt !== ''): ?><?= $c['pl'] ? ' <span class="dim">・</span> ' : '' ?><span class="cage"><?= h($ageTxt) ?></span><?php endif; ?></p><?php endif; ?>
    <?php if ($tl): ?>
    <div class="ctl">
      <div class="ctl-h"><span class="dim">時間軸</span> <a class="dim relink" href="<?= h(url('timeline.php?c=' . $id)) ?>">完整 ›</a></div>
      <ol class="ctl-l">
      <?php foreach ($tl as $e):
          $span = ($e['to'] - $e['from'] > 40 * 86400) ? date('Y-m', $e['from']) . ' ～ ' . date('Y-m', $e['to']) : date('Y-m-d', $e['from']); ?>
        <li><a href="<?= h(url('scenario.php?id=' . (int)$e['id'])) ?>"><time class="dim"><?php if (!empty($e['undated'])): ?>未註明日期<?php else: ?><?= $e['approx'] ? '約 ' : '' ?><?= h($span) ?><?php endif; ?></time><b><?= h($e['name']) ?></b><?php if ((int)$e['n'] > 0): ?><span class="dim"><?= (int)$e['n'] ?> 筆</span><?php endif; ?></a></li>
      <?php endforeach; ?>
      </ol>
    </div>
    <?php elseif ($scList): ?><p class="pls"><span class="dim">劇本／活動</span> <?php foreach ($scList as $x): ?><a class="sc-tag" href="<?= h(url('scenario.php?id=' . (int)$x['id'])) ?>"># <?= h($x['name']) ?></a><?php endforeach; ?></p><?php endif; ?>
    <div class="actions cacts">
      <?php if ($hasSheet): ?><a class="btn primary csheet" href="<?= h($c['sheet_url']) ?>" target="_blank" rel="noopener noreferrer" title="開啟角色卡（新分頁）" aria-label="開啟角色卡"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h5"/></svg><span class="ext">↗</span></a><?php endif; ?>
      <span class="ibar" role="group" aria-label="更多">
        <a class="ib" href="<?= h(url('gallery.php?c=' . $id)) ?>" title="在圖庫中檢視" aria-label="在圖庫中檢視"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/></svg></a>
        <?php if (is_admin()): ?>
        <a class="ib" href="<?= h(url('admin/images.php?c=' . $id . '&kind=')) ?>" title="後台圖片" aria-label="後台圖片"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="7" width="14" height="14" rx="2"/><path d="M3 17V5a2 2 0 0 1 2-2h12"/><path d="M21 17l-4-4-6 6"/></svg></a>
        <button type="button" class="ib" data-qe="<?= $id ?>" title="快速編輯" aria-label="快速編輯"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></svg></button>
        <a class="ib" href="<?= h(url('admin/character.php?id=' . $id)) ?>" title="完整編輯頁" aria-label="完整編輯頁"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/></svg></a>
        <?php endif; ?>
      </span>
    </div>
    <?= link_chips_html(links_for('c', $id), is_admin() ? url('links.php?c=' . $id . '&back=' . rawurlencode($_SERVER['REQUEST_URI'])) : '', false) ?>
    <?php if (trim((string)$c['note']) !== ''): ?><div class="note"><?= nl2br(h($c['note'])) ?></div><?php endif; ?>
  </div>
</section>

<?php if (is_admin()): ?>
<details class="qup-wrap">
  <summary>＋ 上傳圖片到這位角色</summary>
  <section class="panel" id="charUpload" data-char="<?= $id ?>"></section>
</details>
<?php endif; ?>

<?php if (!$imgs): ?>
  <p class="empty">這位角色還沒有標記任何圖片。</p>
<?php else: foreach (KINDS as $k => $label): if (empty($groups[$k])) continue; ?>
  <details class="kgroup" data-k="<?= h($k) ?>" open>
    <summary><h2><?= h($label) ?> <small><?= count($groups[$k]) ?></small></h2></summary>
    <?php if ($k === 'portrait' && $pVers):
        $noVer = count(array_filter($groups[$k], function ($im) { return (string)($im['variant'] ?? '') === ''; })); ?>
    <div class="vertabs" data-vertabs data-default="<?= h($pVerDefault) ?>">
      <?php
        // 每個版本的按鈕放該版本第一張的縮圖；有名稱才加文字（@1、@2 這種是沒有名稱的版本）
        $vThumb = [];
        foreach ($groups[$k] as $im) { $vv = (string)($im['variant'] ?? ''); if (!isset($vThumb[$vv])) $vThumb[$vv] = img_url($im); }
        $vBtns = $pVers; if ($noVer) $vBtns[] = '';
        foreach ($vBtns as $v): $named = $v !== '' && !preg_match('/^@\d+$/', $v); ?>
        <button type="button" class="vtab<?= $named ? '' : ' noname' ?>" data-v="<?= h($v) ?>"<?= $named ? '' : ' aria-label="切換版本"' ?>><img src="<?= h($vThumb[$v]) ?>" alt="" loading="lazy"><?= $named ? '<span>' . h($v) . '</span>' : '' ?></button>
      <?php endforeach; ?>
      <button type="button" class="vtab" data-v="*">全部</button>
    </div>
    <?php endif; ?>
    <div class="masonry">
      <?php foreach ($groups[$k] as $im) echo tile_html($im); ?>
    </div>
  </details>
<?php endforeach; endif; ?>

<?php if ($bgms): ?>
  <details class="kgroup" data-k="x_bgm" open><summary><h2>BGM <small><?= count($bgms) ?></small> <button type="button" class="btn sm" data-bgm-all="play"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg> 全部播放</button></h2></summary>
  <div class="bgm-list" data-bgm-list><?php foreach ($bgms as $bb) echo bgm_row_html($bb, is_admin()); ?></div>
  </details>
<?php endif; ?>
<?php if ($videos): ?>
  <details class="kgroup" data-k="x_video" open><summary><h2>影片 <small><?= count($videos) ?></small><?php if (is_admin()): ?> <a class="small-link" href="<?= h(url('admin/video.php?c=' . $id)) ?>">＋ 新增影片</a><?php endif; ?></h2></summary>
  <div class="vgrid"><?php foreach ($videos as $vv) echo video_card_html($vv, is_admin()); ?></div>
  </details>
<?php endif; ?>

<?php if ($stories || is_admin()): ?>
  <details class="kgroup" data-k="x_story" open><summary><h2>故事 <small><?= count($stories) ?></small><?php if (is_admin()): ?> <a class="small-link" href="<?= h(url('admin/story.php?c=' . $id)) ?>">＋ 新增故事</a><?php endif; ?></h2></summary>
  <?php if (!$stories): ?>
    <p class="empty">這位角色還沒有故事。</p>
  <?php else: ?>
  <div class="stories">
    <?php foreach ($stories as $st):
        $href = story_href($st);
        $ext = ($href === $st['url']);
    ?>
    <article class="story">
      <h3><a href="<?= h($href) ?>"<?= $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= h($st['title']) ?><?= $ext ? ' ↗' : '' ?></a></h3>
      <div class="smeta"><span class="dim"><?= h(story_date($st)) ?></span>
        <?php foreach ($st['chars'] as $ch): if ((int)$ch['id'] === $id) continue; ?><a class="pl" href="<?= h(url('character.php?id=' . (int)$ch['id'])) ?>"><?= h($ch['name']) ?></a><?php endforeach; ?>
      </div>
      <?php if (trim((string)$st['summary']) !== ''): ?><p class="sum"><?= h(mb_strimwidth(trim($st['summary']), 0, 160, '…', 'UTF-8')) ?></p><?php endif; ?>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  </details>
<?php endif; ?>
<?php if (is_admin()):
    $pimgs = [];
    foreach (array_keys(KINDS) as $k) foreach (isset($groups[$k]) ? $groups[$k] : [] as $im) $pimgs[] = ['id' => (int)$im['id'], 'thumb' => img_url($im), 'full' => img_url($im, false), 'title' => $im['title'], 'kind' => KINDS[$k], 'nsfw' => (int)$im['nsfw']];
    // 沒標角色的圖片是大家共用的：每位角色的背景、貼紙選單「共用」頁籤都看得到（背景選單「背景」排前面，貼紙選單「元件」排前面，其他類型接在後面）
    // 標了角色的只出現在那些角色這裡（已經在 $pimgs 裡）
    $sharedAll = [];
    foreach (db()->query('SELECT i.* FROM images i WHERE NOT EXISTS (SELECT 1 FROM image_characters ic WHERE ic.image_id = i.id) ORDER BY i.id DESC LIMIT 800') as $im)
        $sharedAll[] = ['id' => (int)$im['id'], 'thumb' => img_url($im), 'full' => img_url($im, false), 'title' => $im['title'], 'kind' => KINDS[$im['kind']] ?? '', 'k' => $im['kind'], 'nsfw' => (int)$im['nsfw']];
    $shared = function ($first) use ($sharedAll) {
        $rank = array_flip(array_keys(KINDS)); $rank[$first] = -1;
        $out = $sharedAll;
        usort($out, function ($a, $b) use ($rank) { return [$rank[$a['k']] ?? 99, -$a['id']] <=> [$rank[$b['k']] ?? 99, -$b['id']]; });
        return array_map(function ($x) { unset($x['k']); return $x; }, $out);
    };
    $els = $shared('element'); $bgs = $shared('bg');
    echo '<script>window.CHAR_PORTRAIT=' . json_encode(['char' => $id, 'name' => $c['name'], 'current' => (int)$c['portrait_id'], 'bg' => (int)($c['bg_id'] ?? 0), 'bgfit' => (($c['bg_fit'] ?? '') === 'contain' ? 'contain' : 'cover'), 'bgop' => (int)($c['bg_op'] ?? 20), 'bgx' => (float)($c['bg_x'] ?? 50), 'bgy' => (float)($c['bg_y'] ?? 50), 'bgz' => (int)($c['bg_zoom'] ?? 100), 'bgpm' => (int)($c['bg_pm'] ?? 0), 'bgbl' => (int)setting('char_bgblur_' . $id, '0'), 'bgLayers' => bg_layers_js($bgLayers), 'kinds' => KINDS, 'imgs' => $pimgs, 'els' => $els, 'bgs' => $bgs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
endif; ?>
<?php if ($coChars): ?>
<details class="relbox">
  <summary>關係 <small><?= count($coChars) ?></small></summary>
  <p class="pls"><span class="dim">常一起出現</span> <?php foreach ($coChars as $x): ?><a class="pl co" href="<?= h(url('character.php?id=' . (int)$x['id'])) ?>" title="一起出現 <?= (int)$x['n'] ?> 次"><?= h($x['name']) ?><i><?= (int)$x['n'] ?></i></a><?php endforeach; ?>
    <a class="dim relink" href="<?= h(url('relations.php?c=' . $id)) ?>"><?= icon('sparkle', 14) ?> 關係圖</a></p>
</details>
<?php endif; ?>
<?php if ($prevC): ?>
<script>
// 上一位／下一位：優先照首頁「現在看到的順序」（排序、搜尋、PL 篩選都算），沒有記錄或這位不在裡面就用預設順序
(function () {
  var list = []; try { list = JSON.parse(localStorage.getItem('wallOrder') || '[]') || []; } catch (e) {}
  var me = <?= (int)$id ?>, i = -1;
  for (var k = 0; k < list.length; k++) if (list[k].id === me) { i = k; break; }
  var p = document.getElementById('cnPrev'), n = document.getElementById('cnNext');
  if (i < 0 || list.length < 2 || !p || !n) return;
  var a = list[(i - 1 + list.length) % list.length], b = list[(i + 1) % list.length];
  function set(el, c, w) { el.href = 'character.php?id=' + c.id; el.title = w + (c.name ? '：' + c.name : '') + '（鍵盤 ' + (w === '上一位' ? '←' : '→') + '）'; }
  var base = p.getAttribute('href').replace(/character\.php.*$/, '');
  set(p, a, '上一位'); set(n, b, '下一位');
  p.href = base + 'character.php?id=' + a.id; n.href = base + 'character.php?id=' + b.id;
})();
// 鍵盤左右鍵換角色（在輸入框、或大圖開著的時候不動作）
document.addEventListener('keydown', function (e) {
  if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
  if (/^(INPUT|TEXTAREA|SELECT)$/.test((e.target && e.target.tagName) || '') || (e.target && e.target.isContentEditable)) return;
  if (document.querySelector('.lb:not([hidden])')) return;
  var a = document.getElementById(e.key === 'ArrowLeft' ? 'cnPrev' : e.key === 'ArrowRight' ? 'cnNext' : '');
  if (a) location.href = a.href;
});
</script>
<?php endif; ?>
<?php $stks = char_stickers($id); if ($stks || is_admin()): ?>
<div class="stk-layer" id="stkLayer"><?php foreach ($stks as $sk): ?><img class="stk<?= $sk['nsfw'] ? ' nsfw' : '' ?><?= $sk['movable'] ? ' stk-move' : '' ?>" data-mv="<?= (int)$sk['movable'] ?>" src="<?= h(img_url($sk, false)) ?>" alt="" loading="lazy" data-img="<?= (int)$sk['image_id'] ?>" data-x="<?= h((string)(float)$sk['x']) ?>" data-y="<?= (int)$sk['y'] ?>" data-w="<?= (int)$sk['w'] ?>" data-rot="<?= (int)$sk['rot'] ?>" style="left:<?= (float)$sk['x'] ?>%;top:<?= (int)$sk['y'] ?>px;width:<?= (int)$sk['w'] ?>px;transform:translate(-50%,-50%) rotate(<?= (int)$sk['rot'] ?>deg)"><?php endforeach; ?></div>
<?php endif; ?>
<?php page_foot(); ?>
