<?php
// 全站外殼：把網站放進一個全螢幕 iframe，浮動播放器放在外面，所以站內換頁時音樂不會中斷。
// 直接開網站任何一頁時，那一頁的 <head> 會自動轉到這裡（見 inc/boot.php）。
require_once __DIR__ . '/inc/boot.php';

$base = base_url();
$u = (string)($_GET['u'] ?? '');
// 只接受本站內的相對路徑，避免被拿來開外部網址
if ($u === '' || $u[0] !== '/' || strpos($u, '//') === 0 || strpos($u, '\\') !== false || stripos($u, 'player.php') !== false || strpos($u, $base) !== 0) $u = $base;
header('Cache-Control: no-store');
?><!doctype html>
<html lang="zh-Hant"<?= html_root_attrs() ?>><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(SITE_TITLE) ?></title>
<?= favicon_tags() ?>
<script>(function(){try{var t=localStorage.getItem("theme");if(t!=="dark"&&t!=="light")t=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t)}catch(e){}})();</script>
<?= pers_script() ?>
<link rel="stylesheet" href="<?= h(url('assets/css/style.css')) ?>?v=<?= asset_v('assets/css/style.css') ?>">
</head>
<body class="shell">
<iframe id="view" src="<?= h($u) ?>" title="網站內容" allow="fullscreen; clipboard-read; clipboard-write"></iframe>

<div id="bgm" class="bgm-dock" hidden>
  <div class="bgm-panel" id="bgmPanel" hidden>
    <div class="bgm-video"><div id="bgmYt"></div></div>
    <div class="bgm-opts">
      <button type="button" class="bgm-ib" id="bgmShuffle" title="隨機播放" aria-pressed="false"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/></svg></button>
      <button type="button" class="bgm-ib" id="bgmRepeat" title="重複：整個佇列" aria-pressed="false"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3"/></svg></button>
      <input type="range" id="bgmVol" min="0" max="100" value="70" title="音量" aria-label="音量">
      <button type="button" class="bgm-ib" id="bgmClear" title="清空佇列"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg></button>
    </div>
    <ol class="bgm-queue" id="bgmQueue"></ol>
  </div>
  <div class="bgm-bar2">
    <span class="bgm-grip" id="bgmGrip" title="按住拖曳可以移動播放器（雙擊回到右下角）" aria-hidden="true">⠿</span>
    <button type="button" class="bgm-ib" id="bgmPrev" title="上一首" aria-label="上一首"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M6 5h2v14H6zM20 5v14L9 12z"/></svg></button>
    <button type="button" class="bgm-ib big" id="bgmPlay" title="播放／暫停" aria-label="播放／暫停"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></button>
    <button type="button" class="bgm-ib" id="bgmNext" title="下一首" aria-label="下一首"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M16 5h2v14h-2zM4 5v14l11-7z"/></svg></button>
    <button type="button" class="bgm-ib" id="bgmStop" title="播完這首就停止" aria-pressed="false" aria-label="播完這首就停止"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M5 6h9v12H5zM18 5h2v14h-2z"/></svg></button>
    <span class="bgm-now" id="bgmNow">—</span>
    <button type="button" class="bgm-ib" id="bgmToggle" title="展開／收合" aria-expanded="false" aria-label="展開或收合播放器"><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg></button>
  </div>
</div>
<script src="<?= h(url('assets/js/player.js')) ?>?v=<?= asset_v('assets/js/player.js') ?>"></script>
</body></html>
