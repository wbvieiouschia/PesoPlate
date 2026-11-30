<?php
require_once __DIR__ . '/env.php';

// Saves an uploaded food photo. Returns [url|null, error|null].
// Uses the public "post-photos" Supabase Storage bucket when SUPABASE_SERVICE_KEY is set
// (survives redeploys); otherwise falls back to public/uploads/posts/ on local disk.
function save_post_photo(?array $f): array {
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'The photo could not be uploaded. Try a smaller image.'];
    if ($f['size'] > 5 * 1024 * 1024) return [null, 'Photos can be up to 5 MB.'];

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) return [null, 'Please choose a JPG, PNG or WebP photo.'];

    $name = date('Ym') . '/' . bin2hex(random_bytes(12)) . '.' . $ext;
    $base = rtrim((string)env('SUPABASE_URL', ''), '/');
    $key = env('SUPABASE_SERVICE_KEY');

    if ($base && $key) {
        $ch = curl_init($base . '/storage/v1/object/post-photos/' . $name);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['apikey: ' . $key, 'Authorization: Bearer ' . $key, 'Content-Type: ' . $mime],
            CURLOPT_POSTFIELDS => file_get_contents($f['tmp_name']),
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300) return [$base . '/storage/v1/object/public/post-photos/' . $name, null];
    }

    $dir = __DIR__ . '/../public/uploads/posts/' . dirname($name);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) return [null, 'The photo could not be saved.'];
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../public/uploads/posts/' . $name)) return [null, 'The photo could not be saved.'];
    return ['/uploads/posts/' . $name, null];
}
