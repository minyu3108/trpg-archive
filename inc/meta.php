<?php
/** 圖片的作者與 NSFW 標記：寫入與篩選用的小工具。放在全站都會載入的 boot.php 裡，因為挑選器的資料（chars_for_js）每個後台頁都會用到。 */

/** 作者可以有好幾位：輸入時用「、」「,」「/」「;」分隔都可以，存成「A、B」 */
function author_list($s) {
    $out = [];
    foreach (preg_split('/\s*[、,，\/／;；]\s*/u', trim((string)$s)) as $a) { $a = trim($a); if ($a !== '' && !in_array($a, $out, true)) $out[] = $a; }
    return $out;
}
function author_norm($s) { return mb_substr(implode('、', author_list($s)), 0, 255); }

/** 批次設定 NSFW（1／0）或作者（空字串＝清除）。$addAuthor＝true 時是「加上」作者，保留原本的 */
function set_image_meta(array $imgIds, $nsfw, $author, $addAuthor = false) {
    $imgIds = ids($imgIds);
    if (!$imgIds) return;
    $in = implode(',', $imgIds);
    $pdo = db();
    if ($nsfw !== null) $pdo->prepare('UPDATE images SET nsfw = ? WHERE id IN (' . $in . ')')->execute([$nsfw ? 1 : 0]);
    if ($author === null) return;
    if (!$addAuthor) { $pdo->prepare('UPDATE images SET author = ? WHERE id IN (' . $in . ')')->execute([author_norm($author)]); return; }
    $up = $pdo->prepare('UPDATE images SET author = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, author FROM images WHERE id IN (' . $in . ')') as $r) $up->execute([author_norm($r['author'] . '、' . $author), (int)$r['id']]);
}

/** 所有作者與各自的圖片數（一張圖有多位作者時，每位都算一次） */
function all_authors() {
    $n = [];
    foreach (db()->query("SELECT author, COUNT(*) AS c FROM images WHERE author <> '' GROUP BY author") as $r)
        foreach (author_list($r['author']) as $a) $n[$a] = ($n[$a] ?? 0) + (int)$r['c'];
    uksort($n, function ($a, $b) { return strcmp($a, $b); });
    $out = []; foreach ($n as $a => $c) $out[] = ['name' => $a, 'n' => $c];
    return $out;
}

function author_datalist() {
    $o = '<datalist id="aList">';
    foreach (all_authors() as $a) $o .= '<option value="' . h($a['name']) . '" data-n="' . (int)$a['n'] . '">';
    return $o . '</datalist>';
}

/** 作者篩選下拉選單（$cur 為目前的作者名、'-'＝未標記作者、或空字串） */
function author_select($cur, $withNone) {
    $list = all_authors();
    if (!$list && !$withNone) return '';
    $o = '<select name="au" data-autosubmit><option value="">全部作者</option>';
    if ($withNone) $o .= '<option value="-"' . ($cur === '-' ? ' selected' : '') . '>未標記作者</option>';
    foreach ($list as $a) $o .= '<option value="' . h($a['name']) . '"' . ($cur === $a['name'] ? ' selected' : '') . '>' . h($a['name']) . ' (' . (int)$a['n'] . ')</option>';
    return $o . '</select>';
}

/** NSFW 篩選下拉選單 */
function nsfw_select($cur) {
    return '<select name="nsfw" data-autosubmit><option value="">NSFW：全部</option>'
        . '<option value="only"' . ($cur === 'only' ? ' selected' : '') . '>只看 NSFW</option>'
        . '<option value="hide"' . ($cur === 'hide' ? ' selected' : '') . '>隱藏 NSFW</option></select>';
}
