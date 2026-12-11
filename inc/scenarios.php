<?php
// 角色卡劇本沒寫日期時，時間線上預設放的日期
if (!defined('UNDATED_PLAY_DATE')) define('UNDATED_PLAY_DATE', '2000-01-01');
/** 劇本／活動標籤：一張圖片可以關聯多個劇本／活動，標籤名稱直接輸入，不存在就自動建立 */

/** 名稱陣列 → 劇本／活動 id 陣列（不存在的名稱會新增） */
function scenario_ids_for(array $names) {
    $pdo = db();
    $ins = $pdo->prepare('INSERT IGNORE INTO scenarios (name) VALUES (?)');
    $sel = $pdo->prepare('SELECT id FROM scenarios WHERE name = ?');
    $out = [];
    foreach ($names as $n) {
        $ins->execute([$n]);
        $sel->execute([$n]);
        $id = $sel->fetchColumn();
        if ($id) $out[(int)$id] = true;
    }
    return array_keys($out);
}

/** mode: add / remove / set。$names 可以是「A、B」字串或陣列 */
function tag_scenarios(array $imgIds, $names, $mode) {
    $imgIds = ids($imgIds);
    if (!$imgIds) return;
    if (!is_array($names)) $names = parse_pl($names);
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        if ($mode === 'set') {
            $d = $pdo->prepare('DELETE FROM image_scenarios WHERE image_id = ?');
            foreach ($imgIds as $i) $d->execute([$i]);
            $mode = 'add';
        }
        if ($mode === 'add') {
            $sid = scenario_ids_for($names);
            $s = $pdo->prepare('INSERT IGNORE INTO image_scenarios (image_id, scenario_id) VALUES (?, ?)');
            foreach ($imgIds as $i) foreach ($sid as $c) $s->execute([$i, $c]);
        } elseif ($mode === 'remove') {
            $find = $pdo->prepare('SELECT id FROM scenarios WHERE name = ?');
            $s = $pdo->prepare('DELETE FROM image_scenarios WHERE image_id = ? AND scenario_id = ?');
            foreach ($names as $n) {
                $find->execute([$n]);
                $c = $find->fetchColumn();
                if ($c) foreach ($imgIds as $i) $s->execute([$i, (int)$c]);
            }
        }
        cleanup_scenarios();
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** 沒有圖片、故事、影片、BGM、網站、角色使用的劇本／活動標籤自動清掉 */
function cleanup_scenarios() {
    db()->exec('DELETE FROM scenarios WHERE id NOT IN (SELECT scenario_id FROM image_scenarios) AND id NOT IN (SELECT scenario_id FROM story_scenarios) AND id NOT IN (SELECT scenario_id FROM video_scenarios) AND id NOT IN (SELECT scenario_id FROM bgm_scenarios) AND id NOT IN (SELECT scenario_id FROM link_scenarios) AND id NOT IN (SELECT scenario_id FROM character_scenarios)');
}

/**
 * 把選取的劇本／活動統一成一個名稱（只選一個＝改名）。
 * 已經有這個名稱的劇本（就算沒被選到）會當作合併的目標；沒有的話，用選取中的第一個改名。
 * 其他被選到的劇本，底下的圖片、故事、影片、BGM、網站、角色全部轉到目標，再刪掉。
 * 回傳 [目標id, 被合併掉的個數, 錯誤訊息|null]
 */
/** 刪除劇本／活動標籤：從圖片、故事、影片、BGM、連結、角色身上拿掉，再刪掉標籤本身（內容本身不會被刪）。回傳刪掉幾個 */
function delete_scenarios(array $ids) {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return 0;
    $in = implode(',', $ids);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach (['image_scenarios', 'story_scenarios', 'video_scenarios', 'bgm_scenarios', 'link_scenarios', 'character_scenarios'] as $tb) $pdo->exec('DELETE FROM `' . $tb . '` WHERE scenario_id IN (' . $in . ')');
        $n = $pdo->exec('DELETE FROM scenarios WHERE id IN (' . $in . ')');
        $pdo->commit();
    } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return (int)$n;
}

/** 名稱比對用：全形轉半形、轉小寫、拿掉空格和標點 */
function sc_norm($name) {
    $n = mb_strtolower(mb_convert_kana((string)$name, 'asKV', 'UTF-8'), 'UTF-8');
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $n);
}

/** 兩個字串差幾個字（以字為單位） */
function sc_lev($a, $b) {
    $a = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY); $b = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY);
    $m = count($a); $n = count($b);
    if (abs($m - $n) > 2) return 9;
    $prev = range(0, $n);
    for ($i = 1; $i <= $m; $i++) {
        $cur = [$i];
        for ($j = 1; $j <= $n; $j++) $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1));
        $prev = $cur;
    }
    return $prev[$n];
}

