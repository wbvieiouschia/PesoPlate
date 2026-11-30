<?php
// Minimal .env loader (no Composer needed yet).
function load_env(string $path): void {
    if (!is_file($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v);
    }
}

function env(string $key, ?string $default = null): ?string {
    return $_ENV[$key] ?? (getenv($key) ?: $default);
}

load_env(__DIR__ . '/../.env');
