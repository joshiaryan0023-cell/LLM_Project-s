<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$key = (string) env('DISPLAY_KEY', '');
if ($key !== '' && !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}
$host = ($_SERVER['HTTP_HOST'] ?? 'localhost');
$scheme = !empty($_SERVER['HTTPS']) ? 'https' : 'http';
$dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Photo Slideshow</title>
  <link rel="stylesheet" href="assets/css/display.css">
</head>
<body data-key="<?= e($key !== '' ? $_GET['key'] : '') ?>">
  <div id="idle" class="idle">
    <h1>Share your photo here</h1>
    <p>Open <strong><?= e("$scheme://$host$dir/") ?></strong> on your phone</p>
    <p class="hint">Click anywhere for full screen</p>
  </div>
  <div id="stage" class="stage" hidden>
    <img id="photo" alt="Visitor photo">
    <div id="caption" class="caption"></div>
  </div>
  <script src="assets/js/display.js"></script>
</body>
</html>
