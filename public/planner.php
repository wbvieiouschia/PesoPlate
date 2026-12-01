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
$diet = $_GET['diet'] ?? (isset($_GET['veg']) ? 'veg' : (isset($_GET['nopork']) ? 'nopork' : ''));   // old ?veg / ?nopork links still work
if (!in_array($diet, ['', 'veg', 'nopork'], true)) $diet = '';
$veg = $diet === 'veg'; $nopork = $diet === 'nopork';
$seed = (int)($_GET['s'] ?? 1);
$myGear = pg_list($p['equipment']);
$all = load_all_recipes($user['id']);
$gearOpts = [];
foreach ($all as $r0) foreach (pg_list($r0['equipment']) as $g) $gearOpts[$g] = recipe_pretty($g);
asort($gearOpts);
$gearSel = isset($_GET['gear']) ? ($_GET['gear'] === 'on' ? 'mine' : (string)$_GET['gear']) : ((!$searched && $myGear) ? 'mine' : '');
if ($gearSel === 'mine' && !$myGear) $gearSel = '';
if ($gearSel !== '' && $gearSel !== 'mine' && !isset($gearOpts[$gearSel])) $gearSel = '';
$pidx = load_pantry_index($user['id']);
$usePantry = $searched ? isset($_GET['pantry']) : $pidx['count'] > 0;
$pantryIdx = $usePantry ? $pidx : null;
$mealBudget = per_meal($amount, $period);
$adjust = $searched ? isset($_GET['adjust']) : true;      // trim recipes to fit the budget instead of hiding them
$budgetArg = $adjust ? round($mealBudget, 2) : null;
$error = $mealBudget < MIN_MEAL_BUDGET ? 'PesoPlate starts at ' . peso(MIN_MEAL_BUDGET) . ' per meal, which is ' . peso(MIN_MEAL_BUDGET * 3) . ' a day or ' . peso(MIN_MEAL_BUDGET * 21) . ' a week.' : '';

// Settings that every link on this page carries along.
$base = ['search' => 1, 'mode' => $mode, 'period' => $period, 'amount' => (int)round($amount), 'people' => $people, 'days' => $days, 'time' => $maxTime, 's' => $seed];
if ($diet !== '') $base['diet'] = $diet;
if ($gearSel !== '') $base['gear'] = $gearSel;
if ($usePantry) $base['pantry'] = 1;
if ($adjust) $base['adjust'] = 1;
function purl(array $base, array $extra = []): string { return '/planner.php?' . http_build_query(array_merge($base, $extra)); }
// Recipe page link that carries the budget, so the recipe opens already scaled to it.
function rurl(int $id, int $people, ?float $budget, bool $pantry): string {
    return '/recipe.php?' . http_build_query(array_filter(['id' => $id, 'people' => $people, 'budget' => $budget, 'pantry' => $pantry ? 1 : null], fn($v) => $v !== null));
}

// ---------- Add to grocery list / log a cooked meal ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $pp = max(1, min(12, (int)($_POST['people'] ?? 2)));
    $pi = !empty($_POST['pantry']) ? load_pantry_index($user['id']) : null;
    $pb = (isset($_POST['budget']) && $_POST['budget'] !== '') ? max(0.0, (float)$_POST['budget']) : null;   // meal budget to trim to
    $back = (string)($_POST['back'] ?? '/planner.php');
    if (!str_starts_with($back, '/planner.php')) $back = '/planner.php';
    $back = preg_replace('/([?&])(added|made)=\d+&?/', '$1', $back);
    $glue = fn(string $kv) => rtrim($back, '?&') . (str_contains($back, '?') ? '&' : '?') . $kv;

    // "I Made This": log the meal under Recipes, at what it cost out of pocket.
    $rid = (int)($_POST['recipe_id'] ?? 0);
    if ($act === 'made_recipe' && isset($all[$rid])) {
        $r = $all[$rid]; $c = recipe_cost($r, $pp, $pi, $pb);
        db()->prepare('INSERT INTO cooked_recipes (user_id, recipe_id, title, emoji, actual_cost, servings, source_name, source_url, notes) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$user['id'], $rid, $r['title'], recipe_emoji($r['title']), round($c['cost'], 2), $pp, $r['source_name'], $r['source_url'], '']);
        redirect($glue('made=' . $rid));
    }

    $picks = [];
    if ($act === 'add_recipe' && isset($all[$rid])) $picks[] = [$all[$rid], $pp, $pb];
    // A recipe cooked twice in a plan must be bought twice.
    if ($act === 'add_plan') { $picks = []; foreach (array_map('intval', explode(',', $_POST['pl'] ?? '')) as $pid) if (isset($all[$pid])) $picks[] = [$all[$pid], $pp, $pb]; }
    $n = add_to_grocery($user['id'], collect_needs($picks, $pi));
    redirect($glue('added=' . $n));
}
$added = isset($_GET['added']) ? (int)$_GET['added'] : null;
$madeId = isset($_GET['made']) ? (int)$_GET['made'] : 0;
$backUrl = purl($base);

