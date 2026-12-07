<?php
/** BGM：YouTube 連結，可標角色與劇本／活動。由全站浮動播放器（shell）播放，換頁不中斷 */

/** 新增或更新 BGM。$d：url、title、note、sort_order，可選 chars（id 陣列）、sc（名稱陣列）。回傳 [id, 錯誤|null] */
function save_bgm($id, array $d) {
    $url = trim((string)($d['url'] ?? ''));
    if ($url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) $url = 'https://' . $url;
    $yt = youtube_id($url);
    if (!$yt) return [0, '目前只支援 YouTube 連結（youtube.com/watch、youtu.be 都可以）'];
    $title = mb_substr(trim((string)($d['title'] ?? '')), 0, 200);
    if ($title === '') $title = youtube_title($url);
    if ($title === '') $title = 'BGM ' . $yt;
    $note = (string)($d['note'] ?? '');
    $sort = (int)($d['sort_order'] ?? 0);
    $pdo = db();
    $id = (int)$id;
    $url = mb_substr($url, 0, 500);
    if ($id) {
        $pdo->prepare('UPDATE bgms SET title = ?, url = ?, yt_id = ?, note = ?, sort_order = ? WHERE id = ?')->execute([$title, $url, $yt, $note, $sort, $id]);
    } else {
        $pdo->prepare('INSERT INTO bgms (title, url, yt_id, note, sort_order) VALUES (?, ?, ?, ?, ?)')->execute([$title, $url, $yt, $note, $sort]);
        $id = (int)$pdo->lastInsertId();
    }
    if (array_key_exists('lyrics', $d) || array_key_exists('lyrics_src', $d)) {
        $pdo->prepare('UPDATE bgms SET lyrics = ?, lyrics_src = ? WHERE id = ?')->execute([mb_substr(rich_clean($d['lyrics'] ?? ''), 0, 400000), mb_substr(trim((string)($d['lyrics_src'] ?? '')), 0, 500), $id]);
    }
    if (array_key_exists('chars', $d)) tag_bgm($id, (array)$d['chars']);
    if (array_key_exists('sc', $d)) tag_bgm_scenarios($id, $d['sc']);
    return [$id, null];
}

function tag_bgm($bgmId, array $chars) {
    $pdo = db();
    $pdo->prepare('DELETE FROM bgm_characters WHERE bgm_id = ?')->execute([(int)$bgmId]);
    $s = $pdo->prepare('INSERT IGNORE INTO bgm_characters (bgm_id, character_id) SELECT b.id, c.id FROM bgms b, characters c WHERE b.id = ? AND c.id = ?');
    foreach (ids($chars) as $c) $s->execute([(int)$bgmId, $c]);
}

function tag_bgm_scenarios($bgmId, $names) {
    if (!is_array($names)) $names = parse_pl($names);
    $pdo = db();
    $pdo->prepare('DELETE FROM bgm_scenarios WHERE bgm_id = ?')->execute([(int)$bgmId]);
    $ins = $pdo->prepare('INSERT IGNORE INTO bgm_scenarios (bgm_id, scenario_id) VALUES (?, ?)');
    foreach (scenario_ids_for($names) as $sid) $ins->execute([(int)$bgmId, $sid]);
    cleanup_scenarios();
}

