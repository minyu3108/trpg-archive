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

page_head($c['name']);
?>
<?php if (!empty($c['bg_file'])):
    // 背景：依圖片長寬比算出大小，縮放和位置才能在兩個方向都正確（拖曳、滑桿共用同一套算法）
    $bgAr = 0;
    if (preg_match('#^uploads/[A-Za-z0-9_./-]+$#', $c['bg_file']) && ($sz = @getimagesize(ROOT . '/' . $c['bg_file'])) && $sz[1] > 0) $bgAr = round($sz[0] / $sz[1], 4);
    $bgFit = ($c['bg_fit'] ?? '') === 'contain' ? 'contain' : 'cover';
    $bgZ = round(max(10, min(1000, (int)($c['bg_zoom'] ?? 100))) / 100, 2);
    $bgX = (float)($c['bg_x'] ?? 50); $bgY = (float)($c['bg_y'] ?? 50); $bgPm = (int)($c['bg_pm'] ?? 0);
    $mm = $bgFit === 'cover' ? 'max' : 'min';
    $bgSize = $bgAr > 0 ? $mm . '(calc(100% * ' . $bgZ . '), calc(100vh * ' . round($bgZ * $bgAr, 4) . ')) auto' : $bgFit;
    // 背景位置（和 quick.js 同一套算法）
    //   新算法（bg_pm = 2）：50＝置中，0／100＝整張圖移出畫面左上／右下，範圍跟著圖片大小和縮放變寬
    //   舊資料：bg_pm = 1 且完整顯示＝以畫面中央移動 1.6%／格；其他＝一般百分比
    if ($bgPm === 2 && $bgAr > 0) {
        $W = $mm . '(calc(100vw * ' . $bgZ . '), calc(100vh * ' . round($bgZ * $bgAr, 4) . '))';
        $H = $mm . '(calc(100vw * ' . round($bgZ / $bgAr, 4) . '), calc(100vh * ' . $bgZ . '))';
        $bgPos = 'calc(50% + ' . round(($bgX - 50) / 100, 4) . ' * (' . $W . ' + 100vw)) calc(50% + ' . round(($bgY - 50) / 100, 4) . ' * (' . $H . ' + 100vh))';
    } elseif ($bgPm === 1 && $bgFit === 'contain') {
        $bgPos = 'calc(50% + ' . round(($bgX - 50) * 1.6, 1) . 'vw) calc(50% + ' . round(($bgY - 50) * 1.6, 1) . 'vh)';
    } else {
        $bgPos = $bgX . '% ' . $bgY . '%';
    }
?><div class="cbg<?= $bgFit === 'contain' ? ' contain' : '' ?>" data-ar="<?= $bgAr ?>" style="background-image:url('<?= h(asset($c['bg_file'])) ?>');opacity:<?= round((int)($c['bg_op'] ?? 20) / 100, 2) ?>;background-size:<?= $bgSize ?>;background-position:<?= $bgPos ?>" aria-hidden="true"></div><?php endif; ?>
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
    <?php if (is_admin()): ?><div class="pbtns"><button type="button" class="pchange" id="pchange" title="從這位角色的圖片中挑一張當立繪，或上傳新的">✎ 立繪</button><button type="button" class="pchange" id="bgchange" title="挑一張圖片當這一頁的背景">🖼 背景</button><button type="button" class="pchange" id="stkchange" title="把圖片當小貼紙放在這一頁任何地方">✦ 貼紙</button></div><?php endif; ?>
  </div>
  <div class="info">
    <h1><?= h($c['name']) ?></h1>
    <?php if ($c['name_sub'] !== ''): ?><p class="sub"><?= h($c['name_sub']) ?></p><?php endif; ?>
    <?php if ($c['pl']): ?><p class="pls"><span class="dim">PL</span> <?php foreach ($c['pl'] as $p): ?><a class="pl" href="<?= h(url('?pl=' . (int)$p['id'])) ?>"><?= h($p['name']) ?></a><?php endforeach; ?></p><?php endif; ?>
    <?php if ($tl): ?>
    <div class="ctl">
      <div class="ctl-h"><span class="dim">時間軸</span> <small class="dim"><?= count($tl) ?> 個劇本／活動</small> <a class="dim relink" href="<?= h(url('timeline.php?c=' . $id)) ?>">完整時間軸 ›</a></div>
      <ol class="ctl-l">
      <?php foreach ($tl as $e):
          $span = ($e['to'] - $e['from'] > 40 * 86400) ? date('Y-m', $e['from']) . ' ～ ' . date('Y-m', $e['to']) : date('Y-m-d', $e['from']); ?>
        <li><a href="<?= h(url('scenario.php?id=' . (int)$e['id'])) ?>"><time class="dim"><?= $e['approx'] ? '約 ' : '' ?><?= h($span) ?></time><b><?= h($e['name']) ?></b><span class="dim"><?= (int)$e['n'] ?> 筆</span></a></li>
      <?php endforeach; ?>
      </ol>
    </div>
    <?php elseif ($scList): ?><p class="pls"><span class="dim">劇本／活動</span> <?php foreach ($scList as $x): ?><a class="sc-tag" href="<?= h(url('scenario.php?id=' . (int)$x['id'])) ?>"># <?= h($x['name']) ?></a><?php endforeach; ?></p><?php endif; ?>
    <div class="actions cacts">
      <?php if ($hasSheet): ?><a class="btn primary" href="<?= h($c['sheet_url']) ?>" target="_blank" rel="noopener noreferrer" title="在新分頁開啟角色卡"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h5"/></svg>角色卡<span class="ext">↗</span></a><?php endif; ?>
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
  <h2>BGM <small><?= count($bgms) ?></small> <button type="button" class="btn sm" data-bgm-all="play"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg> 全部播放</button></h2>
  <div class="bgm-list" data-bgm-list><?php foreach ($bgms as $bb) echo bgm_row_html($bb, is_admin()); ?></div>