/**
 * 建議合併：名稱像（寫法不同但一樣、一個包含另一個、只差一個字）才會列出；日期接近、角色重疊只是加註理由。
 * $rows 是後台劇本頁的資料列（id, name, from, chars[['n'=>名稱]], ns, nv, n）。回傳 [['items' => [row...], 'why' => [理由...]], ...]
 */
function scenario_merge_groups(array $rows) {
    $cnt = count($rows); $norm = []; $par = [];
    foreach ($rows as $i => $r) { $norm[$i] = sc_norm($r['name']); $par[$i] = $i; }
    $find = function ($x) use (&$par, &$find) { while ($par[$x] !== $x) { $par[$x] = $par[$par[$x]]; $x = $par[$x]; } return $x; };
    $why = [];
    for ($i = 0; $i < $cnt; $i++) {
        if ($norm[$i] === '') continue;
        for ($j = $i + 1; $j < $cnt; $j++) {
            if ($norm[$j] === '') continue;
            $a = $norm[$i]; $b = $norm[$j]; $la = mb_strlen($a); $lb = mb_strlen($b); $short = min($la, $lb); $long = max($la, $lb);
            $reason = '';
            if ($a === $b) $reason = '名稱只差空格、標點或大小寫';
            elseif ($short >= 3 && $short / $long >= 0.5 && (mb_strpos($a, $b) !== false || mb_strpos($b, $a) !== false)) $reason = '名稱一個包含另一個';
            elseif ($short >= 4 && sc_lev($a, $b) <= 1) $reason = '名稱只差一個字';
            if ($reason === '') continue;
            $ri = $find($i); $rj = $find($j);
            if ($ri !== $rj) $par[$rj] = $ri;
            $why[$i][$reason] = true; $why[$j][$reason] = true;
        }
    }
    $groups = [];
    foreach ($rows as $i => $r) { $g = $find($i); $groups[$g][] = $i; }
    $out = [];
    foreach ($groups as $idx) {
        if (count($idx) < 2) continue;
        $items = array_map(function ($i) use ($rows) { return $rows[$i]; }, $idx);
        usort($items, function ($x, $y) { return ($y['ns'] + $y['nv'] + $y['n']) <=> ($x['ns'] + $x['nv'] + $x['n']); });
        $reasons = [];
        foreach ($idx as $i) foreach (array_keys($why[$i] ?? []) as $w) $reasons[$w] = true;
        // 加註：日期接近、角色重疊
        $dates = array_filter(array_map(function ($x) { return $x['from']; }, $items));
        if (count($dates) >= 2 && max($dates) - min($dates) <= 7 * 86400) { $dd = (int)round((max($dates) - min($dates)) / 86400); $reasons[$dd ? '日期只差 ' . $dd . ' 天' : '日期同一天'] = true; }
        $chs = array_map(function ($x) { return array_column($x['chars'], 'n'); }, $items);
        $common = $chs ? array_values(array_intersect(...$chs)) : [];
        if ($common) $reasons['都有角色：' . implode('、', array_slice($common, 0, 3))] = true;
        $out[] = ['items' => $items, 'why' => array_keys($reasons)];
    }
    usort($out, function ($x, $y) { return count($y['why']) <=> count($x['why']); });
    return $out;
}

