<?php
/** 資料表定義。boot.php 連線時會檢查版本，舊資料庫會自動補上新資料表。 */
const SCHEMA_VER = 38;

function schema_sql() {
    return [
        "CREATE TABLE IF NOT EXISTS settings (
            k VARCHAR(50) NOT NULL PRIMARY KEY,
            v TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS images (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            file VARCHAR(500) NOT NULL,
            thumb VARCHAR(500) NOT NULL DEFAULT '',
            title VARCHAR(200) NOT NULL DEFAULT '',
            kind VARCHAR(20) NOT NULL DEFAULT 'art',
            source_url VARCHAR(500) NOT NULL DEFAULT '',
            note TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_kind (kind)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS characters (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            name_sub VARCHAR(100) NOT NULL DEFAULT '',
            sheet_url VARCHAR(500) NOT NULL DEFAULT '',
            portrait_id INT UNSIGNED NULL,
            note TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_sort (sort_order, id),
            CONSTRAINT fk_char_portrait FOREIGN KEY (portrait_id) REFERENCES images (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS image_characters (
            image_id INT UNSIGNED NOT NULL,
            character_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (image_id, character_id),
            KEY idx_char (character_id),
            CONSTRAINT fk_ic_image FOREIGN KEY (image_id) REFERENCES images (id) ON DELETE CASCADE,
            CONSTRAINT fk_ic_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 2：PL（玩家）標籤
        "CREATE TABLE IF NOT EXISTS players (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            UNIQUE KEY uq_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS character_players (
            character_id INT UNSIGNED NOT NULL,
            player_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (character_id, player_id),
            KEY idx_player (player_id),
            CONSTRAINT fk_cp_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE,
            CONSTRAINT fk_cp_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 3：故事
        "CREATE TABLE IF NOT EXISTS stories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            url VARCHAR(500) NOT NULL DEFAULT '',
            summary TEXT NULL,
            body MEDIUMTEXT NULL,
            written_at DATE NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_written (written_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS story_characters (
            story_id INT UNSIGNED NOT NULL,
            character_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (story_id, character_id),
            KEY idx_scchar (character_id),
            CONSTRAINT fk_sc_story FOREIGN KEY (story_id) REFERENCES stories (id) ON DELETE CASCADE,
            CONSTRAINT fk_sc_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 4：常用網站
        "CREATE TABLE IF NOT EXISTS links (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(100) NOT NULL,
            url VARCHAR(500) NOT NULL,
            category VARCHAR(50) NOT NULL DEFAULT '',
            note VARCHAR(300) NOT NULL DEFAULT '',
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_cat (category, sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 5：劇本標籤
        "CREATE TABLE IF NOT EXISTS scenarios (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            UNIQUE KEY uq_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS image_scenarios (
            image_id INT UNSIGNED NOT NULL,
            scenario_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (image_id, scenario_id),
            KEY idx_scen (scenario_id),
            CONSTRAINT fk_is_image FOREIGN KEY (image_id) REFERENCES images (id) ON DELETE CASCADE,
            CONSTRAINT fk_is_scen FOREIGN KEY (scenario_id) REFERENCES scenarios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 7：重複圖片偵測——「不是重複」的配對
        "CREATE TABLE IF NOT EXISTS dup_ignore (
            a INT UNSIGNED NOT NULL,
            b INT UNSIGNED NOT NULL,
            PRIMARY KEY (a, b)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 8：故事也可以標記劇本
        "CREATE TABLE IF NOT EXISTS story_scenarios (
            story_id INT UNSIGNED NOT NULL,
            scenario_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (story_id, scenario_id),
            KEY idx_ss_scen (scenario_id),
            CONSTRAINT fk_ss_story FOREIGN KEY (story_id) REFERENCES stories (id) ON DELETE CASCADE,
            CONSTRAINT fk_ss_scen FOREIGN KEY (scenario_id) REFERENCES scenarios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 9：影片（YouTube 連結），可標角色與劇本／活動
        "CREATE TABLE IF NOT EXISTS videos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            url VARCHAR(500) NOT NULL,
            yt_id VARCHAR(20) NOT NULL DEFAULT '',
            note TEXT NULL,
            shot_at DATE NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_vshot (shot_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS video_characters (
            video_id INT UNSIGNED NOT NULL,
            character_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (video_id, character_id),
            KEY idx_vchar (character_id),
            CONSTRAINT fk_vc_video FOREIGN KEY (video_id) REFERENCES videos (id) ON DELETE CASCADE,
            CONSTRAINT fk_vc_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 11：BGM（YouTube 連結），可標角色與劇本／活動，由全站浮動播放器播放
        "CREATE TABLE IF NOT EXISTS bgms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            url VARCHAR(500) NOT NULL,
            yt_id VARCHAR(20) NOT NULL DEFAULT '',
            note TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bgm_characters (
            bgm_id INT UNSIGNED NOT NULL,
            character_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (bgm_id, character_id),
            KEY idx_bchar (character_id),
            CONSTRAINT fk_bc_bgm FOREIGN KEY (bgm_id) REFERENCES bgms (id) ON DELETE CASCADE,
            CONSTRAINT fk_bc_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bgm_scenarios (
            bgm_id INT UNSIGNED NOT NULL,
            scenario_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (bgm_id, scenario_id),
            KEY idx_bscen (scenario_id),
            CONSTRAINT fk_bs_bgm FOREIGN KEY (bgm_id) REFERENCES bgms (id) ON DELETE CASCADE,
            CONSTRAINT fk_bs_scen FOREIGN KEY (scenario_id) REFERENCES scenarios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS video_scenarios (
            video_id INT UNSIGNED NOT NULL,
            scenario_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (video_id, scenario_id),
            KEY idx_vscen (scenario_id),
            CONSTRAINT fk_vs_video FOREIGN KEY (video_id) REFERENCES videos (id) ON DELETE CASCADE,
            CONSTRAINT fk_vs_scen FOREIGN KEY (scenario_id) REFERENCES scenarios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 22：故事配圖（整頁背景／左側／右側／插在文字中間）
        "CREATE TABLE IF NOT EXISTS story_images (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            story_id INT UNSIGNED NOT NULL,
            image_id INT UNSIGNED NOT NULL,
            pos VARCHAR(8) NOT NULL DEFAULT 'right',
            para SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            size TINYINT UNSIGNED NOT NULL DEFAULT 2,
            sort_order INT NOT NULL DEFAULT 0,
            KEY idx_si_story (story_id, sort_order),
            CONSTRAINT fk_si_story FOREIGN KEY (story_id) REFERENCES stories (id) ON DELETE CASCADE,
            CONSTRAINT fk_si_image FOREIGN KEY (image_id) REFERENCES images (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 常用網站可以標角色、劇本／活動（選填）
        "CREATE TABLE IF NOT EXISTS link_characters (
            link_id INT UNSIGNED NOT NULL,
            character_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (link_id, character_id),
            KEY idx_lc_char (character_id),
            CONSTRAINT fk_lc_link FOREIGN KEY (link_id) REFERENCES links (id) ON DELETE CASCADE,
            CONSTRAINT fk_lc_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS link_scenarios (
            link_id INT UNSIGNED NOT NULL,
            scenario_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (link_id, scenario_id),
            KEY idx_ls_sc (scenario_id),
            CONSTRAINT fk_ls_link FOREIGN KEY (link_id) REFERENCES links (id) ON DELETE CASCADE,
            CONSTRAINT fk_ls_sc FOREIGN KEY (scenario_id) REFERENCES scenarios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 角色頁的小貼紙：x＝中心點在頁面寬度的位置（%）、y＝中心點離頁面頂端的距離（px）、w＝寬度（px）、rot＝旋轉角度
        "CREATE TABLE IF NOT EXISTS character_stickers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            character_id INT UNSIGNED NOT NULL,
            image_id INT UNSIGNED NOT NULL,
            x DECIMAL(7,3) NOT NULL DEFAULT 50,
            y INT NOT NULL DEFAULT 200,
            w SMALLINT UNSIGNED NOT NULL DEFAULT 120,
            rot SMALLINT NOT NULL DEFAULT 0,
            z SMALLINT NOT NULL DEFAULT 0,
            KEY idx_cs_char (character_id),
            CONSTRAINT fk_cs_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE,
            CONSTRAINT fk_cs_image FOREIGN KEY (image_id) REFERENCES images (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // 版本 37：角色經歷過的劇本（從角色卡試算表讀，也可以手動改）。跟圖片上的劇本標籤共用同一份 scenarios
        "CREATE TABLE IF NOT EXISTS character_scenarios (
            character_id INT UNSIGNED NOT NULL,
            scenario_id INT UNSIGNED NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            played_on DATE NULL DEFAULT NULL,
            PRIMARY KEY (character_id, scenario_id),
            KEY idx_cscn_sc (scenario_id),
            CONSTRAINT fk_cscn_char FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE CASCADE,
            CONSTRAINT fk_cscn_sc FOREIGN KEY (scenario_id) REFERENCES scenarios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

/** 補欄位：資料表若還沒有這個欄位才新增（MySQL 與 MariaDB 都適用） */
function ensure_column(PDO $pdo, $table, $col, $ddl) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $col]);
    if (!(int)$st->fetchColumn()) $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $col . '` ' . $ddl);
}

function run_schema(PDO $pdo) {
    foreach (schema_sql() as $sql) $pdo->exec($sql);
    // 版本 6：圖片的 NSFW 標記與作者
    ensure_column($pdo, 'images', 'nsfw', 'TINYINT(1) NOT NULL DEFAULT 0');
    ensure_column($pdo, 'images', 'author', "VARCHAR(100) NOT NULL DEFAULT ''");
    // 版本 7：檔案指紋。NULL＝還沒算過；空字串＝算過但沒有（外部連結或讀不到）
    ensure_column($pdo, 'images', 'sha1', 'CHAR(40) NULL DEFAULT NULL');
    ensure_column($pdo, 'images', 'phash', 'CHAR(16) NULL DEFAULT NULL');
    $ix = $pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'images' AND INDEX_NAME = 'idx_sha1'");
    $ix->execute();
    if (!(int)$ix->fetchColumn()) $pdo->exec('ALTER TABLE images ADD INDEX idx_sha1 (sha1)');
    // 版本 10：圖片日期（時間軸用）。taken_src 為 NULL＝還沒找過
    ensure_column($pdo, 'images', 'taken_at', 'DATETIME NULL DEFAULT NULL');
    ensure_column($pdo, 'images', 'taken_src', 'VARCHAR(10) NULL DEFAULT NULL');
    // 版本 30：劇本／活動自己設定的日期（時間軸用）。沒設定時，日期由底下的圖片、影片、故事自動算
    ensure_column($pdo, 'scenarios', 'ignore_span', 'TINYINT(1) NOT NULL DEFAULT 0');   // 後台：日期範圍很大是正常的，不要提醒
    // 版本 32：單筆內容的日期是故意的（例如回頭畫以前的東西），時間軸檢查時不要標成可疑
    foreach (['images', 'videos', 'stories'] as $tb) ensure_column($pdo, $tb, 'date_ok', 'TINYINT(1) NOT NULL DEFAULT 0');
    // 版本 36：重複圖片比對用的 16×16 色塊簽章（約 1 KB 一張）。舊圖片第一次比對時會自動補上
    ensure_column($pdo, 'images', 'sig', 'VARCHAR(1100) NULL DEFAULT NULL');
    // 版本 12：BGM 的歌詞（Markdown）與歌詞來源
    ensure_column($pdo, 'bgms', 'lyrics', 'MEDIUMTEXT NULL');
    ensure_column($pdo, 'bgms', 'lyrics_src', "VARCHAR(500) NOT NULL DEFAULT ''");
    // 版本 14：圖片上傳時的原始檔名（匯出時可選擇沿用）。舊圖片沒有紀錄，為空字串
    ensure_column($pdo, 'images', 'orig_name', "VARCHAR(255) NOT NULL DEFAULT ''");
    // 版本 15：角色頁背景圖
    ensure_column($pdo, 'characters', 'bg_id', 'INT UNSIGNED NULL DEFAULT NULL');
    // 版本 16：背景的顯示方式（cover＝填滿，contain＝完整顯示不裁切）
    ensure_column($pdo, 'characters', 'bg_fit', "VARCHAR(10) NOT NULL DEFAULT 'cover'");
    // 版本 17：背景透明度（%）與位置（水平、垂直 %）
    ensure_column($pdo, 'characters', 'bg_op', 'TINYINT UNSIGNED NOT NULL DEFAULT 20');
    ensure_column($pdo, 'characters', 'bg_x', 'TINYINT UNSIGNED NOT NULL DEFAULT 50');
    ensure_column($pdo, 'characters', 'bg_y', 'TINYINT UNSIGNED NOT NULL DEFAULT 50');
    // 版本 18：背景縮放（%）
    ensure_column($pdo, 'characters', 'bg_zoom', 'SMALLINT UNSIGNED NOT NULL DEFAULT 100');
    // 版本 19：完整顯示的位置算法。0＝舊算法（貼齊邊緣的百分比），1＝以畫面中央為基準、可移出畫面。舊資料維持 0，畫面才不會跑掉
    ensure_column($pdo, 'characters', 'bg_pm', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
    // 版本 20：位置改存小數；新背景預設「完整顯示」
    $pdo->exec('ALTER TABLE characters MODIFY bg_x DECIMAL(6,2) NOT NULL DEFAULT 50, MODIFY bg_y DECIMAL(6,2) NOT NULL DEFAULT 50');
    $pdo->exec("ALTER TABLE characters MODIFY bg_fit VARCHAR(10) NOT NULL DEFAULT 'contain'");
    // 版本 13：隱藏版「其他」角色標籤（is_other = 1）。可以標在圖片、故事、影片、BGM 上，但不出現在角色列表、換角色箭頭、關係圖
    ensure_column($pdo, 'characters', 'is_other', 'TINYINT(1) NOT NULL DEFAULT 0');
    if (!(int)$pdo->query('SELECT COUNT(*) FROM characters WHERE is_other = 1')->fetchColumn()) {
        $pdo->exec("UPDATE characters SET is_other = 1, sort_order = 999999 WHERE name = '其他' ORDER BY id LIMIT 1");   // 已經自己建過同名的，就直接沿用
        if (!(int)$pdo->query('SELECT COUNT(*) FROM characters WHERE is_other = 1')->fetchColumn()) $pdo->exec("INSERT INTO characters (name, sort_order, is_other) VALUES ('其他', 999999, 1)");
    }
    // 版本 23：圖片的「版本」（立繪差分用，例如 制服、便服），角色頁可以切換
    ensure_column($pdo, 'images', 'variant', "VARCHAR(60) NOT NULL DEFAULT ''");
    // 版本 24：可以有多位作者，存成「A、B」；欄位放寬，舊資料的分隔符號統一
    $pdo->exec("ALTER TABLE images MODIFY author VARCHAR(255) NOT NULL DEFAULT ''");
    $fixA = $pdo->prepare('UPDATE images SET author = ? WHERE id = ?');
    foreach ($pdo->query("SELECT id, author FROM images WHERE author REGEXP '[,，/／;；]'")->fetchAll() as $r) $fixA->execute([author_norm($r['author']), (int)$r['id']]);
    // 版本 26：貼紙可以設成「不固定」，訪客能拖動，但重新整理就回到原位
    ensure_column($pdo, 'character_stickers', 'movable', 'TINYINT(1) NOT NULL DEFAULT 0');
    // 版本 28：角色、劇本頁的相關連結可以排順序（0＝還沒排，排在最後）
    ensure_column($pdo, 'link_characters', 'sort', 'INT NOT NULL DEFAULT 0');
    ensure_column($pdo, 'link_scenarios', 'sort', 'INT NOT NULL DEFAULT 0');
    // 版本 29：「素材」分成「元件」和「背景」；之前的素材都是當背景用的，改成背景
    $pdo->exec("UPDATE images SET kind = 'bg' WHERE kind = 'material'");
    foreach (['front_kind_default', 'admin_kind_default'] as $sk) {
        $q = $pdo->prepare('SELECT v FROM settings WHERE k = ?'); $q->execute([$sk]);
        $v = $q->fetchColumn();
        if (is_string($v) && strpos($v, 'material') !== false) $pdo->prepare('UPDATE settings SET v = ? WHERE k = ?')->execute([str_replace('material', 'element,bg', $v), $sk]);
    }
    // 版本 37：角色年齡（文字，因為卡上可能寫「24」或「不詳」）
    ensure_column($pdo, 'characters', 'age', "VARCHAR(30) NOT NULL DEFAULT ''");
    // 版本 38：角色經歷過的劇本的日期（角色卡左側那欄，時間線用）。沒有或讀不出來就是 NULL
    ensure_column($pdo, 'character_scenarios', 'played_on', 'DATE NULL DEFAULT NULL');
    // 版本 21：檔名可以認出「年月日時分秒」（20260920214009），舊圖片重新從檔名找一次日期（放最後，欄位都補齊了才跑）
    try { require_once __DIR__ . '/dates.php'; date_rescan_names($pdo); } catch (Exception $e) {}
    // 版本 35：APNG、動態 GIF 不再做縮圖（縮圖會變靜止），舊的靜止縮圖拿掉
    try { require_once __DIR__ . '/dates.php'; drop_animated_thumbs($pdo); } catch (Exception $e) {}
    $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute(['schema_ver', (string)SCHEMA_VER]);
}

/** 已安裝過的資料庫若版本較舊，補建缺少的資料表（所有語句都是 IF NOT EXISTS，不會動到既有資料） */
function migrate_schema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $v = (int)$pdo->query("SELECT v FROM settings WHERE k = 'schema_ver'")->fetchColumn();
    } catch (PDOException $e) {
        return; // settings 資料表還不存在：尚未執行 setup.php
    }
    if ($v < SCHEMA_VER) run_schema($pdo);
}
