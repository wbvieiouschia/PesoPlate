<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_pantry') {
    csrf_check();
    db()->prepare('INSERT INTO pantry_items (user_id, name, qty_text, expires_in_days, status) VALUES (?,?,?,?,?)')
        ->execute([$user['id'], trim($_POST['name'] ?? ''), trim($_POST['qty_text'] ?? ''), (int)($_POST['expires'] ?? 0), $_POST['status'] ?? 'Good']);
    redirect('/pantry.php');
}
if (isset($_GET['delete'])) {
    db()->prepare('DELETE FROM pantry_items WHERE id=? AND user_id=?')->execute([(int)$_GET['delete'], $user['id']]);
    redirect('/pantry.php');
}

$rows = db()->prepare('SELECT * FROM pantry_items WHERE user_id=? ORDER BY created_at DESC');
$rows->execute([$user['id']]);
$rows = $rows->fetchAll();
page_head('Pantry', 'app');
?>
<header class="page-head">
  <h1>Pantry</h1>
  <p class="hint">What you already have at home, so nothing goes to waste.</p>
</header>

<section class="card">
  <h2>Add an item</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="add_pantry">
    <label>Name <input type="text" name="name" required></label>
    <label>Quantity <input type="text" name="qty_text" value="1"></label>
    <label>Expires in (days) <input type="number" name="expires" value="7" min="0"></label>
    <label>Status <select name="status"><option>Good</option><option>Use Soon</option><option>Expired</option></select></label>
    <button class="btn span">Add to pantry</button>
  </form>
</section>

<?php foreach ($rows as $r): ?>
  <?php $cls = $r['status'] === 'Expired' ? 'bad' : ($r['status'] === 'Use Soon' ? 'warn' : 'ok'); ?>
  <article class="card entry">
    <div class="entry-body">
      <h2><?= h($r['name']) ?> <small><?= h($r['qty_text']) ?></small></h2>
      <p class="hint">Expires in <?= (int)$r['expires_in_days'] ?> days</p>
    </div>
    <em class="pill <?= $cls ?>"><?= h($r['status']) ?></em>
    <a href="?delete=<?= $r['id'] ?>" class="link quiet" aria-label="Remove <?= h($r['name']) ?>">Remove</a>
  </article>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="empty">Your pantry is empty. Add rice, oil, canned goods, anything you already have.</p><?php endif; ?>
<?php page_foot(); ?>