function attach_bgm_tags(array &$rows) {
    foreach ($rows as $k => $r) { $rows[$k]['chars'] = []; $rows[$k]['sc'] = []; }
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $in = implode(',', array_keys($idx));
    foreach (db()->query('SELECT x.bgm_id, c.id, c.name FROM bgm_characters x JOIN characters c ON c.id = x.character_id WHERE x.bgm_id IN (' . $in . ') ORDER BY c.sort_order, c.id') as $t)
        $rows[$idx[(int)$t['bgm_id']]]['chars'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
    foreach (db()->query('SELECT x.bgm_id, s.id, s.name FROM bgm_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.bgm_id IN (' . $in . ') ORDER BY s.name') as $t)
        $rows[$idx[(int)$t['bgm_id']]]['sc'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

/** 篩選 BGM：c 角色 id／'none'、sc 標籤 id／'none'、q。依自訂排序，其次新加入的在前。回傳 [列, 總數] */
function bgm_query(array $f, $page = 1, $per = 200) {
    $where = []; $args = [];
    if (!empty($f['c']) && is_numeric($f['c'])) { $where[] = 'EXISTS (SELECT 1 FROM bgm_characters x WHERE x.bgm_id = b.id AND x.character_id = ?)'; $args[] = (int)$f['c']; }
    if (isset($f['ct']) && $f['ct'] === 'none') $where[] = 'NOT EXISTS (SELECT 1 FROM bgm_characters y WHERE y.bgm_id = b.id)';
    elseif (isset($f['ct']) && $f['ct'] === 'any') $where[] = 'EXISTS (SELECT 1 FROM bgm_characters y WHERE y.bgm_id = b.id)';
    if (isset($f['sc']) && $f['sc'] === 'none') $where[] = 'NOT EXISTS (SELECT 1 FROM bgm_scenarios z WHERE z.bgm_id = b.id)';
    elseif (!empty($f['sc'])) { $where[] = 'EXISTS (SELECT 1 FROM bgm_scenarios z WHERE z.bgm_id = b.id AND z.scenario_id = ?)'; $args[] = (int)$f['sc']; }
    if (isset($f['q']) && $f['q'] !== '') {
        $where[] = '(b.title LIKE ? OR b.note LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $args[] = $like; $args[] = $like;
    }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM bgms b' . $w);
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $off = max(0, ((int)$page - 1) * (int)$per);
    $st = $pdo->prepare('SELECT b.* FROM bgms b' . $w . ' ORDER BY b.sort_order, b.id DESC LIMIT ' . (int)$per . ' OFFSET ' . (int)$off);
    $st->execute($args);
    $rows = $st->fetchAll();
    attach_bgm_tags($rows);
    return [$rows, $total];
}

/** 一首 BGM 的列：小縮圖＋標題＋標籤＋播放／加入佇列。data-bgm 給播放器用 */
function bgm_row_html($b, $admin, $onLyrics = false) {
    $data = h(json_encode(['id' => (int)$b['id'], 'yt' => $b['yt_id'], 'title' => $b['title']], JSON_UNESCAPED_UNICODE));
    $o = '<div class="bgm-row" data-bid="' . (int)$b['id'] . '" data-ch="' . h(implode(',', array_map(function ($x) { return (int)$x['id']; }, $b['chars']))) . '" data-sc="' . h(implode('、', array_map(function ($x) { return $x['name']; }, $b['sc']))) . '" data-bgm="' . $data . '">'
       . '<button type="button" class="bgm-thumb" data-bgm-act="play" title="播放"><img src="' . h(youtube_thumb($b['yt_id'])) . '" alt="" loading="lazy"><span><svg class="ic" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></span></button>'
       . '<div class="bgm-info"><b class="bgm-title">' . h($b['title']) . '</b><div class="smeta">';
    foreach ($b['sc'] as $x) $o .= '<a class="sc-tag" href="' . h(url('scenario.php?id=' . (int)$x['id'])) . '"># ' . h($x['name']) . '</a>';
    foreach ($b['chars'] as $c) $o .= '<a class="pl" href="' . h(url('character.php?id=' . (int)$c['id'])) . '">' . h($c['name']) . '</a>';
    $o .= '</div>';
    if (trim((string)$b['note']) !== '') $o .= '<p class="sum">' . h(mb_strimwidth(trim($b['note']), 0, 120, '…', 'UTF-8')) . '</p>';
    $o .= '</div><div class="bgm-acts"><span class="ibar sm">';
    if (!$onLyrics && trim((string)($b['lyrics'] ?? '')) !== '') $o .= '<a class="ib" href="' . h(url('bgm_lyrics.php?id=' . (int)$b['id'])) . '" title="歌詞" aria-label="歌詞">' . icon('text') . '</a>';
    $o .= '<button type="button" class="ib" data-bgm-act="queue" title="加入播放佇列" aria-label="加入佇列">' . icon('queue') . '</button>'
        . '<a class="ib" href="' . h($b['url']) . '" target="_blank" rel="noopener noreferrer" title="在 YouTube 開啟" aria-label="在 YouTube 開啟">' . icon('ext') . '</a>';
    if ($admin) $o .= '<a class="ib" href="' . h(url('admin/bgm_edit.php?id=' . (int)$b['id'])) . '" title="編輯" aria-label="編輯">' . icon('pen') . '</a>';
    return $o . '</span></div></div>';
}
