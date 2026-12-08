/* 圖片編輯器連動：開啟編輯器、傳圖片進去，編輯完收回來另存成新圖片（postMessage）
 * 提供 window.TrpgEditor.open(info, say)：info = {id, src, name}；say(文字, 連結?) 用來顯示進度 */
(function () {
  'use strict';
  if (!window.APP || !APP.admin) return;
  var win = null, edOrigin = '', cur = null, say = function () {};

  function open(info, sayFn) {
    var u;
    cur = info; say = sayFn || function () {};
    try { u = new URL(/^https?:\/\//i.test(APP.editor) ? APP.editor : APP.base + String(APP.editor).replace(/^\/+/, ''), location.href); }
    catch (e) { return say('編輯器網址不正確'); }
    edOrigin = u.origin;
    win = window.open(u.href, 'trpg-editor');
    if (!win) return say('瀏覽器擋住了新視窗，請允許本站開啟彈出視窗。');
    say('等待編輯器載入…');
  }
  window.TrpgEditor = { open: open };

  window.addEventListener('message', function (e) {
    if (!win || !cur || e.source !== win || e.origin !== edOrigin) return;
    var d = e.data;
    if (!d || typeof d !== 'object') return;
    if (d.type === 'trpg-editor-ready') {
      say('正在把圖片傳給編輯器…');
      fetch(cur.src, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('讀取圖片失敗'); return r.blob(); })
        .then(function (b) { win.postMessage({ type: 'trpg-load', blob: b, name: cur.name }, edOrigin); say('已傳給編輯器：編輯完按「輸出」→「送回網站」。'); })
        .catch(function (err) { say((err.message || '讀取圖片失敗') + '（外部連結的圖片可能不允許跨網站讀取，需先下載到本機）'); });
    } else if (d.type === 'trpg-result' && d.blob instanceof Blob) {
      say('正在存到網站…');
      var fd = new FormData();
      fd.append('do', 'editor_save'); fd.append('from', cur.id); fd.append('csrf', APP.csrf);
      fd.append('file', d.blob, d.name || 'edited.png');
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j.ok) { say(j.msg || '存回失敗'); win.postMessage({ type: 'trpg-saved', msg: '存回失敗：' + (j.msg || '') }, edOrigin); return; }
          say('已另存為新圖片 #' + j.id + '。', j.url);
          win.postMessage({ type: 'trpg-saved', msg: '已存到網站（新圖片 #' + j.id + '）。' }, edOrigin);
        }).catch(function () { say('存回失敗（網路或伺服器錯誤）'); });
    }
  });

  /* 後台圖片頁上的按鈕與網址設定 */
  var btn = document.getElementById('openEditor');
  if (!btn) return;
  var st = document.getElementById('edStatus');
  function show(t, href) { st.textContent = t; if (href) { st.appendChild(document.createTextNode(' ')); var a = document.createElement('a'); a.href = href; a.textContent = '看新圖片'; st.appendChild(a); } }
  btn.onclick = function () {
    var v = document.getElementById('edUrl').value.trim();
    if (v) APP.editor = v;
    open({ id: btn.dataset.id, src: btn.dataset.src, name: btn.dataset.name }, show);
  };
  document.getElementById('edUrlSave').onclick = function () {
    var fd = new FormData(); fd.append('do', 'editor_url'); fd.append('url', document.getElementById('edUrl').value.trim()); fd.append('csrf', APP.csrf);
    fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (j) { show(j.ok ? '編輯器網址已儲存。' : (j.msg || '儲存失敗')); }).catch(function () { show('儲存失敗'); });
  };
})();
