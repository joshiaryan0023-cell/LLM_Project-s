<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
start_session();

$db = db();
$photos = new Photos($db, UPLOAD_DIR);
$adminPw = (string) env('ADMIN_PASSWORD', '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'Session expired.';
    } elseif (($_POST['action'] ?? '') === 'login') {
        if ($adminPw !== '' && hash_equals($adminPw, (string) ($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
        } else {
            usleep(500000); // slow down guessing
            $error = 'Wrong password.';
        }
    } elseif (!empty($_SESSION['admin'])) {
        $id = (int) ($_POST['id'] ?? 0);
        switch ($_POST['action'] ?? '') {
            case 'hide':   $photos->setHidden($id, true); break;
            case 'unhide': $photos->setHidden($id, false); break;
            case 'delete': $photos->deleteOne($id); break;
            case 'clear_queue': $db->exec('UPDATE play_queue SET played_at = NOW() WHERE played_at IS NULL'); break;
            case 'purge':  $photos->purgeOlderThan(cfg_int('RETENTION_DAYS', 30)); break;
            case 'logout': $_SESSION = []; session_destroy(); header('Location: admin.php'); exit;
        }
    }
}
$isAdmin = !empty($_SESSION['admin']);
$rows = $isAdmin ? $db->query('SELECT p.id, p.filename, p.hidden, p.created_at, v.name FROM photos p JOIN visitors v ON v.id = p.visitor_id ORDER BY p.id DESC LIMIT 200')->fetchAll() : [];
$pending = $isAdmin ? (int) $db->query('SELECT COUNT(*) FROM play_queue WHERE played_at IS NULL')->fetchColumn() : 0;
$tok = e(csrf_token());
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body><main class="card wide">
<h1>Moderation</h1>
<?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>
<?php if (!$isAdmin): ?>
  <?php if ($adminPw === ''): ?><p class="err">Set ADMIN_PASSWORD in .env to enable this page.</p><?php endif; ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="action" value="login">
    <label for="password">Admin password</label><input id="password" name="password" type="password" required>
    <button type="submit">Sign in</button></form>
<?php else: ?>
  <p class="sub"><?= count($rows) ?> photos shown &middot; <?= $pending ?> waiting in queue</p>
  <div class="row">
    <form method="post"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="action" value="clear_queue"><button class="ghost">Clear queue</button></form>
    <form method="post" onsubmit="return confirm('Delete photos older than the retention period?')"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="action" value="purge"><button class="ghost">Run retention clean-up</button></form>
    <form method="post"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="action" value="logout"><button class="ghost">Log out</button></form>
  </div>
  <div class="grid">
  <?php foreach ($rows as $p): ?>
    <figure class="<?= $p['hidden'] ? 'is-hidden' : '' ?>">
      <img src="uploads/<?= e($p['filename']) ?>" alt="" loading="lazy">
      <figcaption><?= e($p['name']) ?> &middot; <?= e(date('d M H:i', strtotime($p['created_at']))) ?></figcaption>
      <div class="row">
        <form method="post"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
          <button class="ghost" name="action" value="<?= $p['hidden'] ? 'unhide' : 'hide' ?>"><?= $p['hidden'] ? 'Unhide' : 'Hide' ?></button></form>
        <form method="post" onsubmit="return confirm('Delete permanently?')"><input type="hidden" name="csrf" value="<?= $tok ?>"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
          <button class="danger" name="action" value="delete">Delete</button></form>
      </div>
    </figure>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<p class="foot"><a href="index.php">Upload page</a></p>
</main></body></html>
