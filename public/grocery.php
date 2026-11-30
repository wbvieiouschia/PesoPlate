<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

// Create list
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_list') {
    csrf_check();
    $name = trim($_POST['name'] ?? 'My list');
    db()->prepare('INSERT INTO grocery_lists (user_id, name, budget) VALUES (?,?,?)')
        ->execute([$user['id'], $name, ($_POST['budget'] ?? '') === '' ? null : (float)$_POST['budget']]);
    redirect('/grocery.php');
}
// Add item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_item') {
    csrf_check();
    $listId = (int)$_POST['list_id'];
    // verify ownership
    $own = db()->prepare('SELECT id FROM grocery_lists WHERE id=? AND user_id=?');
    $own->execute([$listId, $user['id']]);
    if ($own->fetch()) {
        db()->prepare('INSERT INTO grocery_items (list_id, custom_name, quantity) VALUES (?,?,?)')
            ->execute([$listId, trim($_POST['custom_name'] ?? ''), (float)($_POST['quantity'] ?? 1)]);
    }
    redirect('/grocery.php');
}
// Toggle checked
if (isset($_GET['toggle'])) {
    $id = (int)$_GET['toggle'];
    db()->prepare('UPDATE grocery_items SET checked = NOT checked WHERE id=? AND list_id IN (SELECT id FROM grocery_lists WHERE user_id=?)')
        ->execute([$id, $user['id']]);
    redirect('/grocery.php');
}

$lists = db()->prepare('SELECT * FROM grocery_lists WHERE user_id=? ORDER BY created_at DESC');
$lists->execute([$user['id']]);
$lists = $lists->fetchAll();
$itemsByList = [];
foreach ($lists as $l) {
    $s = db()->prepare('SELECT * FROM grocery_items WHERE list_id=? ORDER BY id');
    $s->execute([$l['id']]);
    $itemsByList[$l['id']] = $s->fetchAll();
}
page_head('Grocery', 'app');
?>
<header class="page-head">
  <h1>Grocery lists</h1>
  <p class="hint">Track what you need to buy and stay under budget.</p>
</header>

<section class="card">
  <h2>New list</h2>
  <form method="post" class="inline-form">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="create_list">
    <label>Name <input type="text" name="name" value="My list"></label>
    <label>Budget (₱) <input type="number" name="budget" step="1"></label>
    <button class="btn">Create list</button>
  </form>
</section>

<?php foreach ($lists as $l): ?>
  <?php $its = $itemsByList[$l['id']]; $done = count(array_filter($its, fn($i) => $i['checked'])); $est = array_sum(array_map(fn($i) => (float)$i['actual_price'], $its)); ?>
  <section class="card list">
    <div class="list-head">
      <h2><?= h($l['name']) ?></h2>
      <?php if ($its): ?><small><?= $done ?> of <?= count($its) ?> bought</small><?php endif; ?>
    </div>
    <?php if ($l['budget']): ?><p class="hint">Budget ₱<?= number_format($l['budget'], 2) ?><?php if ($est > 0): ?> · ₱<?= number_format($est, 2) ?> so far<?php endif; ?></p><?php endif; ?>
    <?php if ($its): ?><div class="bar slim" role="img" aria-label="<?= $done ?> of <?= count($its) ?> items bought"><i style="width:<?= round($done / count($its) * 100) ?>%"></i></div><?php endif; ?>
    <form method="post" class="inline-form">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="add_item">
      <input type="hidden" name="list_id" value="<?= $l['id'] ?>">
      <label>Item <input type="text" name="custom_name" required></label>
      <label>Qty <input type="number" name="quantity" value="1" step="0.1" min="0.1"></label>
      <button class="btn ghost">Add item</button>
    </form>
    <ul class="ings">
      <?php foreach ($itemsByList[$l['id']] as $it): ?>
        <li class="<?= $it['checked'] ? 'done' : '' ?>">
          <a href="?toggle=<?= $it['id'] ?>" class="check" role="checkbox" aria-checked="<?= $it['checked'] ? 'true' : 'false' ?>" aria-label="Mark <?= h($it['custom_name']) ?> as <?= $it['checked'] ? 'not bought' : 'bought' ?>"></a>
          <span class="t"><?= h($it['custom_name']) ?> <small>× <?= (float)$it['quantity'] ?></small></span>
          <?php if ($it['actual_price']): ?><span class="c">₱<?= number_format($it['actual_price'],2) ?></span><?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$itemsByList[$l['id']]): ?><li><small class="hint">No items yet. Add the first one above.</small></li><?php endif; ?>
    </ul>
  </section>
<?php endforeach; ?>
<?php if (!$lists): ?><p class="empty">No lists yet. Create one above.</p><?php endif; ?>
<?php page_foot(); ?>