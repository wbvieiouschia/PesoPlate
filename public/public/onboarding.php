<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_login();
$user = current_user();
$p = get_profile($user['id']) ?? [];

$situations = ['dorm_student' => ['Dorm student', 'Little kitchen, little money'], 'family' => ['Family', 'Stretching every peso'],
               'solo' => ['Solo or undecided', 'Cooking for one, unsure what to make'], 'other' => ['Something else', 'Tell us the rest below']];
$diets = ['halal' => 'Halal', 'vegetarian' => 'Vegetarian', 'no_pork' => 'No pork', 'no_seafood' => 'No seafood'];
$gear = ['rice_cooker' => 'Rice cooker', 'stove' => 'Stove', 'oven' => 'Oven', 'microwave' => 'Microwave'];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $sit = $_POST['situation'] ?? '';
    $dietary = array_values(array_intersect(array_keys($diets), (array)($_POST['dietary'] ?? [])));
    $equip = array_values(array_intersect(array_keys($gear), (array)($_POST['equipment'] ?? [])));
    $allergies = array_values(array_filter(array_map('trim', explode(',', substr($_POST['allergies'] ?? '', 0, 200)))));
    $budget = ($_POST['weekly_budget'] ?? '') === '' ? null : (float)$_POST['weekly_budget'];
    if (!isset($situations[$sit])) $error = 'Pick the option that fits you best.';
    elseif ($budget !== null && ($budget < 1050 || $budget > 100000)) $error = 'PesoPlate starts at ₱50 per meal, so the weekly budget must be at least ₱1,050.';
    else {
        db()->prepare('INSERT INTO profiles (id, situation, dietary, allergies, equipment, weekly_budget)
            VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT (id) DO UPDATE SET situation = EXCLUDED.situation, dietary = EXCLUDED.dietary,
              allergies = EXCLUDED.allergies, equipment = EXCLUDED.equipment, weekly_budget = EXCLUDED.weekly_budget')
          ->execute([$user['id'], $sit, pg_array($dietary), pg_array($allergies), pg_array($equip), $budget]);
        redirect('/dashboard.php');
    }
}
$has = fn($key, $v) => in_array($v, explode(',', trim(str_replace(['{', '}', '"'], '', $p[$key] ?? ''))), true) ? 'checked' : '';
page_head('Set up', 'onboard');
?>
<div class="onboard">
<form method="post" id="wizard" data-wizard>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <div class="progress" aria-hidden="true"><i></i></div>
  <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>

  <fieldset data-step>
    <legend>What's your situation?</legend>
    <p class="hint">This tunes the first recipes we show you.</p>
    <div class="choices">
    <?php foreach ($situations as $k => [$t, $d]): ?>
      <label class="choice"><input type="radio" name="situation" value="<?= $k ?>" <?= ($p['situation'] ?? '') === $k ? 'checked' : '' ?> required>
        <b><?= h($t) ?></b><span><?= h($d) ?></span></label>
    <?php endforeach; ?>
    </div>
  </fieldset>

  <fieldset data-step>
    <legend>Anything we should plan around?</legend>
    <p class="hint">All optional. Skip what doesn't apply.</p>
    <h2>Diet</h2>
    <div class="chips"><?php foreach ($diets as $k => $t): ?>
      <label class="chip"><input type="checkbox" name="dietary[]" value="<?= $k ?>" <?= $has('dietary', $k) ?>><?= h($t) ?></label><?php endforeach; ?></div>
    <h2>Kitchen</h2>
    <div class="chips"><?php foreach ($gear as $k => $t): ?>
      <label class="chip"><input type="checkbox" name="equipment[]" value="<?= $k ?>" <?= $has('equipment', $k) ?>><?= h($t) ?></label><?php endforeach; ?></div>
    <label>Allergies <input type="text" name="allergies" maxlength="200" placeholder="e.g. peanuts, shrimp" value="<?= h(trim(str_replace(['{', '}', '"'], '', $p['allergies'] ?? ''))) ?>"></label>
  </fieldset>

  <fieldset data-step>
    <legend>What's your usual weekly budget?</legend>
    <p class="hint">For all your food. You can change it any time.</p>
    <label class="peso-input">₱ <input type="number" name="weekly_budget" id="budget" min="1050" max="100000" step="50" inputmode="numeric" value="<?= h($p['weekly_budget'] ?? '') ?>" placeholder="1500"></label>
    <input type="range" id="budget-range" min="1050" max="5000" step="50" aria-label="Weekly budget slider">
    <div class="receipt" aria-live="polite">
      <div><span>Per day</span><b data-out="day">₱0</b></div>
      <div><span>Per meal (3 a day)</span><b data-out="meal">₱0</b></div>
    </div>
  </fieldset>

  <div class="nav">
    <button type="button" class="btn ghost" data-back hidden>Back</button>
    <button type="button" class="btn" data-next>Next</button>
    <button class="btn" data-submit>Save and continue</button>
  </div>
</form>
</div>
<?php page_foot(); ?>
