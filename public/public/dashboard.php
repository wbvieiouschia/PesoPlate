<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');
$budget = $p['weekly_budget'] !== null ? (float)$p['weekly_budget'] : null;
$name = $p['display_name'] ?: ucfirst(strstr($user['email'] ?? '', '@', true) ?: '');

// Everything below is best-effort: a missing table should never blank the whole home page.
function qrows(string $sql, array $args): array { try { $s = db()->prepare($sql); $s->execute($args); return $s->fetchAll(); } catch (Throwable $e) { return []; } }
$uid = [$user['id']];
$week = qrows("SELECT COALESCE(SUM(actual_cost),0) AS spent, COUNT(*) AS n FROM cooked_recipes WHERE user_id=? AND created_at >= date_trunc('week', now())", $uid)[0] ?? ['spent' => 0, 'n' => 0];
$spent = (float)$week['spent']; $cookedN = (int)$week['n'];
$toBuy = (int)(qrows('SELECT COUNT(*) AS n FROM grocery_items gi JOIN grocery_lists gl ON gl.id = gi.list_id WHERE gl.user_id=? AND NOT gi.checked', $uid)[0]['n'] ?? 0);
$pantryAll = (int)(qrows('SELECT COUNT(*) AS n FROM pantry_items WHERE user_id=?', $uid)[0]['n'] ?? 0);
$pantry = qrows('SELECT * FROM pantry_items WHERE user_id=? ORDER BY (status = \'Expired\') ASC, expires_in_days ASC NULLS LAST, created_at DESC LIMIT 4', $uid);
$cooked = qrows('SELECT * FROM cooked_recipes WHERE user_id=? ORDER BY created_at DESC LIMIT 3', $uid);
$posts = qrows('SELECT * FROM community_posts ORDER BY created_at DESC LIMIT 2', []);

$left = $budget !== null ? $budget - $spent : null;
$pct = ($budget && $budget > 0) ? max(0, min(100, $spent / $budget * 100)) : 0;
$hour = (int)date('G');
$meal = $hour < 10 ? 'breakfast' : ($hour < 15 ? 'lunch' : 'dinner');
page_head('Home');
?>
<header class="page-head">
  <h1>Kumusta<?= $name ? ', ' . h($name) : '' ?></h1>
  <p class="hint">What's for <?= $meal ?> today?</p>
</header>

<?php if ($budget !== null): ?>
<section class="budget" aria-label="Weekly budget">
  <div class="budget-main">
    <p class="budget-label"><?= $left < 0 ? 'Over budget this week by' : 'Left to spend this week' ?></p>
    <p class="budget-num<?= $left < 0 ? ' over' : '' ?>" data-peso="<?= abs($left) ?>">₱<?= number_format(abs($left)) ?></p>
    <div class="bar" role="img" aria-label="<?= round($pct) ?> percent of the weekly budget spent"><i style="width:<?= round($pct) ?>%"></i></div>
    <p class="budget-sub"><?= peso($spent) ?> spent of <?= peso($budget) ?> across <?= $cookedN ?> cooked meal<?= $cookedN === 1 ? '' : 's' ?></p>
  </div>
  <dl class="budget-split">
    <div><dt>Per day</dt><dd data-peso="<?= $budget / 7 ?>"><?= peso($budget / 7) ?></dd></div>
    <div><dt>Per meal</dt><dd data-peso="<?= $budget / 21 ?>"><?= peso($budget / 21) ?></dd></div>
  </dl>
</section>
<?php else: ?>
<section class="budget budget-empty">
  <div class="budget-main">
    <p class="budget-label">No weekly budget yet</p>
    <p class="budget-sub">Set one and PesoPlate will track what's left as you cook.</p>
  </div>
  <a class="btn" href="/onboarding.php">Set my budget</a>
</section>
<?php endif; ?>

<nav class="actions" aria-label="Dashboard">
  <a class="act" href="/feed.php"><?= icon('feed', 26) ?><b>Feed</b><span>See what the community is cooking</span></a>
  <a class="act primary" href="/planner.php"><?= icon('plan', 26) ?><b>Plan</b><span>Recipes that fit your budget</span></a>
  <a class="act" href="/prices.php"><?= icon('prices', 26) ?><b>Prices</b><span>DTI and store prices</span></a>
  <a class="act" href="/grocery.php"><?= icon('grocery', 26) ?><b>Grocery</b><span><?= $toBuy ? $toBuy . ' item' . ($toBuy === 1 ? '' : 's') . ' to buy' : 'Start a list' ?></span></a>
  <a class="act" href="/cooked.php"><?= icon('cooked', 26) ?><b>Recipes</b><span><?= $cookedN ? $cookedN . ' cooked this week' : 'Log what you cooked' ?></span></a>
</nav>

<div class="dash-cols">
  <section class="panel">
    <div class="panel-head"><h2>Use these soon</h2><a href="/pantry.php">Pantry</a></div>
    <?php if ($pantry): ?>
    <ul class="mini">
      <?php foreach ($pantry as $it): $cls = $it['status'] === 'Expired' ? 'bad' : ($it['status'] === 'Use Soon' ? 'warn' : 'ok'); ?>
        <li><span><b><?= h($it['name']) ?></b> <small><?= h($it['qty_text']) ?></small></span>
          <em class="pill <?= $cls ?>"><?= $it['status'] === 'Expired' ? 'Expired' : ((int)$it['expires_in_days'] . ' day' . ((int)$it['expires_in_days'] === 1 ? '' : 's')) ?></em></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="empty">Nothing in your pantry yet. Add what you already have and cook with it first.</p>
    <a class="btn small" href="/pantry.php">Add pantry items</a>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Recently cooked</h2><a href="/cooked.php">All</a></div>
    <?php if ($cooked): ?>
    <ul class="mini">
      <?php foreach ($cooked as $c): ?>
        <li><span class="dish"><i><?= h($c['emoji'] ?: '🍲') ?></i><span><b><?= h($c['title']) ?></b> <small><?= (int)$c['servings'] ?> servings</small></span></span>
          <b class="amt"><?= peso((float)$c['actual_cost']) ?></b></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="empty">You haven't logged a meal yet. Cook something from the planner, then log what it really cost.</p>
    <a class="btn small" href="/cooked.php">Log a meal</a>
    <?php endif; ?>
  </section>
</div>

<?php if ($posts): ?>
<section class="panel">
  <div class="panel-head"><h2>From the community</h2><a href="/feed.php">Open feed</a></div>
  <div class="mini-posts">
    <?php foreach ($posts as $post): ?>
      <a class="mini-post" href="/feed.php">
        <span class="tag"><?= h($post['forum']) ?></span>
        <b><?= h($post['title']) ?></b>
        <small><?= peso((float)$post['cost_total']) ?> for <?= (int)$post['servings'] ?> servings</small>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php page_foot(); ?>
