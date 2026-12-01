<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/uploads.php';
require_once __DIR__ . '/../src/feed_view.php';
require_login();
$user = current_user();
$me = $user['id'];
$p = get_profile($me);
if (!$p || !$p['situation']) redirect('/onboarding.php');

$error = null;

// Posting from a cooked meal (Recipes tab): prefill the form and remember which meal it was.
$cookedId = (int)($_POST['cooked_id'] ?? $_GET['cooked'] ?? 0);
$pre = [];
if ($cookedId) {
    $c = db()->prepare('SELECT * FROM cooked_recipes WHERE id=? AND user_id=?');
    $c->execute([$cookedId, $me]);
    if ($c = $c->fetch()) {
        $pre = [
            'title' => $c['title'], 'caption' => $c['notes'] ?? '', 'cost_total' => $c['actual_cost'] ?? '0',
            'servings' => $c['servings'], 'source_name' => $c['source_name'] ?? '', 'source_url' => $c['source_url'] ?? '',
        ];
    } else { $cookedId = 0; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $title = trim($_POST['title'] ?? '');
    if ($title === '') {
        $error = 'Give your post a title.';
    } else {
        try {
            [$photo, $err] = save_post_photo($_FILES['photo'] ?? null);
            if ($err) {
                $error = $err;
            } else {
                $forum = in_array($_POST['forum'] ?? '', FORUMS, true) ? $_POST['forum'] : 'General';
                $src = trim($_POST['source_url'] ?? '');
                $s = db()->prepare('INSERT INTO community_posts (user_id, title, forum, caption, cost_total, servings, photo_url, swap_callout, source_name, source_url) VALUES (?,?,?,?,?,?,?,?,?,?)');
                $s->execute([
                    $me, mb_substr($title, 0, 120), $forum, mb_substr(trim($_POST['caption'] ?? ''), 0, 2000),
                    max(0, min(100000, (float)($_POST['cost_total'] ?? 0))), max(1, min(100, (int)($_POST['servings'] ?? 2))),
                    $photo, mb_substr(trim($_POST['swap_callout'] ?? ''), 0, 200) ?: null,
                    mb_substr(trim($_POST['source_name'] ?? ''), 0, 100) ?: null,
                    preg_match('#^https?://#i', $src) ? mb_substr($src, 0, 500) : null,
                ]);
                if ($cookedId) {
                    db()->prepare('UPDATE cooked_recipes SET posted = true WHERE id=? AND user_id=?')->execute([$cookedId, $me]);
                }
                redirect('/feed.php');
            }
        } catch (Throwable $e) {
            error_log('new post failed: ' . $e->getMessage());
            $error = 'Something went wrong. If this keeps happening, make sure database/008_feed.sql has been run.';
        }
    }
}

// Keep what the person typed if the form comes back with an error.
$v = fn(string $k, string $d = '') => h((string)($_POST[$k] ?? $pre[$k] ?? $d));

page_head('Share a meal', 'app');
?>
<header class="page-head">
  <h1>Share a meal</h1>
</header>

<?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>

<section class="card">
  <form method="post" enctype="multipart/form-data" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <?php if ($cookedId): ?><input type="hidden" name="cooked_id" value="<?= $cookedId ?>"><?php endif; ?>
    <label class="span">What did you cook? <input type="text" name="title" maxlength="120" required autofocus placeholder="e.g. Ginisang munggo with malunggay" value="<?= $v('title') ?>"></label>
    <label class="span">Caption <textarea name="caption" rows="3" maxlength="2000" placeholder="What made it good? Any tips?"><?= $v('caption') ?></textarea></label>
    <div class="span photo-pick">
      <label class="photo-drop" for="photo-input"><?= icon('image', 22) ?><span data-photo-label>Add a photo (JPG, PNG or WebP, up to 5 MB)</span></label>
      <input type="file" id="photo-input" name="photo" accept="image/jpeg,image/png,image/webp" hidden>
      <img class="photo-preview" alt="" hidden>
    </div>
    <label>Total cost (₱) <input type="number" name="cost_total" min="0" step="0.01" value="<?= $v('cost_total', '0') ?>"></label>
    <label>Servings <input type="number" name="servings" min="1" max="100" value="<?= $v('servings', '2') ?>"></label>
    <label>Forum <select name="forum"><?php foreach (FORUMS as $f): ?><option<?= ($_POST['forum'] ?? '') === $f ? ' selected' : '' ?>><?= h($f) ?></option><?php endforeach; ?></select></label>
    <label>Ingredient swap <input type="text" name="swap_callout" maxlength="200" placeholder="e.g. Used kangkong instead of spinach" value="<?= $v('swap_callout') ?>"></label>
    <label>Recipe credit <input type="text" name="source_name" maxlength="100" placeholder="Where is the recipe from?" value="<?= $v('source_name') ?>"></label>
    <label>Credit link <input type="url" name="source_url" placeholder="https://" value="<?= $v('source_url') ?>"></label>
    <button class="btn span">Post</button>
    <a class="btn ghost span" href="<?= $cookedId ? '/cooked.php' : '/feed.php' ?>" style="text-align:center;text-decoration:none">Cancel</a>
  </form>
</section>
<?php page_foot(); ?>
