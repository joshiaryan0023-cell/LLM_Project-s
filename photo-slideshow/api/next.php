<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$key = (string) env('DISPLAY_KEY', '');
if ($key !== '' && !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    json_out(['error' => 'Forbidden'], 403);
}
$r = (new Photos(db(), UPLOAD_DIR))->claimNext(cfg_int('QUEUE_EXPIRY_MINUTES', 120));
json_out([
    'item' => $r['item'] ? [
        'url' => 'uploads/' . $r['item']['file'],
        'name' => $r['item']['name'],
        'previous' => $r['item']['previous'],
    ] : null,
    'pending' => $r['pending'],
    'duration' => cfg_int('DISPLAY_SECONDS', 8),
]);
