<?php
/** 後台 AJAX：上傳、網址新增、批次標籤、批次刪除 */
require __DIR__ . '/../inc/boot.php';
require __DIR__ . '/../inc/images.php';

if (!is_admin()) json_out(['ok' => false, 'msg' => '請先登入'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'msg' => '不支援的請求'], 405);
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['ok' => false, 'msg' => '檔案太大，超過 PHP 的單次請求上限（post_max_size = ' . ini_get('post_max_size') . '）']);
}
if (!csrf_ok()) json_out(['ok' => false, 'msg' => '頁面已過期，請重新整理後再試'], 403);
$do = (string)($_POST['do'] ?? '');
// 放開工作階段鎖：同時上傳很多張時，請求才不會互相排隊等待（Windows 上排隊的時間也算進執行時間上限）
if ($do !== 'sheet_info') session_write_close();
@set_time_limit(in_array($do, ['upload', 'add_url'], true) ? 300 : 180);
$kind = isset(KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'art';
$chars = ids(explode(',', (string)($_POST['chars'] ?? '')));
$sc = parse_pl((string)($_POST['sc'] ?? ''));   // 劇本標籤名稱
$nsfwIn = !empty($_POST['nsfw']) ? 1 : 0;
$authorIn = author_norm($_POST['author'] ?? '');   // 多位作者存成「A、B」

try {
    switch ($do) {
        case 'upload':
            $det = [];
            if (!empty($_POST['detect'])) { list($dIds, $det) = detect_characters((string)($_FILES['file']['name'] ?? '')); $chars = array_values(array_unique(array_merge($chars, $dIds))); }
            list($id, $err) = ingest_upload($_FILES['file'] ?? [], $kind, $chars, '', (int)($_POST['mtime'] ?? 0));
            if ($id && isset($_POST['variant']) && trim((string)$_POST['variant']) !== '') db()->prepare('UPDATE images SET variant = ? WHERE id = ?')->execute([mb_substr(trim((string)$_POST['variant']), 0, 60), $id]);   // 立繪差分的版本
            if ($id) { auto_portrait($id, $kind, $chars); if ($sc) tag_scenarios([$id], $sc, 'add'); if ($nsfwIn || $authorIn !== '') set_image_meta([$id], $nsfwIn ? 1 : null, $authorIn !== '' ? $authorIn : null); }
            json_out($err ? ['ok' => false, 'msg' => $err] : ['ok' => true, 'id' => $id, 'det' => $det, 'dup' => last_ingest_dup()]);
        case 'editor_url':    // 圖片編輯器的網址（空白＝用預設的 GitHub 網址）
            $u = trim((string)($_POST['url'] ?? ''));
            if ($u !== '' && !preg_match('#^(https?://\S+|[\w./\-]+)$#i', $u)) json_out(['ok' => false, 'msg' => '網址格式不正確']);
            set_setting('editor_url', mb_substr($u, 0, 300));
            json_out(['ok' => true]);
        case 'editor_save':   // 編輯器送回來的圖：另存成新圖片，沿用原圖的角色、劇本、類型、作者、日期
            $from = (int)($_POST['from'] ?? 0);
            $st = db()->prepare('SELECT * FROM images WHERE id = ?'); $st->execute([$from]);
            $src = $st->fetch();
            if (!$src) json_out(['ok' => false, 'msg' => '找不到原本的圖片']);
            $rows = [$src]; attach_chars($rows); attach_scenarios($rows); $src = $rows[0];
            $cids = array_map(function ($x) { return (int)$x['id']; }, $src['chars']);
            list($nid, $err) = ingest_upload($_FILES['file'] ?? [], $src['kind'], $cids, mb_substr($src['title'], 0, 180) . '（編輯）', (int)round(microtime(true) * 1000));
            if (!$nid) json_out(['ok' => false, 'msg' => $err ?: '儲存失敗']);
            $scn = implode('、', sc_names($src['sc']));
            if ($scn !== '') tag_scenarios([$nid], $scn, 'add');
            if ($src['nsfw'] || $src['author'] !== '') set_image_meta([$nid], $src['nsfw'] ? 1 : null, $src['author'] !== '' ? $src['author'] : null);
            db()->prepare('UPDATE images SET note = ? WHERE id = ?')->execute(['用編輯器編輯自 #' . $from, $nid]);
            if ($src['taken_at']) db()->prepare('UPDATE images SET taken_at = ?, taken_src = ? WHERE id = ?')->execute([$src['taken_at'], $src['taken_src'], $nid]);
            json_out(['ok' => true, 'id' => $nid, 'url' => url('admin/image.php?id=' . $nid)]);
        case 'add_url':
            $det = [];
            if (!empty($_POST['detect'])) {
                $u = (string)($_POST['url'] ?? '');
                list($dIds, $det) = detect_characters(parse_url($u, PHP_URL_PATH) . ' ' . $u);
                $chars = array_values(array_unique(array_merge($chars, $dIds)));
            }
            list($id, $err) = ingest_url((string)($_POST['url'] ?? ''), !empty($_POST['download']), $kind, $chars);
            if ($id) { auto_portrait($id, $kind, $chars); if ($sc) tag_scenarios([$id], $sc, 'add'); if ($nsfwIn || $authorIn !== '') set_image_meta([$id], $nsfwIn ? 1 : null, $authorIn !== '' ? $authorIn : null); }
            json_out($err ? ['ok' => false, 'msg' => $err] : ['ok' => true, 'id' => $id, 'det' => $det, 'dup' => last_ingest_dup()]);
        case 'link_cat_order': // 常用網站的分類順序（JSON 陣列，空字串＝未分類）
            $o = json_decode((string)($_POST['order'] ?? ''), true);
            if (!is_array($o)) json_out(['ok' => false, 'msg' => '格式不正確']);
            set_setting('link_cat_order', json_encode(array_values(array_unique(array_map(function ($x) { return mb_substr((string)$x, 0, 50); }, $o))), JSON_UNESCAPED_UNICODE));
            json_out(['ok' => true]);
        case 'link_add':      // 常用網站：把網址拖進頁面直接新增（名稱自動抓；同一個網址已經有了就跳過）
            $u = trim((string)($_POST['url'] ?? ''));
            if (!preg_match('#^https?://\S+$#i', $u)) json_out(['ok' => false, 'msg' => '網址格式不正確']);
            $u = mb_substr($u, 0, 500);
            $q = db()->prepare('SELECT id FROM links WHERE url = ?'); $q->execute([$u]);
            if ($old = $q->fetchColumn()) json_out(['ok' => true, 'id' => (int)$old, 'dup' => true]);
            $t = link_page_title($u);
            if ($t === '') $t = link_host_name($u);
            db()->prepare('INSERT INTO links (title, url, category, note, sort_order) VALUES (?, ?, ?, \'\', 0)')->execute([mb_substr($t, 0, 100), $u, mb_substr(trim((string)($_POST['cat'] ?? '')), 0, 50)]);
            $nid = (int)db()->lastInsertId();
            list($dIds, $dNames) = link_detect_chars($t);   // 網站名稱裡有角色名字，就順便標上
            if ($dIds) save_link_tags($nid, $dIds, '');
            json_out(['ok' => true, 'id' => $nid, 'title' => $t, 'dup' => false, 'names' => $dNames]);
        case 'link_bulk':     // 常用網站批次：mode = category（換分類，cat 空白＝未分類）／delete
            $in = ids($_POST['ids'] ?? []);
            if (!$in) json_out(['ok' => false, 'msg' => '請先選取網站']);
            $inl = implode(',', $in);
            if (($_POST['mode'] ?? '') === 'delete') { db()->exec("DELETE FROM links WHERE id IN ($inl)"); cleanup_scenarios(); }
            else db()->prepare("UPDATE links SET category = ? WHERE id IN ($inl)")->execute([mb_substr(trim((string)($_POST['cat'] ?? '')), 0, 50)]);
            json_out(['ok' => true]);
        case 'link_title':    // 常用網站：貼上網址後自動抓網站名稱
            $u = trim((string)($_POST['url'] ?? ''));
            if ($u !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $u)) $u = 'https://' . $u;
            $t = preg_match('#^https?://[^\s/]+#i', $u) ? link_page_title($u) : '';
            list($dIds, $dNames) = link_detect_chars($t);
            json_out(['ok' => true, 'title' => $t, 'host' => link_host_name($u), 'chars' => $dIds, 'names' => $dNames]);
        case 'yt_date':       // 影片表單貼上網址後，先把發布日帶進日期欄
            $yid = youtube_id((string)($_POST['url'] ?? ''));
            json_out(['ok' => true, 'date' => $yid ? youtube_publish_date($yid) : '']);
        case 'scenario_ignore_span':   // 劇本／活動：日期範圍本來就很大，不要標「日期差很多」
            $sid = (int)($_POST['id'] ?? 0);
            if (!$sid) json_out(['ok' => false, 'msg' => '找不到這個劇本']);
            db()->prepare('UPDATE scenarios SET ignore_span = ? WHERE id = ?')->execute([!empty($_POST['on']) ? 1 : 0, $sid]);
            json_out(['ok' => true]);
        case 'item_date_ok':   // 單筆內容的日期是故意的，不要標成可疑
            $type = (string)($_POST['type'] ?? ''); $iid = (int)($_POST['id'] ?? 0);
            $tbl = ['image' => 'images', 'video' => 'videos', 'story' => 'stories'][$type] ?? '';
            if (!$iid || $tbl === '') json_out(['ok' => false, 'msg' => '找不到這筆內容']);
            db()->prepare("UPDATE $tbl SET date_ok = ? WHERE id = ?")->execute([!empty($_POST['on']) ? 1 : 0, $iid]);
            json_out(['ok' => true]);
        case 'item_date':     // 時間軸：快速改一筆內容（圖片／影片／故事）的日期；空白＝回到自動
            $type = (string)($_POST['type'] ?? ''); $iid = (int)($_POST['id'] ?? 0);
            $dv = trim((string)($_POST['date'] ?? ''));
            if (!$iid || !in_array($type, ['image', 'video', 'story'], true)) json_out(['ok' => false, 'msg' => '找不到這筆內容']);
            if ($dv !== '' && !(preg_match('/^\d{4}-\d{2}-\d{2}$/', $dv) && checkdate((int)substr($dv, 5, 2), (int)substr($dv, 8, 2), (int)substr($dv, 0, 4)))) json_out(['ok' => false, 'msg' => '日期格式不對']);
            if ($type === 'image') {
                if ($dv === '') db()->prepare("UPDATE images SET taken_at = NULL, taken_src = '' WHERE id = ?")->execute([$iid]);
                else db()->prepare("UPDATE images SET taken_at = ?, taken_src = 'manual' WHERE id = ?")->execute([$dv . ' 00:00:00', $iid]);
            } elseif ($type === 'video') {
                db()->prepare('UPDATE videos SET shot_at = ? WHERE id = ?')->execute([$dv === '' ? null : $dv, $iid]);
            } else {
                db()->prepare('UPDATE stories SET written_at = ? WHERE id = ?')->execute([$dv === '' ? null : $dv, $iid]);
            }
            json_out(['ok' => true]);
        case 'date_scan':     // 補算舊圖的日期（一次一小批）
            list($did, $left, $found) = date_scan_batch(60);
            json_out(['ok' => true, 'done' => $did, 'left' => $left, 'found' => $found]);
        case 'dup_scan':      // 補算尚未有指紋的圖片（一次一小批，前端重複呼叫到沒有為止）
            list($did, $left) = fingerprint_batch(30);
            json_out(['ok' => true, 'done' => $did, 'left' => $left]);
        case 'dup_reset':     // 把「沒有外觀指紋」的本機圖片標回待處理，再用掃描補算（GD 剛啟用、或之前算失敗時用）
            if (!function_exists('imagecreatefromstring')) json_out(['ok' => false, 'msg' => 'PHP 沒有啟用 GD']);
            $cnt = db()->exec("UPDATE images SET sha1 = NULL WHERE phash = '' AND file LIKE 'uploads/%'");
            json_out(['ok' => true, 'n' => (int)$cnt]);
        case 'dup_merge':     // keep = 保留的圖片，ids = 要併進去再刪除的圖片
            json_out(['ok' => true, 'n' => merge_images((int)($_POST['keep'] ?? 0), ids($_POST['ids'] ?? []))]);
        case 'dup_unignore':
            json_out(['ok' => true, 'n' => unignore_dup_group(ids($_POST['ids'] ?? []))]);
        case 'dup_ignore':
            ignore_dup_group(ids($_POST['ids'] ?? []));
            json_out(['ok' => true]);
        case 'tag':
            $mode = in_array($_POST['mode'] ?? '', ['add', 'remove', 'set'], true) ? $_POST['mode'] : 'add';
            tag_images(ids($_POST['ids'] ?? []), $chars, $mode);
            json_out(['ok' => true]);
        case 'sheet_info':
            list($info, $serr) = sheet_fetch_info((string)($_POST['url'] ?? ''));
            json_out($info ? ['ok' => true, 'name' => $info['name'], 'pl' => $info['pl'], 'age' => $info['age'], 'sc' => $info['sc'], 'sc_err' => $info['sc_err']] : ['ok' => false, 'msg' => $serr]);
        case 'tag_sc':
            $mode = in_array($_POST['mode'] ?? '', ['add', 'remove', 'set'], true) ? $_POST['mode'] : 'add';
            tag_scenarios(ids($_POST['ids'] ?? []), $sc, $mode);
            json_out(['ok' => true]);
        case 'meta':   // 批次：mode = nsfw_on / nsfw_off / author（取代；空字串＝清除）/ author_add（加上）
            $m = (string)($_POST['mode'] ?? '');
            if ($m === 'nsfw_on' || $m === 'nsfw_off') set_image_meta(ids($_POST['ids'] ?? []), $m === 'nsfw_on' ? 1 : 0, null);
            elseif ($m === 'author') set_image_meta(ids($_POST['ids'] ?? []), null, $authorIn);
            elseif ($m === 'author_add') set_image_meta(ids($_POST['ids'] ?? []), null, $authorIn, true);
            json_out(['ok' => true]);
        case 'kind':
            $in = ids($_POST['ids'] ?? []);
            if ($in) db()->exec("UPDATE images SET kind = " . db()->quote($kind) . " WHERE id IN (" . implode(',', $in) . ")");
            json_out(['ok' => true]);
        case 'char_save':
            list($cid, $err) = save_character((int)($_POST['id'] ?? 0), [
                'name' => $_POST['name'] ?? '', 'name_sub' => $_POST['name_sub'] ?? '',
                'sheet_url' => $_POST['sheet_url'] ?? '', 'note' => $_POST['note'] ?? '', 'pl' => $_POST['pl'] ?? '',
            ]);
            json_out($err ? ['ok' => false, 'msg' => $err] : ['ok' => true, 'id' => $cid]);
        case 'img_save':
            $iid = (int)($_POST['id'] ?? 0);
            $st = db()->prepare('SELECT 1 FROM images WHERE id = ?');
            $st->execute([$iid]);
            if (!$st->fetchColumn()) json_out(['ok' => false, 'msg' => '找不到這張圖片']);
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
            db()->prepare('UPDATE images SET title = ?, kind = ?, nsfw = ?, author = ? WHERE id = ?')->execute([$title, $kind, $nsfwIn, $authorIn, $iid]);
            tag_images([$iid], $chars, 'set');
            if (isset($_POST['sc'])) tag_scenarios([$iid], $sc, 'set');
            $rows = [['id' => $iid]];
            attach_chars($rows);
            attach_scenarios($rows);
            json_out(['ok' => true, 'title' => $title, 'kind' => KINDS[$kind], 'chars' => $rows[0]['chars'], 'sc' => $rows[0]['sc'], 'nsfw' => $nsfwIn, 'author' => $authorIn]);
        case 'furball_look':  // 總覽：毛球外觀
            foreach (['inner', 'outer', 'belly'] as $k) {
                $v = strtolower((string)($_POST[$k] ?? ''));
                if (preg_match('/^#[0-9a-f]{6}$/', $v)) set_setting('furball_' . $k, $v);
            }
            foreach (['fluff' => 500, 'glow' => 100, 'flen' => 100, 'cover' => 100] as $k => $mx) if (isset($_POST[$k])) set_setting('furball_' . $k, (string)max(0, min($mx, (int)$_POST[$k])));
            json_out(['ok' => true]);
        case 'furball':       // 總覽：顯示／關掉每頁角落的毛球
            set_setting('furball_on', empty($_POST['on']) ? '0' : '1');
            json_out(['ok' => true]);
        case 'qs_done':       // 總覽的快速開始：點過的步驟記成做過
            $k = (string)($_POST['k'] ?? '');
            if (in_array($k, ['chars', 'imgs', 'tidy', 'stories'], true)) {
                $d = json_decode(setting('qs_done', '[]'), true); $d = is_array($d) ? $d : [];
                if (!in_array($k, $d, true)) { $d[] = $k; set_setting('qs_done', json_encode($d)); }
            }
            json_out(['ok' => true]);
        // ---------- 個人化：mode = l（淺色模式）／d（深色模式），各自存成「名稱_l」「名稱_d」 ----------
        case 'site_texture':  // 背景紋理
            $t = (string)($_POST['tex'] ?? '');
            if (!isset(TEXTURES[$t])) json_out(['ok' => false, 'msg' => '沒有這個樣式']);
            set_setting('tex_' . pers_mode($_POST['mode'] ?? ''), $t);
            json_out(['ok' => true]);
        case 'text_boost_k':  // 光暈 gk（%，0–250）、霧面 fb（px，0–30）；0＝不用
            $m = pers_mode($_POST['mode'] ?? '');
            if (isset($_POST['gk'])) set_setting('glow_k_' . $m, (string)max(0, min(250, (int)$_POST['gk'])));
            if (isset($_POST['fb'])) set_setting('frost_px_' . $m, (string)max(0, min(30, (int)$_POST['fb'])));
            json_out(['ok' => true]);
        case 'ui_op':         // 介面不透明度 0–100
            set_setting('ui_op_' . pers_mode($_POST['mode'] ?? ''), (string)max(0, min(100, (int)($_POST['v'] ?? 100))));
            json_out(['ok' => true]);
        case 'accent':        // 主題色 #rrggbb；空字串＝回到預設
        case 'panel_color':   // 介面色／背景色／文字主色／文字次色：what = panel／bg／fg／fg2
            $c = strtolower(trim((string)($_POST['v'] ?? '')));
            if ($c !== '' && !hex_ok($c)) json_out(['ok' => false, 'msg' => '顏色格式不正確']);
            $w = (string)($_POST['what'] ?? '');
            $key = $do === 'accent' ? 'accent' : (in_array($w, ['bg', 'fg', 'fg2'], true) ? $w : 'panel');
            set_setting($key . '_' . pers_mode($_POST['mode'] ?? ''), $c);
            json_out(['ok' => true, 'ink' => $c !== '' ? accent_ink($c) : '']);
        case 'site_bg':       // 全站背景圖：id（0＝不用）、op（3–100）、x／y（0–100）、z（10–1000）、bl（霧面 0–30）、fit；order＝選擇區的排列（兩個模式共用）
            $m = pers_mode($_POST['mode'] ?? '');
            if (isset($_POST['id'])) set_setting('site_bg_id_' . $m, (string)max(0, (int)$_POST['id']));
            if (isset($_POST['op'])) set_setting('site_bg_op_' . $m, (string)max(3, min(100, (int)$_POST['op'])));
            foreach (['x', 'y'] as $k) if (isset($_POST[$k])) set_setting('site_bg_' . $k . '_' . $m, (string)round(max(0, min(100, (float)$_POST[$k])), 2));
            if (isset($_POST['z'])) set_setting('site_bg_z_' . $m, (string)max(10, min(1000, (int)$_POST['z'])));
            if (isset($_POST['bl'])) set_setting('site_bg_bl_' . $m, (string)max(0, min(30, (int)$_POST['bl'])));
            if (isset($_POST['fit'])) set_setting('site_bg_fit_' . $m, $_POST['fit'] === 'contain' ? 'contain' : 'cover');
            if (isset($_POST['order'])) { $o = json_decode((string)$_POST['order'], true); if (is_array($o)) set_setting('site_bg_order', json_encode(array_values(array_unique(array_map('intval', $o))))); }
            json_out(['ok' => true]);
        case 'img_list':      // 總覽的背景圖選擇區、角色頁換背景／貼紙的「共用」頁籤：列出某個類型的圖片（新的在前），沒標角色的排前面
            $k = (string)($_POST['kind'] ?? ''); if (!isset(KINDS[$k])) json_out(['ok' => false, 'msg' => '沒有這個類型']);
            $st = db()->prepare("SELECT i.*, (SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR '、') FROM image_characters ic JOIN characters c ON c.id = ic.character_id WHERE ic.image_id = i.id) AS who,
                                        (SELECT GROUP_CONCAT(ic.character_id) FROM image_characters ic WHERE ic.image_id = i.id) AS cids
                                 FROM images i WHERE i.kind = ? ORDER BY (who IS NOT NULL), i.id DESC LIMIT 2000");
            $st->execute([$k]); $rows = $st->fetchAll();
            $names = []; foreach (db()->query('SELECT id, name FROM characters') as $c) $names[(int)$c['id']] = $c['name'];
            json_out(['ok' => true, 'names' => $names, 'imgs' => array_map(function ($r) { return ['id' => (int)$r['id'], 'thumb' => img_url($r), 'full' => img_url($r, false), 'title' => (string)$r['title'], 'who' => $r['who'], 'kind' => KINDS[$r['kind']] ?? '', 'nsfw' => (int)$r['nsfw'], 'cids' => $r['cids'] === null ? [] : array_map('intval', explode(',', $r['cids']))]; }, $rows)]);
        case 'kind_default':  // 後台圖片頁預設要顯示哪些類型（空白＝全部；none＝都不顯示）
            set_setting(($_POST['scope'] ?? '') === 'front' ? 'front_kind_default' : 'admin_kind_default', kind_norm((string)($_POST['kind'] ?? '')));
            json_out(['ok' => true]);
        case 'bulk_tag':      // 故事／BGM／影片的批次標籤：target = story|bgm|video、what = chars|sc、mode = add|remove|set
            $map = ['story' => ['story_characters', 'story_scenarios', 'story_id'], 'bgm' => ['bgm_characters', 'bgm_scenarios', 'bgm_id'], 'video' => ['video_characters', 'video_scenarios', 'video_id'], 'link' => ['link_characters', 'link_scenarios', 'link_id']];
            $tg = (string)($_POST['target'] ?? '');
            if (!isset($map[$tg])) json_out(['ok' => false, 'msg' => '不支援的項目'], 400);
            list($tc, $ts, $fk) = $map[$tg];
            $in = ids($_POST['ids'] ?? []);
            $mode = in_array($_POST['mode'] ?? '', ['add', 'remove', 'set'], true) ? $_POST['mode'] : 'add';
            if (!$in) json_out(['ok' => false, 'msg' => '請先選取項目']);
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $inl = implode(',', $in);
                if (($_POST['what'] ?? '') === 'sc') {
                    $vals = $mode === 'remove'
                        ? array_map('intval', $pdo->query('SELECT id FROM scenarios WHERE name IN (' . implode(',', array_map([$pdo, 'quote'], $sc ?: ['\0'])) . ')')->fetchAll(PDO::FETCH_COLUMN))
                        : scenario_ids_for($sc);
                    if ($mode === 'set') $pdo->exec("DELETE FROM `$ts` WHERE `$fk` IN ($inl)");
                    if ($mode === 'remove') { if ($vals) $pdo->exec("DELETE FROM `$ts` WHERE `$fk` IN ($inl) AND scenario_id IN (" . implode(',', $vals) . ')'); }
                    else foreach ($in as $i) foreach ($vals as $v) $pdo->exec("INSERT IGNORE INTO `$ts` (`$fk`, scenario_id) VALUES ($i, $v)");
                    cleanup_scenarios();
                } else {
                    if ($mode === 'set') $pdo->exec("DELETE FROM `$tc` WHERE `$fk` IN ($inl)");
                    if ($mode === 'remove') { if ($chars) $pdo->exec("DELETE FROM `$tc` WHERE `$fk` IN ($inl) AND character_id IN (" . implode(',', $chars) . ')'); }
                    else foreach ($in as $i) foreach ($chars as $c) $pdo->exec("INSERT IGNORE INTO `$tc` (`$fk`, character_id) SELECT $i, id FROM characters WHERE id = $c");
                }
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
            json_out(['ok' => true, 'n' => count($in)]);
        case 'autobk_run':    // 自動備份（頁面載入後在背景呼叫）：到期才做
            session_write_close();
            require_once __DIR__ . '/../inc/autobk.php';
            if (!autobk_due()) json_out(['ok' => true, 'skipped' => true]);
            list($g, $m) = autobk_run();
            json_out(['ok' => $g, 'msg' => $m]);
        case 'story_pick':    // 故事配圖：與目前標籤相關的圖片（all=1 則列出全部）
            $rows = story_image_candidates($chars, $sc, !empty($_POST['all']));
            json_out(['ok' => true, 'imgs' => array_map(function ($r) { return ['id' => (int)$r['id'], 'thumb' => img_url($r), 'title' => $r['title'], 'kind' => isset(KINDS[$r['kind']]) ? KINDS[$r['kind']] : '', 'nsfw' => (int)$r['nsfw']]; }, $rows)]);
        case 'stickers_save': // 角色頁的小貼紙：data＝JSON 陣列，整批取代
            $list = json_decode((string)($_POST['data'] ?? '[]'), true);
            if (!is_array($list)) json_out(['ok' => false, 'msg' => '資料格式不對']);
            json_out(['ok' => true, 'n' => save_char_stickers((int)($_POST['char'] ?? 0), $list)]);
        case 'story_bgset':   // 在故事頁直接換背景：原位取代（內文的 [圖N] 編號不變）；沒有背景時加在最後
            $sid = (int)($_POST['story'] ?? 0); $iid = (int)($_POST['id'] ?? 0);
            $ok = db()->prepare('SELECT 1 FROM images WHERE id = ?'); $ok->execute([$iid]);
            if (!$ok->fetchColumn()) json_out(['ok' => false, 'msg' => '找不到這張圖片']);
            $rows = db()->prepare("SELECT id FROM story_images WHERE story_id = ? AND pos = 'bg' ORDER BY sort_order, id LIMIT 1"); $rows->execute([$sid]);
            $cur = $rows->fetchColumn();
            if ($cur) db()->prepare('UPDATE story_images SET image_id = ? WHERE id = ?')->execute([$iid, (int)$cur]);
            else {
                $mx = db()->prepare('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM story_images WHERE story_id = ?'); $mx->execute([$sid]);
                db()->prepare("INSERT INTO story_images (story_id, image_id, pos, para, size, sort_order) VALUES (?, ?, 'bg', 0, 2, ?)")->execute([$sid, $iid, (int)$mx->fetchColumn()]);
            }
            json_out(['ok' => true]);
        case 'story_bg':      // 故事背景的調整值：op、x、y、z、bl、fit
            $sid = (int)($_POST['story'] ?? 0);
            set_setting('story_bg_' . $sid, json_encode(['op' => max(3, min(100, (int)($_POST['op'] ?? 18))), 'x' => round(max(0, min(100, (float)($_POST['x'] ?? 50))), 2), 'y' => round(max(0, min(100, (float)($_POST['y'] ?? 50))), 2),
                'z' => max(10, min(1000, (int)($_POST['z'] ?? 100))), 'bl' => max(0, min(30, (int)($_POST['bl'] ?? 0))), 'fit' => ($_POST['fit'] ?? '') === 'contain' ? 'contain' : 'cover']));
            json_out(['ok' => true]);
        case 'char_theme':    // 角色頁自己的亮暗：light／dark／空白（跟隨全站）
            $v = (string)($_POST['v'] ?? ''); if (!in_array($v, ['light', 'dark'], true)) $v = '';
            set_setting('char_theme_' . (int)($_POST['char'] ?? 0), $v);
            json_out(['ok' => true, 'v' => $v]);
        case 'char_bg':       // 角色頁背景圖；id = 0 表示不用背景
            $cid = (int)($_POST['char'] ?? 0);
            if (isset($_POST['fit'])) db()->prepare('UPDATE characters SET bg_fit = ? WHERE id = ?')->execute([$_POST['fit'] === 'contain' ? 'contain' : 'cover', $cid]);
            if (isset($_POST['op'])) db()->prepare('UPDATE characters SET bg_op = ? WHERE id = ?')->execute([max(3, min(100, (int)$_POST['op'])), $cid]);
            foreach (['x' => 'bg_x', 'y' => 'bg_y'] as $k => $col) {   // 位置存到小數點後 2 位，放大很多時才不會因為四捨五入而偏移
                if (isset($_POST[$k])) db()->prepare('UPDATE characters SET ' . $col . ' = ? WHERE id = ?')->execute([round(max(0, min(100, (float)$_POST[$k])), 2), $cid]);
            }
            if (isset($_POST['pm'])) db()->prepare('UPDATE characters SET bg_pm = ? WHERE id = ?')->execute([max(0, min(2, (int)$_POST['pm'])), $cid]);
            if (isset($_POST['zoom'])) db()->prepare('UPDATE characters SET bg_zoom = ? WHERE id = ?')->execute([max(10, min(1000, (int)$_POST['zoom'])), $cid]);
            if (isset($_POST['blur'])) set_setting('char_bgblur_' . $cid, (string)max(0, min(30, (int)$_POST['blur'])));   // 背景霧面（模糊 px）
            if (isset($_POST['id'])) { $bid = (int)$_POST['id']; db()->prepare('UPDATE characters SET bg_id = ? WHERE id = ?')->execute([$bid > 0 ? $bid : null, $cid]); }
            json_out(['ok' => true]);
        case 'bgs_save':      // 背景圖層（可疊很多層）：type = char（角色頁）／site（全站，要帶 mode）／story（故事）；layers＝JSON 陣列，由下到上
            $bt = (string)($_POST['type'] ?? '');
            if ($bt === 'char') { $cid = (int)($_POST['char'] ?? 0); $key = 'char_bgs_' . $cid; $kind = 'char'; }
            elseif ($bt === 'site') { $key = 'site_bgs_' . pers_mode($_POST['mode'] ?? ''); $kind = 'site'; }
            elseif ($bt === 'story') { $key = 'story_bgs_' . (int)($_POST['story'] ?? 0); $kind = 'story'; }
            else json_out(['ok' => false, 'msg' => '不支援的類型'], 400);
            $list = bg_layers_norm_list((string)($_POST['layers'] ?? '[]'), $kind);
            set_setting($key, json_encode($list));
            json_out(['ok' => true, 'layers' => $list]);
        case 'portrait':
            set_portrait((int)($_POST['char'] ?? 0), (int)($_POST['id'] ?? 0));
            json_out(['ok' => true]);
        case 'delete':
            json_out(['ok' => true, 'n' => delete_images(ids($_POST['ids'] ?? []))]);
    }
    json_out(['ok' => false, 'msg' => '未知的操作'], 400);
} catch (Throwable $e) {
    json_out(['ok' => false, 'msg' => '伺服器錯誤：' . $e->getMessage()], 500);
}
