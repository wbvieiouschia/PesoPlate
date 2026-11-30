<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_profile') {
    csrf_check();
    $display = trim($_POST['display_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    // basic username validation
    if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $username)) {
        $msg = 'Username must be 3-30 chars: letters, numbers, _ or .';
    } else {
        try {
            db()->prepare('UPDATE profiles SET display_name=?, username=? WHERE id=?')
                ->execute([$display === '' ? null : $display, $username === '' ? null : $username, $user['id']]);
            $msg = 'Profile updated.';
            $p = get_profile($user['id']);
        } catch (Throwable $e) {
            $msg = 'That username may already be taken.';
        }
    }
}

// User's posts
$posts = db()->prepare('SELECT * FROM community_posts WHERE user_id=? ORDER BY created_at DESC');
$posts->execute([$user['id']]);
$posts = $posts->fetchAll();
// Cooked recipes
$cooked = db()->prepare('SELECT * FROM cooked_recipes WHERE user_id=? ORDER BY created_at DESC');
$cooked->execute([$user['id']]);
$cooked = $cooked->fetchAll();

$displayName = $p['display_name'] ?: ($p['username'] ?: $user['email']);
$username = $p['username'] ?: '';
$initial = strtoupper(substr($displayName, 0, 1));
page_head('Profile', 'app');
?>
<h1>Profile</h1>

<section class="card" style="display:flex;align-items:center;gap:1rem">
  <div style="width:3.5rem;height:3.5rem;border-radius:50%;background:var(--green);color:#111827;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:1.4rem">
    <?= h($initial) ?>
  </div>
  <div>
    <b style="font-size:1.2rem"><?= h($displayName) ?></b>
    <?php if ($username): ?><p class="hint" style="margin:0">@<?= h($username) ?></p><?php endif; ?>
    <p class="hint" style="margin:.2rem 0 0"><?= h($user['email']) ?></p>
  </div>
</section>

<section class="card" style="margin-top:1rem">
  <h2>Settings</h2>
  <?php if ($msg): ?><p class="alert ok" role="status"><?= h($msg) ?></p><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="save_profile">
    <label>Display name <input type="text" name="display_name" value="<?= h($p['display_name'] ?? '') ?>" maxlength="80"></label>
    <label>Username <input type="text" name="username" value="<?= h($username) ?>" maxlength="30" placeholder="e.g. juan_cooks"></label>
    <button class="btn full" style="margin-top:1rem">Save changes</button>
  </form>
</section>

<section class="card" style="margin-top:1rem">
  <h2>My posts</h2>
  <?php if (!$posts): ?><p class="hint">No posts yet.</p><?php endif; ?>
  <?php foreach ($posts as $post): ?>
    <article style="padding:.75rem 0;border-bottom:1px solid var(--line)">
      <b><?= h($post['title']) ?></b>
      <p class="hint" style="margin:.2rem 0 0"><?= h($post['forum']) ?> · <?= h(date('M j, Y', strtotime($post['created_at']))) ?></p>
      <?php if ($post['caption']): ?><p style="margin:.3rem 0 0"><?= h($post['caption']) ?></p><?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>

<section class="card" style="margin-top:1rem">
  <h2>Cooked recipes</h2>
  <?php if (!$cooked): ?><p class="hint">No cooked recipes yet.</p><?php endif; ?>
  <?php foreach ($cooked as $c): ?>
    <article style="padding:.75rem 0;border-bottom:1px solid var(--line)">
      <b><?= h($c['emoji']) ?> <?= h($c['title']) ?></b>
      <p class="hint" style="margin:.2rem 0 0">₱<?= number_format($c['actual_cost'],2) ?> for <?= (int)$c['servings'] ?> · <?= h($c['date_cooked'] ?: date('M j, Y', strtotime($c['created_at']))) ?></p>
    </article>
  <?php endforeach; ?>
</section>

<?php page_foot(); ?>