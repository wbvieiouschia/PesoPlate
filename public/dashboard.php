<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');
$budget = $p['weekly_budget'] !== null ? (float)$p['weekly_budget'] : null;
page_head('Home');
?>
<section class="card">
  <h1>Kumusta!</h1>
  <p class="hint"><?= h($user['email']) ?></p>
  <?php if ($budget !== null): ?>
  <div class="receipt big">
    <div><span>Weekly budget</span><b data-peso="<?= $budget ?>">₱<?= number_format($budget) ?></b></div>
    <div><span>Per day</span><b data-peso="<?= $budget / 7 ?>">₱<?= number_format($budget / 7) ?></b></div>
    <div><span>Per meal</span><b data-peso="<?= $budget / 21 ?>">₱<?= number_format($budget / 21) ?></b></div>
  </div>
  <?php endif; ?>
  <a class="btn" href="/planner.php">Plan a meal</a> <a class="btn ghost" href="/prices.php">Check prices</a>
  <a class="btn ghost" href="/onboarding.php">Edit preferences</a>
</section>
<?php page_foot(); ?>
