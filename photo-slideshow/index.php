<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$known = (new Visitors(db()))->fromToken($_COOKIE[Visitors::COOKIE] ?? null);
$maxFiles = cfg_int('MAX_FILES_PER_UPLOAD', 5);
$maxMb = cfg_int('MAX_FILE_MB', 5);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Share your photo</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<main class="card">
  <h1>Share your photo</h1>
  <p class="sub">Your photo will appear on the big screen in a few seconds.</p>

  <?php if ($known): ?>
    <p class="welcome">Welcome back, <strong><?= e(Validator::firstName($known['name'])) ?></strong>! Your earlier photos will play again too.
      <a href="my.php">Not you / manage my photos</a></p>
  <?php endif; ?>

  <form id="form" novalidate data-max-files="<?= $maxFiles ?>" data-max-mb="<?= $maxMb ?>">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

    <label for="name">Your name</label>
    <input id="name" name="name" type="text" maxlength="50" autocomplete="name" required
           value="<?= $known ? e($known['name']) : '' ?>" <?= $known ? 'readonly' : '' ?>>

    <?php if (!$known): ?>
      <label for="pin">4-digit PIN <small>(choose one the first time; use the same one when you return)</small></label>
      <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="off" required>
    <?php endif; ?>

    <label for="photos">Photos <small>(up to <?= $maxFiles ?>, JPG/PNG/WebP, max <?= $maxMb ?> MB each)</small></label>
    <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required>
    <div id="previews" class="previews"></div>

    <label class="consent">
      <input type="checkbox" name="consent" value="1" id="consent">
      <span>I agree that my photo and first name will be shown <strong>publicly on the display screen</strong>.
        I understand it is stored for <?= cfg_int('RETENTION_DAYS', 30) ?> days and I can delete it any time from
        <a href="my.php">My photos</a>.</span>
    </label>

    <button id="submit" type="submit">Upload &amp; show on screen</button>
    <progress id="progress" max="100" value="0" hidden></progress>
    <div id="msg" role="status" aria-live="polite"></div>
  </form>
  <p class="foot"><a href="my.php">My photos</a> &middot; <a href="display.php" target="_blank">Open display</a></p>
</main>
<script src="assets/js/upload.js"></script>
</body>
</html>
