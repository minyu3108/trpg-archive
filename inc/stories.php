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
    if (array_key_exists('sim', $d)) save_story_images($id, $d['sim']);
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


const STORY_IMG_POS = ['bg' => '整頁背景', 'top' => '上方', 'right' => '右側', 'inline' => '插在文字中'];

/** 故事背景的調整值（沒設定過：明顯程度 18%、置中、填滿、不模糊） */
function story_bg_cfg($sid) {
    $a = json_decode(setting('story_bg_' . (int)$sid, ''), true); if (!is_array($a)) $a = [];
    return ['op' => max(3, min(100, (int)($a['op'] ?? 18))), 'x' => max(0, min(100, (float)($a['x'] ?? 50))), 'y' => max(0, min(100, (float)($a['y'] ?? 50))),
            'z' => max(10, min(1000, (int)($a['z'] ?? 100))), 'bl' => max(0, min(30, (int)($a['bl'] ?? 0))), 'fit' => ($a['fit'] ?? '') === 'contain' ? 'contain' : 'cover'];
}
/** 故事的配圖（依順序）；每列：id、image_id、pos、para、size，加上圖片的 file／thumb／title／nsfw */
function story_images_get($sid) {
    $st = db()->prepare('SELECT si.id, si.image_id, si.pos, si.para, si.size, i.file, i.thumb, i.title, i.nsfw
        FROM story_images si JOIN images i ON i.id = si.image_id WHERE si.story_id = ? ORDER BY si.sort_order, si.id');
    $st->execute([(int)$sid]);
    return $st->fetchAll();
}

/** 取代某則故事的配圖。$list：陣列，或 JSON 字串；每項 {image_id,pos,para,size} */
function save_story_images($sid, $list) {
    if (is_string($list)) { $list = json_decode($list, true); }
    if (!is_array($list)) $list = [];
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM story_images WHERE story_id = ?')->execute([(int)$sid]);
        $ins = $pdo->prepare('INSERT INTO story_images (story_id, image_id, pos, para, size, sort_order) SELECT ?, i.id, ?, ?, ?, ? FROM images i WHERE i.id = ?');
        $n = 0;
        foreach (array_slice($list, 0, 60) as $r) {
            if (!is_array($r)) continue;
            $pos = (isset($r['pos']) && $r['pos'] === 'left') ? 'top' : ((isset($r['pos']) && isset(STORY_IMG_POS[$r['pos']])) ? $r['pos'] : 'right');
            $ins->execute([(int)$sid, $pos, max(0, min(999, (int)(isset($r['para']) ? $r['para'] : 0))), max(1, min(3, (int)(isset($r['size']) ? $r['size'] : 2))), $n++, (int)(isset($r['image_id']) ? $r['image_id'] : 0)]);
        }
        if ($own) $pdo->commit();
    } catch (Exception $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** 與標籤相關的圖片：標了這些角色，或這些劇本／活動的圖片（新的在前）。$all＝true 時不限標籤 */
function story_image_candidates(array $charIds, array $scNames, $all = false, $limit = 300) {
    $charIds = ids($charIds);
    $w = []; $args = [];
    if (!$all) {
        if ($charIds) $w[] = 'i.id IN (SELECT image_id FROM image_characters WHERE character_id IN (' . implode(',', $charIds) . '))';
        if ($scNames) {
            $w[] = 'i.id IN (SELECT x.image_id FROM image_scenarios x JOIN scenarios z ON z.id = x.scenario_id WHERE z.name IN (' . implode(',', array_fill(0, count($scNames), '?')) . '))';
            foreach ($scNames as $n) $args[] = $n;
        }
        if (!$w) return [];
    }
    $sql = 'SELECT i.id, i.file, i.thumb, i.title, i.kind, i.nsfw FROM images i' . ($w ? ' WHERE ' . implode(' OR ', $w) : '') . ' ORDER BY i.id DESC LIMIT ' . (int)$limit;
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/** 前台：整理配圖。回傳 [背景html, 內文html, 上方html, 右欄html, 上方高度級別, 右欄寬度級別]
 *  上方＝文章最上面一條橫幅；右側＝畫面右邊分出一欄（捲動時跟著走）；
 *  插在文字中＝在內文打「[圖2]」（2＝配圖清單的第幾張）就會出現在那個位置；沒打標記的就放在設定的第 N 段後面。舊資料的「左側」當成「上方」 */
function story_render_with_images($s, array $imgs) {
    $bg = ''; $col = ['top' => '', 'right' => '']; $lv = ['top' => 0, 'right' => 0]; $inl = [];
    foreach ($imgs as $k => $im) {
        $nsfw = $im['nsfw'] ? ' nsfw' : '';
        if ($im['pos'] === 'bg') {
            if ($bg === '') {
                // 和角色頁背景同一套：明顯程度、位置、縮放、填滿／完整、霧面（在故事頁用調整面板設定，存在 settings 的 story_bg_<id>）
                $a = story_bg_cfg((int)$s['id']);
                $c = bg_css($im['file'], $a['fit'], $a['z'], $a['x'], $a['y'], 2);
                $bg = '<div class="sbg' . $nsfw . ($c['fit'] === 'contain' ? ' contain' : '') . '" data-ar="' . $c['ar'] . '" style="background-image:url(\'' . h(img_url($im, false)) . '\');opacity:' . round($a['op'] / 100, 2)
                    . ';background-size:' . $c['size'] . ';background-position:' . $c['pos'] . ($nsfw ? '' : bg_blur_css($a['bl'])) . '" aria-hidden="true"></div>';
            }
        } elseif ($im['pos'] === 'inline') {
            $inl[$k + 1] = ['para' => (int)$im['para'], 'html' => '<figure class="sfig c s' . (int)$im['size'] . $nsfw . '"><img src="' . h(img_url($im, (int)$im['size'] < 3)) . '" alt="' . h($im['title']) . '" loading="lazy"></figure>'];
        } else {
            $p = $im['pos'] === 'right' ? 'right' : 'top';
            $col[$p] .= '<figure class="sfig' . $nsfw . '"><img src="' . h(img_url($im, false)) . '" alt="' . h($im['title']) . '" loading="lazy"></figure>';
            $lv[$p] = max($lv[$p], (int)$im['size']);
        }
    }
    $html = rich_render((string)$s['body']);
    $used = [];
    $rep = function ($m) use ($inl, &$used) {
        $n = (int)$m[1];
        if (!isset($inl[$n])) return '';
        $used[$n] = true;
        return $inl[$n]['html'];
    };
    $html = preg_replace_callback('/<p[^>]*>\s*\[圖(\d+)\]\s*<\/p>/u', $rep, $html);
    $html = preg_replace_callback('/\[圖(\d+)\]/u', $rep, $html);
    $at = [];
    foreach ($inl as $n => $x) if (empty($used[$n])) { $at[$x['para']] = (isset($at[$x['para']]) ? $at[$x['para']] : '') . $x['html']; }
    return [$bg, rich_insert_after($html, $at), $col['top'], $col['right'], $lv['top'], $lv['right']];
}
