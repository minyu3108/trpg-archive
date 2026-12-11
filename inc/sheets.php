<?php
/**
 * 從 Google 試算表角色卡讀出角色名稱、玩家（PL）、年齡，以及經歷過的劇本。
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

/** 從 CSV 文字找「角色」「玩家」「年齡」。回傳 ['name' => ..., 'pl' => ..., 'age' => ...]（找不到的為空字串） */
function sheet_extract($csv) {
    $out = ['name' => '', 'pl' => '', 'age' => ''];
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $csv);
    rewind($fp);
    $nameLabels = ['角色', '角色名', '角色名稱', '角色姓名', '姓名', '名字', '調查員姓名', 'name'];
    $plLabels = ['玩家', 'pl', '玩家名', 'player'];
    $ageLabels = ['年齡', '年龄', '年齢', 'age'];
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
            if ($out['age'] === '' && in_array($low, $ageLabels, true)) {
                $out['age'] = sheet_age_ok(sheet_next_value($row, $i));
            }
        }
        if ($out['name'] !== '' && $out['pl'] !== '' && $out['age'] !== '') break;
    }
    fclose($fp);
    return $out;
}

/** 年齡欄右邊的值：只收「24」「24歲」「不詳」這類。右邊其實是下一個欄位標籤（年齡沒填）時回傳空字串 */
function sheet_age_ok($v) {
    $v = trim((string)$v);
    if (preg_match('/^\d{1,4}\+?\s*歲?$/u', $v)) return preg_replace('/\s+/u', '', $v);
    if (in_array($v, ['不詳', '不明', '未知', '??', '？？', '?'], true)) return $v;
    return '';
}

/**
 * 經歷過的劇本：從試算表第 $start 列開始，C 欄是劇本名稱、左邊 A 欄是日期，到 C 欄第一個空白格為止。
 * 要用「匯出 CSV」的內容（列號跟試算表一致）；gviz 的 CSV 會自己猜標題列，列號可能對不上。
 * 回傳 [['name' => 劇本名稱, 'date' => 'Y-m-d' 或 ''], ...]（同名只留第一個，範例列與預設文字略過）
 */
function sheet_scenarios_from_csv($csv, $start = 121, $col = 2, $dateCol = 0) {
    $out = []; $seen = [];
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $csv);
    rewind($fp);
    $no = 0;
    while (($row = fgetcsv($fp)) !== false) {
        $no++;
        if ($no < $start) continue;
        $t = trim((string)($row[$col] ?? ''));
        if ($t === '') break;
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        $dc = trim((string)($row[$dateCol] ?? ''));
        if (preg_match('/^例\s*[:：]?/u', $dc)) continue;   // 範本的範例列：日期欄寫著「例:2064.4.1」
        if (preg_match('/^例\s*[:：]/u', $t) || preg_match('/^(?:none|null|undefined|未命名劇本|劇本名稱?|未設定|無)$/iu', $t)) continue;
        $t = mb_substr($t, 0, 100);
        $k = mb_strtolower($t);
        if (isset($seen[$k])) continue;
        $seen[$k] = true;
        $out[] = ['name' => $t, 'date' => parse_play_date((string)($row[$dateCol] ?? ''))];
        if (count($out) >= 300) break;
    }
    fclose($fp);
    return $out;
}

/** 同時下載多個網址（curl_multi，最多同時 $conc 個）。回傳同鍵值的陣列：成功為內容字串，失敗為 ['err' => 訊息] */
function sheet_http_many(array $urls, $conc = 8) {
    $out = [];
    if (!$urls) return $out;
    if (!function_exists('curl_multi_init')) {   // 沒有 curl：退回逐一下載
        foreach ($urls as $k => $u) { $err = ''; $tmp = fetch_url_to_tmp($u, $err); if ($tmp) { $out[$k] = (string)file_get_contents($tmp); @unlink($tmp); } else $out[$k] = ['err' => $err]; }
        return $out;
    }
    $ca = function_exists('ca_bundle') ? ca_bundle() : '';
    $mh = curl_multi_init();
    $queue = $urls; $running = []; $active = 0;
    $add = function () use (&$queue, &$running, $mh, $ca) {
        if (!$queue) return false;
        reset($queue); $k = key($queue); $u = array_shift($queue);
        $ch = curl_init($u);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25,
                CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36'];
        if ($ca !== '') $opt[CURLOPT_CAINFO] = $ca;
        curl_setopt_array($ch, $opt);
        curl_multi_add_handle($mh, $ch);
        $running[(int)$ch] = [$k, $ch];
        return true;
    };
    for ($i = 0; $i < $conc && $add(); $i++);
    do {
        curl_multi_exec($mh, $active);
        while ($info = curl_multi_info_read($mh)) {
            $ch = $info['handle']; list($k) = $running[(int)$ch];
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($info['result'] === CURLE_OK && $code >= 200 && $code < 300) $out[$k] = (string)curl_multi_getcontent($ch);
            elseif ($info['result'] === 60 || $info['result'] === 77) $out[$k] = ['err' => 'SSL 憑證驗證失敗（PHP 找不到憑證檔）'];
            elseif ($info['result'] !== CURLE_OK) $out[$k] = ['err' => curl_error($ch) ?: '連線失敗'];
            else $out[$k] = ['err' => '對方回應 HTTP ' . $code];
            curl_multi_remove_handle($mh, $ch); curl_close($ch); unset($running[(int)$ch]);
            $add();
        }
        if ($running) curl_multi_select($mh, 0.5);
    } while ($running);
    curl_multi_close($mh);
    return $out;
}

