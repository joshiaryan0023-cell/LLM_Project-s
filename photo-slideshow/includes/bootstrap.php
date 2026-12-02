<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/Visitors.php';
require_once __DIR__ . '/Photos.php';

const UPLOAD_DIR = __DIR__ . '/../uploads';

function cfg_int(string $key, int $default): int { return (int) env($key, $default); }

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function start_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

function csrf_token(): string
{
    start_session();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf_ok(mixed $t): bool
{
    start_session();
    return isset($_SESSION['csrf']) && is_string($t) && hash_equals($_SESSION['csrf'], $t);
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/** REMOTE_ADDR only: X-Forwarded-For is spoofable unless you run behind a trusted proxy. */
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? 'cli'; }

function set_visitor_cookie(string $token): void
{
    setcookie(Visitors::COOKIE, $token, [
        'expires' => time() + 86400 * 180, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
}

function clear_visitor_cookie(): void
{
    setcookie(Visitors::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
}
