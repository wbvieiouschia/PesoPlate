<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$uid = $user['id'];
$p = get_profile($uid);
if (!$p || !$p['situation']) redirect('/onboarding.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_cooked') {
    csrf_check();
    db()->prepare('INSERT INTO cooked_recipes (user_id, title, emoji, actual_cost, servings, source_name, notes) VALUES (?,?,?,?,?,?,?)')
        ->execute([
            $uid, trim($_POST['title'] ?? ''), trim($_POST['emoji'] ?? '') ?: '🍲',
            max(0, (float)($_POST['cost'] ?? 0)), max(1, (int)($_POST['servings'] ?? 2)),
            mb_substr(trim($_POST['source_name'] ?? ''), 0, 100) ?: null, trim($_POST['notes'] ?? ''),
        ]);
    redirect('/cooked.php');
}

// Each meal, plus whether the person already shared one with this title to the feed.
$rows = db()->prepare('SELECT c.*, (c.posted OR EXISTS (SELECT 1 FROM community_posts cp WHERE cp.user_id = c.user_id AND lower(cp.title) = lower(c.title))) AS shared
    FROM cooked_recipes c WHERE c.user_id=? ORDER BY c.created_at DESC');
$rows->execute([$uid]);
$rows = $rows->fetchAll();

$wk = db()->prepare("SELECT COALESCE(SUM(actual_cost),0) AS spent, COUNT(*) AS n FROM cooked_recipes WHERE user_id=? AND created_at >= date_trunc('week', now())");
$wk->execute([$uid]);
$wk = $wk->fetch() ?: ['spent' => 0, 'n' => 0];

$peso = fn($n) => '₱' . (floor($n) == $n ? number_format($n) : number_format($n, 2));
$showForm = isset($_GET['new']);
page_head('Recipes', 'app');
?>
<section class="card ck-hero">
  <div class="ck-hero-main">
    <span class="ck-pill"><?= icon('book', 16) ?> Your Cooking Log</span>
    <h1>Recipes You’ve Cooked (<?= count($rows) ?>)</h1>
    <p>Every meal you log or mark “I Made This” is saved here, counts against your weekly budget, and can be posted to the feed anytime.</p>
  </div>
  <div class="ck-hero-side">
    <div class="ck-stat">
      <small>This week’s spending</small>
      <b><?= icon('wallet', 18) ?> <?= $peso((float)$wk['spent']) ?> on <?= (int)$wk['n'] ?> meal<?= (int)$wk['n'] === 1 ? '' : 's' ?></b>
    </div>
    <a class="ck-create" href="/cooked.php?new=1#log"><?= icon('plus', 18) ?> Create New Recipe</a>
  </div>
</section>

<?php if ($showForm): ?>
<section class="card ck-form" id="log">
  <h2>Log a meal</h2>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="add_cooked">
    <label class="span">Title <input type="text" name="title" required autofocus></label>
    <label>Emoji <input type="text" name="emoji" value="🍲" maxlength="4"></label>
    <label>Cost (₱) <input type="number" name="cost" min="0" step="0.01" value="0"></label>
    <label>Servings <input type="number" name="servings" value="2" min="1"></label>
    <label>Source <input type="text" name="source_name" maxlength="100" placeholder="Where is the recipe from?"></label>
    <label class="span">Notes <textarea name="notes" rows="2" placeholder="Swaps, tips, would you cook it again?"></textarea></label>
    <button class="btn span">Save meal</button>
    <a class="btn ghost span ck-cancel" href="/cooked.php">Cancel</a>
  </form>
</section>
<?php endif; ?>

<?php if ($rows): ?>
<div class="ck-grid">
  <?php foreach ($rows as $r):
      $when = $r['date_cooked'] ?: $r['created_at'];
      $ts = strtotime((string)$when);
      $date = $ts ? date('M j, Y', $ts) : (string)$when;
      $meta = ['Cost: <b>' . $peso((float)$r['actual_cost']) . '</b>', 'Good for ' . (int)$r['servings']];
      if (!empty($r['source_name'])) $meta[] = 'Source: ' . h($r['source_name']);
      $view = $r['recipe_id'] ? '/recipe.php?id=' . (int)$r['recipe_id'] : null;
      if (!$view && !empty($r['source_url']) && preg_match('#^https?://#i', $r['source_url'])) $view = $r['source_url'];
  ?>
  <article class="card ck-card">
    <div class="ck-top">
      <span class="ck-emoji"><?= h($r['emoji'] ?: '🍲') ?></span>
      <div class="ck-info">
        <small class="ck-date">Cooked <?= h($date) ?></small>
        <h2><?= h($r['title']) ?></h2>
        <p class="ck-meta"><?= implode(' • ', $meta) ?></p>
      </div>
      <?php if ($r['shared']): ?><span class="ck-shared">✓ Shared to Feed</span><?php endif; ?>
    </div>
    <?php if (trim((string)$r['notes']) !== ''): ?>
      <p class="ck-note"><?= icon('book', 16) ?><span><?= h($r['notes']) ?></span></p>
    <?php endif; ?>
    <div class="ck-actions">
      <a class="ck-post" href="/new_post.php?cooked=<?= (int)$r['id'] ?>"><?= icon('camera', 18) ?> <?= $r['shared'] ? 'Post Another Photo' : 'Post about this' ?></a>
      <?php if ($view): ?><a class="ck-view" href="<?= h($view) ?>"<?= $view[0] === '/' ? '' : ' target="_blank" rel="noopener"' ?>>View Recipe</a><?php endif; ?>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php else: ?>
  <p class="empty">No meals logged yet. Tap “Create New Recipe” to log your first one.</p>
<?php endif; ?>
<?php page_foot(); ?>
