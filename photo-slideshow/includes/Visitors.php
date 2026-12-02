<?php
declare(strict_types=1);

/**
 * Identifies visitors.
 *  1. Remembered device: cookie token whose SHA-256 is in visitor_tokens AND the typed name matches.
 *  2. Otherwise name + 4-digit PIN (PIN stored with password_hash, 5 wrong tries = 15 min lock).
 */
final class Visitors
{
    public const COOKIE = 'visitor_token';
    private const MAX_FAILS = 5;
    private const LOCK_MINUTES = 15;

    public function __construct(private PDO $db) {}

    /** @return array{id:int,name:string}|null the visitor behind a device cookie */
    public function fromToken(?string $token): ?array
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $st = $this->db->prepare(
            'SELECT v.id, v.name FROM visitor_tokens t JOIN visitors v ON v.id = t.visitor_id WHERE t.token_hash = ?'
        );
        $st->execute([hash('sha256', $token)]);
        $row = $st->fetch();
        return $row ? ['id' => (int) $row['id'], 'name' => $row['name']] : null;
    }

    /**
     * @return array{id:int,name:string,returning:bool,token:?string}  token is set when a NEW cookie must be issued
     * @throws ValidationException
     */
    public function identify(string $rawName, string $rawPin, ?string $cookieToken): array
    {
        $name = Validator::name($rawName);
        $key = Validator::nameKey($name);

        $dev = $this->fromToken($cookieToken);
        if ($dev && Validator::nameKey($dev['name']) === $key) {
            $this->touch($dev['id']);
            return ['id' => $dev['id'], 'name' => $dev['name'], 'returning' => true, 'token' => null];
        }

        $pin = Validator::pin($rawPin);
        $row = $this->findByKey($key);

        if (!$row) {
            try {
                $this->db->prepare('INSERT INTO visitors (name, name_key, pin_hash) VALUES (?,?,?)')
                    ->execute([$name, $key, password_hash($pin, PASSWORD_DEFAULT)]);
                $id = (int) $this->db->lastInsertId();
                return ['id' => $id, 'name' => $name, 'returning' => false, 'token' => $this->issueToken($id)];
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') { // not a duplicate-key error
                    throw $e;
                }
                // Two people registered the same name at the same instant: the loser falls through
                // and is verified like any returning visitor.
                $row = $this->findByKey($key);
                if (!$row) {
                    throw $e;
                }
            }
        }

        $this->assertNotLocked($row);
        if (!password_verify($pin, $row['pin_hash'])) {
            $this->recordFail($row);
            throw new ValidationException(
                'That name is already registered and the PIN did not match. Enter your PIN, or use a different name (e.g. add an initial).'
            );
        }
        $this->db->prepare('UPDATE visitors SET failed_pins = 0, locked_until = NULL WHERE id = ?')->execute([$row['id']]);
        $this->touch((int) $row['id']);
        return ['id' => (int) $row['id'], 'name' => $row['name'], 'returning' => true, 'token' => $this->issueToken((int) $row['id'])];
    }

    /** "My photos" login by name + PIN. Returns visitor or throws. */
    public function login(string $rawName, string $rawPin): array
    {
        $name = Validator::name($rawName);
        $pin = Validator::pin($rawPin);
        $row = $this->findByKey(Validator::nameKey($name));
        if ($row) {
            $this->assertNotLocked($row);
        }
        if (!$row || !password_verify($pin, $row['pin_hash'])) {
            if ($row) {
                $this->recordFail($row);
            }
            throw new ValidationException('Name or PIN not recognised.');
        }
        $this->db->prepare('UPDATE visitors SET failed_pins = 0, locked_until = NULL WHERE id = ?')->execute([$row['id']]);
        return ['id' => (int) $row['id'], 'name' => $row['name'], 'token' => $this->issueToken((int) $row['id'])];
    }

    public function forgetDevice(?string $token): void
    {
        if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
            $this->db->prepare('DELETE FROM visitor_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        }
    }

    /** Delete the visitor, all their photos rows (cascade) and return filenames so files can be unlinked. */
    public function deleteVisitor(int $id): void
    {
        $this->db->prepare('DELETE FROM visitors WHERE id = ?')->execute([$id]);
    }

    private function findByKey(string $key): array|false
    {
        $st = $this->db->prepare('SELECT *, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked FROM visitors WHERE name_key = ?');
        $st->execute([$key]);
        return $st->fetch();
    }

    private function issueToken(int $visitorId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->prepare('INSERT INTO visitor_tokens (token_hash, visitor_id) VALUES (?,?)')
            ->execute([hash('sha256', $token), $visitorId]);
        return $token;
    }

    private function touch(int $id): void
    {
        $this->db->prepare('UPDATE visitors SET last_visit_at = NOW() WHERE id = ?')->execute([$id]);
    }

    private function assertNotLocked(array $row): void
    {
        if ((int) $row['is_locked'] === 1) { // compared inside MySQL so PHP/DB timezones can't disagree
            throw new ValidationException('Too many wrong PIN attempts. Please try again in a few minutes.');
        }
    }

    private function recordFail(array $row): void
    {
        $fails = (int) $row['failed_pins'] + 1;
        if ($fails >= self::MAX_FAILS) {
            $this->db->prepare('UPDATE visitors SET failed_pins = 0, locked_until = DATE_ADD(NOW(), INTERVAL ' . self::LOCK_MINUTES . ' MINUTE) WHERE id = ?')
                ->execute([$row['id']]);
        } else {
            $this->db->prepare('UPDATE visitors SET failed_pins = ? WHERE id = ?')->execute([$fails, $row['id']]);
        }
    }
}
