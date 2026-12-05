<?php
/** 常用網站：可以另外標角色、劇本／活動（選填）。有標的會出現在那個角色頁、劇本頁；沒標的就是一般網站 */

/** 一張連結卡片（常用網站頁、角色頁、劇本頁共用）。$tags＝這個連結標的角色和劇本；$hide＝目前這頁本身（不用再顯示） */
function link_card_html($r, $tags = null, $hide = []) {
    $host = parse_url($r['url'], PHP_URL_HOST);
    $o = '<a class="lc-main" href="' . h($r['url']) . '" target="_blank" rel="noopener noreferrer" title="' . h($r['title'] . "\n" . ($host ? preg_replace('/^www\./', '', $host) : $r['url']) . ($r['note'] !== '' ? '｜' . $r['note'] : '')) . '">'
       . '<span class="lc-ico" aria-hidden="true">' . h(mb_strtoupper(mb_substr($r['title'], 0, 1)))
       . ($host ? '<img src="https://www.google.com/s2/favicons?domain=' . h(rawurlencode($host)) . '&amp;sz=64" alt="" width="24" height="24" referrerpolicy="no-referrer" onerror="this.remove()">' : '') . '</span>'
       . '<span class="lc-txt"><strong class="lc-title">' . h($r['title']) . '</strong>'
       . '<span class="lc-sub">' . h($host ? preg_replace('/^www\./', '', $host) : $r['url']) . ($r['note'] !== '' ? ' · ' . h($r['note']) : '') . '</span></span></a>';
    if ($tags && ($tags['chars'] || $tags['sc'])) {
        $o .= '<div class="lc-tags">';
        foreach ($tags['chars'] as $c) if (($hide['c'] ?? 0) !== (int)$c['id']) $o .= '<a class="pl" href="' . h(url('character.php?id=' . (int)$c['id'])) . '">' . h($c['name']) . '</a>';
        foreach ($tags['sc'] as $s) if (($hide['sc'] ?? 0) !== (int)$s['id']) $o .= '<a class="sc-tag" href="' . h(url('scenario.php?id=' . (int)$s['id'])) . '"># ' . h($s['name']) . '</a>';
        $o .= '</div>';
    }
    return $o;
}

/** 連結 id 陣列 → [id => ['chars' => [[id,name]…], 'sc' => [[id,name]…]]] */
function link_tags(array $ids) {
    $ids = ids($ids); $out = [];
    foreach ($ids as $i) $out[$i] = ['chars' => [], 'sc' => []];
    if (!$ids) return $out;
    $in = implode(',', $ids); $pdo = db();
    foreach ($pdo->query("SELECT lc.link_id, c.id, c.name FROM link_characters lc JOIN characters c ON c.id = lc.character_id WHERE lc.link_id IN ($in) ORDER BY c.sort_order, c.id") as $r)
        $out[(int)$r['link_id']]['chars'][] = ['id' => (int)$r['id'], 'name' => $r['name']];
    foreach ($pdo->query("SELECT ls.link_id, s.id, s.name FROM link_scenarios ls JOIN scenarios s ON s.id = ls.scenario_id WHERE ls.link_id IN ($in) ORDER BY s.name") as $r)
        $out[(int)$r['link_id']]['sc'][] = ['id' => (int)$r['id'], 'name' => $r['name']];
    return $out;
}

/** 整批換掉某個連結的角色和劇本標籤。$scText＝「A、B」 */
function save_link_tags($linkId, array $charIds, $scText) {
    $pdo = db(); $linkId = (int)$linkId;
    // 只刪掉拿掉的、補上新加的；原本就有的保留（角色頁、劇本頁排好的順序才不會跑掉）
    $cs = ids($charIds);
    $pdo->prepare('DELETE FROM link_characters WHERE link_id = ?' . ($cs ? ' AND character_id NOT IN (' . implode(',', $cs) . ')' : ''))->execute([$linkId]);
    $ic = $pdo->prepare('INSERT IGNORE INTO link_characters (link_id, character_id) SELECT ?, id FROM characters WHERE id = ?');
    foreach ($cs as $c) $ic->execute([$linkId, $c]);
    $names = array_values(array_filter(array_map('trim', preg_split('/[、,，;；\n]+/u', (string)$scText))));
    $ss = array_map('intval', scenario_ids_for(array_map(function ($n) { return mb_substr($n, 0, 100); }, $names)));
    $pdo->prepare('DELETE FROM link_scenarios WHERE link_id = ?' . ($ss ? ' AND scenario_id NOT IN (' . implode(',', $ss) . ')' : ''))->execute([$linkId]);
    $is = $pdo->prepare('INSERT IGNORE INTO link_scenarios (link_id, scenario_id) VALUES (?, ?)');
    foreach ($ss as $s) $is->execute([$linkId, $s]);
}

