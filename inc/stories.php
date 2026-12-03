<?php
/** 故事相關函式 */

/** 空字串回傳 null；格式正確回傳 YYYY-MM-DD；格式錯誤回傳 false */
function parse_story_date($s) {
    $s = trim((string)$s);
    if ($s === '') return null;
    if (!preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$#', $s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return false;
    return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
}

/** 取代某則故事的角色標籤 */
function tag_story($storyId, array $chars) {
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM story_characters WHERE story_id = ?')->execute([(int)$storyId]);
        $s = $pdo->prepare('INSERT IGNORE INTO story_characters (story_id, character_id) SELECT s.id, c.id FROM stories s, characters c WHERE s.id = ? AND c.id = ?');
        foreach (ids($chars) as $c) $s->execute([(int)$storyId, $c]);
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * 新增或更新故事（$id 為 0 表示新增）。$d 的鍵：title、url、summary、body、written_at，可選 chars（角色 id 陣列）。
 * 回傳 [故事id, 錯誤訊息|null]
 */
function save_story($id, array $d) {
    $title = trim((string)(isset($d['title']) ? $d['title'] : ''));
    $url = trim((string)(isset($d['url']) ? $d['url'] : ''));
    if ($title === '') return [0, '請填故事標題'];
    if ($url !== '' && !preg_match('#^https?://\S+$#i', $url)) return [0, '連結要以 http:// 或 https:// 開頭'];
    $date = parse_story_date(isset($d['written_at']) ? $d['written_at'] : '');
    if ($date === false) return [0, '日期格式請用 2026-11-16 這樣的寫法'];
    $pdo = db();
    $id = (int)$id;
    $args = [mb_substr($title, 0, 200), mb_substr($url, 0, 500), (string)(isset($d['summary']) ? $d['summary'] : ''), rich_clean(isset($d['body']) ? $d['body'] : ''), $date];
    if ($id) {
        $st = $pdo->prepare('SELECT 1 FROM stories WHERE id = ?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) return [0, '找不到這則故事'];
        $args[] = $id;
        $pdo->prepare('UPDATE stories SET title = ?, url = ?, summary = ?, body = ?, written_at = ? WHERE id = ?')->execute($args);
    } else {
        $pdo->prepare('INSERT INTO stories (title, url, summary, body, written_at) VALUES (?, ?, ?, ?, ?)')->execute($args);
        $id = (int)$pdo->lastInsertId();
    }
    if (array_key_exists('chars', $d)) tag_story($id, (array)$d['chars']);
    if (array_key_exists('sc', $d)) tag_story_scenarios($id, $d['sc']);
    return [$id, null];
}

/** 替每則故事附上角色清單 */
function attach_story_chars(array &$rows) {
    foreach ($rows as $k => $r) $rows[$k]['chars'] = [];
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $st = db()->query('SELECT sc.story_id, c.id, c.name FROM story_characters sc JOIN characters c ON c.id = sc.character_id WHERE sc.story_id IN (' . implode(',', array_keys($idx)) . ') ORDER BY c.sort_order, c.id');
    foreach ($st as $t) $rows[$idx[(int)$t['story_id']]]['chars'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

/** 篩選故事：c = 角色 id 或 'none'（未標記），q。依日期（沒有日期就用建立日）由新到舊。回傳 [列, 總數] */
function story_query(array $f, $page, $per) {
    $where = []; $args = [];
    if (isset($f['c']) && $f['c'] === 'none') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM story_characters x WHERE x.story_id = s.id)';
    } elseif (!empty($f['c'])) {
        $where[] = 'EXISTS (SELECT 1 FROM story_characters x WHERE x.story_id = s.id AND x.character_id = ?)';
        $args[] = (int)$f['c'];
    }
    if (isset($f['sc']) && $f['sc'] === 'none') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM story_scenarios z WHERE z.story_id = s.id)';
    } elseif (!empty($f['sc'])) {
        $where[] = 'EXISTS (SELECT 1 FROM story_scenarios z WHERE z.story_id = s.id AND z.scenario_id = ?)';
        $args[] = (int)$f['sc'];
    }
    if (isset($f['q']) && $f['q'] !== '') {
        $where[] = '(s.title LIKE ? OR s.summary LIKE ? OR s.body LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $args[] = $like; $args[] = $like; $args[] = $like;
    }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM stories s' . $w);
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $off = max(0, ((int)$page - 1) * (int)$per);
    $st = $pdo->prepare('SELECT s.id, s.title, s.url, s.summary, s.written_at, s.created_at, (s.body IS NOT NULL AND s.body <> \'\') AS has_body
        FROM stories s' . $w . ' ORDER BY COALESCE(s.written_at, DATE(s.created_at)) DESC, s.id DESC LIMIT ' . (int)$per . ' OFFSET ' . (int)$off);
    $st->execute($args);
    $rows = $st->fetchAll();
    attach_story_chars($rows);
    attach_story_scenarios($rows);
    return [$rows, $total];
}

/** 故事列表中一則故事的外部或站內連結：有全文就在站內讀，只有外部連結就直接連過去 */
function story_href($s) {
    if (!empty($s['has_body']) || $s['url'] === '') return url('story.php?id=' . (int)$s['id']);
    return $s['url'];
}
function story_date($s) {
    return $s['written_at'] ? $s['written_at'] : substr((string)$s['created_at'], 0, 10);
}
