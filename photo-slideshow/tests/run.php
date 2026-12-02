<?php
// Dependency-free test runner:  php tests/run.php   (needs MySQL + a user allowed to create photo_slideshow_test)
declare(strict_types=1);
require __DIR__ . '/bootstrap_test.php';

// Safety: never run destructive tests against a real database.
if (!str_ends_with((string) env('DB_NAME'), '_test')) { fwrite(STDERR, "Refusing to run: DB_NAME must end with _test\n"); exit(2); }

// ---- create a clean test database from the real schema ---------------------------------------
$root = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')),
    (string) env('DB_USER', 'root'), (string) env('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS photo_slideshow_test');
foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', str_replace('photo_slideshow', 'photo_slideshow_test', file_get_contents(__DIR__ . '/../database/schema.sql')))))) as $stmt) {
    $root->exec($stmt);
}
@mkdir(TEST_UPLOADS, 0775, true);
array_map('unlink', glob(TEST_UPLOADS . '/*') ?: []);

$pass = 0; $fail = 0;
function check(string $name, bool $cond, string $extra = ''): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS  $name\n"; } else { $fail++; echo "  FAIL  $name $extra\n"; }
}
function throws(callable $fn, string $class = ValidationException::class): bool {
    try { $fn(); } catch (Throwable $e) { return $e instanceof $class; }
    return false;
}
function tmpImage(string $type = 'jpeg', int $w = 200, int $h = 100): string {
    $p = tempnam(sys_get_temp_dir(), 'ti'); $im = imagecreatetruecolor($w, $h);
    match ($type) { 'png' => imagepng($im, $p), 'webp' => imagewebp($im, $p), default => imagejpeg($im, $p) };
    return $p;
}
function fileArr(string $path, string $name = 'a.jpg', int $err = 0): array {
    return ['name' => $name, 'tmp_name' => $path, 'error' => $err, 'size' => (int) @filesize($path)];
}
function runWorkers(int $n, array $args): array {
    $procs = [];
    for ($i = 0; $i < $n; $i++) {
        $a = array_map(fn($x) => is_callable($x) ? $x($i) : $x, $args);
        $cmd = array_merge([PHP_BINARY, __DIR__ . '/worker.php'], $a);
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[] = [$proc, $pipes];
    }
    $out = [];
    foreach ($procs as [$proc, $pipes]) { $out[] = json_decode(stream_get_contents($pipes[1]), true) ?? ['raw_error' => stream_get_contents($pipes[2])]; proc_close($proc); }
    return $out;
}

$db = db();
$visitors = new Visitors($db);
$photos = new Photos($db, TEST_UPLOADS);
$MAX = 5 * 1048576; $PIX = 20000000;

echo "Validation\n";
check('name trims and collapses spaces', Validator::name("  Ana   Maria ") === 'Ana Maria');
check('empty name rejected', throws(fn() => Validator::name('   ')));
check('name with HTML rejected', throws(fn() => Validator::name('<script>alert(1)</script>')));
check('unicode name accepted', Validator::name('Zoë Müller') === 'Zoë Müller');
check('first name only is exposed', Validator::firstName('Ana Maria Lopez') === 'Ana');
check('PIN must be 4 digits', throws(fn() => Validator::pin('12a4')) && throws(fn() => Validator::pin('123')) && Validator::pin('0042') === '0042');

$jpg = tmpImage('jpeg'); $png = tmpImage('png'); $webp = tmpImage('webp');
check('valid JPEG accepted', Validator::image(fileArr($jpg), $MAX, $PIX, true)['mime'] === 'image/jpeg');
check('valid PNG accepted', Validator::image(fileArr($png, 'a.png'), $MAX, $PIX, true)['mime'] === 'image/png');
check('valid WebP accepted', Validator::image(fileArr($webp, 'a.webp'), $MAX, $PIX, true)['mime'] === 'image/webp');

