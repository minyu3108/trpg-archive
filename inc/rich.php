<?php
/**
 * 站內富文字（故事全文、BGM 歌詞）。內容存成 HTML，儲存和顯示前都會過一次白名單清理，
 * 只留下安全的標籤與樣式（粗體、斜體、顏色、字級、標題、引用、清單、對齊、連結…），
 * 其他像 <script>、事件屬性（onclick）、<iframe>、javascript: 連結一律拿掉。
 * 舊的純文字內容（沒有任何標籤）會在讀取時自動轉成段落，不需要手動搬資料。
 */
function rich_looks_html($s) {
    return (bool)preg_match('/<\/?(p|br|b|strong|i|em|u|s|del|strike|span|div|h[1-6]|ul|ol|li|blockquote|hr|a|font|center|mark|sub|sup|small|pre|code)(\s[^>]*)?\/?>/i', (string)$s);
}

/** 純文字 → HTML：空一行分段，段內換行保留 */
function rich_plain_to_html($s) {
    $s = trim(str_replace(["\r\n", "\r"], "\n", (string)$s));
    if ($s === '') return '';
    $out = [];
    foreach (preg_split('/\n{2,}/', $s) as $p) $out[] = '<p>' . str_replace("\n", '<br>', h($p)) . '</p>';
    return implode("\n", $out);
}

function rich_style_clean($css) {
    $keep = [];
    foreach (explode(';', (string)$css) as $decl) {
        $pos = strpos($decl, ':');
        if ($pos === false) continue;
        $p = strtolower(trim(substr($decl, 0, $pos)));
        $v = trim(substr($decl, $pos + 1));
        $ok = false;
        if ($p === 'color' || $p === 'background-color' || $p === 'background') {
            $p = $p === 'background' ? 'background-color' : $p;
            $ok = preg_match('/^(#[0-9a-f]{3,8}|rgba?\(\s*\d{1,3}\s*(,\s*\d{1,3}\s*){2}(,\s*(0|1|0?\.\d+)\s*)?\)|[a-z]{3,20})$/i', $v);
        } elseif ($p === 'text-align') {
            $ok = preg_match('/^(left|right|center|justify)$/i', $v);
        } elseif ($p === 'font-size') {
            $ok = preg_match('/^((xx?x?-)?(small|large)|medium|\d{1,3}(\.\d+)?(px|pt|em|rem|%))$/i', $v);
        } elseif ($p === 'font-weight') {
            $ok = preg_match('/^(normal|bold|bolder|lighter|[1-9]00)$/i', $v);
        } elseif ($p === 'font-style') {
            $ok = preg_match('/^(normal|italic)$/i', $v);
        } elseif ($p === 'text-decoration' || $p === 'text-decoration-line') {
            $ok = preg_match('/^(none|(underline|line-through)( (underline|line-through))?)$/i', $v);
        } elseif ($p === 'letter-spacing') {
            $ok = preg_match('/^-?\d{1,2}(\.\d+)?(px|em)$/i', $v);
        }
        if ($ok) $keep[$p] = $v;
    }
    $o = '';
    foreach ($keep as $p => $v) $o .= $p . ': ' . $v . '; ';
    return trim($o);
}

function rich_walk(DOMNode $node) {
    static $drop = ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'form', 'input', 'button', 'textarea', 'select', 'option', 'svg', 'math',
                    'noscript', 'template', 'head', 'title', 'base', 'applet', 'frame', 'frameset', 'audio', 'video', 'source', 'canvas', 'img', 'picture', 'map', 'area'];
    static $allow = ['p', 'br', 'div', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'del', 'strike', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
                     'blockquote', 'hr', 'a', 'mark', 'sub', 'sup', 'small', 'pre', 'code'];
    $kids = [];
    foreach ($node->childNodes as $c) $kids[] = $c;
    foreach ($kids as $c) {
        if ($c->nodeType === XML_TEXT_NODE) continue;
        if ($c->nodeType !== XML_ELEMENT_NODE) { $node->removeChild($c); continue; }
        $tag = strtolower($c->nodeName);
        if (in_array($tag, $drop, true)) { $node->removeChild($c); continue; }
        // 舊式標籤換成現代寫法
        if ($tag === 'font' || $tag === 'center' || $tag === 'h1') {
            $new = $c->ownerDocument->createElement($tag === 'h1' ? 'h2' : ($tag === 'center' ? 'div' : 'span'));
            $style = '';
            if ($tag === 'center') $style = 'text-align: center';
            if ($tag === 'font') {
                $map = ['1' => 'x-small', '2' => 'small', '3' => 'medium', '4' => 'large', '5' => 'x-large', '6' => 'xx-large', '7' => 'xx-large'];
                if ($c->hasAttribute('color')) $style .= 'color: ' . $c->getAttribute('color') . ';';
                if ($c->hasAttribute('size') && isset($map[$c->getAttribute('size')])) $style .= 'font-size: ' . $map[$c->getAttribute('size')] . ';';
            }
            if ($c->hasAttribute('style')) $style .= ';' . $c->getAttribute('style');
            if ($style !== '') $new->setAttribute('style', $style);
            while ($c->firstChild) $new->appendChild($c->firstChild);
            $node->replaceChild($new, $c);
            $c = $new; $tag = strtolower($c->nodeName);
        }
        if (!in_array($tag, $allow, true)) {           // 不認得的標籤：拿掉標籤、保留裡面的內容
            rich_walk($c);
            while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
            $node->removeChild($c);
            continue;
        }
        // 屬性：只留 style（過濾後）與 a 的 href
        $style = $c->hasAttribute('style') ? $c->getAttribute('style') : '';
        if ($c->hasAttribute('align') && preg_match('/^(left|right|center|justify)$/i', $c->getAttribute('align'))) $style .= ';text-align:' . $c->getAttribute('align');
        $href = ($tag === 'a' && $c->hasAttribute('href')) ? trim($c->getAttribute('href')) : '';
        $names = [];
        foreach ($c->attributes as $a) $names[] = $a->nodeName;
        foreach ($names as $nm) $c->removeAttribute($nm);
        $style = rich_style_clean($style);
        if ($style !== '') $c->setAttribute('style', $style);
        if ($tag === 'a') {
            if (preg_match('#^https?://[^\s<>"\']+$#i', $href)) {
                $c->setAttribute('href', $href);
                $c->setAttribute('target', '_blank');
                $c->setAttribute('rel', 'noopener noreferrer');
            } else {                                   // 沒有安全的網址：不要留下連結
                rich_walk($c);
                while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
                $node->removeChild($c);
                continue;
            }
        }
        rich_walk($c);
    }
}

