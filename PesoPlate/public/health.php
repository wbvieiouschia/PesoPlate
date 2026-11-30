<?php
require_once __DIR__ . '/../src/db.php';
try { echo 'OK: ' . db()->query('SELECT COUNT(*) FROM ingredients')->fetchColumn() . ' ingredients'; }
catch (Throwable $e) { http_response_code(500); echo env('APP_ENV') === 'development' ? $e->getMessage() : 'Database unavailable'; }
