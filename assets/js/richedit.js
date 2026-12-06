/* 簡易所見即所得編輯器（故事全文、BGM 歌詞用）。把 [data-rich] 裡的 textarea 升級成「工具列＋可直接編輯的版面」，
 * 送出時把 HTML 寫回 textarea。伺服器收到後還會再做一次白名單清理（inc/rich.php），這裡只是讓編輯時所見即所得。
 * 沒有 JS 時 textarea 仍可直接改 HTML。 */
(function () {
  'use strict';

  /* ---------- 白名單清理（貼檔、切回編輯器時用；DOMParser 解析出來的文件不會執行腳本） ---------- */
  var ALLOW = 'p br div span b strong i em u s del strike h2 h3 h4 h5 h6 ul ol li blockquote hr a mark sub sup small pre code'.split(' ');
  var DROP = /^(script|style|iframe|object|embed|link|meta|form|input|button|textarea|select|option|svg|math|noscript|template|head|title|base|applet|frame|frameset|audio|video|source|canvas|img|picture|map|area)$/;
  var STYLE_OK = {
    'color': /^(#[0-9a-f]{3,8}|rgba?\(\s*\d{1,3}\s*(,\s*\d{1,3}\s*){2}(,\s*(0|1|0?\.\d+)\s*)?\)|[a-z]{3,20})$/i,
    'background-color': /^(#[0-9a-f]{3,8}|rgba?\(\s*\d{1,3}\s*(,\s*\d{1,3}\s*){2}(,\s*(0|1|0?\.\d+)\s*)?\)|[a-z]{3,20})$/i,
    'text-align': /^(left|right|center|justify)$/i,
    'font-size': /^((xx?x?-)?(small|large)|medium|\d{1,3}(\.\d+)?(px|pt|em|rem|%))$/i,
    'font-weight': /^(normal|bold|bolder|lighter|[1-9]00)$/i,
    'font-style': /^(normal|italic)$/i,
    'text-decoration': /^(none|(underline|line-through)( (underline|line-through))?)$/i,
    'text-decoration-line': /^(none|(underline|line-through)( (underline|line-through))?)$/i,
    'letter-spacing': /^-?\d{1,2}(\.\d+)?(px|em)$/i
  };
  var FONT_SIZE = { '1': 'x-small', '2': 'small', '3': 'medium', '4': 'large', '5': 'x-large', '6': 'xx-large', '7': 'xx-large' };

  function cleanStyle(css) {
    var out = [];
    String(css || '').split(';').forEach(function (d) {
      var i = d.indexOf(':'); if (i < 0) return;
      var p = d.slice(0, i).trim().toLowerCase(), v = d.slice(i + 1).trim();
      if (p === 'background') p = 'background-color';
      if (STYLE_OK[p] && STYLE_OK[p].test(v)) out.push(p + ': ' + v);
    });
    return out.join('; ');
  }
  function walk(doc, node) {
    Array.prototype.slice.call(node.childNodes).forEach(function (c) {
      if (c.nodeType === 3) return;
      if (c.nodeType !== 1) { node.removeChild(c); return; }
      var tag = c.nodeName.toLowerCase();
      if (DROP.test(tag)) { node.removeChild(c); return; }
      if (tag === 'font' || tag === 'center' || tag === 'h1') {
        var n = doc.createElement(tag === 'h1' ? 'h2' : tag === 'center' ? 'div' : 'span'), st = '';
        if (tag === 'center') st = 'text-align: center';
        if (tag === 'font') {
          if (c.getAttribute('color')) st += 'color: ' + c.getAttribute('color') + ';';
          if (FONT_SIZE[c.getAttribute('size')]) st += 'font-size: ' + FONT_SIZE[c.getAttribute('size')] + ';';
        }
        if (c.getAttribute('style')) st += ';' + c.getAttribute('style');
        if (st) n.setAttribute('style', st);
        while (c.firstChild) n.appendChild(c.firstChild);
        node.replaceChild(n, c); c = n; tag = n.nodeName.toLowerCase();
      }
      if (ALLOW.indexOf(tag) < 0) {
        walk(doc, c);
        while (c.firstChild) node.insertBefore(c.firstChild, c);
        node.removeChild(c); return;
      }
      var style = c.getAttribute('style') || '', align = c.getAttribute('align') || '';
      if (/^(left|right|center|justify)$/i.test(align)) style += ';text-align:' + align;
      var href = tag === 'a' ? (c.getAttribute('href') || '').trim() : '';
      Array.prototype.slice.call(c.attributes).forEach(function (a) { c.removeAttribute(a.name); });
      style = cleanStyle(style);
      if (style) c.setAttribute('style', style);
      if (tag === 'a') {
        if (/^https?:\/\/[^\s<>"']+$/i.test(href)) { c.setAttribute('href', href); c.setAttribute('target', '_blank'); c.setAttribute('rel', 'noopener noreferrer'); }
        else { walk(doc, c); while (c.firstChild) node.insertBefore(c.firstChild, c); node.removeChild(c); return; }
      }
      walk(doc, c);
    });
  }
  function sanitizeHtml(html) {
    var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
    walk(doc, doc.body);
    return doc.body.innerHTML;
  }
  /* ---------- 讀檔：把 .html 檔的 <style> 規則搬到各元素上，格式才不會在清理時被丟掉 ----------
     例如 Google 文件、Word 存成網頁時，粗體、顏色、置中都寫在 <style> 的 class 規則裡 */
  function inlineCss(doc) {
    var css = [].map.call(doc.querySelectorAll('style'), function (s) { return s.textContent; }).join('\n');
    css = css.replace(/\/\*[\s\S]*?\*\//g, '').replace(/@[a-z-]+[^{;]*;/gi, '').replace(/@[a-z-]+[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/gi, '');
    var re = /([^{}]+)\{([^{}]*)\}/g, m;
    while ((m = re.exec(css))) {
      var decl = m[2].trim(); if (!decl) continue;
      m[1].split(',').forEach(function (sel) {
        sel = sel.trim(); if (!sel || /^(html|body|\*)$/i.test(sel)) return;
        try { [].forEach.call(doc.body.querySelectorAll(sel), function (e) { e.__css = (e.__css || '') + decl + ';'; }); } catch (x) { /* 看不懂的選擇器就跳過 */ }
      });
    }
    [].forEach.call(doc.body.querySelectorAll('*'), function (e) { if (e.__css) e.setAttribute('style', e.__css + (e.getAttribute('style') || '')); });
  }
  // 清理後再整理：最常見的字級當作「一般大小」拿掉（不然每段都會被寫死字級）；純黑字、純白底也拿掉（深色模式才看得到字）
  function tidyImported(root) {
    var cnt = {}, best = '', n = 0;
    [].forEach.call(root.querySelectorAll('[style]'), function (e) {
      var fs = e.style.fontSize; if (fs && e.textContent.trim()) { cnt[fs] = (cnt[fs] || 0) + e.textContent.length; }
    });
    for (var k in cnt) if (cnt[k] > n) { n = cnt[k]; best = k; }
    [].forEach.call(root.querySelectorAll('[style]'), function (e) {
      if (best && e.style.fontSize === best) e.style.removeProperty('font-size');
      if (/^(#000(000)?|black|rgb\(0, ?0, ?0\))$/i.test(e.style.color)) e.style.removeProperty('color');
      if (/^(#fff(fff)?|white|rgb\(255, ?255, ?255\)|transparent|rgba\(0, ?0, ?0, ?0\))$/i.test(e.style.backgroundColor)) e.style.removeProperty('background-color');
      if (e.style.fontWeight === '400' || e.style.fontWeight === 'normal') e.style.removeProperty('font-weight');
      if (e.style.fontStyle === 'normal') e.style.removeProperty('font-style');
      if (e.style.textDecorationLine === 'none' || e.style.textDecoration === 'none') { e.style.removeProperty('text-decoration'); e.style.removeProperty('text-decoration-line'); }
      if (e.style.textAlign === 'left') e.style.removeProperty('text-align');
      if (!e.getAttribute('style').trim()) e.removeAttribute('style');
    });
    // 沒有任何樣式、只是包著文字的 <span> 拆掉，HTML 比較乾淨
    [].forEach.call(root.querySelectorAll('span:not([style])'), function (e) { while (e.firstChild) e.parentNode.insertBefore(e.firstChild, e); e.parentNode.removeChild(e); });
  }
  function importHtml(t) {
    var doc = new DOMParser().parseFromString(t, 'text/html');
    inlineCss(doc);
    walk(doc, doc.body);
    tidyImported(doc.body);
    return doc.body.innerHTML.trim();
  }
  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function plainToHtml(t) {
    t = String(t).replace(/\r\n?/g, '\n').trim();
    if (!t) return '';
    return t.split(/\n{2,}/).map(function (p) { return '<p>' + esc(p).replace(/\n/g, '<br>') + '</p>'; }).join('\n');
  }
  var LOOKS_HTML = /<\/?(p|br|b|strong|i|em|u|s|del|strike|span|div|h[1-6]|ul|ol|li|blockquote|hr|a|font|center|mark|sub|sup|small|pre|code)(\s[^>]*)?\/?>/i;

  /* ---------- 編輯器 ---------- */
  var TEXT_COLORS = [['紅', '#e5484d'], ['橘', '#f76b15'], ['黃', '#d9a400'], ['綠', '#30a46c'], ['青', '#12a594'], ['藍', '#3e63dd'], ['紫', '#8e4ec6'], ['粉', '#d6409f'], ['灰', '#8b8d98']];
  var MARKS = [['黃', 'rgba(255, 208, 0, 0.4)'], ['綠', 'rgba(48, 200, 110, 0.35)'], ['粉', 'rgba(255, 90, 170, 0.35)'], ['藍', 'rgba(70, 130, 255, 0.35)'], ['取消', 'transparent']];

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }

  function init(box) {
    var ta = box.querySelector('textarea');
    if (!ta || box._re) return;
    box._re = true;
    var sep = box.getAttribute('data-sep') || 'p', cls = box.getAttribute('data-class') || 'story-body', wantFile = box.getAttribute('data-file') === '1';
    var bar = el('div', 're-bar'), area = el('div', 're-area ' + cls);
    area.contentEditable = 'true'; area.spellcheck = false;
    area.setAttribute('role', 'textbox'); area.setAttribute('aria-multiline', 'true');
    area.innerHTML = sanitizeHtml(ta.value);
    ta.hidden = true;
    box.insertBefore(bar, ta); box.insertBefore(area, ta);
    var src = false, saved = null;

    document.addEventListener('selectionchange', function () {
      var s = window.getSelection();
      if (s && s.rangeCount && area.contains(s.anchorNode)) saved = s.getRangeAt(0).cloneRange();
    });
    function restore() {
      area.focus();
      if (saved) { var s = window.getSelection(); s.removeAllRanges(); s.addRange(saved); }
    }
    function cmd(name, val) {
      if (src) return;
      restore();
      try { document.execCommand('defaultParagraphSeparator', false, sep); document.execCommand('styleWithCSS', false, true); } catch (e) { /* 忽略 */ }
      document.execCommand(name, false, val == null ? null : val);
      area.focus();
    }
    function btn(label, title, fn, cls2) {
      var b = el('button', 're-b re-fmt' + (cls2 ? ' ' + cls2 : ''), label);
      b.type = 'button'; b.title = title; b.setAttribute('aria-label', title);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', fn);
      return b;
    }
    function group(items) { var g = el('span', 're-g re-fmt'); items.forEach(function (i) { g.appendChild(i); }); bar.appendChild(g); return g; }
    function sel(title, opts, fn) {
      var s = el('select', 're-sel re-fmt'); s.title = title; s.setAttribute('aria-label', title);
      opts.forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; s.appendChild(op); });
      s.addEventListener('change', function () { if (s.value !== '') fn(s.value); s.selectedIndex = 0; });
      return s;
    }
    function swatches(list, title, fn, custom) {
      var g = el('span', 're-g re-fmt re-sws');
      g.appendChild(el('span', 're-lab', title));
      list.forEach(function (c) {
        var b = el('button', 're-sw'); b.type = 'button'; b.title = title + '：' + c[0]; b.setAttribute('aria-label', title + c[0]);
        if (c[1] === 'transparent') { b.className += ' none'; b.textContent = '×'; } else b.style.background = c[1];
        b.addEventListener('mousedown', function (e) { e.preventDefault(); });
        b.addEventListener('click', function () { fn(c[1]); });
        g.appendChild(b);
      });
      if (custom) {
        var i = el('input', 're-color'); i.type = 'color'; i.value = '#e5484d'; i.title = title + '：自訂顏色'; i.setAttribute('aria-label', title + '自訂顏色');
        i.addEventListener('change', function () { fn(i.value); });
        g.appendChild(i);
      }
      bar.appendChild(g);
    }
    function link() {
      var u = window.prompt('連結網址（要 http:// 或 https:// 開頭）。留空代表移除連結', 'https://');
      if (u === null) return;
      u = u.trim();
      if (u === '' || u === 'https://') { cmd('unlink'); return; }
      if (!/^https?:\/\/\S+$/i.test(u)) { window.alert('網址要以 http:// 或 https:// 開頭'); return; }
      cmd('createLink', u);
    }

    group([
      btn('B', '粗體（Ctrl+B）', function () { cmd('bold'); }, 're-bold'),
      btn('I', '斜體（Ctrl+I）', function () { cmd('italic'); }, 're-ital'),
      btn('U', '底線（Ctrl+U）', function () { cmd('underline'); }, 're-und'),
      btn('S', '刪除線', function () { cmd('strikeThrough'); }, 're-strk')
    ]);
    swatches(TEXT_COLORS, '文字色', function (c) { cmd('foreColor', c); }, true);
    swatches(MARKS, '螢光筆', function (c) { cmd('hiliteColor', c); }, false);
    group([
      sel('字級', [['', '字級'], ['2', '小'], ['3', '一般'], ['5', '大'], ['6', '特大']], function (v) { cmd('fontSize', v); }),
      sel('段落樣式', [['', '段落'], ['p', '內文'], ['h2', '大標題'], ['h3', '小標題'], ['blockquote', '引用']], function (v) { cmd('formatBlock', '<' + v + '>'); })
    ]);
    group([
      btn('靠左', '靠左對齊', function () { cmd('justifyLeft'); }),
      btn('置中', '置中', function () { cmd('justifyCenter'); }),
      btn('靠右', '靠右對齊', function () { cmd('justifyRight'); })
    ]);
    group([
      btn('• 清單', '項目清單', function () { cmd('insertUnorderedList'); }),
      btn('1. 清單', '編號清單', function () { cmd('insertOrderedList'); }),
      btn('分隔線', '插入分隔線', function () { cmd('insertHorizontalRule'); }),
      btn('連結', '插入連結（Ctrl+K）', link)
    ]);
    group([
      btn('清除格式', '清除選取範圍的格式與連結', function () { cmd('removeFormat'); cmd('unlink'); }),
      btn('復原', '復原', function () { cmd('undo'); }),
      btn('重做', '重做', function () { cmd('redo'); })
    ]);

    var tail = el('span', 're-g');
    var srcBtn = el('button', 're-b', 'HTML 原始碼'); srcBtn.type = 'button'; srcBtn.title = '切換成直接編輯 HTML';
    srcBtn.addEventListener('click', function () {
      if (!src) {
        ta.value = area.innerHTML;
        area.hidden = true; ta.hidden = false; src = true;
        bar.classList.add('src'); srcBtn.textContent = '回到編輯器'; ta.focus();
      } else {
        area.innerHTML = sanitizeHtml(ta.value);
        ta.hidden = true; area.hidden = false; src = false; saved = null;
        bar.classList.remove('src'); srcBtn.textContent = 'HTML 原始碼';
      }
    });
    tail.appendChild(srcBtn);
    if (wantFile) {
      var fb = el('button', 're-b', '讀取檔案'); fb.type = 'button'; fb.title = '讀取 .html／.txt／.md 檔（純文字會自動分段）';
      var fi = el('input'); fi.type = 'file'; fi.accept = '.html,.htm,.txt,.md,.markdown,text/html,text/plain'; fi.hidden = true;
      fb.addEventListener('click', function () { fi.click(); });
      // 讀進 .html／.txt／.md：HTML 會保留格式（連 <style> 裡的規則也會搬過來），純文字自動分段
      var loadFile = function (f) {
        if (!f) return;
        if (!/\.(html?|txt|md|markdown)$/i.test(f.name) && !/^text\//.test(f.type)) { window.alert('只能讀 .html、.txt、.md 檔'); return; }
        var cur = src ? ta.value : area.textContent;
        if (cur.trim() !== '' && !window.confirm('目前的內容會被「' + f.name + '」取代，確定嗎？')) return;
        var r = new FileReader();
        r.onload = function () {
          var t = String(r.result || '').replace(/^\uFEFF/, '');
          var html = LOOKS_HTML.test(t) ? importHtml(t) : plainToHtml(t);
          if (src) ta.value = html; else area.innerHTML = html;
        };
        r.readAsText(f, 'UTF-8');
      };
      fi.addEventListener('change', function () { var f = fi.files && fi.files[0]; fi.value = ''; loadFile(f); });
      tail.appendChild(fb); tail.appendChild(fi);
      // 把檔案拖到這一頁的任何地方也能讀進來
      var isTextFile = function (e) {
        var dt = e.dataTransfer; if (!dt || [].indexOf.call(dt.types || [], 'Files') < 0) return false;
        var it = dt.items && dt.items[0];
        return !it || it.kind !== 'file' || !it.type || /^text\/(html|plain|markdown|x-markdown)$/.test(it.type);   // 拖曳時看不到檔名，只能看類型
      };
      var ov = null;
      var hideOv = function () { if (ov) { ov.parentNode.removeChild(ov); ov = null; } };
      if (!window.__richDrop) {
        window.__richDrop = true;
        window.addEventListener('dragover', function (e) {
          if (!isTextFile(e)) return;
          e.preventDefault(); e.dataTransfer.dropEffect = 'copy';
          if (!ov) { ov = el('div', 'dropall'); ov.appendChild(el('div', '', '放開就把這個檔案讀進全文（.html／.txt／.md）')); document.body.appendChild(ov); }
        });
        window.addEventListener('dragleave', function (e) { if (!e.relatedTarget) hideOv(); });
        window.addEventListener('drop', function (e) {
          hideOv();
          if (!isTextFile(e)) return;
          e.preventDefault();
          loadFile(e.dataTransfer.files[0]);
          box.scrollIntoView({ block: 'start', behavior: 'smooth' });
        });
      }
    }
    bar.appendChild(tail);

    // 貼上只收純文字（避免從網頁帶進一堆樣式）；拖曳進來的也一樣
    area.addEventListener('paste', function (e) {
      e.preventDefault();
      var t = (e.clipboardData || window.clipboardData).getData('text/plain');
      if (t) document.execCommand('insertText', false, t);
    });
    area.addEventListener('drop', function (e) {
      if (wantFile && e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) return;   // 拖檔案進來：交給上面的讀檔處理
      e.preventDefault();
      var t = e.dataTransfer && e.dataTransfer.getData('text/plain');
      if (t) { area.focus(); document.execCommand('insertText', false, t); }
    });
    area.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k') { e.preventDefault(); link(); }
    });
    area.addEventListener('focus', function () { try { document.execCommand('defaultParagraphSeparator', false, sep); } catch (e) { /* 忽略 */ } });

    var form = box.closest('form');
    if (form) form.addEventListener('submit', function () {
      if (src) return;
      var empty = area.textContent.trim() === '' && !area.querySelector('hr');
      ta.value = empty ? '' : area.innerHTML;
    });
  }

  function boot() { Array.prototype.forEach.call(document.querySelectorAll('[data-rich]'), init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
