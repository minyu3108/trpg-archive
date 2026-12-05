/* 前台共用：搜尋與 PL 篩選、篩選自動送出、圖片燈箱 */
(function () {
  'use strict';
  // 燈箱用的線條小圖示（和 inc/icons.php 同一套畫法）
  var ICON = (function () {
    var p = {
      full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
      download: '<path d="M12 4v11"/><path d="M7 10l5 5 5-5"/><path d="M5 20h14"/>',
      link: '<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1"/>',
      sliders: '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
      info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'
    }, o = {};
    Object.keys(p).forEach(function (k) { o[k] = '<svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p[k] + '</svg>'; });
    return o;
  })();

  // 安卓：選圖時若只接受 image/*，Chrome 會開「相片挑選器」，檔名會變成 1000047145 這種編號。
  // 在接受類型裡多加一個不存在的類型，就會改開系統的檔案挑選器，保留原本的檔名（檔名裡的日期、角色名稱才讀得到）。
  if (/Android/i.test(navigator.userAgent)) {
    document.addEventListener('click', function (e) {
      var t = e.target;
      if (t && t.tagName === 'INPUT' && t.type === 'file' && t.accept === 'image/*') t.accept = 'image/*,android/keepfilename';
    }, true);
  }

  // 依 data-q（文字）與 data-pl（PL 編號，逗號分隔）即時過濾角色牆、後台角色表
  var q = document.getElementById('q');
  var bar = document.getElementById('plbar');
  var items = [].slice.call(document.querySelectorAll('[data-q]'));
  if (items.length && (q || bar)) {
    var noHit = document.getElementById('noHit');
    var plSel = '', noPicOn = false;
    var apply = function () {
      var s = q ? q.value.trim().toLowerCase() : '', n = 0;
      items.forEach(function (el) {
        var hit = (!s || el.getAttribute('data-q').indexOf(s) > -1) && matchPl(el) && (!noPicOn || el.getAttribute('data-nopic') === '1');
        el.hidden = !hit;
        if (hit) n++;
      });
      if (noHit) noHit.hidden = n > 0;
    };
    var matchPl = function (el) {
      if (!plSel) return true;
      var v = el.getAttribute('data-pl') || '';
      if (plSel === 'none') return v === '';
      return (',' + v + ',').indexOf(',' + plSel + ',') > -1;
    };
    if (q) q.addEventListener('input', apply);
    if (bar) {
      var picChip = bar.querySelector('[data-nopic]');
      if (picChip) picChip.addEventListener('click', function () {
        noPicOn = !noPicOn;
        picChip.classList.toggle('on', noPicOn);
        apply();
      });
      var chips = [].slice.call(bar.querySelectorAll('[data-pl]'));
      var plKey = 'plTab:' + location.pathname;   // 前台角色牆與後台角色表各記各的
      var pick = function (val, save) {
        plSel = val;
        if (save) { try { localStorage.setItem(plKey, val); } catch (e) { /* 忽略 */ } }
        chips.forEach(function (c) { c.classList.toggle('on', c.getAttribute('data-pl') === val); });
        apply();
      };
      chips.forEach(function (c) {
        c.addEventListener('click', function () {
          var v = c.getAttribute('data-pl');
          pick(plSel === v ? '' : v, true);   // 再點一次同一個就取消
        });
      });
      var m = location.search.match(/[?&]pl=(\d+|none)/);
      var want = m ? m[1] : '';
      if (!m) { try { want = localStorage.getItem(plKey) || ''; } catch (e) { /* 忽略 */ } }
      // 記住的 PL 若已被刪除或改名，就當作沒記過，不要把畫面篩成空白
      if (want && chips.some(function (c) { return c.getAttribute('data-pl') === want; })) pick(want, false);
    }
  }

  // 角色牆的顯示方式：大卡片／小圖示／一行一位，記住上次的選擇
  var vsw = document.getElementById('viewsw'), grid = document.getElementById('cards');
  if (vsw && grid) {
    var setView = function (v, save) {
      grid.classList.remove('v-small', 'v-list');
      if (v) grid.classList.add('v-' + v);
      [].forEach.call(vsw.querySelectorAll('[data-view]'), function (b) { b.classList.toggle('on', b.getAttribute('data-view') === v); });
      if (save) { try { localStorage.setItem('wallView', v); } catch (e) {} }
    };
    var saved = '';
    try { saved = localStorage.getItem('wallView') || ''; } catch (e) {}
    setView(saved === 'small' || saved === 'list' ? saved : '', false);
    vsw.addEventListener('click', function (e) {
      var b = e.target.closest('[data-view]');
      if (b) setView(b.getAttribute('data-view'), true);
    });
  }

  // 角色頁、劇本頁的連結太多時：按「還有 N 個」展開，再按一次收起
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.lk-tog');
    if (!b) return;
    var box = b.closest('.lk-chips'), open = box.classList.toggle('open');
    b.textContent = open ? '收起 ▴' : b.getAttribute('data-more');
  });

  // 其他頁的顯示方式切換（例如常用網站）：<span class="viewsw" data-for="要切換的區塊" data-key="記住用的名稱">，按鈕的 data-view 會變成 v-○○ class
  [].forEach.call(document.querySelectorAll('.viewsw[data-for]'), function (sw) {
    var box = document.querySelector(sw.getAttribute('data-for')), key = sw.getAttribute('data-key');
    if (!box) return;
    var modes = [].map.call(sw.querySelectorAll('[data-view]'), function (b) { return b.getAttribute('data-view'); });
    function set(v, save) {
      modes.forEach(function (m) { if (m) box.classList.remove('v-' + m); });
      if (v) box.classList.add('v-' + v);
      [].forEach.call(sw.querySelectorAll('[data-view]'), function (b) { b.classList.toggle('on', b.getAttribute('data-view') === v); });
      if (save && key) { try { localStorage.setItem(key, v); } catch (e) {} }
    }
    var saved = '';
    if (key) { try { saved = localStorage.getItem(key) || ''; } catch (e) {} }
    set(modes.indexOf(saved) > -1 ? saved : '', false);
    sw.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) set(b.getAttribute('data-view'), true); });
  });

  // 影片卡片：點縮圖才載入 YouTube 播放器（youtube-nocookie），平常只有一張縮圖
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('.vthumb');
    if (!t || t.querySelector('iframe')) return;
    var id = t.getAttribute('data-yt'); if (!id) return;
    var f = document.createElement('iframe');
    f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(id) + '?autoplay=1&rel=0';
    f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen'; f.allowFullscreen = true; f.title = 'YouTube 影片';
    t.textContent = ''; t.classList.add('playing'); t.appendChild(f);
  });
  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('vthumb')) { e.preventDefault(); e.target.click(); }
  });

  // 角色牆排序：自訂順序（後台的排序值）／圖片數／最近有新圖／最新加入／名稱／PL，記住上次的選擇
  var sortSel = document.getElementById('sortSel');
  if (sortSel && grid) {
    var num = function (el, k) { return parseInt(el.getAttribute('data-' + k), 10) || 0; };
    var str = function (el, k) { return el.getAttribute('data-' + k) || ''; };
    var cmps = {
      '': function (a, b) { return num(a, 'ord') - num(b, 'ord'); },
      imgs: function (a, b) { return num(b, 'imgs') - num(a, 'imgs'); },
      recent: function (a, b) { return num(b, 'last') - num(a, 'last'); },
      newest: function (a, b) { return num(b, 'id') - num(a, 'id'); },
      name: function (a, b) { return str(a, 'name').localeCompare(str(b, 'name'), 'zh-Hant'); },
      pl: function (a, b) {
        var x = str(a, 'plname'), y = str(b, 'plname');
        if (!x !== !y) return x ? -1 : 1;            // 沒有 PL 的放最後
        return x.localeCompare(y, 'zh-Hant');
      }
    };
    var applySort = function (v, save) {
      var f = cmps[v] || cmps[''];
      var items = [].slice.call(grid.children).map(function (el, i) { return { el: el, i: i }; });
      items.sort(function (a, b) { return f(a.el, b.el) || num(a.el, 'ord') - num(b.el, 'ord'); });   // 同分時維持自訂順序
      items.forEach(function (t) { grid.appendChild(t.el); });
      sortSel.value = v;
      if (save) { try { localStorage.setItem('wallSort', v); } catch (e) {} }
    };
    var sv = ''; try { sv = localStorage.getItem('wallSort') || ''; } catch (e) {}
    if (!cmps.hasOwnProperty(sv)) sv = '';
    if (sv) applySort(sv, false);
    sortSel.addEventListener('change', function () { applySort(sortSel.value, true); });
  }

  // 圖片篩選的「複數角色」：可以選好幾位角色，預設找「同時出現在同一張圖」的圖片，也可以改成「任一位出現」
  [].forEach.call(document.querySelectorAll('.filters select[name=c][data-multi]'), function (sel) {
    var form = sel.form, opts = [].slice.call(sel.options).filter(function (o) { return o.value !== ''; });
    var byVal = {}, byText = {};
    opts.forEach(function (o) { byVal[o.value] = o; byText[o.text] = o; });
    var chosen = (sel.getAttribute('data-selected') || '').split(',').filter(function (x) { return x && byVal[x]; });
    var rec = []; try { rec = JSON.parse(localStorage.getItem('recentChars') || '[]'); } catch (e) { /* 忽略 */ }
    var wrap = document.createElement('span'); wrap.className = 'cmulti';
    var hid = document.createElement('input'); hid.type = 'hidden'; hid.name = 'c';
    var chips = document.createElement('span'); chips.className = 'cm-chips';
    var inp = document.createElement('input'); inp.type = 'search'; inp.className = 'combo'; inp.autocomplete = 'off';
    var dl = document.createElement('datalist'); dl.id = 'cmList' + Math.random().toString(36).slice(2, 7); inp.setAttribute('list', dl.id);
    var mode = document.createElement('select'); mode.name = 'cm'; mode.className = 'cm-mode';
    [['all', '同時出現'], ['any', '任一出現']].forEach(function (m) { var o = document.createElement('option'); o.value = m[0]; o.textContent = m[1]; if (sel.getAttribute('data-mode') === m[0]) o.selected = true; mode.appendChild(o); });
    var rank = function (o) { var i = rec.indexOf(parseInt(o.value, 10)); return i < 0 ? 1e6 : i; };
    opts.map(function (o, i) { return { o: o, r: o.value === 'none' ? -1 : rank(o), i: i }; }).sort(function (a, b) { return a.r - b.r || a.i - b.i; }).forEach(function (x) {
      var d = document.createElement('option'); d.value = x.o.text;
      var sub = x.o.getAttribute('data-sub') || ''; if (sub) d.label = sub + '　' + x.o.text;
      dl.appendChild(d);
    });
    var dirty = false;
    function render() {
      hid.value = chosen.join(',');
      chips.textContent = '';
      chosen.forEach(function (v) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'chip on'; b.textContent = byVal[v].text + ' ×';
        b.onclick = function () { chosen = chosen.filter(function (x) { return x !== v; }); dirty = true; render(); };
        chips.appendChild(b);
      });
      var real = chosen.filter(function (v) { return v !== 'none'; });
      mode.style.display = real.length > 1 ? '' : 'none';
      inp.placeholder = chosen.length ? '再加一位角色…' : '角色（可輸入名稱或別名，可選多位）';
      var sb = form && form.querySelector('button:not([type]), button[type=submit]');
      if (sb) sb.classList.toggle('primary', dirty);
    }
    function add(text) {
      var o = byText[text]; if (!o) return false;
      if (o.value === 'none') chosen = ['none'];
      else if (chosen.indexOf(o.value) < 0) chosen = chosen.filter(function (x) { return x !== 'none'; }).concat(o.value);
      inp.value = ''; dirty = true; render(); return true;
    }
    inp.addEventListener('change', function () { var t = inp.value.trim(); if (t) add(t); });
    inp.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = inp.value.trim();
      if (t === '') { return; }   // 空欄位按 Enter：照原本的表單行為送出搜尋
      e.preventDefault();
      if (add(t)) return;
      var low = t.toLowerCase(), first = null;
      Object.keys(byText).some(function (k) { var hay = (k + ' ' + (byText[k].getAttribute('data-sub') || '')).toLowerCase(); if (hay.indexOf(low) > -1) { first = k; return true; } return false; });
      if (first) add(first);
    });
    mode.addEventListener('change', function () { form.submit(); });
    sel.removeAttribute('name'); sel.style.display = 'none'; sel.disabled = true;
    wrap.appendChild(hid); wrap.appendChild(chips); wrap.appendChild(inp); wrap.appendChild(dl); wrap.appendChild(mode);
    sel.parentNode.insertBefore(wrap, sel);
    wrap._add = function (text) { var ok = add(text); if (ok) form.submit(); return ok; };   // 給篩選列的搜尋框用
    render();
  });

  // 篩選列的角色下拉選單角色一多就很難挑：改成可輸入搜尋的欄位（原本的 select 仍在，負責送出表單）。
  // 候選清單把最近選過的角色排在前面；清空欄位再按 Enter 就是「全部角色」。
  [].forEach.call(document.querySelectorAll('.filters select[name=c]:not([data-multi])'), function (sel) {
    if (sel.options.length < 12) return;   // 角色少的時候維持原本的下拉選單
    var opts = [].slice.call(sel.options), byText = {};
    var rec = []; try { rec = JSON.parse(localStorage.getItem('recentChars') || '[]'); } catch (e) { /* 忽略 */ }
    var inp = document.createElement('input'), dl = document.createElement('datalist');
    dl.id = 'cList' + Math.random().toString(36).slice(2, 7);
    inp.type = 'search'; inp.className = 'combo'; inp.setAttribute('list', dl.id); inp.autocomplete = 'off';
    inp.placeholder = '角色（可輸入名稱或別名）';
    var rank = function (o) { var i = rec.indexOf(parseInt(o.value, 10)); return i < 0 ? 1e6 : i; };
    opts.filter(function (o) { return o.value !== ''; }).map(function (o, i) { return { o: o, r: rank(o), i: i }; })
      .sort(function (a, b) { return a.r - b.r || a.i - b.i; })
      .forEach(function (x) {
        byText[x.o.text] = x.o;
        var d = document.createElement('option'); d.value = x.o.text;
        var sub = x.o.getAttribute('data-sub') || '';
        if (sub) d.label = sub + '　' + x.o.text;   // 別名放進 label：瀏覽器比對輸入文字時會一併比對別名
        dl.appendChild(d);
      });
    var cur = sel.options[sel.selectedIndex];
    inp.value = cur && cur.value !== '' ? cur.text : '';
    var commit = function () {
      var t = inp.value.trim(), hit = t === '' ? opts[0] : byText[t];
      if (!hit) return;   // 還在輸入、尚未完整對應到某個角色：先不送出
      if (sel.value !== hit.value) { sel.value = hit.value; sel.dispatchEvent(new Event('change', { bubbles: true })); }
    };
    inp.addEventListener('change', commit);
    inp.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = inp.value.trim();
      if (t === '' || byText[t]) { e.preventDefault(); commit(); return; }
      // 打了一部分文字就按 Enter：選第一個符合的角色
      var low = t.toLowerCase(), first = null;
      Object.keys(byText).some(function (k) {
        var hay = (k + ' ' + (byText[k].getAttribute('data-sub') || '')).toLowerCase();
        if (hay.indexOf(low) > -1) { first = k; return true; }
        return false;
      });
      if (first) { e.preventDefault(); inp.value = first; commit(); }
    });
    sel.style.display = 'none';
    sel.parentNode.insertBefore(inp, sel);
    sel.parentNode.insertBefore(dl, sel);
  });

  // 篩選列送出時，空白的欄位不放進網址（網址比較短，也不會把「頁面預設類型」誤蓋成「全部」）
  [].forEach.call(document.querySelectorAll('form.fbar'), function (form) {
    form.addEventListener('formdata', function (e) {
      var keys = []; e.formData.forEach(function (v, k) { if (v === '' && !(k === 'kind' && form.dataset.keepKind)) keys.push(k); });
      keys.forEach(function (k) { e.formData.delete(k); });
    });
  });
  // 篩選列的搜尋框兼角色搜尋：打字時下面列出符合的角色，點一下（或 ↓ 選好按 Enter）就改用角色篩選；
  // 直接按 Enter 則照原本搜尋文字。原本另外那格「角色」輸入框藏起來，避免兩個搜尋框重複
  [].forEach.call(document.querySelectorAll('form.fbar'), function (form) {
    var q = form.querySelector('input.fq'); if (!q) return;
    var multi = form.querySelector('.cmulti'), sel = form.querySelector('select[name=c]') || form.querySelector('select[data-multi]');
    if (!sel) return;
    var chars = [].slice.call(sel.options).filter(function (o) { return o.value !== '' && o.value !== '0' && o.value !== 'none'; })
      .map(function (o) { return { v: o.value, t: o.text, sub: o.getAttribute('data-sub') || '' }; });
    if (!chars.length) return;
    form.classList.add('smart');
    q.placeholder = q.placeholder.replace(/…$/, '') + '（打角色名稱可篩選角色）…';
    // 單選頁面：目前選的角色用一個小標籤顯示，按 × 取消
    if (!multi && sel.value !== '' && sel.value !== '0') {
      var cur = sel.options[sel.selectedIndex];
      var chip = document.createElement('button'); chip.type = 'button'; chip.className = 'chip on fchip';
      chip.textContent = (cur.value === 'none' ? '' : '角色：') + cur.text + ' ×'; chip.title = '取消角色篩選';
      chip.onclick = function () { sel.value = sel.options[0].value; sel.dispatchEvent(new Event('change', { bubbles: true })); };
      q.insertAdjacentElement('afterend', chip);
    }
    var box = document.createElement('div'); box.className = 'fsug'; box.hidden = true;
    var wrap = document.createElement('span'); wrap.className = 'fqwrap';
    q.parentNode.insertBefore(wrap, q); wrap.appendChild(q); wrap.appendChild(box);
    var hits = [], act = -1;
    function pick(c) {
      box.hidden = true;
      if (multi && multi._add) { q.value = ''; multi._add(c.t); return; }
      q.value = '';
      sel.value = c.v; sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function draw() {
      var t = q.value.trim().toLowerCase();
      box.textContent = ''; act = -1;
      hits = t ? chars.filter(function (c) { return (c.t + ' ' + c.sub).toLowerCase().indexOf(t) >= 0; }).slice(0, 8) : [];
      if (!hits.length) { box.hidden = true; return; }
      var hd = document.createElement('div'); hd.className = 'fsug-h'; hd.textContent = '用角色篩選'; box.appendChild(hd);
      hits.forEach(function (c, i) {
        var it = document.createElement('div'); it.className = 'fsug-i'; it.setAttribute('role', 'option');
        it.textContent = c.t; if (c.sub) { var sm = document.createElement('small'); sm.textContent = c.sub; it.appendChild(sm); }
        it.addEventListener('mousedown', function (e) { e.preventDefault(); pick(c); });
        box.appendChild(it);
      });
      var tip = document.createElement('div'); tip.className = 'fsug-f'; tip.textContent = '直接按 Enter＝搜尋文字'; box.appendChild(tip);
      box.hidden = false;
    }
    function mark() { [].forEach.call(box.querySelectorAll('.fsug-i'), function (x, i) { x.classList.toggle('on', i === act); }); }
    q.addEventListener('input', draw);
    q.addEventListener('focus', draw);
    q.addEventListener('blur', function () { setTimeout(function () { box.hidden = true; }, 120); });
    q.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); act = Math.min(hits.length - 1, act + 1); mark(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); act = Math.max(-1, act - 1); mark(); }
      else if (e.key === 'Enter' && act >= 0) { e.preventDefault(); pick(hits[act]); }
      else if (e.key === 'Escape') { box.hidden = true; }
    });
  });

  // 角色頁的「不固定」貼紙：誰都可以拖動、拉右下角圓點縮放和旋轉（和編輯時一樣），不會儲存，重新整理就回到原本的位置
  (function () {
    var layer = document.getElementById('stkLayer'); if (!layer) return;
    var cur = null, drag = null, frame = null, knob = null;
    function editing() { return document.body.classList.contains('stk-editing'); }
    function st(img) {   // 從畫面上的樣式讀出目前狀態
      var m = /rotate\((-?[\d.]+)deg\)/.exec(img.style.transform || '');
      return { x: parseFloat(img.style.left) || 0, y: parseFloat(img.style.top) || 0, w: parseFloat(img.style.width) || img.offsetWidth, rot: m ? parseFloat(m[1]) : 0 };
    }
    function apply(img, d) {
      img.style.left = d.x + '%'; img.style.top = d.y + 'px'; img.style.width = d.w + 'px';
      img.style.transform = 'translate(-50%,-50%) rotate(' + d.rot + 'deg)';
      place();
    }
    function place() {
      if (!frame) return;
      if (!cur || editing()) { frame.hidden = true; return; }
      var d = st(cur);
      frame.hidden = false;
      frame.style.left = d.x + '%'; frame.style.top = d.y + 'px';
      frame.style.width = cur.offsetWidth + 'px'; frame.style.height = cur.offsetHeight + 'px';
      frame.style.transform = 'translate(-50%,-50%) rotate(' + d.rot + 'deg)';
    }
    function ensureFrame() {
      if (frame && frame.isConnected) return;
      frame = document.createElement('div'); frame.className = 'stk-frame stk-vframe'; frame.hidden = true;
      knob = document.createElement('span'); knob.className = 'stk-knob'; knob.title = '拉這裡縮放、旋轉';
      frame.appendChild(knob); layer.appendChild(frame);
    }
    document.addEventListener('pointerdown', function (e) {
      if (editing()) return;
      var t = e.target;
      if (knob && t === knob && cur) {
        e.preventDefault();
        var r = cur.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2, d = st(cur);
        drag = { mode: 'size', cx: cx, cy: cy, d0: Math.hypot(e.clientX - cx, e.clientY - cy) || 1, a0: Math.atan2(e.clientY - cy, e.clientX - cx), w0: d.w, r0: d.rot };
      } else if (t.classList && t.classList.contains('stk-move') && layer.contains(t)) {
        e.preventDefault();
        ensureFrame(); cur = t; place();
        drag = { mode: 'move', x: e.clientX, y: e.clientY, d0: st(t), lw: layer.getBoundingClientRect().width };
        t.classList.add('dragging');
      } else { cur = null; place(); return; }   // 點到別的地方：收起選取框
    });
    document.addEventListener('pointermove', function (e) {
      if (!drag || !cur) return;
      var d = st(cur);
      if (drag.mode === 'move') {
        d.x = drag.d0.x + (e.clientX - drag.x) / drag.lw * 100;
        d.y = drag.d0.y + (e.clientY - drag.y);
      } else {
        d.w = Math.max(20, Math.min(1200, Math.round(drag.w0 * Math.hypot(e.clientX - drag.cx, e.clientY - drag.cy) / drag.d0)));
        var rot = drag.r0 + (Math.atan2(e.clientY - drag.cy, e.clientX - drag.cx) - drag.a0) * 180 / Math.PI;
        if (e.shiftKey) rot = Math.round(rot / 15) * 15;
        d.rot = Math.round(((rot % 360) + 540) % 360 - 180);
      }
      apply(cur, d);
    });
    function end() { if (cur) cur.classList.remove('dragging'); drag = null; }
    document.addEventListener('pointerup', end); document.addEventListener('pointercancel', end);
  })();

  // 「模糊 NSFW」開關：記在這個瀏覽器，預設開啟（實際模糊由 CSS 依 <html data-blur> 決定）
  [].forEach.call(document.querySelectorAll('[data-nsfw-toggle]'), function (cb) {
    cb.checked = document.documentElement.getAttribute('data-blur') !== 'off';
    cb.addEventListener('change', function () {
      if (cb.checked) document.documentElement.removeAttribute('data-blur'); else document.documentElement.setAttribute('data-blur', 'off');
      try { localStorage.setItem('nsfwBlur', cb.checked ? '1' : '0'); } catch (e) { /* 忽略 */ }
      [].forEach.call(document.querySelectorAll('[data-nsfw-toggle]'), function (o) { o.checked = cb.checked; });
    });
  });

  // 「滑過不顯示」：勾選後 NSFW 縮圖滑鼠移上去也維持模糊
  [].forEach.call(document.querySelectorAll('[data-nsfw-nohover]'), function (cb) {
    cb.checked = document.documentElement.getAttribute('data-hover') === 'off';
    cb.addEventListener('change', function () {
      if (cb.checked) document.documentElement.setAttribute('data-hover', 'off'); else document.documentElement.removeAttribute('data-hover');
      try { localStorage.setItem('nsfwNoHover', cb.checked ? '1' : '0'); } catch (e) { /* 忽略 */ }
      [].forEach.call(document.querySelectorAll('[data-nsfw-nohover]'), function (o) { o.checked = cb.checked; });
    });
  });

  // 圖庫：檢視方式（瀑布流／方格／大圖／小圖）與「依劇本分組」
  var gv = document.getElementById('gview');
  if (gv) {
    var setG = function (v, save) {
      [].forEach.call(document.querySelectorAll('.gv'), function (m) {
        m.classList.remove('g-square', 'g-big', 'g-mini');
        if (v) m.classList.add('g-' + v);
      });
      [].forEach.call(gv.querySelectorAll('[data-view]'), function (b) { b.classList.toggle('on', b.getAttribute('data-view') === v); });
      if (save) { try { localStorage.setItem('galView', v); } catch (e) {} }
    };
    var sg = '';
    try { sg = localStorage.getItem('galView') || ''; } catch (e) {}
    setG(['square', 'big', 'mini'].indexOf(sg) >= 0 ? sg : '', false);
    gv.addEventListener('click', function (e) {
      var b = e.target.closest('[data-view]');
      if (b) setG(b.getAttribute('data-view'), true);
    });
    var gs = document.getElementById('groupSc');
    if (gs) gs.addEventListener('change', function () {
      var u = new URL(location.href);
      u.searchParams.delete('page');
      if (gs.checked) u.searchParams.set('g', 'sc'); else u.searchParams.delete('g');
      location.href = u.toString();
    });
  }

  // 手機導覽列可以左右滑：把目前的分頁捲到看得到的位置
  var navOn = document.querySelector('.top nav a.on');
  if (navOn && navOn.parentNode && navOn.parentNode.scrollWidth > navOn.parentNode.clientWidth) navOn.parentNode.scrollLeft = Math.max(0, navOn.offsetLeft - 60);

  // 亮／暗模式：預設跟隨系統，按按鈕後記住自己的選擇
  var tb = document.getElementById('themeBtn');
  if (tb) tb.addEventListener('click', function () {
    var cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    var next = cur === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    try { localStorage.setItem('theme', next); } catch (e) {}
  });

  // BGM：播放指令交給外殼頁（player.php）的浮動播放器，換頁音樂不會中斷
  (function () {
    function item(row) { try { return JSON.parse(row.getAttribute('data-bgm')); } catch (e) { return null; } }
    function all() { var box = document.querySelector('[data-bgm-list]'); return box ? [].slice.call(box.querySelectorAll('.bgm-row')) : []; }
    function send(msg) {
      if (window.parent === window) return false;
      msg.src = 'bgm'; window.parent.postMessage(msg, location.origin); return true;
    }
    function ack(btn, text) { var o = btn.innerHTML; btn.textContent = btn.classList.contains('ib') ? '✓' : text; setTimeout(function () { btn.innerHTML = o; }, 1200); }
    document.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('[data-bgm-act],[data-bgm-all]') : null;
      if (!a) return;
      e.preventDefault();
      var rows, list;
      if (a.getAttribute('data-bgm-act')) {
        var row = a.closest('.bgm-row'); rows = all(); list = rows.map(item).filter(Boolean);
        var one = item(row);
        if (a.getAttribute('data-bgm-act') === 'play') {
          if (!send({ action: 'play', list: list, index: Math.max(0, rows.indexOf(row)) }) && one) window.open('https://youtu.be/' + one.yt, '_blank', 'noopener');
        } else if (send({ action: 'queue', list: [one] })) ack(a, '✓ 已加入');
      } else {
        list = all().map(item).filter(Boolean);
        var mode = a.getAttribute('data-bgm-all');
        if (mode === 'queue') { if (send({ action: 'queue', list: list })) ack(a, '✓ 已加入'); }
        else send({ action: 'play', list: list, index: 0, shuffle: mode === 'shuffle' });
      }
    });
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data || e.data.src !== 'bgm-now') return;
      all().forEach(function (r) { var it = item(r); r.classList.toggle('now', !!(it && e.data.yt && it.yt === e.data.yt)); r.classList.toggle('now-playing', !!(it && e.data.yt && it.yt === e.data.yt && e.data.playing)); });
    });
  })();

  /* 類型多選：打勾後稍等一下（可以連續勾幾個）就送出篩選 */
  [].forEach.call(document.querySelectorAll('[data-kindsel]'), function (w) {
    var form = w.closest('form'), hid = w.querySelector('input[type=hidden]'), det = w.querySelector('details'), t = null;
    var cbs = [].slice.call(w.querySelectorAll('input[type=checkbox]')), allBtn = w.querySelector('[data-kindall]');
    function allOn() { return cbs.every(function (c) { return c.checked; }); }
    function sync() { allBtn.textContent = allOn() ? '取消全選' : '全選'; }
    function go() {
      var v = cbs.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
      hid.value = v.length === cbs.length ? '' : (v.length ? v.join(',') : 'none');   // 全打勾＝不篩選；全取消＝不顯示
      form.dataset.keepKind = '1';   // 明確改過類型：「全部」也要送出，才不會被頁面預設蓋掉
      form.submit();
    }
    var dirty = false;   // 勾選過但還沒套用；選完按「套用」，或點清單外面收起時才送出，不會一邊勾一邊重新整理
    w.addEventListener('change', function (e) { if (e.target.type !== 'checkbox') return; dirty = true; sync(); });
    allBtn.onclick = function () { var on = !allOn(); cbs.forEach(function (c) { c.checked = on; }); dirty = true; sync(); };
    w.querySelector('[data-kindgo]').onclick = function () { go(); };
    var defBtn = w.querySelector('[data-kinddef]');
    if (defBtn) defBtn.onclick = function () {   // admin.js 比 app.js 晚載入，要等按下去時才取 AdminKit
      var v = cbs.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
      var val = v.length === cbs.length ? '' : (v.length ? v.join(',') : 'none'), m = w.querySelector('[data-kindmsg]');
      if (!window.AdminKit) { m.textContent = '頁面還沒載入完，請重新整理'; return; }
      m.textContent = '儲存中…';
      window.AdminKit.post({ do: 'kind_default', kind: val, scope: defBtn.getAttribute('data-kinddef') }).then(function (r) { m.textContent = r && r.ok ? '已設為預設' : ((r && r.msg) || '失敗了'); }, function () { m.textContent = '失敗了'; });
    };
    document.addEventListener('click', function (e) { if (det.open && !w.contains(e.target)) { det.open = false; if (dirty) go(); } });
  });
  // 下拉選單（⚙ 顯示、更多篩選）：一次只開一個，點外面就收起
  var menus = [].slice.call(document.querySelectorAll('details.dropmenu'));
  menus.forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open) return;
      menus.forEach(function (o) { if (o !== d) o.open = false; });
      // 選單超出畫面右邊時改成靠右對齊
      var m = d.querySelector('.menu'); if (!m) return;
      m.classList.remove('alignr');
      if (m.getBoundingClientRect().right > document.documentElement.clientWidth - 8) m.classList.add('alignr');
    });
  });
  document.addEventListener('click', function (e) { menus.forEach(function (d) { if (d.open && !d.contains(e.target)) d.open = false; }); });
  // 篩選列：有套用的下拉選單加上強調框
  [].forEach.call(document.querySelectorAll('form.fbar select'), function (sel) {
    if (sel.closest('.cmulti')) return;
    if (sel.value !== '' && sel.value !== '0') sel.classList.add('fon');
  });
  // 篩選列：搜尋框按 ✕ 清空時直接重新篩選
  [].forEach.call(document.querySelectorAll('form.fbar input.fq'), function (q) {
    var init = q.value;
    q.addEventListener('search', function () { if (q.value === '' && init !== '') q.form.submit(); });
  });
  [].forEach.call(document.querySelectorAll('[data-autosubmit]'), function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  // 一般的摺疊區塊（data-remember）：記住開合；有 data-force 時（例如環境檢查有問題）一律先展開
  [].forEach.call(document.querySelectorAll('details[data-remember]'), function (d) {
    var key = 'fold_' + d.getAttribute('data-remember');
    if (!d.hasAttribute('data-force')) { try { var v = localStorage.getItem(key); if (v !== null) d.open = v === '1'; } catch (e) {} }
    d.addEventListener('toggle', function () { try { localStorage.setItem(key, d.open ? '1' : '0'); } catch (e) {} });
  });
  // 角色頁的圖片分類摺疊：記住每一類的開合
  [].forEach.call(document.querySelectorAll('details.kgroup'), function (d) {
    var key = 'kg_' + d.getAttribute('data-k');
    try { if (localStorage.getItem(key) === '0') d.open = false; } catch (e) {}
    d.addEventListener('toggle', function () { try { localStorage.setItem(key, d.open ? '1' : '0'); } catch (e) {} });
  });

  // 燈箱
  var tiles = [].slice.call(document.querySelectorAll('[data-lb]'));
  if (!tiles.length) return;
  var box = null, idx = 0;

  // 立繪差分的版本切換（角色頁）：按版本只顯示該版本的立繪；燈箱裡也能切換，會跳到同一個位置的差分
  var verBars = [].slice.call(document.querySelectorAll('[data-vertabs]'));
  function verTiles(bar) { return [].slice.call(bar.parentNode.querySelectorAll('.masonry [data-lb]')); }
  function setVer(bar, v) {
    [].forEach.call(bar.querySelectorAll('.vtab'), function (b) { b.classList.toggle('on', b.getAttribute('data-v') === v); });
    verTiles(bar).forEach(function (t) { t.classList.toggle('vhide', v !== '*' && (t.getAttribute('data-var') || '') !== v); });
  }
  verBars.forEach(function (bar) {
    bar.addEventListener('click', function (e) { var b = e.target.closest('.vtab'); if (b) setVer(bar, b.getAttribute('data-v')); });
    setVer(bar, bar.getAttribute('data-default') || '*');
  });
  // 燈箱用：這張圖所在的版本列，以及同一版本的圖
  function verInfo(t) {
    var v = t.getAttribute('data-var'); if (!v) return null;
    var g = t.closest('.kgroup'), bar = g && g.querySelector('[data-vertabs]'); if (!bar) return null;
    var all = verTiles(bar), names = [];
    all.forEach(function (x) { var n = x.getAttribute('data-var'); if (n && names.indexOf(n) < 0) names.push(n); });
    if (names.length < 2) return null;
    var same = all.filter(function (x) { return x.getAttribute('data-var') === v; });
    return { bar: bar, all: all, names: names, v: v, pos: same.indexOf(t) };
  }

  // 滾輪縮放（以游標為中心）、放大後拖曳平移、雙擊還原；觸控可雙指縮放
  var zoom = (function () {
    var img = null, s = 1, tx = 0, ty = 0, MAX = 8;
    var ptrs = {}, last = null;   // 目前按著的指標；上一次的雙指距離與中心
    function apply() {
      img.style.transform = s === 1 ? '' : 'translate(' + tx + 'px,' + ty + 'px) scale(' + s + ')';
      img.classList.toggle('zoomed', s > 1);
    }
    function center() {            // 圖片未變形時的中心點（transform-origin 在中心，平移會讓矩形中心位移，縮放不會）
      var r = img.getBoundingClientRect();
      return [r.left + r.width / 2 - tx, r.top + r.height / 2 - ty];
    }
    function zoomAt(mx, my, factor) {
      var ns = Math.min(MAX, Math.max(1, s * factor));
      if (ns === s) return;
      var c = center();
      tx = mx - c[0] - (mx - c[0] - tx) * ns / s;
      ty = my - c[1] - (my - c[1] - ty) * ns / s;
      s = ns;
      if (s === 1) { tx = 0; ty = 0; }
      apply();
    }
    function reset() { s = 1; tx = 0; ty = 0; ptrs = {}; last = null; if (img) apply(); }
    function attach(el) {
      img = el;
      img.addEventListener('wheel', function (e) {
        e.preventDefault();
        zoomAt(e.clientX, e.clientY, e.deltaY < 0 ? 1.2 : 1 / 1.2);
      }, { passive: false });
      img.addEventListener('dblclick', function (e) {
        e.preventDefault();
        if (s > 1) reset(); else zoomAt(e.clientX, e.clientY, 2.5);
      });
      img.addEventListener('pointerdown', function (e) {
        ptrs[e.pointerId] = [e.clientX, e.clientY];
        last = null;
        // 只有放大後拖曳平移、或觸控雙指縮放時才攔住指標；沒放大時用滑鼠拖，就是把圖片拖出去分享
        if (s > 1 || e.pointerType !== 'mouse') { try { img.setPointerCapture(e.pointerId); } catch (x) { /* 忽略 */ } }
      });
      img.addEventListener('dragstart', function (e) { if (s > 1) e.preventDefault(); });
      img.addEventListener('pointermove', function (e) {
        var p = ptrs[e.pointerId];
        if (!p) return;
        var keys = Object.keys(ptrs);
        if (keys.length === 2) {
          ptrs[e.pointerId] = [e.clientX, e.clientY];
          var a = ptrs[keys[0]], b = ptrs[keys[1]];
          var dist = Math.hypot(a[0] - b[0], a[1] - b[1]), mx = (a[0] + b[0]) / 2, my = (a[1] + b[1]) / 2;
          if (last && last.d > 0) { zoomAt(mx, my, dist / last.d); tx += mx - last.x; ty += my - last.y; apply(); }
          last = { d: dist, x: mx, y: my };
        } else if (keys.length === 1 && s > 1) {
          tx += e.clientX - p[0]; ty += e.clientY - p[1];
          ptrs[e.pointerId] = [e.clientX, e.clientY];
          apply();
        }
      });
      var up = function (e) { delete ptrs[e.pointerId]; last = null; };
      img.addEventListener('pointerup', up);
      img.addEventListener('pointercancel', up);
    }
    return { attach: attach, reset: reset };
  })();


  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text) e.textContent = text;
    return e;
  }
  function build() {
    box = el('div', 'lb');
    box.hidden = true;
    var img = el('img'), cap = el('div', 'lb-cap');
    img.draggable = true;   // 用瀏覽器原本的拖曳：放大檢視的圖就是原始檔（GIF 會動），拖到 Discord、桌面都是整個檔案
    zoom.attach(img);
    var close = el('button', 'lb-btn lb-close', '×'), prev = el('button', 'lb-btn lb-prev', '‹'), next = el('button', 'lb-btn lb-next', '›');
    [close, prev, next].forEach(function (b) { b.type = 'button'; });
    close.onclick = hide;
    prev.onclick = function (e) { e.stopPropagation(); go(-1); };
    next.onclick = function (e) { e.stopPropagation(); go(1); };
    box.onclick = function (e) { if (e.target === box) hide(); };
    box.appendChild(img); box.appendChild(cap); box.appendChild(close); box.appendChild(prev); box.appendChild(next);
    document.body.appendChild(box);
    document.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target && e.target.tagName) || '');
      if (e.key === 'Escape') hide();
      else if (!typing && e.key === 'ArrowLeft') go(-1);
      else if (!typing && e.key === 'ArrowRight') go(1);
    });
  }
  function show(i) {
    if (!box) build();
    idx = (i + tiles.length) % tiles.length;
    var d = JSON.parse(tiles[idx].getAttribute('data-lb'));
    box.classList.remove('editing');
    zoom.reset();
    var lbImg = box.querySelector('img');
    var cap = box.querySelector('.lb-cap');
    cap.textContent = '';
    if (d.title) cap.appendChild(el('span', 't', d.title));
    if (d.kind) cap.appendChild(el('span', '', '（' + d.kind + '）'));
    var vi = verInfo(tiles[idx]);
    if (vi) {
      var vr = el('div', 'lb-vers');
      vi.names.forEach(function (n) {
        var named = !/^@\d+$/.test(n), first = vi.all.filter(function (x) { return x.getAttribute('data-var') === n; })[0];
        var b = el('button', 'vtab' + (n === vi.v ? ' on' : '') + (named ? '' : ' noname')); b.type = 'button';
        var th = first && first.querySelector('img'); if (th) { var im = el('img'); im.src = th.src; im.alt = ''; b.appendChild(im); }
        if (named) b.appendChild(el('span', '', n)); else b.setAttribute('aria-label', '切換版本');
        b.onclick = function (e) {
          e.stopPropagation();
          if (n === vi.v) return;
          var list = vi.all.filter(function (x) { return x.getAttribute('data-var') === n; });
          var t = list[Math.min(Math.max(vi.pos, 0), list.length - 1)];
          if (vi.bar.querySelector('.vtab.on[data-v="*"]') === null) setVer(vi.bar, n);   // 頁面上沒選「全部」時，一起切到新版本
          show(tiles.indexOf(t));
        };
        vr.appendChild(b);
      });
      cap.appendChild(vr);
    }
    // 圖片實際像素尺寸：載入完成後用圖片自己的大小填入（外部連結的圖也讀得到）
    var sz = el('span', 'sz');
    cap.appendChild(sz);
    var showSize = function () { sz.textContent = lbImg.naturalWidth ? lbImg.naturalWidth + '×' + lbImg.naturalHeight : ''; };
    lbImg.onload = showSize;
    lbImg.src = d.full;
    if (lbImg.complete) showSize();
    (d.chars || []).forEach(function (c) {
      var a = el('a', '', c.name);
      a.href = APP.base + 'character.php?id=' + c.id;
      cap.appendChild(a);
    });
    String(d.author || '').split('、').filter(Boolean).forEach(function (name) {   // 多位作者各自一個連結
      var au = el('a', 'au-tag', '✎ ' + name);
      au.href = APP.base + 'gallery.php?au=' + encodeURIComponent(name);
      cap.appendChild(au);
    });
    if (d.nsfw) cap.appendChild(el('span', 'nsfw-badge', 'NSFW'));
    (d.sc || []).forEach(function (s) {
      var a = el('a', 'sc-tag', '# ' + s.name);
      a.href = APP.base + 'scenario.php?id=' + s.id;
      cap.appendChild(a);
    });
    var tail = el('div', 'lb-tools');
    function tool(cls, label, icon) { var a = el('a', 'lbt ' + cls); a.title = label; a.setAttribute('aria-label', label); a.innerHTML = ICON[icon]; tail.appendChild(a); return a; }
    var o = tool('', '開啟原圖（新分頁）', 'full'); o.href = d.full; o.target = '_blank'; o.rel = 'noopener';
    // 下載原檔：拖曳被擋住時（例如對方程式用系統管理員身分執行），先下載再從資料夾拖過去最穩
    var dl = tool('', '下載原檔', 'download'); dl.href = d.full;
    var ext = ((String(d.full).split(/[?#]/)[0].match(/\.([a-z0-9]+)$/i) || [])[1] || '').toLowerCase();
    dl.setAttribute('download', String(d.title || 'image').replace(/[\\/:*?"<>|]+/g, '_') + (ext ? '.' + ext : ''));
    if (d.source) { var s = tool('', '來源網頁', 'link'); s.href = d.source; s.target = '_blank'; s.rel = 'noopener noreferrer'; }
    if (APP.admin && d.id) { var ed = tool('', '完整編輯頁', 'sliders'); ed.href = APP.base + 'admin/image.php?id=' + d.id; }
    var hint = el('span', 'lbt zhint'); hint.title = '滾輪縮放・放大後拖曳平移・雙擊還原'; hint.innerHTML = ICON.info; tail.appendChild(hint);
    cap.appendChild(tail);
    var multi = tiles.length > 1;
    box.querySelector('.lb-prev').hidden = !multi;
    box.querySelector('.lb-next').hidden = !multi;
    box.hidden = false;
    document.body.style.overflow = 'hidden';
    // 讓快速編輯（quick.js）在說明文字下面加上編輯區
    document.dispatchEvent(new CustomEvent('lb:show', { detail: { tile: tiles[idx], data: d, cap: cap, box: box } }));
  }
  function hide() { box.hidden = true; document.body.style.overflow = ''; zoom.reset(); }
  function go(n) {
    // 版本切換隱藏起來的圖不在左右切換的範圍內
    for (var k = 1; k <= tiles.length; k++) {
      var j = ((idx + n * k) % tiles.length + tiles.length) % tiles.length;
      if (!tiles[j].classList.contains('vhide') || j === idx) { show(j); return; }
    }
  }

  tiles.forEach(function (t) {
    t.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      show(tiles.indexOf(t));
    });
  });

  // 提供給快速編輯使用
  window.Lightbox = {
    refresh: function () { show(idx); },
    removeCurrent: function () {
      var t = tiles[idx];
      tiles.splice(idx, 1);
      if (t && t.parentNode) t.parentNode.removeChild(t);
      if (!tiles.length) { hide(); return; }
      show(Math.min(idx, tiles.length - 1));
    }
  };
})();