function sheet_csv_url($id, $gid) {
    return 'https://docs.google.com/spreadsheets/d/' . $id . '/gviz/tq?tqx=out:csv' . ($gid !== null ? '&gid=' . $gid : '');
}
/** 判讀一個分頁的下載結果。回傳 [info|null, 錯誤文字, 是否需要登入] */
function sheet_read_tab($body) {
    if (is_array($body)) return [null, $body['err'], false];
    $head = strtolower(ltrim($body));
    if (strpos($head, '<!doctype html') === 0 || strpos($head, '<html') === 0) return [null, '', true];
    $info = sheet_extract($body);
    if ($info['name'] === '' && $info['pl'] === '') return [null, '', false];
    return [$info, '', false];
}
/** 從試算表網頁原始碼找出所有分頁 gid */
function sheet_gids_from_html($html) {
    $found = [];
    foreach (['/sheet-button-(\d+)/', '/[?&#;]gid=(\d+)/', '/"sheetId"\s*:\s*(\d+)/', '/\\\\?"gid\\\\?"\s*:\s*\\\\?"?(\d+)/'] as $re) {
        if (preg_match_all($re, $html, $m)) foreach ($m[1] as $g) $found[$g] = true;
    }
    return array_slice(array_map('strval', array_keys($found)), 0, 30);
}
/** 上次在這份試算表找到人物卡的分頁（記在資料庫，下次直接讀那頁） */
function sheet_hint_key($id) { return 'sg:' . substr($id, 0, 44); }
function sheet_hint_get($id) { try { $g = setting(sheet_hint_key($id), ''); return $g === '' ? null : $g; } catch (Exception $e) { return null; } }
function sheet_hint_set($id, $gid) { try { set_setting(sheet_hint_key($id), $gid === null ? '' : (string)$gid); } catch (Exception $e) {} }

/**
 * 一次讀取多份試算表（整批新增用；同時下載，比逐份讀快很多）。回傳 [網址 => [info|null, 錯誤訊息|null]]。
 * 每份的順序：網址指定的分頁（或上次找到的分頁、第一個分頁）→ 其他分頁，每輪每份最多再試 6 個分頁，找到人物卡就停。
 */
