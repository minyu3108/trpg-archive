<?php
/** 影片：YouTube 連結，可標角色與劇本／活動。只存連結，縮圖用 YouTube 的公開縮圖網址，播放時才載入播放器 */

/** 從各種 YouTube 網址取出 11 碼影片 id，不是 YouTube 就回傳空字串 */
function youtube_id($url) {
    $url = trim((string)$url);
    if (preg_match('#^https?://(?:www\.|m\.|music\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/|v/)([A-Za-z0-9_-]{11})#i', $url, $m)) return $m[1];
    if (preg_match('#^https?://youtu\.be/([A-Za-z0-9_-]{11})#i', $url, $m)) return $m[1];
    return '';
}
function youtube_thumb($ytId) { return 'https://i.ytimg.com/vi/' . $ytId . '/hqdefault.jpg'; }

/** 試著用 YouTube oEmbed 取標題（伺服器沒網路或失敗就回傳空字串） */
function youtube_title($url) {
    if (!function_exists('curl_init')) return '';
    $ch = curl_init('https://www.youtube.com/oembed?format=json&url=' . rawurlencode($url));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6, CURLOPT_USERAGENT => 'Mozilla/5.0']);
    $r = curl_exec($ch);
    curl_close($ch);
    $j = $r ? json_decode($r, true) : null;
    return is_array($j) && !empty($j['title']) ? (string)$j['title'] : '';
}

/** 取 YouTube 影片的發布日（YYYY-MM-DD）。讀影片頁面裡的 datePublished；伺服器沒網路、被擋或讀不到就回傳空字串 */
function youtube_publish_date($ytId) {
    if (!function_exists('curl_init') || !preg_match('/^[A-Za-z0-9_-]{11}$/', (string)$ytId)) return '';
    $ch = curl_init('https://www.youtube.com/watch?v=' . $ytId);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
            CURLOPT_HTTPHEADER => ['Accept-Language: en-US,en;q=0.8'], CURLOPT_COOKIE => 'CONSENT=YES+1; SOCS=CAI'];
    if (function_exists('ca_bundle') && ca_bundle() !== '') $opt[CURLOPT_CAINFO] = ca_bundle();
    curl_setopt_array($ch, $opt);
    $html = curl_exec($ch);
    curl_close($ch);
    if (!is_string($html) || $html === '') return '';
    foreach (['#itemprop="datePublished"\s+content="(\d{4}-\d{2}-\d{2})#', '#"publishDate":"(\d{4}-\d{2}-\d{2})#', '#"uploadDate":"(\d{4}-\d{2}-\d{2})#'] as $re) {
        if (preg_match($re, $html, $m)) return $m[1];
    }
    return '';
}

/** 新增或更新影片。$d：url、title、note、shot_at、sort_order，可選 chars（id 陣列）、sc（名稱陣列）。回傳 [id, 錯誤|null] */
function save_video($id, array $d) {
    $url = trim((string)($d['url'] ?? ''));
    if ($url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) $url = 'https://' . $url;
    $yt = youtube_id($url);
    if (!$yt) return [0, '目前只支援 YouTube 連結（youtube.com/watch、youtu.be、shorts 都可以）'];
    $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 200);
    if ($title === '') $title = youtube_title($url);
    if ($title === '') $title = 'YouTube 影片 ' . $yt;
    $date = parse_story_date($d['shot_at'] ?? '');
    if ($date === null || $date === '') $date = youtube_publish_date($yt) ?: null;   // 沒填日期就用 YouTube 的發布日
    if ($date === false) return [0, '日期格式請用 2026-11-16 這樣的寫法'];
    $note = (string)($d['note'] ?? '');
    $sort = (int)($d['sort_order'] ?? 0);
    $pdo = db();
    $id = (int)$id;
    $url = mb_substr($url, 0, 500);
    if ($id) {
        $pdo->prepare('UPDATE videos SET title = ?, url = ?, yt_id = ?, note = ?, shot_at = ?, sort_order = ? WHERE id = ?')->execute([$title, $url, $yt, $note, $date, $sort, $id]);
    } else {
        $pdo->prepare('INSERT INTO videos (title, url, yt_id, note, shot_at, sort_order) VALUES (?, ?, ?, ?, ?, ?)')->execute([$title, $url, $yt, $note, $date, $sort]);
        $id = (int)$pdo->lastInsertId();
    }
    if (array_key_exists('chars', $d)) tag_video($id, (array)$d['chars']);
    if (array_key_exists('sc', $d)) tag_video_scenarios($id, $d['sc']);
    return [$id, null];
}

function tag_video($videoId, array $chars) {
    $pdo = db();
    $pdo->prepare('DELETE FROM video_characters WHERE video_id = ?')->execute([(int)$videoId]);
    $s = $pdo->prepare('INSERT IGNORE INTO video_characters (video_id, character_id) SELECT v.id, c.id FROM videos v, characters c WHERE v.id = ? AND c.id = ?');
    foreach (ids($chars) as $c) $s->execute([(int)$videoId, $c]);
}