function merge_scenarios(array $ids, $newName) {
    $ids = ids($ids);
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$newName)), 0, 100);
    if (!$ids) return [0, 0, '請先選取劇本／活動'];
    if ($name === '') return [0, 0, '請輸入要統一成的名稱'];
    $pdo = db();
    $in = implode(',', $ids);
    $have = array_map('intval', $pdo->query('SELECT id FROM scenarios WHERE id IN (' . $in . ')')->fetchAll(PDO::FETCH_COLUMN));
    $ids = array_values(array_filter($ids, function ($i) use ($have) { return in_array($i, $have, true); }));   // 照選取順序，只留還存在的
    if (!$ids) return [0, 0, '選取的劇本／活動已經不存在，請重新整理頁面'];
    $st = $pdo->prepare('SELECT id FROM scenarios WHERE name = ?');
    $st->execute([$name]);
    $exist = (int)$st->fetchColumn();
    $target = $exist ?: $ids[0];
    $src = array_values(array_diff($ids, [$target]));
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        if ($src) {
            $sin = implode(',', $src);
            // 日期差提醒：只要有一個設了「忽略」，合併後也維持忽略
            $ign = (int)$pdo->query('SELECT COUNT(*) FROM scenarios WHERE ignore_span = 1 AND id IN (' . $sin . ')')->fetchColumn();
            // 各關聯表：先把來源的關聯複製到目標（已經有的略過），再刪掉來源的
            foreach ([['image_scenarios', 'image_id', ''], ['story_scenarios', 'story_id', ''], ['video_scenarios', 'video_id', ''],
                      ['bgm_scenarios', 'bgm_id', ''], ['link_scenarios', 'link_id', 'sort'], ['character_scenarios', 'character_id', 'sort_order']] as $t) {
                list($tb, $col, $extra) = $t;
                $cols = '`' . $col . '`, `scenario_id`' . ($extra !== '' ? ', `' . $extra . '`' : '');
                $sel = '`' . $col . '`, ' . $target . ($extra !== '' ? ', `' . $extra . '`' : '');
                $pdo->exec('INSERT IGNORE INTO `' . $tb . '` (' . $cols . ') SELECT ' . $sel . ' FROM `' . $tb . '` WHERE scenario_id IN (' . $sin . ')');
                $pdo->exec('DELETE FROM `' . $tb . '` WHERE scenario_id IN (' . $sin . ')');
            }
            $pdo->exec('DELETE FROM scenarios WHERE id IN (' . $sin . ')');
            if ($ign) $pdo->exec('UPDATE scenarios SET ignore_span = 1 WHERE id = ' . (int)$target);
        }
        $pdo->prepare('UPDATE scenarios SET name = ? WHERE id = ?')->execute([$name, $target]);
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return [$target, count($src), null];
}

