<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

// Create a post
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_post') {
    csrf_check();
    $title = trim($_POST['title'] ?? '');
    $caption = trim($_POST['caption'] ?? '');
    if ($title !== '') {
        db()->prepare('INSERT INTO community_posts (user_id, title, forum, caption, cost_total, servings) VALUES (?,?,?,?,?,?)')
            ->execute([$user['id'], $title, $_POST['forum'] ?? 'General', $caption, (float)($_POST['cost_total'] ?? 0), (int)($_POST['servings'] ?? 2)]);
    }
    redirect('/feed.php');
}

$posts = db()->query('SELECT * FROM community_posts ORDER BY created_at DESC LIMIT 50')->fetchAll();
page_head('Feed', 'app');
?>
<header class="page-head">
  <h1>Community feed</h1>
  <p class="hint">Share what you cooked and see what others made.</p>
</header>

<section class="card">
  <h2>Share a meal</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="create_post">
    <label>Title <input type="text" name="title" required></label>
    <label>Forum <select name="forum"><option>Dorm Cooking</option><option>Budget Hacks</option><option>General</option></select></label>
    <label>Cost (₱) <input type="number" name="cost_total" step="0.01" value="0"></label>
    <label>Servings <input type="number" name="servings" value="2" min="1"></label>
    <label class="span">Caption <textarea name="caption" rows="2" placeholder="What made it good? Any swaps?"></textarea></label>
    <button class="btn span">Post</button>
  </form>
</section>

<?php foreach ($posts as $post): ?>
  <article class="card post">
    <div class="post-meta"><span class="tag"><?= h($post['forum']) ?></span><small><?= h(date('M j, g:i a', strtotime($post['created_at']))) ?></small></div>
    <h2><?= h($post['title']) ?></h2>
    <?php if ($post['caption']): ?><p><?= h($post['caption']) ?></p><?php endif; ?>
    <p class="post-cost"><b>₱<?= number_format($post['cost_total'], 2) ?></b> for <?= (int)$post['servings'] ?> servings<?php if ((int)$post['servings'] > 0): ?> <small>(₱<?= number_format($post['cost_total'] / max(1, (int)$post['servings']), 2) ?> each)</small><?php endif; ?></p>
  </article>
<?php endforeach; ?>
<?php if (!$posts): ?><p class="empty">No posts yet. Share the first meal above.</p><?php endif; ?>
<?php page_foot(); ?>