<?php endif; ?>
<?php if ($videos): ?>
  <h2>影片 <small><?= count($videos) ?></small><?php if (is_admin()): ?> <a class="small-link" href="<?= h(url('admin/video.php?c=' . $id)) ?>">＋ 新增影片</a><?php endif; ?></h2>
  <div class="vgrid"><?php foreach ($videos as $vv) echo video_card_html($vv, is_admin()); ?></div>
<?php endif; ?>

<?php if ($stories || is_admin()): ?>
  <h2>故事 <small><?= count($stories) ?></small><?php if (is_admin()): ?> <a class="small-link" href="<?= h(url('admin/story.php?c=' . $id)) ?>">＋ 新增故事</a><?php endif; ?></h2>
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
<?php endif; ?>
<?php if (is_admin()):
    $pimgs = [];
    foreach (array_keys(KINDS) as $k) foreach (isset($groups[$k]) ? $groups[$k] : [] as $im) $pimgs[] = ['id' => (int)$im['id'], 'thumb' => img_url($im), 'full' => img_url($im, false), 'title' => $im['title'], 'kind' => KINDS[$k], 'nsfw' => (int)$im['nsfw']];
    echo '<script>window.CHAR_PORTRAIT=' . json_encode(['char' => $id, 'name' => $c['name'], 'current' => (int)$c['portrait_id'], 'bg' => (int)($c['bg_id'] ?? 0), 'bgfit' => (($c['bg_fit'] ?? '') === 'contain' ? 'contain' : 'cover'), 'bgop' => (int)($c['bg_op'] ?? 20), 'bgx' => (float)($c['bg_x'] ?? 50), 'bgy' => (float)($c['bg_y'] ?? 50), 'bgz' => (int)($c['bg_zoom'] ?? 100), 'bgpm' => (int)($c['bg_pm'] ?? 0), 'imgs' => $pimgs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
endif; ?>
<?php if ($coChars): ?>
<details class="relbox">
  <summary>關係 <small><?= count($coChars) ?></small></summary>
  <p class="pls"><span class="dim">常一起出現</span> <?php foreach ($coChars as $x): ?><a class="pl co" href="<?= h(url('character.php?id=' . (int)$x['id'])) ?>" title="一起出現 <?= (int)$x['n'] ?> 次"><?= h($x['name']) ?><i><?= (int)$x['n'] ?></i></a><?php endforeach; ?>
    <a class="dim relink" href="<?= h(url('relations.php?c=' . $id)) ?>">✦ 關係圖</a></p>
</details>
<?php endif; ?>
<?php if ($prevC): ?>
<script>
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
