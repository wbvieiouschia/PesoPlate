<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');

$searched = isset($_GET['search']);
$mode = ($_GET['mode'] ?? '') === 'plan' ? 'plan' : 'recipes';
$days = in_array((int)($_GET['days'] ?? 3), [1, 3, 7], true) ? (int)($_GET['days'] ?? 3) : 3;
$period = in_array($_GET['period'] ?? '', ['meal', 'day', 'week'], true) ? $_GET['period'] : 'week';
$amount = isset($_GET['amount']) ? (float)$_GET['amount'] : (float)($p['weekly_budget'] ?: 1500);
$people = max(1, min(12, (int)($_GET['people'] ?? 2)));
$maxTime = (int)($_GET['time'] ?? 0);
$veg = isset($_GET['veg']); $nopork = isset($_GET['nopork']);
$seed = (int)($_GET['s'] ?? 1);
$myGear = pg_list($p['equipment']);
$useGear = $searched ? isset($_GET['gear']) : !empty($myGear);
$pidx = load_pantry_index($user['id']);
$usePantry = $searched ? isset($_GET['pantry']) : $pidx['count'] > 0;
$pantryIdx = $usePantry ? $pidx : null;
$mealBudget = per_meal($amount, $period);
$error = $mealBudget < MIN_MEAL_BUDGET ? 'PesoPlate starts at ' . peso(MIN_MEAL_BUDGET) . ' per meal, which is ' . peso(MIN_MEAL_BUDGET * 3) . ' a day or ' . peso(MIN_MEAL_BUDGET * 21) . ' a week.' : '';

// Settings that every link on this page carries along.
$base = ['search' => 1, 'mode' => $mode, 'period' => $period, 'amount' => (int)round($amount), 'people' => $people, 'days' => $days, 'time' => $maxTime, 's' => $seed];
if ($veg) $base['veg'] = 1;
if ($nopork) $base['nopork'] = 1;
if ($useGear) $base['gear'] = 1;
if ($usePantry) $base['pantry'] = 1;
function purl(array $base, array $extra = []): string { return '/planner.php?' . http_build_query(array_merge($base, $extra)); }

$all = load_all_recipes();

// ---------- Add to grocery list ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $pp = max(1, min(12, (int)($_POST['people'] ?? 2)));
    $pi = !empty($_POST['pantry']) ? load_pantry_index($user['id']) : null;
    $picks = [];
    if ($act === 'add_recipe' && isset($all[(int)($_POST['recipe_id'] ?? 0)])) $picks[] = [$all[(int)$_POST['recipe_id']], $pp];
    // A recipe cooked twice in a plan must be bought twice.
    if ($act === 'add_plan') { $picks = []; foreach (array_map('intval', explode(',', $_POST['pl'] ?? '')) as $rid) if (isset($all[$rid])) $picks[] = [$all[$rid], $pp]; }
    $n = add_to_grocery($user['id'], collect_needs($picks, $pi));
    $back = (string)($_POST['back'] ?? '/planner.php');
    if (!str_starts_with($back, '/planner.php')) $back = '/planner.php';
    $back = preg_replace('/([?&])added=\d+&?/', '$1', $back);
    redirect(rtrim($back, '?&') . (str_contains($back, '?') ? '&' : '?') . 'added=' . $n);
}
$added = isset($_GET['added']) ? (int)$_GET['added'] : null;
$backUrl = purl($base);

// ---------- Which recipes fit? ----------
$results = [];
if (!$error) {
    foreach ($all as $r) {
        $tags = pg_list($r['dietary']);
        if ($veg && !in_array('vegetarian', $tags)) continue;
        if ($nopork && !in_array('no_pork', $tags)) continue;
        if ($maxTime && $r['cook_time_min'] > $maxTime) continue;
        if ($useGear && array_diff(pg_list($r['equipment']), $myGear)) continue;
        $c = recipe_cost($r, $people, $pantryIdx);
        if ($c['cost'] > $mealBudget) continue;
        $r['c'] = $c; $r['tags'] = $tags; $results[] = $r;
    }
    usort($results, fn($a, $b) => $a['c']['cost'] <=> $b['c']['cost']);
}

