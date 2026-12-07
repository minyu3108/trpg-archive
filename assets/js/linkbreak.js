/* 整批匯入：輸入框只留連結，一個連結一行。
 * - 貼上：只取出裡面的連結，每個一行，貼完自動換到下一行
 * - 手打：連結後面打空格或逗號，就自動換行
 * - 離開輸入框／送出時：把其他文字去掉，只留連結 */
(function () {
  var URL_G = /https?:\/\/(?:(?!https?:\/\/)[^\s"'<>,，、;；])+/gi;
  function links(t) { return (t || '').match(URL_G) || []; }

  function init(ta) {
    ta.addEventListener('paste', function (e) {
      var cd = e.clipboardData || window.clipboardData;
      if (!cd) return;
      var us = links(cd.getData('text'));
      if (!us.length) { e.preventDefault(); return; }   // 貼的不是連結：不收
      e.preventDefault();
      var v = ta.value, s = ta.selectionStart, en = ta.selectionEnd;
      var pre = v.slice(0, s), post = v.slice(en);
      pre = pre.replace(/[ \t,，、;；]+$/, '');
      if (pre !== '' && !/\n$/.test(pre)) pre += '\n';
      var add = us.join('\n') + '\n';
      post = post.replace(/^[ \t,，、;；]+/, '');
      ta.value = pre + add + post;
      ta.selectionStart = ta.selectionEnd = (pre + add).length;
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    });
    // 手打：連結後面打了空格或逗號，就換行
    ta.addEventListener('input', function (e) {
      var d = e.data;
      if (e.inputType !== 'insertText' || !d || !/^[ 　,，、;；]$/.test(d)) return;
      var p = ta.selectionStart, v = ta.value;
      if (v.charAt(p - 1) !== d) return;
      var ls = v.lastIndexOf('\n', p - 2) + 1;
      var line = v.slice(ls, p - 1);
      if (!/https?:\/\/\S+$/i.test(line)) return;
      ta.value = v.slice(0, p - 1) + '\n' + v.slice(p);
      ta.selectionStart = ta.selectionEnd = p;
    });
    function clean() {
      var us = links(ta.value);
      var f = us.join('\n');
      if (f !== '') f += '\n';
      if (f !== ta.value.replace(/\r\n?/g, '\n')) ta.value = f;
    }
    ta.addEventListener('blur', clean);
    if (ta.form) ta.form.addEventListener('submit', clean);
    clean();
  }
  document.querySelectorAll('textarea[data-linkbreak]').forEach(init);
})();
