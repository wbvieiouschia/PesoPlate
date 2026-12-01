<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_once __DIR__ . '/../src/uploads.php';
require_once __DIR__ . '/../src/feed_view.php';
require_login();
$user = current_user();
$me = $user['id'];
$p = get_profile($me);
if (!$p || !$p['situation']) redirect('/onboarding.php');

// Stock meal pictures people can pick instead of uploading a photo (files live in assets/presets/).
const PHOTO_PRESETS = [
    'adobong-kangkong'  => ['Adobong Kangkong + Tokwa', 'Rice Cooker Adobong Kangkong and Crispy Tokwa'],
    'ginisang-monggo'   => ['Ginisang Monggo & Malunggay', 'Ginisang Monggo & Malunggay'],
    'tortang-talong'    => ['Tortang Talong', 'Tortang Talong with Rice'],
    'sardines-sinangag' => ['Sardines Sinangag', 'Sardines Sinangag'],
    'ginisang-togue'    => ['Ginisang Togue', 'Ginisang Togue with Carrot'],
    'paksiw-isda'       => ['Paksiw na Isda', 'Paksiw na Isda'],
];
const RECIPE_GEAR  = ['rice_cooker' => 'Rice Cooker', 'stove' => 'Stove', 'oven' => 'Oven', 'microwave' => 'Microwave'];
const RECIPE_DIETS = ['' => 'None', 'halal' => 'Halal', 'vegetarian' => 'Vegetarian', 'no_pork' => 'No pork', 'no_seafood' => 'No seafood'];

$myName = trim((string)($p['display_name'] ?? '')) ?: (trim((string)($p['username'] ?? '')) ?: 'You');
$myGear = pg_list($p['equipment'] ?? '');

// Which tab is open: ?tab=recipe, or whichever form was just submitted.
$tab = (($_POST['type'] ?? $_GET['tab'] ?? '') === 'recipe') ? 'recipe' : 'post';
$errors = ['post' => null, 'recipe' => null];

// Posting from a cooked meal (Recipes tab): prefill the form and remember which meal it was.
$cookedId = (int)($_POST['cooked_id'] ?? $_GET['cooked'] ?? 0);
$pre = [];
if ($cookedId) {
    $c = db()->prepare('SELECT * FROM cooked_recipes WHERE id=? AND user_id=?');
    $c->execute([$cookedId, $me]);
    if ($c = $c->fetch()) {
        $pre = [
            'title' => $c['title'], 'caption' => $c['notes'] ?? '', 'cost_total' => $c['actual_cost'] ?? '0',
            'servings' => $c['servings'], 'source_name' => $c['source_name'] ?? '', 'source_url' => $c['source_url'] ?? '',
        ];
    } else { $cookedId = 0; }
}

$catalog = [];
$catalogError = false;
try { $catalog = recipe_picker_catalog(); } catch (Throwable $e) { error_log('recipe catalog failed: ' . $e->getMessage()); $catalogError = true; }
$catalogById = array_column($catalog, null, 'id');

