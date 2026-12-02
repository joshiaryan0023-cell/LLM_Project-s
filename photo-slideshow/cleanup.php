<?php
// CLI retention job:  php cleanup.php   (run daily from cron / Task Scheduler)
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';
$r = (new Photos(db(), UPLOAD_DIR))->purgeOlderThan(cfg_int('RETENTION_DAYS', 30));
echo "Deleted {$r['photos']} photos and {$r['visitors']} inactive visitors.\n";
