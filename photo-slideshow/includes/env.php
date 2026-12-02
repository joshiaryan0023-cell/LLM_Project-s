<?php
declare(strict_types=1);

/**
 * Read a setting. Order: real environment variable (wins, so tests/servers can override),
 * then .env file, then the default.
 */
function env(string $key, string|int|null $default = null): string|int|null
{
    $real = getenv($key);
    if ($real !== false && $real !== '') {
        return $real;
    }
    static $file = null;
    if ($file === null) {
        $file = [];
        $path = __DIR__ . '/../.env';
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $file[trim($k)] = trim($v, " \t\"'");
            }
        }
    }
    return (array_key_exists($key, $file) && $file[$key] !== '') ? $file[$key] : $default;
}