function rich_sanitize($html) {
    $html = trim((string)$html);
    if ($html === '') return '';
    if (!class_exists('DOMDocument')) return rich_plain_to_html(strip_tags($html));
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="rich-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = null;
    foreach ($doc->getElementsByTagName('div') as $d) { $root = $d; break; }
    if (!$root) return '';
    rich_walk($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return trim($out);
}

/** 存檔用：純文字先轉成段落，再清理 */
function rich_clean($s) {
    $s = (string)$s;
    if (trim($s) === '') return '';
    return rich_sanitize(rich_looks_html($s) ? $s : rich_plain_to_html($s));
}

/** 顯示用（舊的純文字也能正常顯示） */
function rich_render($s) { return rich_clean($s); }

/** 匯出／搜尋用：去掉標籤、保留換行的純文字 */
function rich_to_text($s) {
    $s = (string)$s;
    if (!rich_looks_html($s)) return $s;
    $s = preg_replace('/<br\s*\/?>/i', "\n", $s);
    $s = preg_replace('/<\/(p|div|li|h[1-6]|blockquote|pre|ul|ol)>/i', "\n", $s);
    $s = preg_replace('/<hr\s*\/?>/i', "\n----\n", $s);
    return trim(html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8'));
}

/** 後台編輯器欄位：先放一個普通的 textarea（沒有 JS 時也能直接改 HTML），richedit.js 會把它升級成所見即所得編輯器 */
function rich_editor_field($name, $label, $value, array $o = []) {
    $cls = $o['class'] ?? 'story-body';
    $sep = $o['sep'] ?? 'p';
    $file = !empty($o['file']) ? '1' : '0';
    $rows = (int)($o['rows'] ?? 16);
    return '<div class="field rich" data-rich data-class="' . h($cls) . '" data-sep="' . h($sep) . '" data-file="' . $file . '">'
        . '<span class="lbl">' . $label . '</span>'
        . '<textarea name="' . h($name) . '" rows="' . $rows . '" class="mono">' . h(rich_clean($value)) . '</textarea></div>';
}


/**
 * 在清理過的內文的第 N 段後面插入 HTML（$at[N] = 要插入的 HTML；N = 0 放在最前面，超過段數就放最後）。
 * 一段＝最外層的一個標籤（段落、標題、引用…）。
 */
function rich_insert_after($html, array $at) {
    if (!$at) return $html;
    ksort($at);
    if (!class_exists('DOMDocument') || trim($html) === '') return implode('', $at) . $html;
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="rich-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = null;
    foreach ($doc->getElementsByTagName('div') as $d) { $root = $d; break; }
    if (!$root) return implode('', $at) . $html;
    $out = isset($at[0]) ? $at[0] : '';
    $n = 0;
    $total = 0;
    foreach ($root->childNodes as $c) if ($c->nodeType === XML_ELEMENT_NODE || trim($c->textContent) !== '') $total++;
    foreach ($root->childNodes as $c) {
        $out .= $doc->saveHTML($c);
        if ($c->nodeType === XML_ELEMENT_NODE || trim($c->textContent) !== '') {
            $n++;
            if (isset($at[$n])) $out .= $at[$n];
        }
    }
    foreach ($at as $k => $frag) if ($k > $total) $out .= $frag;
    return $out;
}
