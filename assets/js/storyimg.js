/* 故事編輯頁的配圖，分成三塊：
   1. 背景：一張，鋪在整頁後面（和角色頁、網站背景一樣，可以到故事頁調整明顯程度、位置、縮放、霧面）
   2. 上方／右側的配圖：可以多張、排順序
   3. 插入圖片：挑好就直接把 [圖N] 插到內文游標處
   底層仍是同一個清單（[圖N] 的 N＝清單裡的第幾張），所以移除一張時會順便把內文裡後面的編號往前補 */
(function () {
  'use strict';
  var box = document.getElementById('simBox');
  if (!box || !window.AdminKit) return;
  var K = window.AdminKit, el = K.el;
  var list = [];
  try { list = JSON.parse(box.getAttribute('data-init') || '[]') || [];
    list.forEach(function (r) { if (r.pos === 'left') r.pos = 'top'; }); } catch (e) { list = []; }
  var hidden = box.querySelector('input[name="sim"]');
  var bgHost = box.querySelector('.sim-bg'), colHost = box.querySelector('.sim-col'), inHost = box.querySelector('.sim-in');
  var SIZE = [[1, '小'], [2, '中'], [3, '大']];
  var storyUrl = box.getAttribute('data-story') || '';

  function sync() {
    hidden.value = JSON.stringify(list.map(function (r) { return { image_id: r.image_id, pos: r.pos, para: r.para, size: r.size }; }));
  }
  function area() { return document.querySelector('.field.rich .re-area'); }
  // 內文裡的 [圖N]：移除第 n 張時，它自己的標記拿掉、後面的編號減 1（純文字模式的 textarea 也處理）
  function renumber(n) {
    var a = area(), ta = document.querySelector('.field.rich textarea');
    function fix(s) { return s.replace(/\[圖(\d+)\]/g, function (m, d) { d = +d; return d === n ? '' : d > n ? '[圖' + (d - 1) + ']' : m; }); }
    if (a) {
      var w = document.createTreeWalker(a, NodeFilter.SHOW_TEXT), t, hit = false;
      while ((t = w.nextNode())) if (/\[圖\d+\]/.test(t.nodeValue)) { t.nodeValue = fix(t.nodeValue); hit = true; }
      if (hit) a.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (ta && /\[圖\d+\]/.test(ta.value)) ta.value = fix(ta.value);
  }
  function remove(i) { list.splice(i, 1); renumber(i + 1); render(); sync(); }
  function sizeSel(r) {
    var sz = el('select');
    SIZE.forEach(function (o) { var op = el('option', '', '大小：' + o[1]); op.value = o[0]; if (+r.size === o[0]) op.selected = true; sz.appendChild(op); });
    sz.onchange = function () { r.size = +sz.value; sync(); };
    return sz;
  }
  function row(r) { var w = el('div', 'simrow'), im = el('img'); im.src = r.thumb; im.alt = r.title || ''; w.appendChild(im); return w; }
  function btn(text, cls, fn, title) { var b = el('button', 'btn sm ' + (cls || ''), text); b.type = 'button'; b.onclick = fn; if (title) b.title = title; return b; }

  function render() {
    // 1. 背景：只看第一張背景；多的（舊資料）列出來讓人移除
    bgHost.innerHTML = '';
    var bgs = []; list.forEach(function (r, i) { if (r.pos === 'bg') bgs.push(i); });
    var bar = el('div', 'sim-bgrow');
    if (bgs.length) {
      var r0 = list[bgs[0]], th = el('img', 'sim-bgimg'); th.src = r0.thumb; th.alt = r0.title || ''; bar.appendChild(th);
    } else bar.appendChild(el('span', 'sim-bgimg none', '無'));
    var ctl = el('div', 'simctl');
    ctl.appendChild(btn(bgs.length ? '換一張' : '選擇背景', '', function () { openPick('bg'); }));
    if (bgs.length) {
      ctl.appendChild(btn('不用背景', 'ghost', function () { remove(bgs[0]); }));
      if (storyUrl) { var a = el('a', 'btn sm ghost', '到故事頁調整 ↗'); a.href = storyUrl + '#bgadj'; a.target = '_blank'; a.title = '在故事頁調整明顯程度、位置、縮放、霧面（剛換的背景要先儲存這頁才會出現）'; ctl.appendChild(a); }
      else ctl.appendChild(el('span', 'dim', '儲存後可以到故事頁調整明顯程度、位置、縮放、霧面'));
    }
    bar.appendChild(ctl); bgHost.appendChild(bar);
    bgs.slice(1).forEach(function (i) {
      var w = row(list[i]); w.appendChild(el('span', 'dim', '多的背景（不會顯示）'));
      w.appendChild(btn('移除', 'ghost', function () { remove(i); })); bgHost.appendChild(w);
    });

    // 2. 上方／右側
    colHost.innerHTML = '';
    var cols = []; list.forEach(function (r, i) { if (r.pos === 'top' || r.pos === 'right') cols.push(i); });
    if (!cols.length) colHost.appendChild(el('div', 'dim', '還沒有。'));
    cols.forEach(function (i, j) {
      var r = list[i], w = row(r), c = el('div', 'simctl');
      var ps = el('select');
      [['top', '上方'], ['right', '右側']].forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; if (r.pos === o[0]) op.selected = true; ps.appendChild(op); });
      ps.onchange = function () { r.pos = ps.value; render(); sync(); };
      c.appendChild(ps); c.appendChild(sizeSel(r));
      c.appendChild(el('span', 'dim', r.pos === 'top' ? '文章最上面的橫幅' : '畫面右邊分出一欄，捲動時跟著走'));
      w.appendChild(c);
      var tools = el('div', 'simtools');
      // 上下移動只和同一塊的圖交換位置，插在文字中的圖編號不會變
      var up = btn('↑', 'ghost', function () { swap(i, cols[j - 1]); }); up.disabled = j === 0;
      var dn = btn('↓', 'ghost', function () { swap(i, cols[j + 1]); }); dn.disabled = j === cols.length - 1;
      tools.appendChild(up); tools.appendChild(dn); tools.appendChild(btn('移除', 'ghost', function () { remove(i); }));
      w.appendChild(tools); colHost.appendChild(w);
    });

    // 3. 插在文字中
    inHost.innerHTML = '';
    var ins = []; list.forEach(function (r, i) { if (r.pos === 'inline') ins.push(i); });
    if (!ins.length) inHost.appendChild(el('div', 'dim', '還沒有。按上面的按鈕挑一張，會直接插到內文游標的位置。'));
    ins.forEach(function (i) {
      var r = list[i], w = row(r), c = el('div', 'simctl'), tag = '[圖' + (i + 1) + ']';
      c.appendChild(el('span', 'simtag', tag)); c.appendChild(sizeSel(r));
      var again = btn('再插一次', 'ghost', function () { insertTag(tag); }, '插到內文游標處');
      again.addEventListener('mousedown', function (e) { e.preventDefault(); });
      c.appendChild(again);
      c.appendChild(el('span', 'dim', '內文沒有 ' + tag + ' 的話會放在文章最後'));
      w.appendChild(c);
      var tools = el('div', 'simtools'); tools.appendChild(btn('移除', 'ghost', function () { remove(i); }, '連同內文裡的 ' + tag + ' 一起拿掉')); w.appendChild(tools);
      inHost.appendChild(w);
    });
  }
  function swap(a, b) { var t = list[a]; list[a] = list[b]; list[b] = t; render(); sync(); }

  // 記住內文游標的位置：按按鈕、開挑圖視窗後游標會跑掉，插入時還原回去
  var saved = null;
  document.addEventListener('selectionchange', function () {
    var a = area(), s = window.getSelection();
    if (a && s && s.rangeCount && a.contains(s.anchorNode)) saved = s.getRangeAt(0).cloneRange();
  });
  function insertTag(tag) {
    var a = area();
    if (!a) { alert('找不到內文編輯區，請自己在內文打 ' + tag); return; }
    a.focus();
    var sel = window.getSelection();
    if (saved && a.contains(saved.startContainer)) { sel.removeAllRanges(); sel.addRange(saved); }
    else if (!(sel.rangeCount && a.contains(sel.anchorNode))) { var rg = document.createRange(); rg.selectNodeContents(a); rg.collapse(false); sel.removeAllRanges(); sel.addRange(rg); }
    document.execCommand('insertText', false, tag);
  }
  function currentChars() {
    return [].map.call(document.querySelectorAll('.picker input[name="chars[]"]'), function (i) { return i.value; }).join(',');
  }
  // 挑圖視窗；mode：bg（背景）／col（上方右側）／inline（插入內文）
  function openPick(mode) {
    var modal = el('div', 'qmodal'), qb = el('div', 'qbox');
    modal.appendChild(qb);
    qb.appendChild(el('h3', '', { bg: '選擇背景', col: '加一張上方／右側的配圖', inline: '插入圖片到內文' }[mode]));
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
        msg.textContent = r.imgs.length ? '點一張圖' + (mode === 'inline' ? '就插到內文游標處' : '加進來') + '（共 ' + r.imgs.length + ' 張' + (r.imgs.length >= 300 ? '，只列最新 300 張' : '') + '）。' :
          (all ? '還沒有任何圖片。' : '這些標籤還沒有圖片。先在上面選角色／劇本標籤，或切到「全部圖片」。');
        r.imgs.forEach(function (im) {
          var b = el('button', 'pcell' + (im.nsfw ? ' nsfw' : '')); b.type = 'button';
          var i = el('img'); i.src = im.thumb; i.alt = im.title; i.loading = 'lazy';
          b.appendChild(i); b.appendChild(el('span', '', im.kind)); b.title = im.title;
          b.onclick = function () {
            var item = { image_id: im.id, pos: mode === 'bg' ? 'bg' : mode === 'inline' ? 'inline' : 'right', para: 999, size: 2, thumb: im.thumb, title: im.title };
            if (mode === 'bg') {
              var k = -1; list.forEach(function (x, j) { if (k < 0 && x.pos === 'bg') k = j; });
              if (k > -1) list[k] = item; else list.push(item);   // 換背景：原位取代，其他圖的編號不變
            } else list.push(item);
            render(); sync(); shut();
            if (mode === 'inline') insertTag('[圖' + list.length + ']');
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
  document.getElementById('simAdd').onclick = function () { openPick('col'); };
  var insB = document.getElementById('simIns');
  insB.addEventListener('mousedown', function (e) { e.preventDefault(); });   // 不要讓按鈕搶走內文的游標
  insB.onclick = function () { openPick('inline'); };
  render(); sync();
})();