/** 取代某則故事的劇本／活動標籤。$names 可以是「A、B」字串或陣列 */
function tag_story_scenarios($storyId, $names) {
    if (!is_array($names)) $names = parse_pl($names);
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM story_scenarios WHERE story_id = ?')->execute([(int)$storyId]);
        $ins = $pdo->prepare('INSERT IGNORE INTO story_scenarios (story_id, scenario_id) VALUES (?, ?)');
        foreach (scenario_ids_for($names) as $sid) $ins->execute([(int)$storyId, $sid]);
        cleanup_scenarios();
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** 替每則故事附上 'sc' => [['id'=>..,'name'=>..], ...] */
function attach_story_scenarios(array &$rows) {
    foreach ($rows as $k => $r) $rows[$k]['sc'] = [];
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $st = db()->query('SELECT x.story_id, s.id, s.name FROM story_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.story_id IN (' . implode(',', array_keys($idx)) . ') ORDER BY s.name');
    foreach ($st as $t) $rows[$idx[(int)$t['story_id']]]['sc'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

/** 替每張圖附上 'sc' => [['id'=>..,'name'=>..], ...] */
function attach_scenarios(array &$rows) {
    foreach ($rows as $k => $r) $rows[$k]['sc'] = [];
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $st = db()->query('SELECT x.image_id, s.id, s.name FROM image_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.image_id IN (' . implode(',', array_keys($idx)) . ') ORDER BY s.name');
    foreach ($st as $t) $rows[$idx[(int)$t['image_id']]]['sc'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

function sc_names(array $sc) {
    return array_map(function ($x) { return $x['name']; }, $sc);
}

/** 所有劇本／活動標籤及各自的圖片數 */
function all_scenarios() {
    return db()->query('SELECT s.id, s.name, (SELECT COUNT(*) FROM image_scenarios x JOIN images im ON im.id = x.image_id WHERE x.scenario_id = s.id AND ' . nsfw_cond('im') . ') AS n, (SELECT COUNT(*) FROM story_scenarios y WHERE y.scenario_id = s.id) AS ns, (SELECT COUNT(*) FROM video_scenarios v WHERE v.scenario_id = s.id) AS nv FROM scenarios s ORDER BY s.name')->fetchAll();
}

/** 劇本／活動名稱 → 相關角色 id（依圖片與故事裡出現的次數由多到少），給後台挑選器把相關角色排前面 */
function scenario_char_map() {
    $rows = db()->query(
        'SELECT t.name, t.character_id, COUNT(*) AS n FROM (
            SELECT s.name, ic.character_id FROM image_scenarios x JOIN scenarios s ON s.id = x.scenario_id JOIN image_characters ic ON ic.image_id = x.image_id JOIN images im ON im.id = x.image_id AND ' . nsfw_cond('im') . '
            UNION ALL
            SELECT s.name, vc.character_id FROM video_scenarios w JOIN scenarios s ON s.id = w.scenario_id JOIN video_characters vc ON vc.video_id = w.video_id
            UNION ALL
            SELECT s.name, sc.character_id FROM story_scenarios y JOIN scenarios s ON s.id = y.scenario_id JOIN story_characters sc ON sc.story_id = y.story_id
            UNION ALL
            SELECT s.name, cs.character_id FROM character_scenarios cs JOIN scenarios s ON s.id = cs.scenario_id
         ) t GROUP BY t.name, t.character_id ORDER BY t.name, n DESC, t.character_id'
    )->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[$r['name']][] = (int)$r['character_id'];
    return $out;
}

/** 角色共同出現次數（圖片、影片、故事合計）：回傳 [角色id => [[別的角色id, 次數], ...]]，每個角色只留前 $limit 名（0＝全部） */
function char_cooccur_map($only = 0, $limit = 20) {
    $w = $only ? ' WHERE x.character_id = ' . (int)$only : '';
    $rows = db()->query(
        'SELECT a, b, SUM(n) AS n FROM (
            SELECT x.character_id AS a, y.character_id AS b, COUNT(*) AS n FROM image_characters x JOIN image_characters y ON y.image_id = x.image_id AND y.character_id <> x.character_id JOIN images im ON im.id = x.image_id AND ' . nsfw_cond('im') . $w . ' GROUP BY x.character_id, y.character_id
            UNION ALL
            SELECT x.character_id, y.character_id, COUNT(*) FROM video_characters x JOIN video_characters y ON y.video_id = x.video_id AND y.character_id <> x.character_id' . $w . ' GROUP BY x.character_id, y.character_id
            UNION ALL
            SELECT x.character_id, y.character_id, COUNT(*) FROM story_characters x JOIN story_characters y ON y.story_id = x.story_id AND y.character_id <> x.character_id' . $w . ' GROUP BY x.character_id, y.character_id
         ) t GROUP BY a, b ORDER BY a, n DESC'
    )->fetchAll();
    $oth = array_flip(array_map('intval', db()->query('SELECT id FROM characters WHERE is_other = 1')->fetchAll(PDO::FETCH_COLUMN)));
    $out = [];
    foreach ($rows as $r) {
        $a = (int)$r['a'];
        if (isset($oth[$a]) || isset($oth[(int)$r['b']])) continue;   // 「其他」不列入共同出現
        if (!isset($out[$a])) $out[$a] = [];
        if (!$limit || count($out[$a]) < $limit) $out[$a][] = [(int)$r['b'], (int)$r['n']];
    }
    return $out;
}

/** 輸入框用的候選清單（<datalist id="scList">） */
function scenario_datalist() {
    $o = '<datalist id="scList">';
    foreach (all_scenarios() as $s) $o .= '<option value="' . h($s['name']) . '">';
    return $o . '</datalist>';
}

/** 劇本／活動篩選下拉選單（$cur 為目前選的 id 或 'none'；$withNone 為 true 時多一個「未標記劇本／活動」） */
function scenario_select($cur, $withNone) {
    $list = all_scenarios();
    if (!$list && !$withNone) return '';
    $o = '<select name="sc" data-autosubmit><option value="">全部劇本／活動</option>';
    if ($withNone) $o .= '<option value="none"' . ($cur === 'none' ? ' selected' : '') . '>未標記劇本／活動</option>';
    foreach ($list as $s) $o .= '<option value="' . (int)$s['id'] . '"' . ($cur === (int)$s['id'] ? ' selected' : '') . '>' . h($s['name']) . ' (' . (int)$s['n'] . ')</option>';
    return $o . '</select>';
}

/** 這個角色出現過的劇本／活動（圖片、影片、故事合計次數，多的在前） */
function char_scenarios($charId, $limit = 12) {
    $st = db()->prepare(
        'SELECT t.id, t.name, SUM(t.n) AS n FROM (
            SELECT s.id, s.name, COUNT(*) AS n FROM image_characters ic JOIN image_scenarios x ON x.image_id = ic.image_id JOIN scenarios s ON s.id = x.scenario_id JOIN images im ON im.id = ic.image_id AND ' . nsfw_cond('im') . ' WHERE ic.character_id = ? GROUP BY s.id, s.name
            UNION ALL
            SELECT s.id, s.name, COUNT(*) FROM video_characters vc JOIN video_scenarios w ON w.video_id = vc.video_id JOIN scenarios s ON s.id = w.scenario_id WHERE vc.character_id = ? GROUP BY s.id, s.name
            UNION ALL
            SELECT s.id, s.name, COUNT(*) FROM story_characters sc JOIN story_scenarios y ON y.story_id = sc.story_id JOIN scenarios s ON s.id = y.scenario_id WHERE sc.character_id = ? GROUP BY s.id, s.name
         ) t GROUP BY t.id, t.name ORDER BY n DESC, t.name LIMIT ' . (int)$limit
    );
    $st->execute([$charId, $charId, $charId]);
    return $st->fetchAll();
}

/**
 * 把「劇本／活動＋日期」的資料列整理成時間軸項目（新→舊）。
 * 每列是 [劇本id, 劇本名, 日期字串, 日期是否可靠, 是否為角色卡上的遊玩日期]；同一個劇本只留一筆，優先用可靠日期，沒有才用上傳／建立日估計。
 */
function char_timeline_build(array $rows) {
    $per = [];
    foreach ($rows as $r) {
        $ts = strtotime((string)$r[2]);
        if (!$ts) continue;
        $per[(int)$r[0]]['name'] = (string)$r[1];
        if (($r[4] ?? 0) === 2) { $per[(int)$r[0]]['u'] = $ts; continue; }   // 角色卡上沒寫日期：只有在完全沒有別的日期時，才用預設日期放進時間線
        $per[(int)$r[0]]['l'][] = [$ts, (int)$r[3], !empty($r[4])];   // 第三個：這筆是角色卡上寫的遊玩日期（不算「N 筆」內容）
    }
    $out = [];
    foreach ($per as $sid => $p) {
        if (empty($p['l'])) {
            $out[] = ['id' => $sid, 'name' => $p['name'], 'from' => $p['u'], 'to' => $p['u'], 'approx' => true, 'undated' => true, 'n' => 0];
            continue;
        }
        $real = array_filter($p['l'], function ($x) { return $x[1]; });
        $use = $real ?: $p['l'];
        $t = array_map(function ($x) { return $x[0]; }, $use);
        $out[] = ['id' => $sid, 'name' => $p['name'], 'from' => min($t), 'to' => max($t), 'approx' => !$real, 'n' => count(array_filter($p['l'], function ($x) { return !$x[2]; }))];
    }
    usort($out, function ($a, $b) { return $b['from'] <=> $a['from']; });
    return $out;
}

/** 某位角色出現過的劇本／活動時間軸（標記了這位角色的圖片、影片、故事的日期，加上角色卡上寫的遊玩日期） */
function char_timeline($charId) {
    $sql = 'SELECT s.id, s.name, COALESCE(im.taken_at, im.created_at) AS d, (im.taken_src IS NOT NULL AND im.taken_src <> \'\' AND im.taken_at IS NOT NULL) AS rel
              FROM image_characters ic JOIN image_scenarios x ON x.image_id = ic.image_id JOIN scenarios s ON s.id = x.scenario_id JOIN images im ON im.id = ic.image_id AND ' . nsfw_cond('im') . ' WHERE ic.character_id = ?
            UNION ALL
            SELECT s.id, s.name, COALESCE(v.shot_at, v.created_at), (v.shot_at IS NOT NULL)
              FROM video_characters vc JOIN video_scenarios w ON w.video_id = vc.video_id JOIN scenarios s ON s.id = w.scenario_id JOIN videos v ON v.id = vc.video_id WHERE vc.character_id = ?
            UNION ALL
            SELECT s.id, s.name, COALESCE(st.written_at, st.created_at), (st.written_at IS NOT NULL)
              FROM story_characters sc JOIN story_scenarios y ON y.story_id = sc.story_id JOIN scenarios s ON s.id = y.scenario_id JOIN stories st ON st.id = sc.story_id WHERE sc.character_id = ?';
    $q = db()->prepare($sql);
    $q->execute([$charId, $charId, $charId]);
    $rows = [];
    foreach ($q->fetchAll() as $r) $rows[] = [$r['id'], $r['name'], $r['d'], $r['rel'], 0];
    // 角色卡左側的日期：算可靠日期，沒有圖片、故事的劇本也會出現在時間線
    $q = db()->prepare('SELECT s.id, s.name, x.played_on AS d FROM character_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.character_id = ? AND x.played_on IS NOT NULL');
    $q->execute([$charId]);
    foreach ($q->fetchAll() as $r) $rows[] = [$r['id'], $r['name'], $r['d'], 1, 1];
    $q = db()->prepare('SELECT s.id, s.name FROM character_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.character_id = ? AND x.played_on IS NULL');
    $q->execute([$charId]);
    foreach ($q->fetchAll() as $r) $rows[] = [$r['id'], $r['name'], UNDATED_PLAY_DATE, 0, 2];
    return char_timeline_build($rows);
}