$peso = fn(float $n) => '₱' . (floor($n) == $n ? number_format($n) : number_format($n, 2));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // ---------- Create Post ----------
    if ($tab === 'post') {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            $errors['post'] = 'Give your post a headline.';
        } else {
            try {
                [$photo, $err] = save_post_photo($_FILES['photo'] ?? null);
                if ($err) {
                    $errors['post'] = $err;
                } else {
                    if (!$photo && isset(PHOTO_PRESETS[$_POST['preset'] ?? ''])) $photo = '/assets/presets/' . $_POST['preset'] . '.svg';
                    $forum = in_array($_POST['forum'] ?? '', FORUMS, true) ? $_POST['forum'] : 'General';
                    $src = trim($_POST['source_url'] ?? '');
                    $s = db()->prepare('INSERT INTO community_posts (user_id, title, forum, caption, cost_total, servings, photo_url, swap_callout, source_name, source_url) VALUES (?,?,?,?,?,?,?,?,?,?)');
                    $s->execute([
                        $me, mb_substr($title, 0, 120), $forum, mb_substr(trim($_POST['caption'] ?? ''), 0, 2000),
                        max(0, min(100000, (float)($_POST['cost_total'] ?? 0))), max(1, min(100, (int)($_POST['servings'] ?? 2))),
                        $photo, mb_substr(trim($_POST['swap_callout'] ?? ''), 0, 200) ?: null,
                        mb_substr(trim($_POST['source_name'] ?? ''), 0, 100) ?: null,
                        preg_match('#^https?://#i', $src) ? mb_substr($src, 0, 500) : null,
                    ]);
                    if ($cookedId) {
                        db()->prepare('UPDATE cooked_recipes SET posted = true WHERE id=? AND user_id=?')->execute([$cookedId, $me]);
                    }
                    redirect('/feed.php');
                }
            } catch (Throwable $e) {
                error_log('new post failed: ' . $e->getMessage());
                $errors['post'] = 'Something went wrong. If this keeps happening, make sure database/008_feed.sql has been run.';
            }
        }
    }

    // ---------- Create Recipe ----------
    if ($tab === 'recipe') {
        $rTitle = mb_substr(trim($_POST['r_title'] ?? ''), 0, 120);
        $rServ  = max(1, min(100, (int)($_POST['r_servings'] ?? 2)));
        $gear   = array_key_exists($_POST['r_equipment'] ?? '', RECIPE_GEAR) ? $_POST['r_equipment'] : 'stove';
        $diet   = ($_POST['r_diet'] ?? '') !== '' && array_key_exists($_POST['r_diet'], RECIPE_DIETS) ? $_POST['r_diet'] : null;
        $share  = !empty($_POST['r_share']);

        // Same ingredient picked twice: add the amounts together (one row per ingredient).
        $lines = [];
        foreach ((array)($_POST['ing'] ?? []) as $k => $id) {
            $id = (int)$id; $qty = (float)(((array)($_POST['qty'] ?? []))[$k] ?? 0);
            if (!isset($catalogById[$id]) || $qty <= 0) continue;
            $lines[$id] = ($lines[$id] ?? 0) + min(1000, $qty);
        }
        // One step per line; "1." / "2)" numbering is dropped because the recipe page numbers them itself.
        $steps = [];
        foreach (preg_split('/\R/', (string)($_POST['r_steps'] ?? '')) as $ln) {
            $ln = trim(preg_replace('/^\s*(?:\d+\s*[.)]|[-*•])\s*/u', '', $ln));
            if ($ln !== '') $steps[] = mb_substr($ln, 0, 500);
        }
        $steps = array_slice($steps, 0, 30);

        if ($rTitle === '') $errors['recipe'] = 'Give your recipe a name.';
        elseif (!$lines) $errors['recipe'] = 'Add at least one ingredient with an amount.';
        elseif (!$steps) $errors['recipe'] = 'Write at least one cooking step.';
        else {
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $s = $pdo->prepare('INSERT INTO recipes (title, source_name, source_url, base_servings, equipment, dietary, allergens, steps, owner_id, is_shared)
                                    VALUES (?,?,?,?,?,?,?,?,?,?) RETURNING id');
                $s->bindValue(1, $rTitle);
                $s->bindValue(2, null, PDO::PARAM_NULL);
                $s->bindValue(3, null, PDO::PARAM_NULL);
                $s->bindValue(4, $rServ, PDO::PARAM_INT);
                $s->bindValue(5, pg_array([$gear]));
                $s->bindValue(6, pg_array($diet ? [$diet] : []));
                $s->bindValue(7, '{}');
                $s->bindValue(8, json_encode($steps, JSON_UNESCAPED_UNICODE));
                $s->bindValue(9, $me);
                $s->bindValue(10, $share, PDO::PARAM_BOOL);
                $s->execute();
                $rid = (int)$s->fetchColumn();

                $ins = $pdo->prepare('INSERT INTO recipe_ingredients (recipe_id, ingredient_id, quantity, unit, est_cost) VALUES (?,?,?,?,?)');
                $total = 0.0; $names = [];
                foreach ($lines as $id => $qty) {
                    $ing = $catalogById[$id]; $cost = round($ing['price'] * $qty, 2); $total += $cost;
                    $names[] = $ing['name'];
                    $ins->execute([$rid, $id, $qty, $ing['unit'], $cost]);
                }

                if ($share) {
                    $caption = "Ingredients: " . implode(', ', $names) . "\n\n" . implode("\n", array_map(fn($t, $i) => ($i + 1) . '. ' . $t, $steps, array_keys($steps)));
                    $pdo->prepare('INSERT INTO community_posts (user_id, title, forum, caption, cost_total, servings) VALUES (?,?,?,?,?,?)')
                        ->execute([$me, $rTitle, 'General', mb_substr($caption, 0, 2000), round($total, 2), $rServ]);
                }
                $pdo->commit();
                redirect('/recipe.php?' . http_build_query(['id' => $rid, 'people' => min(12, $rServ), 'new' => 1]));
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                error_log('new recipe failed: ' . $e->getMessage());
                $errors['recipe'] = 'Something went wrong. If this keeps happening, make sure database/009_user_recipes.sql has been run.';
            }
        }
    }
}