// ---------- Meal plan ----------
$plan = []; $planTotal = 0.0; $planSaved = 0.0; $planAllowance = $mealBudget * 3 * $days; $planIds = [];
if ($mode === 'plan' && $results) {
    $byId = array_column($results, null, 'id');
    $want = array_filter(array_map('intval', explode(',', $_GET['pl'] ?? '')), fn($x) => $x > 0);
    $valid = count($want) === $days * 3 && !array_diff($want, array_keys($byId));
    $planIds = $valid ? array_values($want) : build_plan($results, $days, $seed);
    $order = array_column($results, 'id');
    foreach ($planIds as $k => $rid) {
        $r = $byId[$rid];
        $next = null;
        if (count($order) > 1) { $pos = array_search($rid, $order, true); $next = $order[($pos + 1) % count($order)]; }
        $swapIds = $planIds; if ($next) $swapIds[$k] = $next;
        $plan[intdiv($k, 3)][] = ['slot' => MEAL_SLOTS[$k % 3], 'r' => $r, 'swap' => $next ? purl($base, ['pl' => implode(',', $swapIds)]) . '#d' . (intdiv($k, 3) + 1) : null];
        $planTotal += $r['c']['cost']; $planSaved += $r['c']['saved'];
    }
}

page_head('Plan', 'planner');
?>
<header class="page-head">
  <h1>Plan</h1>
  <p class="hint">Meals that fit your peso budget, one recipe or a whole 1, 3 or 7-day plan.</p>
</header>

<form method="get" class="card planner" data-planner data-min="<?= MIN_MEAL_BUDGET ?>">
  <input type="hidden" name="search" value="1">
  <input type="hidden" name="s" value="<?= $seed ?>">
  <div class="seg modeswitch" role="radiogroup" aria-label="What to plan">
    <label><input type="radio" name="mode" value="recipes" <?= $mode === 'recipes' ? 'checked' : '' ?>><span>Browse recipes</span></label>
    <label><input type="radio" name="mode" value="plan" <?= $mode === 'plan' ? 'checked' : '' ?>><span>Meal plan</span></label>
  </div>

  <div class="seg" role="radiogroup" aria-label="Budget period">
    <?php foreach (['meal' => 'Per meal', 'day' => 'Per day', 'week' => 'Per week'] as $k => $t): ?>
      <label><input type="radio" name="period" value="<?= $k ?>" <?= $period === $k ? 'checked' : '' ?>><span><?= $t ?></span></label>
    <?php endforeach; ?>
  </div>
  <label class="peso-input">₱ <input type="number" name="amount" min="50" step="10" inputmode="numeric" value="<?= h((string)round($amount)) ?>" aria-label="Budget"></label>
  <p class="hint" data-permeal aria-live="polite">That is <?= peso($mealBudget) ?> per meal for everyone eating.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>

  <div class="row">
    <div class="stepper" data-stepper><span>Good for</span>
      <button type="button" data-d="-1" aria-label="Fewer people">−</button>
      <input type="number" name="people" min="1" max="12" value="<?= $people ?>" aria-label="People sharing the meal">
      <button type="button" data-d="1" aria-label="More people">+</button></div>
    <div class="seg plan-only" role="radiogroup" aria-label="Plan length">
      <?php foreach ([1 => '1 day', 3 => '3 days', 7 => '7 days'] as $d => $t): ?>
        <label><input type="radio" name="days" value="<?= $d ?>" <?= $days === $d ? 'checked' : '' ?>><span><?= $t ?></span></label>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="chips">
    <?php if ($pidx['count']): ?><label class="chip"><input type="checkbox" name="pantry" <?= $usePantry ? 'checked' : '' ?>>Use what I have (<?= $pidx['count'] ?>)</label><?php endif; ?>
    <label class="chip"><input type="checkbox" name="veg" <?= $veg ? 'checked' : '' ?>>Vegetarian</label>
    <label class="chip"><input type="checkbox" name="nopork" <?= $nopork ? 'checked' : '' ?>>No pork</label>
    <?php if ($myGear): ?><label class="chip"><input type="checkbox" name="gear" <?= $useGear ? 'checked' : '' ?>>Fits my kitchen</label><?php endif; ?>
    <label class="chip sel">Cook time
      <select name="time"><?php foreach ([0 => 'Any', 15 => 'Up to 15 min', 30 => 'Up to 30 min', 60 => 'Up to 1 hour'] as $v => $t): ?>
        <option value="<?= $v ?>" <?= $maxTime === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
  </div>
  <?php if (!$pidx['count']): ?><p class="hint">Tip: <a href="/pantry.php">add what you already have</a> and PesoPlate will take it off the price.</p><?php endif; ?>
  <button class="btn full"><span class="recipes-only">Show recipes</span><span class="plan-only">Build my plan</span></button>
</form>

<?php if ($added !== null): ?>
  <p class="alert ok" role="status"><?= $added ? "Added $added item" . ($added === 1 ? '' : 's') . ' to your grocery list.' : 'Nothing to add: you already have everything.' ?> <a href="/grocery.php">View grocery list</a></p>
<?php endif; ?>

