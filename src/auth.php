<?php
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/db.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function h(?string $s): string { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function redirect(string $to): never { header('Location: ' . $to); exit; }
function require_login(): void { if (!current_user()) redirect('/login.php'); }

// Developer accounts are listed by email in the DEV_EMAILS setting (comma separated).
function is_developer(): bool {
    $me = strtolower(trim((string)(current_user()['email'] ?? '')));
    if ($me === '') return false;
    foreach (explode(',', strtolower((string)env('DEV_EMAILS', ''))) as $d) if ($me === trim($d)) return true;
    return false;
}

function auth_error(array $r): string {
    $d = $r['data'];
    return $d['msg'] ?? $d['error_description'] ?? $d['message'] ?? 'Something went wrong. Please try again.';
}

function start_session(array $d): bool {
    if (empty($d['user']['id']) || empty($d['access_token'])) return false;
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => $d['user']['id'], 'email' => $d['user']['email'] ?? ''];
    $_SESSION['token'] = $d['access_token'];
    return true;
}

// Returns null on success, 'confirm' if the email must be confirmed first, or an error message.
function sign_up(string $email, string $password): ?string {
    $r = supabase_request('POST', '/auth/v1/signup', ['email' => $email, 'password' => $password]);
    if ($r['status'] >= 400) return auth_error($r) ?: 'Something went wrong. Please try again.';
    // Supabase returns 200 with an empty identities array when the email is already registered.
    if (!empty($r['data']['user']['id']) && isset($r['data']['user']['identities']) && $r['data']['user']['identities'] === []) {
        return 'That email is already registered. Try logging in instead.';
    }
    if (!empty($r['data']['access_token']) && start_session($r['data'])) { return null; }
    if (!empty($r['data']['user']['id'])) return 'confirm';
    return auth_error($r) ?: 'Something went wrong. Please try again.';
}

function sign_in(string $email, string $password): ?string {
    $r = supabase_request('POST', '/auth/v1/token?grant_type=password', ['email' => $email, 'password' => $password]);
    if ($r['status'] >= 400 || empty($r['data']['access_token']) || !start_session($r['data'])) {
        return auth_error($r) ?: 'Wrong email or password.';
    }
    return null;
}

function get_profile(string $id): ?array {
    $s = db()->prepare('SELECT * FROM profiles WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function pg_array(array $items): string {
    return '{' . implode(',', array_map(fn($x) => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $x) . '"', $items)) . '}';
}

// After login: send people to onboarding until they have picked a situation.
function home_for(?array $user): string {
    if (empty($user['id'])) return '/login.php';
    $p = get_profile($user['id']);
    return ($p && $p['situation']) ? '/dashboard.php' : '/onboarding.php';
}
