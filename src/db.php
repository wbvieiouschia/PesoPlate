<?php
require_once __DIR__ . '/env.php';

// Returns one shared PDO connection to Supabase Postgres.
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;

    // Support a single Supabase/Postgres connection URL (DATABASE_URL) as well as
    // the individual DB_* variables, so the app works on Render/Supabase either way.
    $url = env('DATABASE_URL') ?: env('SUPABASE_DB_URL') ?: env('DB_URL') ?: env('POSTGRES_URL') ?: env('SUPABASE_DATABASE_URL');
    if (!$url) {
        $host = env('DB_HOST');
        if ($host && preg_match('#^postgres(ql)?://#i', $host)) $url = $host;
    }

    if ($url) {
        $p = parse_url($url);
        $host = $p['host'] ?? '';
        $port = $p['port'] ?? 5432;
        $name = ltrim($p['path'] ?? '/postgres', '/');
        $user = isset($p['user']) ? urldecode($p['user']) : '';
        $pass = isset($p['pass']) ? urldecode($p['pass']) : '';
    } else {
        $host = env('DB_HOST');
        $port = env('DB_PORT', '5432');
        $name = env('DB_NAME', 'postgres');
        $user = env('DB_USER');
        $pass = env('DB_PASS');
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s;sslmode=require',
        $host, $port, $name
    );
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}