<?php if (!$error && $mode === 'recipes'): ?>
<h2 class="count"><?= count($results) ?> recipe<?= count($results) === 1 ? '' : 's' ?> within <?= peso($mealBudget) ?></h2>
<p class="hint">Costs include rice at about <?= peso(RICE_PER_PERSON) ?> per person and cover everyone you chose.<?= $usePantry ? ' Items from your pantry are taken off the price.' : '' ?></p>
<div class="grid">
<?php foreach ($results as $r): $c = $r['c']; ?>
  <article class="rcard">
    <a class="rlink" href="/recipe.php?id=<?= $r['id'] ?>&people=<?= $people ?>">
      <b><?= h($r['title']) ?></b>
      <span class="price"><?= peso($c['cost']) ?><small> for <?= $people ?> (<?= peso($c['cost'] / $people) ?> each)</small></span>
      <span><?= h($r['summary']) ?></span>
      <small><?= (int)$r['cook_time_min'] ?> min · Good for <?= $people ?> · <?= peso($mealBudget - $c['cost']) ?> to spare</small>
    </a>
    <?php if ($c['saved'] > 0): ?><em class="pill ok">Pantry saves <?= peso($c['saved']) ?></em><?php endif; ?>
    <form method="post" class="r-foot">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="add_recipe">
      <input type="hidden" name="recipe_id" value="<?= $r['id'] ?>">
      <input type="hidden" name="people" value="<?= $people ?>">
      <input type="hidden" name="pantry" value="<?= $usePantry ? 1 : 0 ?>">
      <input type="hidden" name="back" value="<?= h($backUrl) ?>">
      <button class="btn ghost small"><?= icon('grocery', 16) ?> Add to grocery<?= ($nb = count(collect_needs([[$r, $people]], $pantryIdx))) ? ' (' . $nb . ')' : '' ?></button>
    </form>
  </article>
<?php endforeach; ?>
</div>
<?php if (!$results): ?><p class="empty">Nothing fits yet. Try raising the budget, cooking for fewer people, or loosening a filter.</p><?php endif; ?>
<?php endif; ?>

<?php if (!$error && $mode === 'plan'): ?>
  <?php if (!$results): ?>
    <p class="empty">No recipe fits <?= peso($mealBudget) ?> per meal yet, so there is nothing to plan. Try raising the budget, cooking for fewer people, or loosening a filter.</p>
  <?php else: $left = $planAllowance - $planTotal; ?>
  <section class="plan-sum" aria-label="Plan totals">
    <div><span><?= $days ?>-day plan</span><b><?= peso($planTotal) ?></b></div>
    <div><span>Your budget</span><b><?= peso($planAllowance) ?></b></div>
    <div><span><?= $left >= 0 ? 'Left over' : 'Over by' ?></span><b class="<?= $left < 0 ? 'neg' : '' ?>"><?= peso(abs($left)) ?></b></div>
    <?php if ($planSaved > 0): ?><div><span>Pantry saves</span><b><?= peso($planSaved) ?></b></div><?php endif; ?>
  </section>
  <p class="hint">Cooking for <?= $people ?>, <?= count($planIds) ?> meals, with rice. Swap any meal you don't fancy.</p>

  <div class="plan-actions">
    <a class="btn ghost small" href="<?= h(purl($base, ['s' => mt_rand(2, 99999), 'pl' => ''])) ?>">Shuffle plan</a>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="add_plan">
      <input type="hidden" name="pl" value="<?= h(implode(',', $planIds)) ?>">
      <input type="hidden" name="people" value="<?= $people ?>">
      <input type="hidden" name="pantry" value="<?= $usePantry ? 1 : 0 ?>">
      <input type="hidden" name="back" value="<?= h(purl($base, ['pl' => implode(',', $planIds)])) ?>">
      <button class="btn small"><?= icon('grocery', 16) ?> Add plan to grocery list</button>
    </form>
  </div>

  <div class="plan-days">
  <?php foreach ($plan as $di => $slots): $dayCost = array_sum(array_map(fn($s) => $s['r']['c']['cost'], $slots)); ?>
    <section class="card day" id="d<?= $di + 1 ?>">
      <div class="day-head"><h2>Day <?= $di + 1 ?></h2><b><?= peso($dayCost) ?></b></div>
      <?php foreach ($slots as $s): $r = $s['r']; ?>
        <div class="slot">
          <span class="slot-name"><?= $s['slot'] ?></span>
          <a class="slot-main" href="/recipe.php?id=<?= $r['id'] ?>&people=<?= $people ?>"><b><?= h($r['title']) ?></b><small><?= (int)$r['cook_time_min'] ?> min</small></a>
          <span class="slot-cost"><?= peso($r['c']['cost']) ?></span>
          <?php if ($s['swap']): ?><a class="swap" href="<?= h($s['swap']) ?>" aria-label="Swap <?= h($s['slot']) ?> on day <?= $di + 1 ?>"><?= icon('swap', 16) ?> Swap</a><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>
<?php page_foot(); ?>
