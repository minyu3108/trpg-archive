<?php
// 後台頂列的「常用網站」：同一份頁面，只是套用後台頂列，點選後不會跳到前台
require_once __DIR__ . '/../inc/boot.php';
require_admin();
define('ADMIN_VIEW', 1);
require __DIR__ . '/../links.php';
