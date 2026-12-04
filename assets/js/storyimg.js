/* 故事編輯頁的「配圖」：從跟標籤相關的圖片挑，設定整頁背景／左側／右側／插在文字中間 */
(function () {
  'use strict';
  var box = document.getElementById('simBox');
  if (!box || !window.AdminKit) return;
  var K = window.AdminKit, el = K.el;
  var list = [];
  try { list = JSON.parse(box.getAttribute('data-init') || '[]') || [];
    list.forEach(function (r) { if (r.pos === 'left') r.pos = 'top'; }); } catch (e) { list = []; }
  var hidden = box.querySelector('input[name="sim"]'), host = box.querySelector('.siml');
  var POS = [['bg', '整頁背景'], ['top', '上方'], ['right', '右側'], ['inline', '插在文字中']];
  var SIZE = [[1, '小'], [2, '中'], [3, '大']];

  function sync() {
    hidden.value = JSON.stringify(list.map(function (r) { return { image_id: r.image_id, pos: r.pos, para: r.para, size: r.size }; }));
  }
  function render() {
    host.innerHTML = '';
    if (!list.length) host.appendChild(el('div', 'dim', '還沒有配圖。'));
    var hasBg = false;
    list.forEach(function (r, i) {
      var row = el('div', 'simrow');
      var im = el('img'); im.src = r.thumb; im.alt = r.title || ''; row.appendChild(im);
      var ctl = el('div', 'simctl');
      var ps = el('select');
      POS.forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; if (r.pos === o[0]) op.selected = true; ps.appendChild(op); });
      ps.onchange = function () { r.pos = ps.value; render(); sync(); };
      ctl.appendChild(ps);
      if (r.pos === 'bg') {
        ctl.appendChild(el('span', 'dim', hasBg ? '（已有別張背景，這張不會顯示）' : '淡淡地鋪在整頁後面'));
        hasBg = true;
      } else {
        var sz = el('select');
        SIZE.forEach(function (o) { var op = el('option', '', '大小：' + o[1]); op.value = o[0]; if (+r.size === o[0]) op.selected = true; sz.appendChild(op); });
        sz.onchange = function () { r.size = +sz.value; sync(); };
        ctl.appendChild(sz);
        if (r.pos === 'inline') {
          var tag = '[圖' + (i + 1) + ']';
          ctl.appendChild(el('span', 'simtag', tag));
          var ins = el('button', 'btn sm', '插入到內文游標處'); ins.type = 'button';
          ins.addEventListener('mousedown', function (e) { e.preventDefault(); });
          ins.onclick = function () { insertTag(tag); };
          ctl.appendChild(ins);
          ctl.appendChild(el('span', 'dim', '也可以自己在內文打 ' + tag + '；沒打的話會放在文章最後'));
        } else ctl.appendChild(el('span', 'dim', '' + (r.pos === 'top' ? '文章最上面的橫幅' : '畫面右邊分出一欄，捲動時跟著走') + ''));
      }
      row.appendChild(ctl);
      var tools = el('div', 'simtools');
      var up = el('button', 'btn ghost sm', '↑'); up.type = 'button'; up.disabled = i === 0;
      up.onclick = function () { list.splice(i - 1, 0, list.splice(i, 1)[0]); render(); sync(); };
      var dn = el('button', 'btn ghost sm', '↓'); dn.type = 'button'; dn.disabled = i === list.length - 1;
      dn.onclick = function () { list.splice(i + 1, 0, list.splice(i, 1)[0]); render(); sync(); };
      var rm = el('button', 'btn ghost sm', '移除'); rm.type = 'button';
      rm.onclick = function () { list.splice(i, 1); render(); sync(); };
      tools.appendChild(up); tools.appendChild(dn); tools.appendChild(rm);
      row.appendChild(tools);
      host.appendChild(row);
    });
  }

  function insertTag(tag) {
    var area = document.querySelector('.field.rich .re-area');
    if (!area) { alert('找不到內文編輯區，請自己在內文打 ' + tag); return; }
    var sel = window.getSelection(), inside = sel && sel.rangeCount && area.contains(sel.anchorNode);
    if (!inside) {
      area.focus();
      var rg = document.createRange(); rg.selectNodeContents(area); rg.collapse(false);
      sel.removeAllRanges(); sel.addRange(rg);
    }
    document.execCommand('insertText', false, tag);
  }
  function currentChars() {
    return [].map.call(document.querySelectorAll('.picker input[name="chars[]"]'), function (i) { return i.value; }).join(',');
  }
  function openPick() {
    var modal = el('div', 'qmodal'), qb = el('div', 'qbox');
    modal.appendChild(qb);
    qb.appendChild(el('h3', '', '挑一張配圖'));
    var msg = el('div', 'dim', '載入中…'); qb.appendChild(msg);
    var all = false;
    var fr = el('div', 'fitrow');
    var b1 = el('button', 'chip on', '跟標籤相關的圖'); b1.type = 'button';
    var b2 = el('button', 'chip', '全部圖片'); b2.type = 'button';
    fr.appendChild(b1); fr.appendChild(b2); qb.appendChild(fr);
    var sc = el('div', 'pscroll'), grid = el('div', 'pgrid'); sc.appendChild(grid); qb.appendChild(sc);
    var close = el('button', 'btn ghost sm', '關閉'); close.type = 'button';
    var acts = el('div', 'actions'); acts.appendChild(close); qb.appendChild(acts);
    function shut() { if (modal.parentNode) modal.parentNode.removeChild(modal); }
    close.onclick = shut;
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) shut(); });
    function load() {
      msg.textContent = '載入中…'; grid.innerHTML = '';
      var scIn = document.querySelector('input[name="sc"]');
      K.post({ do: 'story_pick', chars: currentChars(), sc: scIn ? scIn.value : '', all: all ? 1 : 0 }).then(function (r) {
        if (!r.ok) { msg.textContent = r.msg || '讀取失敗'; return; }
        msg.textContent = r.imgs.length ? '點一張圖加進來（共 ' + r.imgs.length + ' 張' + (r.imgs.length >= 300 ? '，只列最新 300 張' : '') + '）。' :
          (all ? '還沒有任何圖片。' : '這些標籤還沒有圖片。先在上面選角色／劇本標籤，或切到「全部圖片」。');
        r.imgs.forEach(function (im) {
          var b = el('button', 'pcell' + (im.nsfw ? ' nsfw' : '')); b.type = 'button';
          var i = el('img'); i.src = im.thumb; i.alt = im.title; i.loading = 'lazy';
          b.appendChild(i); b.appendChild(el('span', '', im.kind)); b.title = im.title;
          b.onclick = function () {
            var hasBg = list.some(function (x) { return x.pos === 'bg'; });
            list.push({ image_id: im.id, pos: hasBg ? 'right' : 'bg', para: 999, size: 2, thumb: im.thumb, title: im.title });
            render(); sync(); shut();
          };
          grid.appendChild(b);
        });
      }, function () { msg.textContent = '讀取失敗'; });
    }
    b1.onclick = function () { all = false; b1.classList.add('on'); b2.classList.remove('on'); load(); };
    b2.onclick = function () { all = true; b2.classList.add('on'); b1.classList.remove('on'); load(); };
    document.body.appendChild(modal);
    load();
  }
  document.getElementById('simAdd').onclick = openPick;
  render(); sync();
})();
