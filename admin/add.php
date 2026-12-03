<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

page_head('新增圖片', ['admin' => true, 'active' => 'add']);
?>
<div class="head-row">
  <h1>新增圖片</h1>
  <div class="actions"><a class="btn ghost" href="<?= h(url('admin/images.php?c=none')) ?>">整理未標記的圖片 ›</a></div>
</div>

<div id="uploader">
  <div class="addgrid">
    <div class="panel addmain">
      <div class="drop" id="drop">
        <button type="button" class="btn primary big" id="pickFiles">選擇圖片</button>
        <input type="file" id="files" accept="image/*" multiple hidden>
        <p class="dim">或把圖片拖到這裡</p>
      </div>
      <div class="urlbox">
        <textarea id="urls" rows="3" placeholder="或貼上圖片網址，一行一個"></textarea>
        <div class="urlrow">
          <label class="check"><input type="checkbox" id="dl" checked> 下載到本機</label>
          <button type="button" class="btn" id="addUrls">加入網址</button>
        </div>
      </div>
    </div>

    <aside class="panel addside">
      <div class="side-h">這批圖片的標籤 <span class="dim">（選填）</span></div>
      <div class="field"><span class="lbl">類型</span>
        <select id="upKind"><?php foreach (KINDS as $k => $label): ?><option value="<?= h($k) ?>" <?= $k === 'art' ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select>
      </div>
      <div class="field"><span class="lbl">角色</span><div class="picker" id="upPicker"></div></div>
      <label class="check" title="檔名或網址裡有角色名稱（或別名）時自動標上"><input type="checkbox" id="upDetect" checked> 從檔名自動辨識角色</label>
      <div class="field"><span class="lbl">劇本／活動</span><input id="upSc" list="scList" placeholder="多個用頓號分隔" maxlength="200" autocomplete="off"></div>
      <div class="field"><span class="lbl">作者</span><input id="upAu" list="aList" maxlength="100" autocomplete="off"></div>
      <label class="check"><input type="checkbox" id="upNsfw"> NSFW</label>
    </aside>
  </div>

  <ul class="queue" id="queue"></ul>
  <p id="upSummary" class="dim"></p>
</div>
<?= scenario_datalist() ?>
<?= author_datalist() ?>
<?= chars_for_js() ?>
<?php page_foot(['assets/js/admin.js']); ?>
