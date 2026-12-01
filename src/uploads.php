<?php
require_once __DIR__ . '/env.php';

// Saves an uploaded food photo. Returns [url|null, error|null].
// Uses the public "post-photos" Supabase Storage bucket when SUPABASE_SERVICE_KEY is set
// (survives redeploys); otherwise falls back to public/uploads/posts/ on local disk.
function save_post_photo(?array $f, string $folder = 'posts'): array {
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'The photo could not be uploaded. Try a smaller image.'];
    if ($f['size'] > 5 * 1024 * 1024) return [null, 'Photos can be up to 5 MB.'];

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) return [null, 'Please choose a JPG, PNG or WebP photo.'];

    $name = ($folder === 'posts' ? '' : $folder . '/') . date('Ym') . '/' . bin2hex(random_bytes(12)) . '.' . $ext;   // recipe photos live under recipes/ in the same bucket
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
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 300) return [$base . '/storage/v1/object/public/post-photos/' . $name, null];
        error_log('photo upload to Supabase Storage failed: HTTP ' . $code . ' ' . $cerr . ' ' . substr((string)$body, 0, 300));
    }

    // On Render the local disk is wiped on every deploy, so a photo saved there would vanish. Don't pretend it was saved.
    if (env('APP_ENV') === 'production') {
        error_log('photo not saved: Supabase Storage is not working (check SUPABASE_URL, SUPABASE_SERVICE_KEY and the post-photos bucket).');
        return [null, 'Photo storage is not set up yet, so the photo could not be saved. Post without a photo or try again later.'];
    }

    $sub = $folder === 'posts' ? 'posts/' : '';   // posts keep their old path; recipes/ already starts $name
    $dir = __DIR__ . '/../public/uploads/' . $sub . dirname($name);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) return [null, 'The photo could not be saved.'];
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../public/uploads/' . $sub . $name)) return [null, 'The photo could not be saved.'];
    return ['/uploads/' . $sub . $name, null];
}