/** 角色完整編輯頁的「相關連結」：$ids／$titles／$urls 是同樣長度的陣列（id 0＝新網站）。
 *  有改名稱、網址就更新；新網址就新增到常用網站（未分類）；表單上拿掉的只取消這位角色的標記，網站本身保留 */
function save_char_links($charId, array $ids, array $titles, array $urls) {
    $pdo = db(); $charId = (int)$charId; $keep = [];
    $tag = $pdo->prepare('INSERT INTO link_characters (link_id, character_id, sort) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE sort = VALUES(sort)');   // 表單上的順序就是角色頁的順序
    foreach (array_values($urls) as $i => $u) {
        $u = trim((string)$u);
        if ($u === '') continue;
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $u)) $u = 'https://' . $u;
        if (!preg_match('#^https?://\S+$#i', $u)) continue;
        $u = mb_substr($u, 0, 500);
        $t = mb_substr(trim((string)($titles[$i] ?? '')), 0, 100);
        $lid = (int)($ids[$i] ?? 0);
        if ($t === '') { $t = link_page_title($u); if ($t === '') $t = link_host_name($u); $t = mb_substr($t, 0, 100); }
        if ($lid) {
            $pdo->prepare('UPDATE links SET title = ?, url = ? WHERE id = ?')->execute([$t, $u, $lid]);
        } else {
            $q = $pdo->prepare('SELECT id FROM links WHERE url = ?'); $q->execute([$u]);
            $lid = (int)$q->fetchColumn();   // 同一個網址已經在常用網站裡，就直接標上，不重複新增
            if (!$lid) { $pdo->prepare('INSERT INTO links (title, url, category, note, sort_order) VALUES (?, ?, \'\', \'\', 0)')->execute([$t, $u]); $lid = (int)$pdo->lastInsertId(); }
        }
        if (in_array($lid, $keep, true)) continue;
        $keep[] = $lid;
        $tag->execute([$lid, $charId, count($keep)]);
    }
    $pdo->prepare('DELETE FROM link_characters WHERE character_id = ?' . ($keep ? ' AND link_id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : ''))->execute([$charId]);
}

/** 標了某位角色／某個劇本的連結 */
function links_for($type, $id) {
    $t = $type === 'c' ? ['link_characters', 'character_id'] : ['link_scenarios', 'scenario_id'];
    $st = db()->prepare("SELECT l.* FROM links l JOIN {$t[0]} x ON x.link_id = l.id WHERE x.{$t[1]} = ? ORDER BY (x.sort = 0), x.sort, l.sort_order, l.title, l.id");
    $st->execute([(int)$id]);
    return $st->fetchAll();
}

/** 角色頁、劇本頁用的一行小連結（網站圖示＋名稱）。$addHref＝後台「＋ 新增」的網址，空字串就不顯示 */
function link_chips_html(array $links, $addHref = '', $icons = true) {
    if (!$links && $addHref === '') return '';
    $o = '<div class="lk-chips"><span class="dim">連結</span>';
    $show = count($links) > 5 ? 4 : 5;   // 太多時先顯示 4 個，其他收在「＋N」裡
    foreach ($links as $i => $r) {
        $host = parse_url($r['url'], PHP_URL_HOST);
        $tip = ($host ? preg_replace('/^www\./', '', $host) : $r['url']) . ($r['note'] !== '' ? '｜' . $r['note'] : '');
        $o .= '<a class="lk-chip' . ($i >= $show ? ' lk-x' : '') . '" href="' . h($r['url']) . '" target="_blank" rel="noopener noreferrer" title="' . h($r['title'] . "\n" . $tip) . '">'
            . ($icons && $host ? '<img src="https://www.google.com/s2/favicons?domain=' . h(rawurlencode($host)) . '&amp;sz=32" alt="" width="14" height="14" referrerpolicy="no-referrer" onerror="this.remove()">' : '')
            . h($r['title']) . '</a>';
    }
    if (count($links) > $show) $o .= '<button type="button" class="lk-chip lk-tog" data-more="還有 ' . (count($links) - $show) . ' 個 ▾">還有 ' . (count($links) - $show) . ' 個 ▾</button>';
    if ($addHref !== '') $o .= '<a class="lk-chip lk-add" href="' . h($addHref) . '" title="新增一個和這裡相關的網站" aria-label="新增連結">＋</a>';
    return $o . '</div>';
}

/** 抓網頁標題當網站名稱。依序用 og:title、<title>、og:site_name；抓不到就回傳空字串（呼叫端再用網域名稱） */
function link_page_title($url) {
    if (!function_exists('curl_init') || !preg_match('#^https?://#i', $url)) return '';
    if (function_exists('youtube_id') && function_exists('youtube_title') && youtube_id($url)) {
        $t = youtube_title($url);
        if ($t !== '') return mb_substr($t, 0, 100);
    }
    if (!function_exists('ca_bundle')) require_once __DIR__ . '/images.php';
    $buf = ''; $type = '';
    $ch = curl_init($url);
    $opt = [CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: zh-TW,zh;q=0.9,en;q=0.8'],
            // 只讀前面一段（標題都在 <head> 裡），讀夠了就停，不用下載整頁
            CURLOPT_WRITEFUNCTION => function ($ch, $d) use (&$buf) { $buf .= $d; return strlen($buf) > 400000 ? 0 : strlen($d); },
            CURLOPT_HEADERFUNCTION => function ($ch, $h) use (&$type) { if (stripos($h, 'content-type:') === 0) $type = trim(substr($h, 13)); return strlen($h); }];
    if (ca_bundle() !== '') $opt[CURLOPT_CAINFO] = ca_bundle();
    curl_setopt_array($ch, $opt);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    // 錯誤頁（404、被防機器人擋下的 403…）的標題不是網站名稱
    if ($buf === '' || $code >= 400 || ($type !== '' && stripos($type, 'html') === false)) return '';
    // 編碼：先看回應標頭，再看 <meta charset>；不是 UTF-8 的（例如 Big5）轉成 UTF-8
    $hcs = preg_match('/charset=["\']?([\w-]+)/i', $type, $m) ? $m[1] : '';
    $mcs = preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', $buf, $m) ? $m[1] : '';
    if (!mb_check_encoding($buf, 'UTF-8') || ($hcs === '' && $mcs !== '')) {
        foreach ([$hcs, $mcs] as $cs) {
            if ($cs === '' || !strcasecmp($cs, 'utf-8') || !strcasecmp($cs, 'utf8')) continue;
            $c = @mb_convert_encoding($buf, 'UTF-8', $cs);
            if (is_string($c) && $c !== '') { $buf = $c; break; }
        }
    }
    $meta = function ($prop) use ($buf) {
        if (preg_match('/<meta[^>]+(?:property|name)=["\']' . $prop . '["\'][^>]*content=["\']([^"\']*)/i', $buf, $m)) return $m[1];
        if (preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . $prop . '["\']/i', $buf, $m)) return $m[1];
        return '';
    };
    $tt = preg_match('#<title[^>]*>(.*?)</title>#is', $buf, $m) ? $m[1] : '';
    foreach ([$meta('og:title'), $tt, $meta('og:site_name')] as $t) {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode((string)$t, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($t !== '' && mb_check_encoding($t, 'UTF-8')) return mb_substr($t, 0, 100);
    }
    return '';
}

/** 從網站名稱找出角色（比對角色名稱與別名，規則同上傳圖片時的自動標記）。回傳 [ids, names] */
function link_detect_chars($title) {
    if (!function_exists('detect_characters')) require_once __DIR__ . '/images.php';
    return detect_characters((string)$title);
}

/** 抓不到標題時的名稱：網域（去掉 www.） */
function link_host_name($url) {
    $h = (string)parse_url($url, PHP_URL_HOST);
    return preg_replace('/^www\./', '', $h);
}