function sheet_fetch_many(array $urls) {
    $out = []; $jobs = [];
    foreach (array_unique($urls) as $url) {
        $p = sheet_parse_url($url);
        if (!$p) { $out[$url] = [null, '不是 Google 試算表網址']; continue; }
        $key = $p[0] . ':' . ($p[1] === null ? '' : $p[1]);
        if (isset($_SESSION['sheet_cache3'][$key])) { $out[$url] = $_SESSION['sheet_cache3'][$key]; continue; }
        $first = $p[1] !== null ? $p[1] : sheet_hint_get($p[0]);
        $jobs[$url] = ['id' => $p[0], 'key' => $key, 'order' => [$first], 'tried' => [], 'res' => null, 'done' => false, 'login' => false, 'net' => '', 'listed' => false, 'pos' => 0];
    }
    $round = 0;
    while ($round++ < 8) {
        $req = [];
        foreach ($jobs as $url => &$j) {
            if ($j['done']) continue;
            $take = $j['pos'] === 0 ? 1 : 6;
            for ($n = 0; $n < $take && $j['pos'] < count($j['order']); $j['pos']++) {
                $gid = $j['order'][$j['pos']]; $tk = $gid === null ? '_' : $gid;
                if (isset($j['tried'][$tk])) continue;
                $j['tried'][$tk] = true;
                $req[$url . "\n" . $tk] = sheet_csv_url($j['id'], $gid); $n++;
            }
        }
        unset($j);
        if (!$req) break;
        $got = sheet_http_many($req);
        $needList = [];
        foreach ($jobs as $url => &$j) {
            if ($j['done']) continue;
            $firstRound = count($j['tried']) <= 1;
            // 依分頁順序檢查這一輪的結果，排前面的優先
            foreach ($j['order'] as $gid) {
                $tk = $gid === null ? '_' : $gid; $rk = $url . "\n" . $tk;
                if (!isset($got[$rk])) continue;
                list($info, $err, $login) = sheet_read_tab($got[$rk]);
                if ($info) $info['gid'] = $gid === null ? '' : (string)$gid;
                if ($login) { $j['login'] = true; $j['done'] = true; break; }
                if ($err !== '') { $j['net'] = $err; if ($firstRound) { $j['done'] = true; break; } continue; }
                if ($info && $info['name'] !== '') { $j['res'] = [$info, null]; $j['done'] = true; if ($gid !== null || $j['order'][0] !== null) sheet_hint_set($j['id'], $gid); break; }
                if ($info && $j['res'] === null) $j['res'] = [$info, null];
            }
            if (!$j['done'] && !$j['listed']) $needList[] = $url;
            elseif (!$j['done'] && $j['pos'] >= count($j['order'])) $j['done'] = true;
        }
        unset($j);
        if ($needList) {   // 列出其他分頁：先讀 /htmlview，沒找到再讀 /edit
            foreach (['/htmlview', '/edit'] as $suffix) {
                $lr = [];
                foreach ($needList as $url) if (!$jobs[$url]['listed']) $lr[$url] = 'https://docs.google.com/spreadsheets/d/' . $jobs[$url]['id'] . $suffix;
                if (!$lr) break;
                foreach (sheet_http_many($lr) as $url => $html) {
                    $gids = is_array($html) ? [] : sheet_gids_from_html($html);
                    if ($gids) { foreach ($gids as $g) $jobs[$url]['order'][] = $g; $jobs[$url]['listed'] = true; }
                }
            }
            foreach ($needList as $url) {
                $jobs[$url]['listed'] = true;
                if ($jobs[$url]['pos'] >= count($jobs[$url]['order'])) $jobs[$url]['done'] = true;
            }
        }
    }
    $final = [];
    foreach ($jobs as $url => $j) {
        $res = $j['res'];
        if ($res !== null && $res[0]['name'] === '' && $res[0]['pl'] === '') $res = null;
        if ($res === null) {
            if ($j['login']) $res = [null, '讀不到這份試算表（需要登入）。請把分享設定改成「知道連結的任何人可檢視」'];
            elseif ($j['net'] !== '' && count($j['tried']) <= 1) $res = [null, '讀不到這份試算表：' . $j['net'] . '（請確認分享設定是「知道連結的任何人可檢視」）'];
            else $res = [null, '整份試算表裡沒找到「角色」或「玩家」欄位。可以在網址後面加上人物卡分頁的 gid=，或在網址前面自己寫上名稱'];
        }
        $final[$url] = [$res, $j['id']];
    }
    // 經歷過的劇本：找到人物卡的分頁後，再用「匯出 CSV」讀一次（列號才會跟試算表一致）
    $sreq = [];
    foreach ($final as $url => $f) {
        if ($f[0][0] === null) continue;
        $sreq[$url] = 'https://docs.google.com/spreadsheets/d/' . $f[1] . '/export?format=csv' . ($f[0][0]['gid'] !== '' ? '&gid=' . $f[0][0]['gid'] : '');
    }
    $sgot = $sreq ? sheet_http_many($sreq) : [];
    foreach ($final as $url => $f) {
        $res = $f[0];
        if ($res[0] !== null) {
            $res[0]['sc'] = []; $res[0]['sc_err'] = '';
            $body = $sgot[$url] ?? null;
            if (is_array($body)) $res[0]['sc_err'] = '讀不到劇本：' . $body['err'];
            elseif (!is_string($body)) $res[0]['sc_err'] = '讀不到劇本';
            elseif (preg_match('/^\s*<(?:!doctype|html)/i', $body)) $res[0]['sc_err'] = '讀不到劇本（匯出被擋下）';
            else $res[0]['sc'] = sheet_scenarios_from_csv($body);
        }
        $key = $jobs[$url]['key'];
        if ($res[0] !== null && $res[0]['sc_err'] === '' && isset($_SESSION)) $_SESSION['sheet_cache3'][$key] = $res;   // 只快取成功的結果
        $out[$url] = $res;
    }
    return $out;
}

/** 讀取一份試算表資訊。回傳 [['name'=>, 'pl'=>]|null, 錯誤訊息|null] */
function sheet_fetch_info($url) {
    $r = sheet_fetch_many([$url]);
    return $r[$url];
}
