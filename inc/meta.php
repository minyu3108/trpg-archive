<?php
/** 圖片的作者與 NSFW 標記：寫入與篩選用的小工具。放在全站都會載入的 boot.php 裡，因為挑選器的資料（chars_for_js）每個後台頁都會用到。 */

/** 批次設定 NSFW（1／0）或作者（空字串＝清除） */
function set_image_meta(array $imgIds, $nsfw, $author) {
    $imgIds = ids($imgIds);
    if (!$imgIds) return;
    $in = implode(',', $imgIds);
    $pdo = db();
    if ($nsfw !== null) $pdo->prepare('UPDATE images SET nsfw = ? WHERE id IN (' . $in . ')')->execute([$nsfw ? 1 : 0]);
    if ($author !== null) $pdo->prepare('UPDATE images SET author = ? WHERE id IN (' . $in . ')')->execute([mb_substr(trim((string)$author), 0, 100)]);
}

/** 所有作者與各自的圖片數 */
function all_authors() {
    return db()->query("SELECT author AS name, COUNT(*) AS n FROM images WHERE author <> '' GROUP BY author ORDER BY author")->fetchAll();
}

function author_datalist() {
    $o = '<datalist id="aList">';
    foreach (all_authors() as $a) $o .= '<option value="' . h($a['name']) . '">';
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
