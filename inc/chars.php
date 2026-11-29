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
 * 新增或更新角色（$id 為 0 表示新增）。$d 的鍵：name、name_sub、sheet_url、note，可選 sort_order、pl。
 * 回傳 [角色id, 錯誤訊息|null]
 */
function save_character($id, array $d) {
    $name = trim((string)(isset($d['name']) ? $d['name'] : ''));
    $sub = trim((string)(isset($d['name_sub']) ? $d['name_sub'] : ''));
    $url = trim((string)(isset($d['sheet_url']) ? $d['sheet_url'] : ''));
    $note = (string)(isset($d['note']) ? $d['note'] : '');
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
        if (isset($d['sort_order'])) { $sql .= ', sort_order = ?'; $args[] = (int)$d['sort_order']; }
        $args[] = $id;
        $pdo->prepare($sql . ' WHERE id = ?')->execute($args);
    } else {
        $sql = 'INSERT INTO characters (name, name_sub, sheet_url, note' . (isset($d['sort_order']) ? ', sort_order' : '') . ') VALUES (?, ?, ?, ?' . (isset($d['sort_order']) ? ', ?' : '') . ')';
        if (isset($d['sort_order'])) $args[] = (int)$d['sort_order'];
        $pdo->prepare($sql)->execute($args);
        $id = (int)$pdo->lastInsertId();
    }
    if (array_key_exists('pl', $d)) set_character_players($id, parse_one_pl($d['pl']));
    return [$id, null];
}