// Keep what the person typed if a form comes back with an error.
$v = fn(string $k, string $d = '') => h((string)($_POST[$k] ?? $pre[$k] ?? $d));
$chosenPreset = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST['preset'] ?? '') : (array_key_first(PHOTO_PRESETS));
if (!isset(PHOTO_PRESETS[$chosenPreset])) $chosenPreset = '';

// Ingredient rows to draw: what was submitted, or two empty rows.
$rows = [];
foreach ((array)($_POST['ing'] ?? []) as $k => $id) $rows[] = [(int)$id, (string)(((array)($_POST['qty'] ?? []))[$k] ?? '1')];
if (!$rows) $rows = [[0, '1'], [0, '1']];

$optFor = function (int $sel) use ($catalog, $peso): string {
    $o = '<option value=""' . ($sel ? '' : ' selected') . '>Choose an ingredient…</option>';
    foreach ($catalog as $c) {
        $label = $c['name'] . ($c['unit'] !== '' ? ' (' . $c['unit'] . ')' : '') . ' (' . $peso($c['price']) . ')';
        $o .= '<option value="' . $c['id'] . '" data-price="' . $c['price'] . '"' . ($c['id'] === $sel ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $o;
};
$defaultGear = $_POST['r_equipment'] ?? (array_key_exists($myGear[0] ?? '', RECIPE_GEAR) ? $myGear[0] : 'stove');
$closeHref = $cookedId ? '/cooked.php' : '/feed.php';

page_head('Create', 'app np-page');
?>
<div class="np" data-np>
  <h1 class="np-h1">Create a post or recipe</h1>
  <div class="np-card">
    <div class="np-top">
      <div class="np-tabs" role="tablist" aria-label="What do you want to create?">
        <a href="?tab=post<?= $cookedId ? '&cooked=' . $cookedId : '' ?>" role="tab" data-tab="post" class="np-tab np-tab-post" aria-selected="<?= $tab === 'post' ? 'true' : 'false' ?>"><?= icon('camera', 18) ?> Create Post</a>
        <a href="?tab=recipe" role="tab" data-tab="recipe" class="np-tab np-tab-recipe" aria-selected="<?= $tab === 'recipe' ? 'true' : 'false' ?>"><?= icon('utensils', 18) ?> Create Recipe</a>
      </div>
      <a class="np-close" href="<?= $closeHref ?>" aria-label="Close"><?= icon('x', 18) ?></a>
    </div>

    <!-- ===== Create Post ===== -->
    <form method="post" enctype="multipart/form-data" class="np-panel np-post" data-panel="post" <?= $tab === 'post' ? '' : 'hidden' ?>>
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="type" value="post">
      <input type="hidden" name="preset" value="<?= h($chosenPreset) ?>" data-preset-input>
      <?php if ($cookedId): ?><input type="hidden" name="cooked_id" value="<?= $cookedId ?>"><?php endif; ?>
      <?php if ($errors['post']): ?><p class="alert" role="alert"><?= h($errors['post']) ?></p><?php endif; ?>

      <label class="np-f">Post Headline
        <input type="text" name="title" maxlength="120" required placeholder="e.g., ₱54 Rice Cooker Adobong Kangkong &amp; Tokwa!" value="<?= $v('title') ?>">
      </label>
      <label class="np-f">Caption / Cooking Story
        <textarea name="caption" rows="3" maxlength="2000" placeholder="What did you make, how much did you save, or where did you buy ingredients?"><?= $v('caption') ?></textarea>
      </label>

      <div class="np-photo">
        <div class="np-photo-head">
          <b><?= icon('image', 20) ?> Attach Meal Photo</b>
          <button type="button" class="np-upload" data-upload>Upload Photo</button>
          <input type="file" name="photo" id="np-photo" accept="image/jpeg,image/png,image/webp" hidden>
        </div>
        <div class="np-presets" role="group" aria-label="Or pick a picture">
          <?php foreach (PHOTO_PRESETS as $key => [$label, $caption]): ?>
            <button type="button" class="np-preset" data-preset="<?= h($key) ?>" aria-pressed="<?= $chosenPreset === $key ? 'true' : 'false' ?>"><?= icon('camera', 14) ?> <?= h($label) ?></button>
          <?php endforeach; ?>
        </div>
        <div class="np-preview<?= $chosenPreset ? '' : ' empty' ?>" data-preview>
          <img alt="Meal photo preview" data-preview-img <?= $chosenPreset ? 'src="/assets/presets/' . h($chosenPreset) . '.svg"' : 'hidden' ?>>
          <span data-preview-empty <?= $chosenPreset ? 'hidden' : '' ?>>Pick a picture above or upload your own (JPG, PNG or WebP, up to 5 MB)</span>
        </div>
      </div>

      <div class="np-row3">
        <label class="np-f">Total Cost (₱) <input type="number" name="cost_total" min="0" step="0.01" value="<?= $v('cost_total', '0') ?>"></label>
        <label class="np-f">Servings <input type="number" name="servings" min="1" max="100" value="<?= $v('servings', '2') ?>"></label>
        <label class="np-f">Topic
          <select name="forum"><?php foreach (FORUMS as $f): ?><option<?= ($_POST['forum'] ?? '') === $f ? ' selected' : '' ?>><?= h($f) ?></option><?php endforeach; ?></select>
        </label>
      </div>
      <label class="np-f">Ingredient Swap / Savings Note
        <input type="text" name="swap_callout" maxlength="200" placeholder="e.g., Used tokwa instead of pork, saved ₱45!" value="<?= $v('swap_callout') ?>">
      </label>

      <details class="np-credit"<?= ($_POST['source_name'] ?? $pre['source_name'] ?? '') !== '' ? ' open' : '' ?>>
        <summary>Credit the original recipe (optional)</summary>
        <div class="np-row2">
          <label class="np-f">Recipe credit <input type="text" name="source_name" maxlength="100" placeholder="Where is the recipe from?" value="<?= $v('source_name') ?>"></label>
          <label class="np-f">Credit link <input type="url" name="source_url" placeholder="https://" value="<?= $v('source_url') ?>"></label>
        </div>
      </details>

      <button class="np-submit np-submit-post">Post to Feed</button>
    </form>

    <!-- ===== Create Recipe ===== -->
    <form method="post" class="np-panel np-recipe" data-panel="recipe" data-recipe-builder <?= $tab === 'recipe' ? '' : 'hidden' ?>>
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="type" value="recipe">
      <?php if ($errors['recipe']): ?><p class="alert" role="alert"><?= h($errors['recipe']) ?></p><?php endif; ?>
      <?php if ($catalogError): ?><p class="alert" role="alert">The ingredient list could not load. Refresh the page and try again.</p><?php endif; ?>

      <label class="np-f">Recipe Name
        <input type="text" name="r_title" maxlength="120" required placeholder="e.g., Dorm Rice Cooker Ginisang Kalabasa" value="<?= h((string)($_POST['r_title'] ?? '')) ?>">
      </label>
      <div class="np-row3">
        <label class="np-f">Servings <input type="number" name="r_servings" min="1" max="100" value="<?= h((string)($_POST['r_servings'] ?? '2')) ?>" data-servings></label>
        <label class="np-f">Equipment
          <select name="r_equipment"><?php foreach (RECIPE_GEAR as $k => $t): ?><option value="<?= $k ?>"<?= $defaultGear === $k ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select>
        </label>
        <label class="np-f">Diet Tag
          <select name="r_diet"><?php foreach (RECIPE_DIETS as $k => $t): ?><option value="<?= $k ?>"<?= ($_POST['r_diet'] ?? '') === (string)$k ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select>
        </label>
      </div>

      <div class="np-ings">
        <div class="np-ings-head"><b>SRP Ingredients</b><button type="button" class="np-add" data-add-ing>+ Add Ingredient Row</button></div>
        <div data-ing-list>
          <?php foreach ($rows as [$sel, $qty]): ?>
            <div class="np-ing">
              <select name="ing[]" aria-label="Ingredient"><?= $optFor($sel) ?></select>
              <input type="number" name="qty[]" min="0" max="1000" step="any" value="<?= h($qty) ?>" aria-label="Amount">
              <button type="button" class="np-rm" data-rm-ing aria-label="Remove ingredient">×</button>
            </div>
          <?php endforeach; ?>
        </div>
        <template data-ing-template>
          <div class="np-ing">
            <select name="ing[]" aria-label="Ingredient"><?= $optFor(0) ?></select>
            <input type="number" name="qty[]" min="0" max="1000" step="any" value="1" aria-label="Amount">
            <button type="button" class="np-rm" data-rm-ing aria-label="Remove ingredient">×</button>
          </div>
        </template>
        <p class="np-est" data-estimate aria-live="polite"></p>
      </div>

      <label class="np-f">Cooking Steps (one per line)
        <textarea name="r_steps" rows="4" required placeholder="1. Prep all ingredients.&#10;2. Cook in pot or rice cooker until tender.&#10;3. Season and serve hot with rice."><?= h((string)($_POST['r_steps'] ?? '')) ?></textarea>
      </label>

      <label class="np-check"><input type="checkbox" name="r_share" value="1"<?= ($_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['r_share'])) ? ' checked' : '' ?>> Also share this recipe to the Community Feed</label>

      <button class="np-submit np-submit-recipe">Save Recipe &amp; Add to Planner</button>
    </form>
  </div>
</div>
<?php page_foot(); ?>