// ---------- Which recipes fit? ----------
$results = [];
if (!$error) {
    foreach ($all as $r) {
        $tags = pg_list($r['dietary']);
        if ($veg && !in_array('vegetarian', $tags)) continue;
        if ($nopork && !in_array('no_pork', $tags)) continue;
        if ($maxTime && $r['cook_time_min'] !== null && $r['cook_time_min'] > $maxTime) continue;
        $req = pg_list($r['equipment']);
        if ($gearSel === 'mine' && array_diff($req, $myGear)) continue;
        if ($gearSel !== '' && $gearSel !== 'mine' && !in_array($gearSel, $req, true)) continue;
        $c = recipe_cost($r, $people, $pantryIdx, $budgetArg);
        if ($c['cost'] > $mealBudget + 0.01) continue;     // too dear even after trimming (or trimming is off)
        $r['c'] = $c; $r['tags'] = $tags; $results[] = $r;
    }
    // Recipes that fit as written come first; trimmed ones follow, the least-trimmed first.
    usort($results, fn($a, $b) => [$a['c']['trimmed'], $a['c']['orig']] <=> [$b['c']['trimmed'], $b['c']['orig']]);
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
$presets = ['meal' => [60, 100, 150, 250], 'day' => [150, 300, 450, 600], 'week' => [1100, 1500, 2500, 3500]][$period];
?>
<form method="get" class="planner pl-form" data-planner data-min="<?= MIN_MEAL_BUDGET ?>">
  <input type="hidden" name="search" value="1">
  <input type="hidden" name="s" value="<?= $seed ?>">

  <section class="card pl-hero">
    <div class="pl-hero-top">
      <div>
        <span class="ck-pill"><?= icon('spark', 15) ?> Budget-first planner</span>
        <h1>Plan meals that fit your peso budget</h1>
      </div>
      <div class="pl-seg pl-mode" role="radiogroup" aria-label="What to plan">
        <label><input type="radio" name="mode" value="recipes" <?= $mode === 'recipes' ? 'checked' : '' ?>><span><?= icon('utensils', 18) ?> Browse Recipes</span></label>
        <label><input type="radio" name="mode" value="plan" <?= $mode === 'plan' ? 'checked' : '' ?>><span><?= icon('plan', 18) ?> 1 / 3 / 7-Day Plan</span></label>
      </div>
    </div>

    <div class="pl-panels">
      <div class="pl-panel">
        <h2>1. Target budget (PHP)</h2>
        <label class="pl-amount"><span>₱</span><input type="number" name="amount" min="50" step="10" inputmode="numeric" value="<?= h((string)round($amount)) ?>" aria-label="Budget"></label>
        <div class="pl-presets">
          <?php foreach ($presets as $pv): ?><button type="button" data-amt="<?= $pv ?>">₱<?= number_format($pv) ?></button><?php endforeach; ?>
        </div>
        <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
      </div>

      <div class="pl-panel">
        <h2>2. Budget period</h2>
        <div class="pl-pills" role="radiogroup" aria-label="Budget period">
          <?php foreach (['meal' => 'Per Meal', 'day' => 'Per Day', 'week' => 'Per Week'] as $k => $t): ?>
            <label><input type="radio" name="period" value="<?= $k ?>" <?= $period === $k ? 'checked' : '' ?>><span><?= $t ?></span></label>
          <?php endforeach; ?>
        </div>
        <p class="hint" data-permeal aria-live="polite">Equiv. to <b><?= peso($mealBudget) ?></b> per meal</p>
      </div>

      <div class="pl-panel">
        <h2>3. Sharing with (“Good for X”)</h2>
        <div class="pl-step" data-stepper>
          <button type="button" data-d="-1" aria-label="Fewer people">−</button>
          <div><b data-people-label>Good for <?= $people ?></b><small data-people-sub><?= $people ?> <?= $people === 1 ? 'person' : 'people' ?> sharing</small></div>
          <button type="button" data-d="1" aria-label="More people">+</button>
          <input type="hidden" name="people" min="1" max="12" value="<?= $people ?>">
        </div>
      </div>
    </div>
  </section>

  <section class="card pl-filters" aria-label="Filters">
    <?php if ($pidx['count']): ?>
      <label class="pl-check"><input type="checkbox" name="pantry" <?= $usePantry ? 'checked' : '' ?>><i><?= icon('check', 14) ?></i> Uses what I already have (<?= $pidx['count'] ?> pantry item<?= $pidx['count'] === 1 ? '' : 's' ?>)</label>
    <?php else: ?>
      <p class="pl-tip">Tip: <a href="/pantry.php">add what you already have</a> and PesoPlate will take it off the price.</p>
    <?php endif; ?>
    <label class="pl-check"><input type="checkbox" name="adjust" <?= $adjust ? 'checked' : '' ?>><i><?= icon('check', 14) ?></i> Shrink recipes to fit my budget</label>
    <div class="pl-pills pl-days plan-only" role="radiogroup" aria-label="Plan length">
      <?php foreach ([1 => '1 day', 3 => '3 days', 7 => '7 days'] as $d => $t): ?>
        <label><input type="radio" name="days" value="<?= $d ?>" <?= $days === $d ? 'checked' : '' ?>><span><?= $t ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="pl-selects">
      <select name="time" aria-label="Cook time"><?php foreach ([0 => 'Any Time', 15 => 'Up to 15 min', 30 => 'Up to 30 min', 60 => 'Up to 1 hour'] as $v => $t): ?>
        <option value="<?= $v ?>" <?= $maxTime === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
      <select name="gear" aria-label="Equipment">
        <option value="">All Equipment</option>
        <?php if ($myGear): ?><option value="mine" <?= $gearSel === 'mine' ? 'selected' : '' ?>>Fits my kitchen</option><?php endif; ?>
        <?php foreach ($gearOpts as $gk => $gl): ?><option value="<?= h($gk) ?>" <?= $gearSel === $gk ? 'selected' : '' ?>><?= h($gl) ?></option><?php endforeach; ?>
      </select>
      <select name="diet" aria-label="Diet">
        <?php foreach (['' => 'All Diets', 'veg' => 'Vegetarian', 'nopork' => 'No Pork'] as $dv => $dl): ?>
          <option value="<?= $dv ?>" <?= $diet === $dv ? 'selected' : '' ?>><?= $dl ?></option><?php endforeach; ?>
      </select>
    </div>
    <button class="btn pl-apply"><span class="recipes-only">Show recipes</span><span class="plan-only">Build my plan</span></button>
  </section>
</form>

<?php if ($added !== null): ?>
  <p class="alert ok" role="status"><?= $added ? "Added $added item" . ($added === 1 ? '' : 's') . ' to your grocery list.' : 'Nothing to add: you already have everything.' ?> <a href="/grocery.php">View grocery list</a></p>
<?php endif; ?>

<?php if ($madeId && isset($all[$madeId])): ?>
  <p class="alert ok" role="status">Logged “<?= h($all[$madeId]['title']) ?>” to your Recipes. <a href="/cooked.php">View Recipes</a></p>
<?php endif; ?>

<?php if (!$error && $mode === 'recipes'): ?>
<p class="pl-count"><b><?= count($results) ?> recipe<?= count($results) === 1 ? '' : 's' ?></b> within <?= peso($mealBudget) ?> per meal · rice (about <?= peso(RICE_PER_PERSON) ?> a person) included<?= $usePantry ? ' · pantry items taken off the price' : '' ?><?php $nt = count(array_filter($results, fn($x) => $x['c']['trimmed'])); if ($nt): ?> · <?= $nt ?> scaled down to fit<?php endif; ?></p>
<div class="pl-grid">
<?php foreach ($results as $r): $c = $r['c'];
    $al = array_map('recipe_pretty', pg_list($r['allergens']));
    $nb = count(collect_needs([[$r, $people, $budgetArg]], $pantryIdx));
    $pf = ['csrf' => csrf_token(), 'recipe_id' => $r['id'], 'people' => $people, 'pantry' => $usePantry ? 1 : 0, 'budget' => $budgetArg ?? '', 'back' => $backUrl];
?>
  <article class="card pl-card">
    <?php $img = recipe_img($r); ?>
    <div class="pl-head g<?= (int)$r['id'] % 6 ?><?= $img ? ' has-img' : '' ?>"<?= $img ? ' style="--img:url(\'' . h($img) . '\')"' : '' ?>>
      <div class="pl-head-top">
        <span class="pl-emoji" aria-hidden="true"><?= recipe_emoji($r['title']) ?></span>
        <div class="pl-badges">
          <span class="pl-for">Good for <?= $people ?></span>
          <span class="pl-within<?= $c['trimmed'] ? ' trimmed' : '' ?>"><?= icon('check', 12) ?> <?= $c['trimmed'] ? 'Scaled to ' . peso($mealBudget) : 'Within ' . peso($mealBudget) . ' budget' ?></span>
        </div>
      </div>
      <h3><?= h($r['title']) ?></h3>
      <p><?= h($r['summary'] ?? '') ?></p>
    </div>
    <div class="pl-body">
      <div class="pl-cost">
        <div><small>Est. out-of-pocket</small><b><?= peso($c['cost']) ?><?php if ($c['trimmed']): ?> <s><?= peso($c['orig']) ?></s><?php elseif ($c['saved'] > 0): ?> <s><?= peso($c['raw']) ?></s><?php endif; ?></b></div>
        <div class="pl-cost-r"><b><?= peso($c['cost'] / $people) ?> / serving</b><?php if ($c['saved'] > 0): ?><span>-<?= peso($c['saved']) ?> from pantry!</span><?php endif; ?></div>
      </div>
      <?php if ($c['trimmed']): ?><p class="pl-trim"><b>Scaled down to fit:</b> <?= h(cuts_text($c['cuts'])) ?></p><?php endif; ?>
      <div class="pl-tags">
        <?php if ($r['cook_time_min'] !== null): ?><span class="pl-tag time"><?= icon('clock', 14) ?> <?= (int)$r['cook_time_min'] ?>m</span><?php endif; ?>
        <?php foreach (pg_list($r['equipment']) as $g): ?><span class="pl-tag"><?= h(recipe_pretty($g)) ?></span><?php endforeach; ?>
        <?php if ($al): ?><span class="pl-tag warn">Allergen: <?= h(implode(', ', $al)) ?></span><?php endif; ?>
      </div>
      <p class="pl-source">Source: <?= h($r['source_name']) ?>
        <?php if (preg_match('#^https?://#i', (string)$r['source_url'])): ?><a href="<?= h($r['source_url']) ?>" target="_blank" rel="noopener">Original <?= icon('external', 13) ?></a><?php endif; ?></p>
      <div class="pl-actions">
        <?php if (is_developer()): ?><a class="pl-btn" href="/recipe.php?id=<?= (int)$r['id'] ?>#photo" title="Add or change the photo">📷</a><?php endif; ?>
        <a class="pl-btn" href="<?= h(rurl((int)$r['id'], $people, $budgetArg, $usePantry)) ?>">SRP &amp; Steps</a>
        <form method="post"><input type="hidden" name="action" value="made_recipe"><?php foreach ($pf as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= h((string)$v) ?>"><?php endforeach; ?>
          <button class="pl-btn made"><?= icon('chef', 16) ?> I Made This</button></form>
        <form method="post"><input type="hidden" name="action" value="add_recipe"><?php foreach ($pf as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= h((string)$v) ?>"><?php endforeach; ?>
          <button class="pl-btn list" aria-label="Add to grocery list<?= $nb ? ' (' . $nb . ' item' . ($nb === 1 ? '' : 's') . ')' : '' ?>" title="Add to grocery list"><?= icon('plus', 15) ?> List</button></form>
      </div>
    </div>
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
      <input type="hidden" name="budget" value="<?= h((string)($budgetArg ?? '')) ?>">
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
          <a class="slot-main" href="<?= h(rurl((int)$r['id'], $people, $budgetArg, $usePantry)) ?>"><b><?= recipe_emoji($r['title']) ?> <?= h($r['title']) ?></b><small><?= $r['cook_time_min'] !== null ? (int)$r['cook_time_min'] . ' min' : 'Your recipe' ?><?php if ($r['c']['trimmed']): ?> · scaled to fit<?php endif; ?></small></a>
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
