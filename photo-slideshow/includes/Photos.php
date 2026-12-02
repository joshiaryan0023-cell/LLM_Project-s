<?php
declare(strict_types=1);

final class Photos
{
    public function __construct(private PDO $db, private string $dir) {}

    /** Re-encode an already validated image as a resized, EXIF-free JPEG and record it. */
    public function store(string $tmpPath, string $mime, int $visitorId, string $consentVersion, int $maxDim = 1920): int
    {
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png'  => @imagecreatefrompng($tmpPath),
            'image/webp' => @imagecreatefromwebp($tmpPath),
            default      => false,
        };
        if (!$src) {
            throw new ValidationException('That image could not be decoded.');
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmpPath);
            $angle = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($angle !== 0) {
                $rot = imagerotate($src, $angle, 0);
                if ($rot) { $src = $rot; }
            }
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, $maxDim / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // flatten transparency
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $filename = bin2hex(random_bytes(16)) . '.jpg';
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
        if (!imagejpeg($canvas, $this->dir . '/' . $filename, 85)) { // re-encoding drops EXIF/GPS
            throw new RuntimeException('Could not save image.');
        }
        $this->db->prepare(
            'INSERT INTO photos (visitor_id, filename, width, height, consent_at, consent_version) VALUES (?,?,?,?,NOW(),?)'
        )->execute([$visitorId, $filename, $nw, $nh, $consentVersion]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Queue the new photos first, then (for returning visitors) their most recent earlier photos.
     * Done in one transaction so another upload can't interleave inside one visitor's batch.
     * @return int number of queue rows added
     */
    public function enqueueForUpload(int $visitorId, array $newIds, bool $returning, int $previousLimit): int
    {
        $this->db->beginTransaction();
        try {
            $ins = $this->db->prepare('INSERT INTO play_queue (photo_id, is_previous) VALUES (?, ?)');
            $n = 0;
            foreach ($newIds as $id) {
                $ins->execute([$id, 0]);
                $n++;
            }
            if ($returning && $previousLimit > 0) {
                $in = implode(',', array_map('intval', $newIds)) ?: '0';
                $st = $this->db->prepare(
                    "SELECT id FROM photos WHERE visitor_id = ? AND hidden = 0 AND id NOT IN ($in) ORDER BY id DESC LIMIT " . (int) $previousLimit
                );
                $st->execute([$visitorId]);
                foreach (array_reverse($st->fetchAll(PDO::FETCH_COLUMN)) as $pid) { // oldest of the batch first
                    $ins->execute([$pid, 1]);
                    $n++;
                }
            }
            $this->db->commit();
            return $n;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Atomically take the next photo for display. Two displays (or two polls) can never get the same row.
     * @return array{item:?array,pending:int}
     */
    public function claimNext(int $expiryMinutes = 120): array
    {
        $this->db->beginTransaction();
        try {
            // Drop stale items (display was off for a long time)
            $this->db->prepare('UPDATE play_queue SET played_at = NOW() WHERE played_at IS NULL AND enqueued_at < DATE_SUB(NOW(), INTERVAL ? MINUTE)')
                ->execute([$expiryMinutes]);
            $row = $this->db->query(
                'SELECT q.id AS qid, q.is_previous, p.filename, v.name
                   FROM play_queue q
                   JOIN photos p ON p.id = q.photo_id AND p.hidden = 0
                   JOIN visitors v ON v.id = p.visitor_id
                  WHERE q.played_at IS NULL
                  ORDER BY q.id LIMIT 1 FOR UPDATE'
            )->fetch();
            if ($row) {
                $this->db->prepare('UPDATE play_queue SET played_at = NOW() WHERE id = ? AND played_at IS NULL')->execute([$row['qid']]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $pending = (int) $this->db->query(
            'SELECT COUNT(*) FROM play_queue q JOIN photos p ON p.id = q.photo_id AND p.hidden = 0 WHERE q.played_at IS NULL'
        )->fetchColumn();
        if (!$row) {
            return ['item' => null, 'pending' => $pending];
        }
        return ['item' => [
            'qid' => (int) $row['qid'],
            'file' => $row['filename'],
            'name' => Validator::firstName($row['name']),
            'previous' => (bool) $row['is_previous'],
        ], 'pending' => $pending];
    }

    public function forVisitor(int $visitorId): array
    {
        $st = $this->db->prepare('SELECT id, filename, created_at, hidden FROM photos WHERE visitor_id = ? ORDER BY id DESC');
        $st->execute([$visitorId]);
        return $st->fetchAll();
    }

    public function deleteOne(int $photoId, ?int $visitorId = null): bool
    {
        $sql = 'SELECT filename FROM photos WHERE id = ?' . ($visitorId !== null ? ' AND visitor_id = ?' : '');
        $st = $this->db->prepare($sql);
        $st->execute($visitorId !== null ? [$photoId, $visitorId] : [$photoId]);
        $f = $st->fetchColumn();
        if ($f === false) {
            return false;
        }
        $this->db->prepare('DELETE FROM photos WHERE id = ?')->execute([$photoId]);
        $this->unlink((string) $f);
        return true;
    }

    /** Delete every photo file of a visitor (call BEFORE deleting the visitor row, which cascades). */
    public function deleteFilesForVisitor(int $visitorId): int
    {
        $st = $this->db->prepare('SELECT filename FROM photos WHERE visitor_id = ?');
        $st->execute([$visitorId]);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
            $this->unlink((string) $f);
            $n++;
        }
        return $n;
    }

    public function setHidden(int $photoId, bool $hidden): void
    {
        $this->db->prepare('UPDATE photos SET hidden = ? WHERE id = ?')->execute([$hidden ? 1 : 0, $photoId]);
    }

    /** Retention: remove photos older than $days, then visitors with nothing left and no recent visit. */
    public function purgeOlderThan(int $days): array
    {
        $st = $this->db->prepare('SELECT id, filename FROM photos WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)');
        $st->execute([$days]);
        $photos = 0;
        foreach ($st->fetchAll() as $p) {
            $this->db->prepare('DELETE FROM photos WHERE id = ?')->execute([$p['id']]);
            $this->unlink($p['filename']);
            $photos++;
        }
        $vis = $this->db->prepare(
            'DELETE FROM visitors WHERE last_visit_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND NOT EXISTS (SELECT 1 FROM photos WHERE photos.visitor_id = visitors.id)'
        );
        $vis->execute([$days]);
        $this->db->exec('DELETE FROM upload_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        return ['photos' => $photos, 'visitors' => $vis->rowCount()];
    }

    public function rateLimited(string $ip, int $perMinute): bool
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM upload_attempts WHERE ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
        $st->execute([$ip]);
        return (int) $st->fetchColumn() >= $perMinute;
    }

    public function recordAttempt(string $ip): void
    {
        $this->db->prepare('INSERT INTO upload_attempts (ip) VALUES (?)')->execute([$ip]);
    }

    private function unlink(string $filename): void
    {
        if (preg_match('/^[a-f0-9]{32}\.jpg$/', $filename)) { // never trust a path from the DB blindly
            @unlink($this->dir . '/' . $filename);
        }
    }
}
