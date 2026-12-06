<?php
/** 背景多層疊加：角色頁、全站（淺色／深色各一套）、故事的背景都是「一串圖層」，由下到上依序疊起來，每層各自有明顯程度、位置、縮放、完整／填滿、霧面。
 *  存在 settings：char_bgs_<角色id>、site_bgs_l／site_bgs_d、story_bgs_<故事id>（JSON）。
 *  沒存過的時候，沿用舊的「單張背景」設定（characters 的 bg_* 欄位、site_bg_*_l／d、故事的背景配圖＋story_bg_<id>），所以舊資料不用轉換。
 *  存了之後（就算是空的，代表「不用背景」）就只看這串圖層。 */
const BG_LAYER_MAX = 12;
const BG_DEFAULTS = [
    'char'  => ['op' => 20, 'fit' => 'contain'],
    'site'  => ['op' => 18, 'fit' => 'cover'],
    'story' => ['op' => 18, 'fit' => 'cover'],
];

/** 一層的設定整理成合法的值；沒有圖片編號就回 null */
function bg_layer_norm($a, array $d) {
    if (!is_array($a)) return null;
    $id = (int)($a['id'] ?? 0);
    if ($id <= 0) return null;
    $fit = (string)($a['fit'] ?? $d['fit']);
    return ['id' => $id, 'op' => max(3, min(100, (int)($a['op'] ?? $d['op']))),
            'x' => round(max(0, min(100, (float)($a['x'] ?? 50))), 2), 'y' => round(max(0, min(100, (float)($a['y'] ?? 50))), 2),
            'z' => max(10, min(1000, (int)($a['z'] ?? 100))), 'fit' => $fit === 'contain' ? 'contain' : 'cover',
            'bl' => max(0, min(30, (int)($a['bl'] ?? 0))), 'pm' => max(0, min(2, (int)($a['pm'] ?? 2)))];
}
function bg_layers_norm_list($list, $kind) {
    if (is_string($list)) $list = json_decode($list, true);
    if (!is_array($list)) return [];
    $d = BG_DEFAULTS[$kind] ?? BG_DEFAULTS['site'];
    $out = [];
    foreach (array_slice(array_values($list), 0, BG_LAYER_MAX) as $a) if ($n = bg_layer_norm($a, $d)) $out[] = $n;
    return $out;
}
/** settings 裡的圖層清單；從沒存過回 null（代表要用舊的單張設定） */
function bg_layers_load($key) {
    $raw = setting($key, "\x00");
    if ($raw === "\x00") return null;
    $a = json_decode((string)$raw, true);
    return is_array($a) ? $a : [];
}
/** 角色頁：$c 是 characters 的一列 */
function bg_layers_char_raw(array $c) {
    $r = bg_layers_load('char_bgs_' . (int)$c['id']);
    if ($r !== null) return $r;
    if (empty($c['bg_id'])) return [];
    return [['id' => (int)$c['bg_id'], 'op' => $c['bg_op'] ?? 20, 'x' => $c['bg_x'] ?? 50, 'y' => $c['bg_y'] ?? 50, 'z' => $c['bg_zoom'] ?? 100,
             'fit' => $c['bg_fit'] ?? 'cover', 'bl' => setting('char_bgblur_' . (int)$c['id'], '0'), 'pm' => $c['bg_pm'] ?? 0]];
}
/** 全站：$m 是 l（淺色）或 d（深色） */
function bg_layers_site_raw($m) {
    $r = bg_layers_load('site_bgs_' . $m);
    if ($r !== null) return $r;
    $id = (int)pers_get('site_bg_id', $m, '0');
    if ($id <= 0) return [];
    return [['id' => $id, 'op' => pers_get('site_bg_op', $m, '18'), 'x' => pers_get('site_bg_x', $m, '50'), 'y' => pers_get('site_bg_y', $m, '50'), 'z' => pers_get('site_bg_z', $m, '100'),
             'fit' => pers_get('site_bg_fit', $m, 'cover'), 'bl' => pers_get('site_bg_bl', $m, '0'), 'pm' => 2]];
}
/** 故事：$imgs 是 story_images_get 的結果（舊的單張背景放在配圖裡，位置＝bg） */
function bg_layers_story_raw($sid, array $imgs) {
    $r = bg_layers_load('story_bgs_' . (int)$sid);
    if ($r !== null) return $r;
    foreach ($imgs as $im) {
        if ($im['pos'] !== 'bg') continue;
        $a = story_bg_cfg((int)$sid);
        return [['id' => (int)$im['image_id'], 'op' => $a['op'], 'x' => $a['x'], 'y' => $a['y'], 'z' => $a['z'], 'fit' => $a['fit'], 'bl' => $a['bl'], 'pm' => 2]];
    }
    return [];
}
/** 圖層清單 → 每層加上圖片網址、縮圖、長寬比、CSS（背景已刪除的圖片會被略過） */
function bg_layers_resolve(array $raw, $kind) {
    $d = BG_DEFAULTS[$kind] ?? BG_DEFAULTS['site'];
    $layers = []; foreach (array_slice(array_values($raw), 0, BG_LAYER_MAX) as $a) if ($n = bg_layer_norm($a, $d)) $layers[] = $n;
    if (!$layers) return [];
    $ids = array_values(array_unique(array_column($layers, 'id')));
    $st = db()->prepare('SELECT id, file, thumb, nsfw FROM images WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute($ids);
    $im = []; foreach ($st->fetchAll() as $r) $im[(int)$r['id']] = $r;
    $out = [];
    foreach ($layers as $l) {
        if (!isset($im[$l['id']])) continue;
        $r = $im[$l['id']];
        $l['url'] = asset($r['file']); $l['thumb'] = asset($r['thumb'] ?: $r['file']); $l['nsfw'] = !empty($r['nsfw']);
        $l['css'] = bg_css($r['file'], $l['fit'], $l['z'], $l['x'], $l['y'], $l['pm']);
        $l['ar'] = $l['css']['ar'];
        $out[] = $l;
    }
    return $out;
}
/** 圖層 → HTML（由下到上，後面的蓋在前面上）。$cls：cbg（角色頁）、sbg（故事）、sitebg sb-l／sb-d（全站）；$nsfwBlur＝true 時，標了成人的圖用大模糊 */
function bg_layers_html(array $res, $cls, $nsfwBlur = false) {
    $o = '';
    foreach ($res as $b) {
        $nsfw = $nsfwBlur && $b['nsfw'];
        $o .= '<div class="' . $cls . ($b['css']['fit'] === 'contain' ? ' contain' : '') . ($nsfw ? ' nsfw' : '') . '" data-ar="' . $b['ar'] . '" style="background-image:url(\'' . h(str_replace("'", '%27', $b['url'])) . '\');opacity:'
            . round($b['op'] / 100, 2) . ';background-size:' . $b['css']['size'] . ';background-position:' . $b['css']['pos'] . ($nsfw ? '' : bg_blur_css($b['bl'])) . '" aria-hidden="true"></div>';
    }
    return $o;
}
/** 給 JS 調整面板用的圖層資料（不含 css 字串） */
function bg_layers_js(array $res) {
    return array_map(function ($b) { return ['id' => $b['id'], 'url' => $b['url'], 'thumb' => $b['thumb'], 'ar' => $b['ar'], 'op' => $b['op'], 'x' => $b['x'], 'y' => $b['y'], 'z' => $b['z'], 'fit' => $b['fit'], 'bl' => $b['bl'], 'pm' => $b['pm']]; }, $res);
}
