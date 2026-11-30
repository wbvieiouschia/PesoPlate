<?php
require_once __DIR__ . '/env.php';

// Helper for calling Supabase REST APIs (Auth, Storage) from PHP.
function supabase_request(string $method, string $path, ?array $body = null, ?string $userJwt = null, bool $useServiceKey = false): array {
    $key = $useServiceKey ? env('SUPABASE_SERVICE_KEY') : env('SUPABASE_ANON_KEY');
    $ch = curl_init(rtrim((string)env('SUPABASE_URL', ''), '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'apikey: ' . $key,
            'Authorization: Bearer ' . ($userJwt ?? $key),
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => $body ? json_encode($body) : null,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $code, 'data' => json_decode($res ?: '[]', true)];
}
