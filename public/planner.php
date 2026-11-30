<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$p = get_profile(current_user()['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

$period = in_array($_GET['period'] ?? '', ['meal', 'day', 'week'], true) ? $_GET['period'] : 'week';
$amount = isset($_GET['amount']) ? (float)$_GET['amount'] : (float)($p['weekly_budget'] ?: 1500);
$people = max(1, min(12, (int)($_GET['people'] ?? 2)));
$maxTime = (int)($_GET['time'] ?? 0);
$veg = isset($_GET['veg']); $nopork = isset($_GET['nopork']);
$myGear = pg_list($p['equipment']);
$useGear = isset($_GET['search']) ? isset($_GET['gear']) : !empty($myGear);
$mealBudget = per_meal($amount, $period);
$error = $mealBudget < MIN_MEAL_BUDGET ? 'PesoPlate starts at ' . peso(MIN_MEAL_BUDGET) . ' per meal, which is ' . peso(MIN_MEAL_BUDGET * 3) . ' a day or ' . peso(MIN_MEAL_BUDGET * 21) . ' a week.' : '';

$results = [];
if (!$error) {
    foreach (db()->query("SELECT r.*, (SELECT COALESCE(SUM(est_cost),0) FROM recipe_ingredients WHERE recipe_id = r.id) AS total FROM recipes r")->fetchAll() as $r) {
        $tags = pg_list($r['dietary']);
        if ($veg && !in_array('vegetarian', $tags)) continue;
        if ($nopork && !in_array('no_pork', $tags)) continue;
        if ($maxTime && $r['cook_time_min'] > $maxTime) continue;
        if ($useGear && array_diff(pg_list($r['equipment']), $myGear)) continue;
        $cost = $r['total'] * $people / $r['base_servings'] + RICE_PER_PERSON * $people;
        if ($cost > $mealBudget) continue;
        $r['meal_cost'] = $cost; $r['tags'] = $tags; $results[] = $r;
    }
    usort($results, fn($a, $b) => $a['meal_cost'] <=> $b['meal_cost']);
}
page_head('Plan a meal', 'planner');
?>
<h1>What can you cook?</h1>
<form method="get" class="card planner" data-planner data-min="<?= MIN_MEAL_BUDGET ?>">
  <input type="hidden" name="search" value="1">
  <div class="seg" role="radiogroup" aria-label="Budget period">
    <?php foreach (['meal' => 'Per meal', 'day' => 'Per day', 'week' => 'Per week'] as $k => $t): ?>
      <label><input type="radio" name="period" value="<?= $k ?>" <?= $period === $k ? 'checked' : '' ?>><span><?= $t ?></span></label>
    <?php endforeach; ?>
  </div>
  <label class="peso-input">₱ <input type="number" name="amount" min="50" step="10" inputmode="numeric" value="<?= h((string)round($amount)) ?>" aria-label="Budget"></label>
  <p class="hint" data-permeal aria-live="polite">That is <?= peso($mealBudget) ?> per meal for everyone eating.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>

  <div class="row">
    <div class="mode"><label><input type="radio" name="mode" value="recipes" checked> Recipes</label>
      <label class="off"><input type="radio" name="mode" value="groceries" disabled> Groceries (coming next)</label></div>
    <div class="stepper" data-stepper><span>Good for</span>
      <button type="button" data-d="-1" aria-label="Fewer people">−</button>
      <input type="number" name="people" min="1" max="12" value="<?= $people ?>" aria-label="People sharing the meal">
      <button type="button" data-d="1" aria-label="More people">+</button></div>
  </div>

  <div class="chips">
    <label class="chip"><input type="checkbox" name="veg" <?= $veg ? 'checked' : '' ?>>Vegetarian</label>
    <label class="chip"><input type="checkbox" name="nopork" <?= $nopork ? 'checked' : '' ?>>No pork</label>
    <?php if ($myGear): ?><label class="chip"><input type="checkbox" name="gear" <?= $useGear ? 'checked' : '' ?>>Fits my kitchen</label><?php endif; ?>
    <label class="chip sel">Cook time
      <select name="time"><?php foreach ([0 => 'Any', 15 => 'Up to 15 min', 30 => 'Up to 30 min', 60 => 'Up to 1 hour'] as $v => $t): ?>
        <option value="<?= $v ?>" <?= $maxTime === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
  </div>
  <button class="btn full">Show recipes</button>
</form>

<?php if (!$error): ?>
<h2 class="count"><?= count($results) ?> recipe<?= count($results) === 1 ? '' : 's' ?> within <?= peso($mealBudget) ?></h2>
<p class="hint">Costs include rice at about <?= peso(RICE_PER_PERSON) ?> per person and cover everyone you chose.</p>
<div class="grid">
<?php foreach ($results as $r): $spare = $mealBudget - $r['meal_cost']; ?>
  <a class="rcard" href="/recipe.php?id=<?= $r['id'] ?>&people=<?= $people ?>">
    <b><?= h($r['title']) ?></b>
    <span class="price"><?= peso($r['meal_cost']) ?><small> for <?= $people ?> (<?= peso($r['meal_cost'] / $people) ?> each)</small></span>
    <span><?= h($r['summary']) ?></span>
    <small><?= (int)$r['cook_time_min'] ?> min · Good for <?= $people ?> · <?= peso($spare) ?> to spare</small>
  </a>
<?php endforeach; ?>
</div>
<?php if (!$results): ?><p>Nothing fits yet. Try raising the budget, cooking for fewer people, or loosening a filter.</p><?php endif; ?>
<?php endif; ?>
<?php page_foot(); ?>