$fake = tempnam(sys_get_temp_dir(), 'fk'); file_put_contents($fake, '<?php echo "pwned"; ?>');
check('PHP file renamed to .jpg rejected (content sniffing)', throws(fn() => Validator::image(fileArr($fake, 'evil.jpg'), $MAX, $PIX, true)));
$svg = tempnam(sys_get_temp_dir(), 'sv'); file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
check('SVG rejected', throws(fn() => Validator::image(fileArr($svg, 'x.png'), $MAX, $PIX, true)));
$gifpoly = tempnam(sys_get_temp_dir(), 'gp'); file_put_contents($gifpoly, "GIF89a" . str_repeat('A', 50));
check('truncated/garbage GIF rejected', throws(fn() => Validator::image(fileArr($gifpoly, 'x.jpg'), $MAX, $PIX, true)));
$big = tempnam(sys_get_temp_dir(), 'bg'); file_put_contents($big, file_get_contents($jpg) . str_repeat("\0", $MAX));
check('file over size limit rejected', throws(fn() => Validator::image(fileArr($big), $MAX, $PIX, true)));
check('empty file rejected', throws(fn() => Validator::image(fileArr(tempnam(sys_get_temp_dir(), 'em')), $MAX, $PIX, true)));
check('PHP upload error INI_SIZE rejected with message', throws(fn() => Validator::image(fileArr($jpg, 'a.jpg', UPLOAD_ERR_INI_SIZE), $MAX, $PIX, true)));
$huge = tmpImage('png', 5000, 5000);
check('too many pixels rejected', throws(fn() => Validator::image(fileArr($huge, 'h.png'), $MAX, 1_000_000, true)));
check('non-uploaded file rejected when not trusted', throws(fn() => Validator::image(fileArr($jpg), $MAX, $PIX, false)));
$norm = Validator::normaliseFiles(['name' => ['a.jpg', ''], 'tmp_name' => ['/x', ''], 'error' => [0, UPLOAD_ERR_NO_FILE], 'size' => [1, 0]]);
check('empty file slots are ignored', count($norm) === 1);

echo "Visitor identification\n";
$a = $visitors->identify('Alice Smith', '1234', null);
check('new visitor created, not returning', !$a['returning'] && $a['token'] !== null);
$row = $db->query("SELECT pin_hash FROM visitors WHERE id = {$a['id']}")->fetch();
check('PIN is stored hashed', $row['pin_hash'] !== '1234' && password_verify('1234', $row['pin_hash']));
$tokRow = $db->query('SELECT token_hash FROM visitor_tokens')->fetch();
check('only token hash is stored, not the token', $tokRow['token_hash'] === hash('sha256', $a['token']));
$b = $visitors->identify('alice smith', '1234', null);
check('returning visitor found by name+PIN (case-insensitive)', $b['returning'] && $b['id'] === $a['id']);
$c = $visitors->identify('Alice Smith', '', $a['token']);
check('returning visitor found by device cookie without PIN', $c['returning'] && $c['id'] === $a['id'] && $c['token'] === null);
check('cookie for a different name is NOT trusted', throws(fn() => $visitors->identify('Bob', '', $a['token'])));
check('wrong PIN rejected for existing name', throws(fn() => $visitors->identify('Alice Smith', '9999', null)));
check('forged cookie ignored', $visitors->fromToken(str_repeat('a', 64)) === null && $visitors->fromToken("' OR 1=1 --") === null);
for ($i = 0; $i < 5; $i++) { try { $visitors->identify('Alice Smith', '0000', null); } catch (ValidationException) {} }
check('account locks after repeated wrong PINs (even with right PIN)', throws(fn() => $visitors->identify('Alice Smith', '1234', null)));
$db->exec('UPDATE visitors SET locked_until = NULL, failed_pins = 0');

echo "Storage, EXIF stripping and queue\n";
$res = $photos->store($jpg, 'image/jpeg', $a['id'], 'v1');
$file = $db->query("SELECT filename FROM photos WHERE id = $res")->fetchColumn();
check('stored under random hex name', (bool) preg_match('/^[a-f0-9]{32}\.jpg$/', $file) && is_file(TEST_UPLOADS . "/$file"));
$big2 = tmpImage('jpeg', 4000, 3000);
$id2 = $photos->store($big2, 'image/jpeg', $a['id'], 'v1', 1920);
$f2 = $db->query("SELECT filename, width, height FROM photos WHERE id = $id2")->fetch();
check('large image is downscaled to max 1920px', $f2['width'] === 1920 && $f2['height'] === 1440);
// build a JPEG carrying a GPS-ish EXIF/comment segment and prove it is gone after re-encode
$src = file_get_contents($jpg); $withMeta = substr($src, 0, 2) . "\xFF\xFE" . pack('n', 2 + 20) . "SECRET-LOCATION-DATA" . substr($src, 2);
$metaPath = tempnam(sys_get_temp_dir(), 'mt'); file_put_contents($metaPath, $withMeta);
$id3 = $photos->store($metaPath, 'image/jpeg', $a['id'], 'v1');
$f3 = $db->query("SELECT filename FROM photos WHERE id = $id3")->fetchColumn();
check('metadata is stripped from stored file', !str_contains(file_get_contents(TEST_UPLOADS . "/$f3"), 'SECRET-LOCATION-DATA'));

