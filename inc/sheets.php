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

/** 讀取試算表資訊。回傳 [['name'=>, 'pl'=>]|null, 錯誤訊息|null]；同一次登入內相同網址只讀一次 */
function sheet_fetch_info($url) {
    $p = sheet_parse_url($url);
    if (!$p) return [null, '不是 Google 試算表網址'];
    $key = $p[0] . ':' . ($p[1] === null ? '' : $p[1]);
    if (isset($_SESSION['sheet_cache'][$key])) return $_SESSION['sheet_cache'][$key];
    $csvUrl = 'https://docs.google.com/spreadsheets/d/' . $p[0] . '/gviz/tq?tqx=out:csv' . ($p[1] !== null ? '&gid=' . $p[1] : '');
    $err = '';
    $tmp = fetch_url_to_tmp($csvUrl, $err);
    if (!$tmp) {
        $res = [null, '讀不到這份試算表：' . $err . '（請確認分享設定是「知道連結的任何人可檢視」）'];
    } else {
        $body = (string)file_get_contents($tmp);
        @unlink($tmp);
        if (stripos(ltrim($body), '<!doctype html') === 0 || stripos(ltrim($body), '<html') === 0) {
            $res = [null, '讀不到這份試算表（需要登入）。請把分享設定改成「知道連結的任何人可檢視」'];
        } else {
            $info = sheet_extract($body);
            $res = $info['name'] === '' && $info['pl'] === ''
                ? [null, '這個分頁裡沒找到「角色」或「玩家」欄位。網址要指向人物卡那一個分頁（網址裡有 gid=）']
                : [$info, null];
        }
    }
    if ($res[0] !== null && isset($_SESSION)) $_SESSION['sheet_cache'][$key] = $res;   // 只快取成功的結果
    return $res;
}
