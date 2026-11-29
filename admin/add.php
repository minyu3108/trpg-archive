<?php
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';
require_admin();

page_head('新增圖片', ['admin' => true, 'active' => 'add']);
?>
<h1>新增圖片</h1>
<p class="dim">平板上直接選圖上傳就好，不用先填標籤；之後到電腦在「圖片」頁用「未標記角色」篩選再整理。</p>

<div class="panel" id="uploader">
  <div class="addrow">
  <div class="drop" id="drop">
    <button type="button" class="btn primary big" id="pickFiles">選擇圖片上傳</button>
    <input type="file" id="files" accept="image/*" multiple hidden>
    <p class="dim">也可以把圖片拖到這裡。支援 JPG、PNG、GIF、WebP，一次可選很多張，會同時上傳 3 張。</p>
  </div>
  <div class="urlbox">
    <div class="lbl">用圖片網址新增</div>
    <textarea id="urls" rows="4" placeholder="貼上圖片網址，一行一個&#10;https://…"></textarea>
    <label class="check"><input type="checkbox" id="dl" checked> 下載到本機（建議；Discord 等網站的圖片連結過一陣子會失效）</label>
    <button type="button" class="btn" id="addUrls">加入網址</button>
  </div>
  </div>

  <ul class="queue" id="queue"></ul>
  <p id="upSummary" class="dim"></p>

  <details class="qup-wrap">
    <summary>上傳時順便貼標籤（選填）</summary>
    <div class="field"><span class="lbl">這批圖片的類型</span>
      <select id="upKind"><?php foreach (KINDS as $k => $label): ?><option value="<?= h($k) ?>" <?= $k === 'art' ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select>
    </div>
    <div class="field"><span class="lbl">自動貼上的角色</span><div class="picker" id="upPicker"></div></div>
    <label class="check"><input type="checkbox" id="upDetect" checked> 自動辨識角色：網址或檔名裡出現已建立的角色名稱（或別名，至少 2 個字）時，自動貼上該角色標籤</label>
    <div class="field"><span class="lbl">關聯劇本／活動（多個用頓號分隔；沒有的會自動建立）</span><input id="upSc" list="scList" placeholder="例如：雨夜之後" maxlength="200" autocomplete="off"></div>
    <div class="field"><span class="lbl">作者（整批相同）</span><input id="upAu" list="aList" placeholder="繪師或創作者名稱" maxlength="100" autocomplete="off"></div>
    <label class="check"><input type="checkbox" id="upNsfw"> 這批圖片是 NSFW（縮圖會模糊顯示）</label>
  </details>

</div>
<?= scenario_datalist() ?>
<?= author_datalist() ?>
<?= chars_for_js() ?>
<?php page_foot(['assets/js/admin.js']); ?>
