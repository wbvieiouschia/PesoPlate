<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_cooked') {
    csrf_check();
    db()->prepare('INSERT INTO cooked_recipes (user_id, title, emoji, actual_cost, servings, notes) VALUES (?,?,?,?,?,?)')
        ->execute([$user['id'], trim($_POST['title'] ?? ''), trim($_POST['emoji'] ?? '🍲'), (float)($_POST['cost'] ?? 0), (int)($_POST['servings'] ?? 2), trim($_POST['notes'] ?? '')]);
    redirect('/cooked.php');
}

$rows = db()->prepare('SELECT * FROM cooked_recipes WHERE user_id=? ORDER BY created_at DESC');
$rows->execute([$user['id']]);
$rows = $rows->fetchAll();
page_head('Cooked Recipes', 'app');
?>
<header class="page-head">
  <h1>Cooked recipes</h1>
  <p class="hint">Log what you cooked and what it really cost. It counts against your weekly budget.</p>
</header>

<section class="card">
  <h2>Log a meal</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="add_cooked">
    <label>Title <input type="text" name="title" required></label>
    <label>Emoji <input type="text" name="emoji" value="🍲" maxlength="4"></label>
    <label>Cost (₱) <input type="number" name="cost" step="0.01" value="0"></label>
    <label>Servings <input type="number" name="servings" value="2" min="1"></label>
    <label class="span">Notes <textarea name="notes" rows="2" placeholder="Swaps, tips, would you cook it again?"></textarea></label>
    <button class="btn span">Save meal</button>
  </form>
</section>

<?php foreach ($rows as $r): ?>
  <article class="card entry">
    <span class="emoji"><?= h($r['emoji'] ?: '🍲') ?></span>
    <div class="entry-body">
      <h2><?= h($r['title']) ?></h2>
      <p class="hint"><?= h($r['date_cooked'] ?? date('M j, Y', strtotime($r['created_at']))) ?> · <?= (int)$r['servings'] ?> servings</p>
      <?php if ($r['notes']): ?><p><?= h($r['notes']) ?></p><?php endif; ?>
    </div>
    <b class="amt">₱<?= number_format($r['actual_cost'], 2) ?></b>
  </article>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="empty">No meals logged yet. Your first one will show up here.</p><?php endif; ?>
<?php page_foot(); ?>