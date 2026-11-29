# TRPG 角色資料庫

個人用的 CoC 7e 角色整理網站：角色、圖庫、故事、影片、BGM、劇本／活動、時間軸、關係圖、常用網站。
PHP + MariaDB/MySQL，跑在本機 XAMPP。

## 需求
- PHP 7.3 以上（開發與測試在 7.3；其他版本未完整測試）
- MariaDB / MySQL
- PHP 的 GD 擴充（重複圖片偵測、圖片處理用；php.ini 裡的 `extension=gd`）

## 安裝
1. 把整個資料夾放到 `htdocs\trpg-archive`。
2. 啟動 Apache 和 MySQL。
3. 開 `http://localhost/trpg-archive/setup.php`：填資料庫帳密（XAMPP 預設 `root`、密碼留空），資料表會自動建立，接著設定後台密碼。

## 不在這個 repo 裡的東西
- `config.php`：資料庫帳密，安裝時自動產生。
- `uploads/`：上傳的圖片。
- 資料庫內容：角色、標籤、劇本等。

所以這個 repo 只備份程式。要完整備份，還需要另外備份資料庫（匯出 `.sql`）和 `uploads/` 資料夾。

## 播放器
全站浮動 BGM 播放器（`player.php`）把網站放在 iframe 裡，換頁時音樂不會中斷。
關閉方式：網址加 `?noshell=1`，或在 console 執行 `localStorage.shell = "off"`。
