<?php
// Child process used by the concurrency tests. Usage: php worker.php <mode> <args...>
declare(strict_types=1);
require __DIR__ . '/bootstrap_test.php';
$mode = $argv[1] ?? '';
$db = db();
$v = new Visitors($db);
$p = new Photos($db, TEST_UPLOADS);

if ($mode === 'register') {            // same name + same PIN, all at once
    try { $r = $v->identify($argv[2], $argv[3], null); echo json_encode(['ok' => true, 'id' => $r['id'], 'returning' => $r['returning']]); }
    catch (Throwable $e) { echo json_encode(['ok' => false, 'err' => $e->getMessage()]); }
} elseif ($mode === 'upload') {        // one visitor uploads one generated image
    $tmp = tempnam(sys_get_temp_dir(), 'img');
    $im = imagecreatetruecolor(300, 200); imagejpeg($im, $tmp);
    $who = $v->identify($argv[2], '1234', null);
    $id = $p->store($tmp, 'image/jpeg', $who['id'], 'v1');
    $p->enqueueForUpload($who['id'], [$id], false, 5);
    unlink($tmp);
    echo json_encode(['ok' => true, 'photo' => $id]);
} elseif ($mode === 'claim') {         // keep claiming until the queue is empty
    $got = [];
    while (($r = $p->claimNext())['item'] !== null) { $got[] = $r['item']['qid']; usleep(random_int(0, 3000)); }
    echo json_encode(['claimed' => $got]);
}
