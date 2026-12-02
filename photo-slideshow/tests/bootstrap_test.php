<?php
// Shared by run.php and worker.php: points the app at a separate TEST database.
declare(strict_types=1);
putenv('DB_NAME=photo_slideshow_test');
require_once __DIR__ . '/../includes/bootstrap.php';
define('TEST_UPLOADS', sys_get_temp_dir() . '/slideshow_test_uploads');
