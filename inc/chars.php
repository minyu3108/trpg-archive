<?php
/** 角色與 PL（玩家）標籤相關函式 */

/** 把「A、B，C」這類輸入拆成不重複的名稱陣列（最多 10 個） */
function parse_pl($s) {
    $out = [];
    foreach (preg_split('/[,，、;；\r\n]+/u', (string)$s) as $p) {
        $p = trim($p);
        if ($p === '') continue;
        $p = mb_substr($p, 0, 100);
        $k = mb_strtolower($p);
        if (!isset($out[$k])) $out[$k] = $p;
        if (count($out) >= 10) break;
    }
    return array_values($out);
}

/** 單一 PL：整段輸入視為一個名稱（不拆分），空白合併、最多 100 字；空字串回傳 [] */
function parse_one_pl($s) {
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    return $s === '' ? [] : [mb_substr($s, 0, 100)];
}

/** 第一個（也是唯一的）PL 名稱，沒有則空字串 */
function pl_first(array $pl) {
    return $pl ? $pl[0]['name'] : '';
}

/** 一次替多位角色設定同一個 PL（$name 為空字串表示清除）。回傳受影響的角色數 */
function set_players_bulk(array $charIds, $name) {
    $n = 0;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach (ids($charIds) as $cid) {
            set_character_players($cid, parse_one_pl($name));
            $n++;
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return $n;
}

/** 取代某角色的 PL 清單；不再被任何角色使用的 PL 名稱會一併清掉 */
function set_character_players($charId, array $names) {
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM character_players WHERE character_id = ?')->execute([(int)$charId]);
        $ins = $pdo->prepare('INSERT IGNORE INTO players (name) VALUES (?)');
        $sel = $pdo->prepare('SELECT id FROM players WHERE name = ?');
        $lnk = $pdo->prepare('INSERT IGNORE INTO character_players (character_id, player_id) VALUES (?, ?)');
        foreach ($names as $n) {
            $ins->execute([$n]);
            $sel->execute([$n]);
            $pid = $sel->fetchColumn();
            if ($pid) $lnk->execute([(int)$charId, (int)$pid]);
        }
        $pdo->exec('DELETE FROM players WHERE id NOT IN (SELECT player_id FROM character_players)');
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** 替每個角色列附上 'pl'（[['id'=>..,'name'=>..], ...]） */
function attach_players(array &$rows) {
    foreach ($rows as $k => $r) $rows[$k]['pl'] = [];
    if (!$rows) return;
    $idx = [];
    foreach ($rows as $k => $r) $idx[(int)$r['id']] = $k;
    $st = db()->query('SELECT cp.character_id, p.id, p.name FROM character_players cp JOIN players p ON p.id = cp.player_id WHERE cp.character_id IN (' . implode(',', array_keys($idx)) . ') ORDER BY p.name');
    foreach ($st as $t) $rows[$idx[(int)$t['character_id']]]['pl'][] = ['id' => (int)$t['id'], 'name' => $t['name']];
}

function pl_names(array $pl) {
    return array_map(function ($x) { return $x['name']; }, $pl);
}

/** 所有 PL 及各自的角色數 */
function all_players() {
    return db()->query('SELECT p.id, p.name, (SELECT COUNT(*) FROM character_players cp WHERE cp.player_id = p.id) AS n FROM players p ORDER BY p.name')->fetchAll();
}

/**
 * 新增或更新角色（$id 為 0 表示新增）。$d 的鍵：name、name_sub、sheet_url、note，可選 sort_order、pl、age、scs（劇本名稱，整份取代）。
 * 回傳 [角色id, 錯誤訊息|null]
 */
function save_character($id, array $d) {
    $name = trim((string)(isset($d['name']) ? $d['name'] : ''));
    $sub = trim((string)(isset($d['name_sub']) ? $d['name_sub'] : ''));
    $url = trim((string)(isset($d['sheet_url']) ? $d['sheet_url'] : ''));
    $note = (string)(isset($d['note']) ? $d['note'] : '');
    $age = mb_substr(trim((string)(isset($d['age']) ? $d['age'] : '')), 0, 30);
    if ($name === '') return [0, '請填角色名稱'];
    if ($url !== '' && !preg_match('#^https?://\S+$#i', $url)) return [0, '角色卡連結要以 http:// 或 https:// 開頭'];
    $pdo = db();
    $id = (int)$id;
    $args = [mb_substr($name, 0, 100), mb_substr($sub, 0, 100), mb_substr($url, 0, 500), $note];
    if ($id) {
        $st = $pdo->prepare('SELECT 1 FROM characters WHERE id = ?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) return [0, '找不到這位角色'];
        $sql = 'UPDATE characters SET name = ?, name_sub = ?, sheet_url = ?, note = ?';
        if (array_key_exists('age', $d)) { $sql .= ', age = ?'; $args[] = $age; }
        if (isset($d['sort_order'])) { $sql .= ', sort_order = ?'; $args[] = (int)$d['sort_order']; }
        $args[] = $id;
        $pdo->prepare($sql . ' WHERE id = ?')->execute($args);
    } else {
        $sql = 'INSERT INTO characters (name, name_sub, sheet_url, note, age' . (isset($d['sort_order']) ? ', sort_order' : '') . ') VALUES (?, ?, ?, ?, ?' . (isset($d['sort_order']) ? ', ?' : '') . ')';
        $args[] = $age;
        if (isset($d['sort_order'])) $args[] = (int)$d['sort_order'];
        $pdo->prepare($sql)->execute($args);
        $id = (int)$pdo->lastInsertId();
    }
    if (array_key_exists('pl', $d)) set_character_players($id, parse_one_pl($d['pl']));
    if (array_key_exists('scs', $d)) set_character_scenarios($id, parse_scenario_list($d['scs']), true);
    return [$id, null];
}

/** 一段文字裡的日期（2024/2/1、2024-02-01、2024年2月1日；只有年月就當 1 號）→ 'Y-m-d'，讀不出來回傳空字串 */
function parse_play_date($s) {
    $s = (string)$s;
    $s = mb_convert_kana($s, 'n', 'UTF-8');                       // 全形數字→半形
    $s = strtr($s, ['．' => '.', '／' => '/', '－' => '-', '‐' => '-', '。' => '.']);
    // 兩位數年份（26.6.7、26/6/7）→ 20xx；只接受 20～39，避免把其他數字誤認成日期
    if (preg_match('/^\s*(2\d|3\d)\s*[\/\-.]\s*(\d{1,2})\s*[\/\-.]\s*(\d{1,2})(?!\d)/', $s, $m)) $s = '20' . $m[1] . '-' . $m[2] . '-' . $m[3];
    if (preg_match('/(?<!\d)(20\d{2}|19\d{2})\s*[\/\-.年]\s*(\d{1,2})\s*[\/\-.月]\s*(\d{1,2})(?!\d)/u', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]))
        return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    if (preg_match('/(?<!\d)(20\d{2}|19\d{2})\s*[\/\-.年]\s*(\d{1,2})(?!\d)/u', $s, $m) && checkdate((int)$m[2], 1, (int)$m[1]))
        return sprintf('%04d-%02d-01', $m[1], $m[2]);
    return '';
}

/**
 * 「每行一個」或用、，, 分開的劇本，前面可以加日期（例如「2024-02-01 深海旅店」）→ [['name' => , 'date' => ], ...]
 * 同名只留第一個（有日期的優先），最多 300 個
 */
function parse_scenario_list($text) {
    if (is_array($text)) $parts = $text; else $parts = preg_split('/[\r\n、，,；;]+/u', (string)$text);
    $out = []; $idx = [];
    foreach ($parts as $p) {
        if (is_array($p)) { $name = (string)($p['name'] ?? ''); $date = (string)($p['date'] ?? ''); }
        else {
            $p = trim(strtr(mb_convert_kana((string)$p, 'n', 'UTF-8'), ['．' => '.', '／' => '/', '－' => '-'])); $name = $p; $date = '';
            if (preg_match('/^((?:19|20)\d{2}\s*[\/\-.年]\s*\d{1,2}(?:\s*[\/\-.月]\s*\d{1,2}日?)?)[\s｜|:：]+(.+)$/us', $p, $m)) { $date = parse_play_date($m[1]); $name = $m[2]; }
        }
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 100);
        if ($name === '') continue;
        $k = mb_strtolower($name);
        if (isset($idx[$k])) { if ($out[$idx[$k]]['date'] === '' && $date !== '') $out[$idx[$k]]['date'] = $date; continue; }
        $idx[$k] = count($out);
        $out[] = ['name' => $name, 'date' => $date];
        if (count($out) >= 300) break;
    }
    return $out;
}

/** 這位角色經歷過的劇本（照順序）：[['name' =>, 'date' => 'Y-m-d' 或 ''], ...] */
function character_scenario_entries($charId) {
    $st = db()->prepare('SELECT s.name, x.played_on FROM character_scenarios x JOIN scenarios s ON s.id = x.scenario_id WHERE x.character_id = ? ORDER BY x.sort_order, s.name');
    $st->execute([(int)$charId]);
    return array_map(function ($r) { return ['name' => $r['name'], 'date' => (string)$r['played_on']]; }, $st->fetchAll());
}

/** 編輯頁文字欄用：一行一個，有日期的前面加日期 */
function character_scenario_text($charId) {
    return implode("\n", array_map(function ($e) { return ($e['date'] !== '' ? $e['date'] . ' ' : '') . $e['name']; }, character_scenario_entries($charId)));
}

/**
 * 設定角色經歷過的劇本（日期是角色卡左側那欄，時間線用）。$entries：字串或 ['name' =>, 'date' =>]。
 * $replace = true：整份換掉；false：只補上還沒有的，已有的只在原本沒日期時補日期（順序接在後面，不動已有的）。
 * 劇本名稱不存在就新增（跟圖片的劇本標籤共用）。
 */
function set_character_scenarios($charId, array $entries, $replace = true) {
    $pdo = db();
    $charId = (int)$charId;
    $entries = parse_scenario_list($entries);
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        if ($replace) $pdo->prepare('DELETE FROM character_scenarios WHERE character_id = ?')->execute([$charId]);
        $max = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM character_scenarios WHERE character_id = ?');
        $max->execute([$charId]);
        $pos = (int)$max->fetchColumn();
        $ins = $pdo->prepare('INSERT IGNORE INTO character_scenarios (character_id, scenario_id, sort_order, played_on) VALUES (?, ?, ?, ?)');
        $fill = $pdo->prepare('UPDATE character_scenarios SET played_on = ? WHERE character_id = ? AND scenario_id = ? AND played_on IS NULL');
        $mkSc = $pdo->prepare('INSERT IGNORE INTO scenarios (name) VALUES (?)');
        $selSc = $pdo->prepare('SELECT id FROM scenarios WHERE name = ?');
        foreach ($entries as $e) {
            $mkSc->execute([$e['name']]);
            $selSc->execute([$e['name']]);
            $sid = $selSc->fetchColumn();
            if (!$sid) continue;
            $d = $e['date'] !== '' ? $e['date'] : null;
            $ins->execute([$charId, (int)$sid, ++$pos, $d]);
            if ($d !== null) $fill->execute([$d, $charId, (int)$sid]);
        }
        if ($replace && function_exists('cleanup_scenarios')) cleanup_scenarios();   // 被拿掉、又沒別處在用的劇本一併清掉
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
