/* 圖片編輯器連動：開啟編輯器、傳圖片進去，編輯完收回來另存成新圖片（postMessage）
 * 提供 window.TrpgEditor.open(info, say)：info = {id, src, name}；say(文字, 連結?) 用來顯示進度 */
(function () {
  'use strict';
  if (!window.APP || !APP.admin) return;
  var win = null, cur = null, say = null;
  var KEY = 'trpg_editor_ref';
  function edOriginOf() { try { return new URL(/^https?:\/\//i.test(APP.editor) ? APP.editor : APP.base + String(APP.editor).replace(/^\/+/, ''), location.href).origin; } catch (e) { return ''; } }
  // 換頁後原本的說明位置不見了：改用右下角的小提示
  function toast(t, href) {
    var n = document.getElementById('edToast');
    if (!n) { n = document.createElement('div'); n.id = 'edToast'; n.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:200;background:#222;color:#fff;padding:10px 14px;border-radius:8px;font-size:.9rem;max-width:320px'; document.body.appendChild(n); }
    n.textContent = t;
    if (href) { var a = document.createElement('a'); a.href = href; a.textContent = ' 看新圖片'; a.style.color = '#a9d3c4'; n.appendChild(a); }
    clearTimeout(n._t); n._t = setTimeout(function () { n.remove(); }, 8000);
  }
  function out(t, href) { (say || toast)(t, href); }

  function open(info, sayFn) {
    var u;
    cur = info; say = sayFn || null;
    try { localStorage.setItem(KEY, String(info.id)); } catch (e) {}
    try { u = new URL(/^https?:\/\//i.test(APP.editor) ? APP.editor : APP.base + String(APP.editor).replace(/^\/+/, ''), location.href); }
    catch (e) { return out('編輯器網址不正確'); }
    /* 從外殼（player.php）開啟編輯器：編輯器的「開啟者」就是外殼，網站整頁重新整理後它仍然存在，才送得回來。
       （若由 iframe 裡的頁面直接開啟，網站一重新整理，編輯器就再也找不到網站。） */
    try { win = (window.parent !== window ? window.parent : window).open(u.href, 'trpg-editor'); } catch (x) { win = window.open(u.href, 'trpg-editor'); }
    if (!win) return out('瀏覽器擋住了新視窗，請允許本站開啟彈出視窗。');
    out('等待編輯器載入…');
  }
  window.TrpgEditor = { open: open, toast: toast };

  // 不綁定特定頁面：換了頁、重新整理後，編輯器再送回來也收得到（原圖編號記在瀏覽器裡）
  window.addEventListener('message', function (e) {
    var d = e.data;
    if (!d || typeof d !== 'object') return;
    // 整個網站重新整理後，編輯器找不到原本的頁面，會改把圖片送到外殼（player.php），由外殼轉進來
    var viaShell = d.relay === 1 && window.parent !== window && e.source === window.parent && e.origin === location.origin;
    var eo = viaShell ? d.eo : e.origin;
    if (eo !== edOriginOf()) return;
    function reply(m) { try { if (viaShell) window.parent.postMessage({ type: 'trpg-reply', msg: m }, location.origin); else e.source.postMessage(m, e.origin); } catch (x) {} }
    if (d.type === 'trpg-editor-ready') {
      if (!cur || (!viaShell && (!win || e.source !== win))) return;
      out('正在把圖片傳給編輯器…');
      fetch(cur.src, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('讀取圖片失敗'); return r.blob(); })
        .then(function (b) { reply({ type: 'trpg-load', blob: b, name: cur.name }); out('已傳給編輯器：編輯完按「輸出」→「送回網站」。'); })
        .catch(function (err) { out((err.message || '讀取圖片失敗') + '（外部連結的圖片可能不允許跨網站讀取，需先下載到本機）'); });
    } else if (d.type === 'trpg-result' && d.blob instanceof Blob) {
      var from = cur ? cur.id : '';
      try { from = from || localStorage.getItem(KEY) || ''; } catch (x) {}
      if (!from) return out('找不到原圖編號，請從圖片重新開啟編輯器');
      out('正在存到網站…');
      var fd = new FormData();
      fd.append('do', 'editor_save'); fd.append('from', from); fd.append('csrf', APP.csrf);
      fd.append('file', d.blob, d.name || 'edited.png');
      fetch(APP.base + 'admin/api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j.ok) { out(j.msg || '存回失敗'); reply({ type: 'trpg-saved', msg: '存回失敗：' + (j.msg || '') }); return; }
          out('已另存為新圖片 #' + j.id + '。', j.url);
          reply({ type: 'trpg-saved', msg: '已存到網站（新圖片 #' + j.id + '）。' });
        }).catch(function () { out('存回失敗（網路或伺服器錯誤）'); });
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
