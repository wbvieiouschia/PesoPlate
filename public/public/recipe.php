<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$r = load_recipe((int)($_GET['id'] ?? 0));
if (!$r) { http_response_code(404); page_head('Not found'); echo '<p>That recipe does not exist. <a href="/planner.php">Back to the planner</a></p>'; page_foot(); exit; }
$people = max(1, min(12, (int)($_GET['people'] ?? $r['base_servings'])));
$f = $people / $r['base_servings'];
$allergens = pg_list($r['allergens']);
page_head($r['title']);
?>
<p><a href="/planner.php?search=1&people=<?= $people ?>">Back to recipes</a></p>
<article data-recipe data-base="<?= (int)$r['base_servings'] ?>" data-rice="<?= RICE_PER_PERSON ?>">
  <h1><?= h($r['title']) ?></h1>
  <p class="hint"><?= h($r['summary']) ?> About <?= (int)$r['cook_time_min'] ?> minutes.</p>
  <div class="stepper" data-stepper><span>Good for</span>
    <button type="button" data-d="-1" aria-label="Fewer people">−</button>
    <input type="number" min="1" max="12" value="<?= $people ?>" aria-label="People sharing the meal">
    <button type="button" data-d="1" aria-label="More people">+</button></div>
  <div class="receipt big">
    <div><span>Ingredients</span><b data-total><?= peso($r['total'] * $f) ?></b></div>
    <div><span>With rice</span><b data-withrice><?= peso($r['total'] * $f + RICE_PER_PERSON * $people) ?></b></div>
    <div><span>Per person</span><b data-each><?= peso(($r['total'] * $f + RICE_PER_PERSON * $people) / $people) ?></b></div>
  </div>
  <?php if ($allergens): ?><p class="alert">Contains: <?= h(implode(', ', $allergens)) ?>. Check this against your allergies before cooking.</p><?php endif; ?>
  <h2>Ingredients</h2>
  <ul class="ings">
  <?php foreach ($r['ingredients'] as $i): ?>
    <li data-qty="<?= (float)$i['quantity'] ?>" data-unit="<?= h($i['unit']) ?>" data-name="<?= h($i['name']) ?>" data-cost="<?= (float)$i['est_cost'] ?>">
      <span class="t"><?= h(ing_line($i, $f)) ?></span><span class="c"><?= $i['est_cost'] > 0 ? peso($i['est_cost'] * $f) : '' ?></span></li>
  <?php endforeach; ?>
  </ul>
  <h2>How to cook it</h2>
  <ol class="steps"><?php foreach ($r['steps'] as $s): ?><li><?= h($s) ?></li><?php endforeach; ?></ol>
  <aside class="credit">
    <p>Recipe source: <a href="<?= h($r['source_url']) ?>" target="_blank" rel="noopener"><?= h($r['source_name']) ?></a>. Ingredients, amounts and cost estimates are adapted from the original; the cooking steps are rewritten by PesoPlate. Read the original for more tips.</p>
    <p>Costs are the source's 2024 estimates and may differ at your market. Servings and cook time are PesoPlate estimates.</p>
  </aside>
</article>
<?php page_foot(); ?>
