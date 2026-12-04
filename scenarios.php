<?php
// 劇本／活動只保留時間軸；這個網址留著給舊連結用，直接轉過去
require_once __DIR__ . '/inc/boot.php';
$c = (int)($_GET['c'] ?? 0);
redirect(url('timeline.php' . ($c ? '?c=' . $c : '')));