$db->exec('DELETE FROM play_queue');
$n = $photos->enqueueForUpload($a['id'], [$id3], true, 5);
check('returning visitor: new photo + earlier photos queued', $n === 3, "got $n");
$order = $db->query('SELECT photo_id, is_previous FROM play_queue ORDER BY id')->fetchAll();
check('new photo plays first, earlier photos after', (int) $order[0]['photo_id'] === $id3 && $order[0]['is_previous'] == 0 && $order[1]['is_previous'] == 1);
$db->exec('DELETE FROM play_queue');
check('first-time visitor: only new photo queued', $photos->enqueueForUpload($a['id'], [$id3], false, 5) === 1);
$r1 = $photos->claimNext();
check('claimNext returns item with first name only', $r1['item']['name'] === 'Alice' && $r1['item']['previous'] === false);
check('queue empty after claim', $photos->claimNext()['item'] === null);

$photos->enqueueForUpload($a['id'], [$id3], false, 5);
$photos->setHidden($id3, true);
check('hidden (moderated) photo is skipped by display', $photos->claimNext()['item'] === null);
$photos->setHidden($id3, false);

$db->exec('DELETE FROM play_queue');
$photos->enqueueForUpload($a['id'], [$id3], false, 5);
$db->exec('UPDATE play_queue SET enqueued_at = DATE_SUB(NOW(), INTERVAL 5 HOUR)');
check('stale queue items expire instead of replaying hours later', $photos->claimNext(120)['item'] === null);

echo "Privacy: deletion and retention\n";
$del = $photos->deleteOne($res, $a['id']);
check('visitor can delete own photo (row + file)', $del && !is_file(TEST_UPLOADS . "/$file"));
$other = $visitors->identify('Carol', '4321', null);
check("visitor cannot delete someone else's photo", $photos->deleteOne($id3, $other['id']) === false);
$old = $photos->store($jpg, 'image/jpeg', $other['id'], 'v1');
$db->exec("UPDATE photos SET created_at = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE id = $old");
$purged = $photos->purgeOlderThan(30);
check('retention purge removes photos older than limit', $purged['photos'] === 1 && (int) $db->query("SELECT COUNT(*) FROM photos WHERE id = $old")->fetchColumn() === 0);
$photos->deleteFilesForVisitor($a['id']); $visitors->deleteVisitor($a['id']);
check('delete-everything cascades to photos, tokens and queue',
    (int) $db->query("SELECT COUNT(*) FROM photos WHERE visitor_id = {$a['id']}")->fetchColumn() === 0 &&
    (int) $db->query("SELECT COUNT(*) FROM visitor_tokens WHERE visitor_id = {$a['id']}")->fetchColumn() === 0);

echo "Rate limiting\n";
for ($i = 0; $i < 3; $i++) { $photos->recordAttempt('9.9.9.9'); }
check('rate limit trips at threshold', $photos->rateLimited('9.9.9.9', 3) && !$photos->rateLimited('9.9.9.9', 4) && !$photos->rateLimited('8.8.8.8', 3));

echo "Concurrency (real parallel PHP processes)\n";
$out = runWorkers(8, ['register', 'Dave Racer', '5555']);
$ok = array_filter($out, fn($o) => $o['ok'] ?? false);
$ids = array_unique(array_map(fn($o) => $o['id'], $ok));
check('8 simultaneous sign-ups with same name -> exactly one visitor row', (int) $db->query("SELECT COUNT(*) FROM visitors WHERE name_key = 'dave racer'")->fetchColumn() === 1 && count($ids) === 1, json_encode($out));
check('...and every request succeeded (losers became returning)', count($ok) === 8, json_encode($out));

$db->exec('DELETE FROM play_queue');
$out = runWorkers(8, ['upload', fn($i) => 'Uploader' . chr(65 + $i)]);
$qn = (int) $db->query('SELECT COUNT(*) FROM play_queue')->fetchColumn();
$fnames = $db->query("SELECT filename FROM photos WHERE visitor_id IN (SELECT id FROM visitors WHERE name LIKE 'Uploader%')")->fetchAll(PDO::FETCH_COLUMN);
check('8 simultaneous uploads -> 8 photos queued, all filenames unique', $qn === 8 && count($fnames) === 8 && count(array_unique($fnames)) === 8, json_encode($out));

$out = runWorkers(5, ['claim']);
$all = array_merge(...array_map(fn($o) => $o['claimed'] ?? [], $out));
check('5 displays polling at once: every item claimed exactly once', count($all) === 8 && count(array_unique($all)) === 8, json_encode($out));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
