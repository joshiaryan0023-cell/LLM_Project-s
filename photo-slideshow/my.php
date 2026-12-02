<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$db = db();
$visitors = new Visitors($db);
$photos = new Photos($db, UPLOAD_DIR);
$error = '';
$notice = '';
$me = $visitors->fromToken($_COOKIE[Visitors::COOKIE] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = 'Session expired. Please try again.';
    } else {
        try {
            $action = $_POST['action'] ?? '';
            if ($action === 'login') {
                $r = $visitors->login((string) ($_POST['name'] ?? ''), (string) ($_POST['pin'] ?? ''));
                set_visitor_cookie($r['token']);
                $me = ['id' => $r['id'], 'name' => $r['name']];
            } elseif ($me && $action === 'delete_one') {
                $notice = $photos->deleteOne((int) ($_POST['id'] ?? 0), $me['id']) ? 'Photo deleted.' : 'Photo not found.';
            } elseif ($me && $action === 'delete_all') {
                $photos->deleteFilesForVisitor($me['id']);
                $visitors->deleteVisitor($me['id']);
                clear_visitor_cookie();
                $me = null;
                $notice = 'All your photos and your name/PIN have been permanently deleted.';
            } elseif ($action === 'forget_device') {
                $visitors->forgetDevice($_COOKIE[Visitors::COOKIE] ?? null);
                clear_visitor_cookie();
                $me = null;
                $notice = 'This device has been forgotten.';
            }
        } catch (ValidationException $e) {
            $error = $e->getMessage();
        }
    }
}
$mine = $me ? $photos->forVisitor($me['id']) : [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My photos</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<main class="card wide">
  <h1>My photos</h1>
  <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>
  <?php if ($notice): ?><p class="ok"><?= e($notice) ?></p><?php endif; ?>

  <?php if (!$me): ?>
    <p class="sub">Sign in with the name and PIN you used when uploading.</p>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="login">
      <label for="name">Name</label><input id="name" name="name" required maxlength="50">
      <label for="pin">PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" maxlength="4" required>
      <button type="submit">Sign in</button>
    </form>
  <?php else: ?>
    <p class="sub">Signed in as <strong><?= e($me['name']) ?></strong>.</p>
    <div class="grid">
      <?php foreach ($mine as $p): ?>
        <figure>
          <img src="uploads/<?= e($p['filename']) ?>" alt="Your photo" loading="lazy">
          <figcaption><?= e(date('d M Y H:i', strtotime($p['created_at']))) ?><?= $p['hidden'] ? ' &middot; hidden by admin' : '' ?></figcaption>
          <form method="post" onsubmit="return confirm('Delete this photo?')">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete_one">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button class="danger" type="submit">Delete</button>
          </form>
        </figure>
      <?php endforeach; ?>
      <?php if (!$mine): ?><p>You have no photos stored.</p><?php endif; ?>
    </div>
    <div class="row">
      <form method="post" onsubmit="return confirm('Permanently delete ALL your photos and your PIN?')">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_all">
        <button class="danger" type="submit">Delete everything about me</button>
      </form>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="forget_device">
        <button class="ghost" type="submit">Sign out / forget this device</button>
      </form>
    </div>
  <?php endif; ?>
  <p class="foot"><a href="index.php">Back to upload</a></p>
</main>
</body>
</html>
