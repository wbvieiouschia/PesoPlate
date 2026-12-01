<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_once __DIR__ . '/../src/uploads.php';
require_login();
$r = load_recipe((int)($_GET['id'] ?? 0), current_user()['id']);
if (!$r) { http_response_code(404); page_head('Not found'); echo '<p>That recipe does not exist. <a href="/planner.php">Back to the planner</a></p>'; page_foot(); exit; }
// Developers can add, replace or remove the photo of a premade recipe.
$dev = is_developer(); $photoErr = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$dev) { http_response_code(403); exit('Only developer accounts can change recipe photos.'); }
    $back = '/recipe.php?' . http_build_query(array_merge($_GET, ['id' => $r['id']]));
    if (($_POST['action'] ?? '') === 'remove_photo') {
        db()->prepare('UPDATE recipes SET image_url = NULL WHERE id = ?')->execute([$r['id']]);
        redirect($back . '&photo=removed');
    }
    [$url, $err] = save_post_photo($_FILES['photo'] ?? null, 'recipes');
    if ($err) $photoErr = $err;
    elseif (!$url) $photoErr = 'Choose a photo first.';
    else { db()->prepare('UPDATE recipes SET image_url = ? WHERE id = ?')->execute([$url, $r['id']]); redirect($back . '&photo=saved'); }
}
$img = recipe_img($r);
$people = max(1, min(12, (int)($_GET['people'] ?? $r['base_servings'])));
$f = $people / $r['base_servings'];
$budget = (isset($_GET['budget']) && $_GET['budget'] !== '') ? max(0.0, (float)$_GET['budget']) : null;   // pesos for the whole meal
$pantry = !empty($_GET['pantry']);
$c = recipe_cost($r, $people, $pantry ? load_pantry_index(current_user()['id']) : null, $budget);
$riceCost = RICE_PER_PERSON * $people * $c['rice_scale'];
$allergens = pg_list($r['allergens']);
page_head($r['title']);
?>
<p><a href="/planner.php?search=1&people=<?= $people ?>">Back to recipes</a></p>
<article data-recipe>
  <h1><?= h($r['title']) ?></h1>
  <?php if (!empty($_GET['new'])): ?><p class="alert ok" role="status">Recipe saved. It now shows up in the Planner<?= $r['is_shared'] ?? false ? ' and was shared to the Community Feed' : '' ?>.</p><?php endif; ?>
  <p class="hint"><?= h((string)$r['summary']) ?><?= $r['cook_time_min'] !== null ? ' About ' . (int)$r['cook_time_min'] . ' minutes.' : '' ?></p>
  <?php if ($img): ?><img class="rc-photo" src="<?= h($img) ?>" alt="<?= h($r['title']) ?>" loading="lazy"><?php endif; ?>
  <?php if ($dev): ?>
  <section class="rc-dev" id="photo">
    <b>Developer: recipe photo</b>
    <?php if (($_GET['photo'] ?? '') === 'saved'): ?><p class="alert ok" role="status">Photo saved.</p><?php endif; ?>
    <?php if (($_GET['photo'] ?? '') === 'removed'): ?><p class="alert ok" role="status">Photo removed.</p><?php endif; ?>
    <?php if ($photoErr): ?><p class="alert" role="alert"><?= h($photoErr) ?></p><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required aria-label="Recipe photo (JPG, PNG or WebP, up to 5 MB)">
      <button class="btn small"><?= $img ? 'Replace photo' : 'Upload photo' ?></button>
    </form>
    <?php if ($img): ?>
    <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="remove_photo"><button class="btn ghost small">Remove photo</button></form>
    <?php endif; ?>
    <small>JPG, PNG or WebP, up to 5 MB. Landscape photos look best.</small>
  </section>
  <?php endif; ?>
  <form method="get" class="rc-form" data-recipe-form>
    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <?php if ($pantry): ?><input type="hidden" name="pantry" value="1"><?php endif; ?>
    <div class="stepper" data-stepper><span>Good for</span>
      <button type="button" data-d="-1" aria-label="Fewer people">−</button>
      <input type="number" name="people" min="1" max="12" value="<?= $people ?>" aria-label="People sharing the meal">
      <button type="button" data-d="1" aria-label="More people">+</button></div>
    <label class="rc-budget"><span>Meal budget</span>
      <b>₱</b><input type="number" name="budget" min="0" step="5" inputmode="numeric" placeholder="No limit" value="<?= $budget !== null ? h((string)round($budget)) : '' ?>" aria-label="Budget for this meal in pesos"></label>
  </form>
  <div class="receipt big">
    <div><span>Ingredients</span><b><?= peso($c['raw'] - $riceCost) ?></b></div>
    <div><span>With rice</span><b><?= peso($c['raw']) ?></b></div>
    <div><span>Per person</span><b><?= peso($c['raw'] / $people) ?></b></div>
  </div>
  <?php if ($budget !== null): ?>
    <?php if ($c['trimmed'] && $c['fits']): ?>
      <p class="rc-note"><b>Scaled to fit <?= peso($budget) ?>.</b> The full recipe for <?= $people ?> costs about <?= peso($c['orig']) ?>, so PesoPlate cut <?= h(cuts_text($c['cuts'])) ?>. Seasoning stays as close to full as it can so the dish still tastes right.</p>
    <?php elseif (!$c['fits']): ?>
      <p class="alert" role="alert">Even with everything cut down as far as makes sense, this meal for <?= $people ?> costs about <?= peso($c['cost']) ?>. Try a higher budget, fewer people, or a cheaper recipe.</p>
    <?php else: ?>
      <p class="rc-note">Fits your <?= peso($budget) ?> budget at full size. No changes needed.</p>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($allergens): ?><p class="alert">Contains: <?= h(implode(', ', $allergens)) ?>. Check this against your allergies before cooking.</p><?php endif; ?>
  <h2>Ingredients</h2>
  <ul class="ings">
  <?php foreach (array_values($r['ingredients']) as $k => $i): $sc = $c['scales'][$k]; ?>
    <li>
      <span class="t"><?= h(ing_line($i, $f, $sc)) ?><?php if ($sc < 0.999 && $i['quantity'] > 0): ?> <small class="trim">−<?= (int)round((1 - $sc) * 100) ?>%</small><?php endif; ?></span><span class="c"><?= $i['est_cost'] > 0 ? peso($i['est_cost'] * $f * $sc) : '' ?></span></li>
  <?php endforeach; ?>
  </ul>
  <h2>How to cook it</h2>
  <ol class="steps"><?php foreach ($r['steps'] as $s): ?><li><?= h($s) ?></li><?php endforeach; ?></ol>
  <?php if (!empty($r['owner_id'])): ?>
  <aside class="credit"><p>This recipe was written by a PesoPlate cook. Costs use the middle of the SRP range for each ingredient and may differ at your market.</p></aside>
  <?php else: ?>
  <aside class="credit">
    <p>Recipe source: <a href="<?= h($r['source_url']) ?>" target="_blank" rel="noopener"><?= h($r['source_name']) ?></a>. Ingredients, amounts and cost estimates are adapted from the original; the cooking steps are rewritten by PesoPlate. Read the original for more tips.</p>
    <p>Costs are the source's 2024 estimates and may differ at your market. Servings and cook time are PesoPlate estimates.</p>
  </aside>
  <?php endif; ?>
</article>
<?php page_foot(); ?>
