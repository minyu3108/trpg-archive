<?php
// 後台頂列的「BGM」：同一份頁面套用後台頂列
require_once __DIR__ . '/../inc/boot.php';
require_admin();
define('ADMIN_VIEW', 1);
require __DIR__ . '/../bgm.php';
