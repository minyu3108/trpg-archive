<?php
/**
 * 從 Google 試算表角色卡讀出角色名稱與玩家（PL）。
 * 只讀「知道連結的任何人可檢視」的試算表，透過 Google 的 gviz CSV 輸出，不需要登入或 API 金鑰。
 */

/** 解析試算表網址，回傳 [id, gid|null]，不是 Google 試算表網址則回傳 null */
function sheet_parse_url($url) {
    if (!preg_match('#^https://docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]+)#', trim($url), $m)) return null;
    $gid = preg_match('/[#&?]gid=(\d+)/', $url, $g) ? $g[1] : null;
    return [$m[1], $gid];
}

/** 一列的標籤欄後面第一個有內容的格子 */
function sheet_next_value(array $row, $i) {
    for ($k = $i + 1, $n = count($row); $k < $n; $k++) {
        $v = trim((string)$row[$k]);
        if ($v !== '') return $v;
    }
    return '';
}

/** 從 CSV 文字找「角色」與「玩家」。回傳 ['name' => ..., 'pl' => ...]（找不到的為空字串） */
function sheet_extract($csv) {
    $out = ['name' => '', 'pl' => ''];
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $csv);
    rewind($fp);
    $nameLabels = ['角色', '角色名', '角色名稱', '角色姓名', '姓名', '名字', '調查員姓名', 'name'];
    $plLabels = ['玩家', 'pl', '玩家名', 'player'];
    $rowNo = 0;
    while (($row = fgetcsv($fp)) !== false && $rowNo < 60) {
        $rowNo++;
        foreach ($row as $i => $cell) {
            $t = trim((string)$cell);
            if ($t === '') continue;
            $low = mb_strtolower($t);
            if ($out['name'] === '') {
                $isLabel = in_array($low, $nameLabels, true)
                    || (mb_strlen($t) <= 200 && mb_substr($t, -2) === '角色' && mb_strpos($t, '基本資訊') !== false);   // 範本第一格是整段標題以「角色」結尾
                if ($isLabel) $out['name'] = mb_substr(sheet_next_value($row, $i), 0, 100);
            }
            if ($out['pl'] === '' && in_array($low, $plLabels, true)) {
                $out['pl'] = mb_substr(sheet_next_value($row, $i), 0, 100);
            }
        }
        if ($out['name'] !== '' && $out['pl'] !== '') break;
    }
    fclose($fp);
    return $out;
}

/** 讀一個分頁的 CSV 並找「角色」「玩家」。回傳 [info|null, 錯誤文字, 是否需要登入] */
function sheet_try_tab($id, $gid) {
    $csvUrl = 'https://docs.google.com/spreadsheets/d/' . $id . '/gviz/tq?tqx=out:csv' . ($gid !== null ? '&gid=' . $gid : '');
    $err = '';
    $tmp = fetch_url_to_tmp($csvUrl, $err);
    if (!$tmp) return [null, $err, false];
    $body = (string)file_get_contents($tmp);
    @unlink($tmp);
    $head = strtolower(ltrim($body));
    if (strpos($head, '<!doctype html') === 0 || strpos($head, '<html') === 0) return [null, '', true];
    $info = sheet_extract($body);
    if ($info['name'] === '' && $info['pl'] === '') return [null, '', false];
    return [$info, '', false];
}

/** 列出試算表的所有分頁 gid（讀試算表的網頁原始碼，找不到就回傳空陣列） */
function sheet_list_gids($id) {
    foreach (['/htmlview', '/edit'] as $suffix) {
        $err = '';
        $tmp = fetch_url_to_tmp('https://docs.google.com/spreadsheets/d/' . $id . $suffix, $err);
        if (!$tmp) continue;
        $html = (string)file_get_contents($tmp);
        @unlink($tmp);
        $found = [];
        foreach (['/sheet-button-(\d+)/', '/[?&#;]gid=(\d+)/', '/"sheetId"\s*:\s*(\d+)/', '/\\\\?"gid\\\\?"\s*:\s*\\\\?"?(\d+)/'] as $re) {
            if (preg_match_all($re, $html, $m)) foreach ($m[1] as $g) $found[$g] = true;
        }
        if ($found) return array_slice(array_map('strval', array_keys($found)), 0, 30);
    }
    return [];
}

/**
 * 讀取試算表資訊。回傳 [['name'=>, 'pl'=>]|null, 錯誤訊息|null]；同一次登入內相同網址只讀一次。
 * 網址有 gid 時先讀那個分頁；沒有 gid、或那個分頁裡沒有「角色」「玩家」欄位時，會逐一嘗試其他分頁，找到人物卡為止。
 */
function sheet_fetch_info($url) {
    $p = sheet_parse_url($url);
    if (!$p) return [null, '不是 Google 試算表網址'];
    $key = $p[0] . ':' . ($p[1] === null ? '' : $p[1]);
    if (isset($_SESSION['sheet_cache'][$key])) return $_SESSION['sheet_cache'][$key];
    $res = null;
    $tried = [];
    $order = [$p[1]];   // 網址指定的分頁（沒指定就是第一個分頁）
    $pending = true;    // 還沒列出其他分頁
    $loginNeeded = false; $netErr = '';
    for ($i = 0; $i < count($order) && $i < 31; $i++) {
        $gid = $order[$i];
        $tk = $gid === null ? '_' : $gid;
        if (isset($tried[$tk])) continue;
        $tried[$tk] = true;
        list($info, $err, $login) = sheet_try_tab($p[0], $gid);
        if ($login) { $loginNeeded = true; break; }
        if ($err !== '') { $netErr = $err; if ($i === 0) break; continue; }
        if ($info && $info['name'] !== '') { $res = [$info, null]; break; }
        if ($info && $res === null) $res = [$info, null];   // 只有 PL 沒有名稱：先留著，繼續找更好的
        if ($pending) {
            $pending = false;
            foreach (sheet_list_gids($p[0]) as $g) $order[] = $g;
        }
    }
    if ($res !== null && $res[0]['name'] === '' && $res[0]['pl'] === '') $res = null;
    if ($res === null) {
        if ($loginNeeded) $res = [null, '讀不到這份試算表（需要登入）。請把分享設定改成「知道連結的任何人可檢視」'];
        elseif ($netErr !== '' && count($tried) <= 1) $res = [null, '讀不到這份試算表：' . $netErr . '（請確認分享設定是「知道連結的任何人可檢視」）'];
        else $res = [null, '整份試算表裡沒找到「角色」或「玩家」欄位。可以在網址後面加上人物卡分頁的 gid=，或在網址前面自己寫上名稱'];
    }
    if ($res[0] !== null && isset($_SESSION)) $_SESSION['sheet_cache'][$key] = $res;   // 只快取成功的結果
    return $res;
}