function tag_video_scenarios($videoId, $names) {
    if (!is_array($names)) $names = parse_pl($names);
    $pdo = db();
    $pdo->prepare('DELETE FROM video_scenarios WHERE video_id = ?')->execute([(int)$videoId]);
    $ins = $pdo->prepare('INSERT IGNORE INTO video_scenarios (video_id, scenario_id) VALUES (?, ?)');
    foreach (scenario_ids_for($names) as $sid) $ins->execute([(int)$videoId, $sid]);
    cleanup_scenarios();
}

/** 替每支影片附上 chars 與 sc */
function attach_video_tags(array &$rows) {
    foreach ($rows as $k => $r) { $rows[$k]['chars'] = []; $rows[$k]['sc'] = []; }
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $in = implode(',', array_keys($idx));
    foreach (db()->query('SELECT x.video_id, c.id, c.name FROM video_characters x JOIN characters c ON c.id = x.character_id WHERE x.video_id IN (' . $in . ') ORDER BY c.sort_order, c.id') as $t)
        $rows[$idx[(int)$t['video_id']]]['chars'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
    foreach (db()->query('SELECT x.video_id, s.id, s.name FROM video_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.video_id IN (' . $in . ') ORDER BY s.name') as $t)
        $rows[$idx[(int)$t['video_id']]]['sc'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

/** 篩選影片：c 角色 id／'none'、sc 標籤 id／'none'、q。依拍攝日期由新到舊，其次自訂排序。回傳 [列, 總數] */
function video_query(array $f, $page = 1, $per = 60) {
    $where = []; $args = [];
    if (isset($f['c']) && $f['c'] === 'none') $where[] = 'NOT EXISTS (SELECT 1 FROM video_characters x WHERE x.video_id = v.id)';
    elseif (!empty($f['c'])) { $where[] = 'EXISTS (SELECT 1 FROM video_characters x WHERE x.video_id = v.id AND x.character_id = ?)'; $args[] = (int)$f['c']; }
    if (isset($f['sc']) && $f['sc'] === 'none') $where[] = 'NOT EXISTS (SELECT 1 FROM video_scenarios z WHERE z.video_id = v.id)';
    elseif (!empty($f['sc'])) { $where[] = 'EXISTS (SELECT 1 FROM video_scenarios z WHERE z.video_id = v.id AND z.scenario_id = ?)'; $args[] = (int)$f['sc']; }
    if (isset($f['q']) && $f['q'] !== '') {
        $where[] = '(v.title LIKE ? OR v.note LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $args[] = $like; $args[] = $like;
    }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM videos v' . $w);
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $off = max(0, ((int)$page - 1) * (int)$per);
    $st = $pdo->prepare('SELECT v.* FROM videos v' . $w . ' ORDER BY COALESCE(v.shot_at, DATE(v.created_at)) DESC, v.sort_order, v.id ASC LIMIT ' . (int)$per . ' OFFSET ' . (int)$off);
    $st->execute($args);
    $rows = $st->fetchAll();
    attach_video_tags($rows);
    return [$rows, $total];
}

/** 影片卡片（縮圖，點了才載入播放器）。$admin 為 true 時多一個編輯連結 */
function video_card_html($v, $admin) {
    $o = '<article class="vcard" data-bid="' . (int)$v['id'] . '" data-ch="' . h(implode(',', array_map(function ($x) { return (int)$x['id']; }, $v['chars']))) . '" data-sc="' . h(implode('、', array_map(function ($x) { return $x['name']; }, $v['sc']))) . '"><div class="vthumb" data-yt="' . h($v['yt_id']) . '" role="button" tabindex="0" title="點一下播放">'
       . '<img src="' . h(youtube_thumb($v['yt_id'])) . '" alt="' . h($v['title']) . '" loading="lazy"><span class="vplay">▶</span></div>'
       . '<div class="vbody"><h3><a href="' . h($v['url']) . '" target="_blank" rel="noopener noreferrer">' . h($v['title']) . ' ↗</a></h3><div class="smeta">'
       . '<span class="dim">' . h($v['shot_at'] ? $v['shot_at'] : substr((string)$v['created_at'], 0, 10)) . '</span>';
    foreach ($v['sc'] as $x) $o .= '<a class="sc-tag" href="' . h(url('scenario.php?id=' . (int)$x['id'])) . '"># ' . h($x['name']) . '</a>';
    foreach ($v['chars'] as $c) $o .= '<a class="pl" href="' . h(url('character.php?id=' . (int)$c['id'])) . '">' . h($c['name']) . '</a>';
    if ($admin) $o .= '<a class="dim icl" href="' . h(url('admin/video.php?id=' . (int)$v['id'])) . '" title="編輯" aria-label="編輯">' . icon('pen', 14) . '</a>';
    $o .= '</div>';
    if (trim((string)$v['note']) !== '') $o .= '<p class="sum">' . h(mb_strimwidth(trim($v['note']), 0, 140, '…', 'UTF-8')) . '</p>';
    return $o . '</div></article>';
}
