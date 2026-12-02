<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['error' => 'POST only.'], 405);
}
// PHP drops the whole body (empty $_POST and $_FILES) when post_max_size is exceeded.
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['error' => 'Upload too large. Please send fewer or smaller photos.'], 413);
}
if (!csrf_ok($_POST['csrf'] ?? null)) {
    json_out(['error' => 'Your session expired. Please reload the page and try again.'], 403);
}

$maxFiles = cfg_int('MAX_FILES_PER_UPLOAD', 5);
$maxBytes = cfg_int('MAX_FILE_MB', 5) * 1048576;
$maxPixels = cfg_int('MAX_PIXELS', 20000000);
$db = db();
$photos = new Photos($db, UPLOAD_DIR);
$visitors = new Visitors($db);

if ($photos->rateLimited(client_ip(), cfg_int('RATE_LIMIT_PER_MIN', 10))) {
    json_out(['error' => 'Too many uploads from your network. Please wait a minute and try again.'], 429);
}
$photos->recordAttempt(client_ip());

try {
    if (($_POST['consent'] ?? '') !== '1') {
        throw new ValidationException('Please tick the consent box so we can show your photos.');
    }
    $files = Validator::normaliseFiles($_FILES['photos'] ?? []);
    if (!$files) {
        throw new ValidationException('Please choose at least one photo.');
    }
    if (count($files) > $maxFiles) {
        throw new ValidationException("You can upload up to $maxFiles photos at a time.");
    }
    $who = $visitors->identify((string) ($_POST['name'] ?? ''), (string) ($_POST['pin'] ?? ''), $_COOKIE[Visitors::COOKIE] ?? null);
} catch (ValidationException $e) {
    json_out(['error' => $e->getMessage()], 422);
}

$ids = [];
$rejected = [];
foreach ($files as $f) {
    try {
        $info = Validator::image($f, $maxBytes, $maxPixels);
        $ids[] = $photos->store($f['tmp_name'], $info['mime'], $who['id'], (string) env('CONSENT_VERSION', 'v1'));
    } catch (ValidationException $e) {
        $rejected[] = ['file' => mb_substr(basename($f['name']), 0, 40), 'reason' => $e->getMessage()];
    }
}
if (!$ids) {
    json_out(['error' => 'None of the photos could be accepted.', 'rejected' => $rejected], 422);
}

$queued = $photos->enqueueForUpload($who['id'], $ids, $who['returning'], cfg_int('PREVIOUS_PHOTOS_LIMIT', 5));
if ($who['token'] !== null) {
    set_visitor_cookie($who['token']);
}
json_out([
    'ok' => true,
    'uploaded' => count($ids),
    'rejected' => $rejected,
    'returning' => $who['returning'],
    'queued' => $queued,
    'name' => Validator::firstName($who['name']),
]);
