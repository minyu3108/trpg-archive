<?php
require_once __DIR__ . '/inc/boot.php';

$admin = is_admin();
$err = '';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$admin) {
        redirect(url('login.php?next=' . rawurlencode(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'))));
    } elseif (!csrf_ok()) {
        $err = '頁面已過期，請重新整理再試';
    } else {
        $a = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($a === 'delete' && $id) {
            $pdo->prepare('DELETE FROM links WHERE id = ?')->execute([$id]);
            flash('已刪除');
            redirect(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'));
        } elseif ($a === 'save') {
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 100);
            $u = trim((string)($_POST['url'] ?? ''));
            if ($u !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $u)) $u = 'https://' . $u;   // 沒寫 https:// 就自動補
            $cat = mb_substr(trim((string)($_POST['category'] ?? '')), 0, 50);
            $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300);
            $sort = (int)($_POST['sort_order'] ?? 0);
            if ($title === '') {
                $err = '請填網站名稱';
            } elseif (!preg_match('#^https?://\S+$#i', $u)) {
                $err = '網址格式不正確（要以 http:// 或 https:// 開頭）';
            } elseif ($id) {
                $pdo->prepare('UPDATE links SET title = ?, url = ?, category = ?, note = ?, sort_order = ? WHERE id = ?')->execute([$title, mb_substr($u, 0, 500), $cat, $note, $sort, $id]);
                flash('已儲存');
                redirect(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'));
            } else {
                $pdo->prepare('INSERT INTO links (title, url, category, note, sort_order) VALUES (?, ?, ?, ?, ?)')->execute([$title, mb_substr($u, 0, 500), $cat, $note, $sort]);
                flash('已新增');
                redirect(url((defined('ADMIN_VIEW') ? 'admin/' : '') . 'links.php'));
            }
        }
    }
}

$rows = $pdo->query('SELECT * FROM links ORDER BY (category = \'\'), category, sort_order, id')->fetchAll();
$groups = [];
foreach ($rows as $r) $groups[$r['category'] !== '' ? $r['category'] : '未分類'][] = $r;
$cats = array_values(array_filter(array_unique(array_map(function ($r) { return $r['category']; }, $rows)), function ($c) { return $c !== ''; }));

function link_form($r, $cats) {
    $isNew = empty($r['id']);
    ob_start(); ?>
    <form method="post" class="lform">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($isNew ? 0 : $r['id']) ?>">
      <input name="title" value="<?= h($isNew ? '' : $r['title']) ?>" placeholder="網站名稱 *" maxlength="100" required>
      <input name="url" value="<?= h($isNew ? '' : $r['url']) ?>" placeholder="網址 *（https://…）" required>
      <input name="category" value="<?= h($isNew ? '' : $r['category']) ?>" placeholder="分類（選填）" list="catList" maxlength="50">
      <input name="note" value="<?= h($isNew ? '' : $r['note']) ?>" placeholder="簡短說明（選填）" maxlength="300">
      <input name="sort_order" type="number" value="<?= (int)($isNew ? 0 : $r['sort_order']) ?>" title="排序，數字小的在前面" style="width:90px">
      <button class="btn primary sm"><?= $isNew ? '新增' : '儲存' ?></button>
    </form>
    <?php return ob_get_clean();
}

page_head('常用網站', ['active' => 'links']);
?>
<div class="head-row">
  <h1>常用網站 <small><?= count($rows) ?> 個</small></h1>
</div>
<?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>

<?php if ($admin): ?>
<details class="qup-wrap" <?= (!$rows || $err) ? 'open' : '' ?>>
  <summary>＋ 新增網站</summary>
  <?= link_form([], $cats) ?>
</details>
<datalist id="catList"><?php foreach ($cats as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
<?php endif; ?>

<?php if (!$rows): ?>
  <p class="empty">還沒有任何網站。<?= $admin ? '用上方「新增網站」加入。' : '請先<a href="' . h(url('login.php')) . '">登入後台</a>新增。' ?></p>
<?php else: foreach ($groups as $cat => $list): ?>
  <h2 class="lk-h"><?= h($cat) ?> <small><?= count($list) ?></small></h2>
  <div class="linkgrid">
    <?php foreach ($list as $r): $host = parse_url($r['url'], PHP_URL_HOST); ?>
    <div class="linkcard">
      <a class="lc-main" href="<?= h($r['url']) ?>" target="_blank" rel="noopener noreferrer">
        <span class="lc-ico" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($r['title'], 0, 1))) ?><?php if ($host): ?><img src="https://www.google.com/s2/favicons?domain=<?= h(rawurlencode($host)) ?>&amp;sz=64" alt="" width="24" height="24" referrerpolicy="no-referrer" onerror="this.remove()"><?php endif; ?></span>
        <span class="lc-txt">
          <strong class="lc-title"><?= h($r['title']) ?></strong>
          <span class="lc-sub"><?= h($host ? preg_replace('/^www\./', '', $host) : $r['url']) ?><?php if ($r['note'] !== ''): ?> · <?= h($r['note']) ?><?php endif; ?></span>
        </span>
      </a>
      <?php if ($admin): ?>
      <details class="lc-edit">
        <summary title="編輯">✎</summary>
        <div class="lc-pop">
          <?= link_form($r, $cats) ?>
          <form method="post" class="inline" onsubmit="return confirm('確定刪除「<?= h(addslashes($r['title'])) ?>」？');">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn sm danger">刪除</button>
          </form>
        </div>
      </details>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; endif; ?>
<?php page_foot(); ?>
