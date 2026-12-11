<?php
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/images.php';

$chars = db()->query(
    'SELECT c.*, p.file AS p_file, p.thumb AS p_thumb, p.nsfw AS p_nsfw,
            (SELECT COUNT(*) FROM image_characters ic JOIN images ii ON ii.id = ic.image_id WHERE ic.character_id = c.id AND ' . nsfw_cond('ii') . ') AS img_count,
            (SELECT UNIX_TIMESTAMP(MAX(i2.created_at)) FROM image_characters ic2 JOIN images i2 ON i2.id = ic2.image_id WHERE ic2.character_id = c.id AND ' . nsfw_cond('i2') . ') AS last_img
     FROM characters c LEFT JOIN images p ON p.id = c.portrait_id
     WHERE c.is_other = 0
     ORDER BY c.sort_order, c.id'
)->fetchAll();
attach_players($chars);
foreach ($chars as $k => $c) {
    $chars[$k]['_ord'] = $k;
}
$players = all_players();
$noPl = 0;
$noPic = 0;
foreach ($chars as $c) { if (!$c['pl']) $noPl++; if (!$c['p_file']) $noPic++; }
$admin = is_admin();

page_head('', ['active' => 'home']);
?>
<div class="head-row">
  <h1>角色 <small><?= count($chars) ?> 位</small></h1>
  <div class="actions">
    <?php if ($chars): ?>
    <span class="viewsw" id="viewsw" role="group" aria-label="顯示方式">
      <button type="button" data-view="" title="大卡片" class="on">▦</button><button type="button" data-view="small" title="小圖示">▪▪</button><button type="button" data-view="list" title="一行一位">☰</button>
    </span>
    <?php endif; ?>
    <?php if ($admin): ?><button type="button" class="btn primary" data-qe-new>＋ 新增角色</button><?php endif; ?>
  </div>
</div>

<?php if ($chars): ?>
<div class="filters fbar">
  <input id="q" class="search fq" type="search" placeholder="搜尋角色或 PL…" autocomplete="off">
  <select id="sortSel" class="sortsel" aria-label="排序方式" title="排序方式">
      <option value="">自訂順序</option>
      <option value="imgs">圖片數：多→少</option>
      <option value="recent">最近有新圖</option>
      <option value="newest">最新加入</option>
      <option value="age">年齡：小→大</option>
      <option value="agedesc">年齡：大→小</option>
      <option value="name">名稱</option>
      <option value="pl">PL</option>
    </select>
</div>
<?php endif; ?>
<?php if ($players || $noPic): ?>
<div class="plbar" id="plbar">
  <?php if ($players): ?>
  <span class="dim">PL</span>
  <button type="button" class="chip on" data-pl="">全部</button>
  <?php foreach ($players as $p): ?><button type="button" class="chip" data-pl="<?= (int)$p['id'] ?>"><?= h($p['name']) ?> <i><?= (int)$p['n'] ?></i></button><?php endforeach; ?>
  <?php if ($noPl): ?><button type="button" class="chip" data-pl="none">未設定 <i><?= (int)$noPl ?></i></button><?php endif; ?>
  <?php endif; ?>
  <?php if ($noPic): ?><span class="dim" style="margin-left:10px">立繪</span><button type="button" class="chip" data-nopic="1">沒有立繪 <i><?= (int)$noPic ?></i></button><?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$chars): ?>
  <p class="empty">還沒有任何角色。<?php if ($admin): ?><a href="<?= h(url('admin/import.php')) ?>">一次貼上多位角色</a>，或按上方「新增角色」。<?php else: ?>請先<a href="<?= h(url('login.php')) ?>">登入後台</a>新增。<?php endif; ?></p>
<?php else: ?>
<div class="cards" id="cards">
<?php foreach ($chars as $c):
    $pic = $c['p_file'] ? asset($c['p_thumb'] !== '' && $c['p_thumb'] !== null ? $c['p_thumb'] : $c['p_file']) : '';
    $hasSheet = preg_match('#^https?://#i', $c['sheet_url']);
    $plIds = implode(',', array_map(function ($x) { return $x['id']; }, $c['pl']));
?>
  <article class="card" data-q="<?= h(mb_strtolower($c['name'] . ' ' . $c['name_sub'] . ' ' . implode(' ', pl_names($c['pl'])))) ?>" data-pl="<?= h($plIds) ?>" data-nopic="<?= $pic ? 0 : 1 ?>" data-ord="<?= (int)$c['_ord'] ?>" data-id="<?= (int)$c['id'] ?>" data-imgs="<?= (int)$c['img_count'] ?>" data-last="<?= (int)$c['last_img'] ?>" data-age="<?= preg_match('/\d{1,4}/', (string)$c['age'], $am) ? (int)$am[0] : '' ?>" data-name="<?= h(mb_strtolower($c['name'])) ?>" data-plname="<?= h(mb_strtolower(pl_first($c['pl']))) ?>">
    <a class="card-main" href="<?= h(url('character.php?id=' . (int)$c['id'])) ?>" title="<?= h($c['name'] . ($c['pl'] ? '（PL：' . pl_first($c['pl']) . '）' : '')) ?>">
      <div class="pic<?= !empty($c['p_nsfw']) ? ' nsfw' : '' ?>"><?php if ($pic): ?><img src="<?= h($pic) ?>" alt="<?= h($c['name']) ?>" loading="lazy"><?php else: ?><span class="ph"><?= h(mb_substr($c['name'], 0, 1)) ?></span><?php endif; ?></div>
      <div class="meta">
        <strong><?= h($c['name']) ?></strong>
        <?php if ($c['name_sub'] !== ''): ?><em><?= h($c['name_sub']) ?></em><?php endif; ?>
        <?php if ($c['pl']): ?><span class="pls"><?php foreach ($c['pl'] as $p): ?><span class="pl"><?= h($p['name']) ?></span><?php endforeach; ?></span><?php endif; ?>
        <span class="cnt"><?= (int)$c['img_count'] ?> 張圖</span>
        <?php $nt = trim(preg_replace('/\s+/u', ' ', (string)$c['note'])); if ($nt !== ''): ?><span class="nt"><?= h(mb_strlen($nt) > 60 ? mb_substr($nt, 0, 60) . '…' : $nt) ?></span><?php endif; ?>
      </div>
    </a>
    <?php if ($hasSheet): ?><a class="card-sheet" href="<?= h($c['sheet_url']) ?>" target="_blank" rel="noopener noreferrer">角色卡 ↗</a><?php endif; ?>
    <?php if ($admin): ?><button type="button" class="qe" data-qe="<?= (int)$c['id'] ?>" title="快速編輯">✎</button><?php endif; ?>
  </article>
<?php endforeach; ?>
</div>
<p class="empty" id="noHit" hidden>沒有符合的角色。</p>
<?php endif; ?>
<p class="egg"><a href="<?= h(url('relations.php')) ?>" title="角色關係圖"><?= icon('sparkle', 14) ?></a></p>
<?php page_foot(); ?>
