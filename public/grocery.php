<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$user = current_user();
$p = get_profile($user['id']);
if (!$p || !$p['situation']) redirect('/onboarding.php');
$uid = $user['id'];

function gr_bool($v): bool { return $v === true || $v === 't' || $v === 1 || $v === '1'; }
// Catalog prices show up to 2 decimals without trailing zeros: ₱48, ₱8.5, ₱27.25
function gr_money(float $n): string { return '₱' . rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.'); }
function gr_emoji(string $name, string $cat): string {
    static $by = [
        'rice' => '🍚', 'egg' => '🥚', 'tofu' => '🍱', 'tokwa' => '🍱', 'chicken' => '🍗', 'pork' => '🥩', 'beef' => '🥩',
        'tilapia' => '🐟', 'bangus' => '🐟', 'fish' => '🐟', 'sardine' => '🥫', 'tuna' => '🥫', 'garlic' => '🧄', 'onion' => '🧅',
        'tomato' => '🍅', 'kangkong' => '🥬', 'spinach' => '🥬', 'malunggay' => '🥬', 'carrot' => '🥕', 'eggplant' => '🍆',
        'potato' => '🥔', 'oil' => '🫒', 'soy' => '🍶', 'vinegar' => '🍶', 'salt' => '🧂', 'noodle' => '🍜', 'bread' => '🍞',
        'coffee' => '☕', 'milk' => '🥛', 'banana' => '🍌', 'mung' => '🫘', 'monggo' => '🫘',
    ];
    $n = strtolower($name);
    foreach ($by as $k => $e) if (str_contains($n, $k)) return $e;
    return ['grains' => '🌾', 'protein' => '🍖', 'produce' => '🥬', 'pantry' => '🫙', 'canned' => '🥫', 'condiments' => '🧂'][strtolower($cat)] ?? '🛒';
}
// Local-language search words, so the "bigas, tokwa, itlog" hint actually works.
function gr_aliases(string $name): string {
    static $by = [
        'rice' => 'bigas kanin', 'egg' => 'itlog', 'tofu' => 'tokwa', 'chicken' => 'manok', 'pork' => 'baboy', 'beef' => 'baka',
        'fish' => 'isda', 'sardine' => 'sardinas', 'garlic' => 'bawang', 'onion' => 'sibuyas', 'tomato' => 'kamatis',
        'oil' => 'mantika', 'soy' => 'toyo', 'vinegar' => 'suka', 'salt' => 'asin', 'mung' => 'monggo', 'sugar' => 'asukal',
    ];
    $n = strtolower($name); $out = [];
    foreach ($by as $k => $a) if (str_contains($n, $k)) $out[] = $a;
    return implode(' ', $out);
}
// Every ingredient that has a price, with its newest price row. Shown price = middle of the range.
function gr_catalog(): array {
    $rows = db()->query('SELECT DISTINCT ON (i.id) i.id, i.name, i.unit, i.category, p.srp_min, p.srp_max, p.source, p.updated_at
                         FROM ingredients i JOIN ingredient_prices p ON p.ingredient_id = i.id
                         ORDER BY i.id, p.updated_at DESC, p.id DESC')->fetchAll();
    $order = ['protein', 'produce', 'grains', 'canned', 'pantry', 'condiments'];
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['category'] = (string)($r['category'] ?? '');
        $r['lo'] = (float)$r['srp_min']; $r['hi'] = (float)$r['srp_max'];
        $r['price'] = round(($r['lo'] + $r['hi']) / 2, 2);
    }
    unset($r);
    usort($rows, function ($a, $b) use ($order) {
        $ra = array_search(strtolower($a['category']), $order, true); $rb = array_search(strtolower($b['category']), $order, true);
        $ra = $ra === false ? 99 : $ra; $rb = $rb === false ? 99 : $rb;
        return [$ra, strtolower($a['category']), strtolower($a['name'])] <=> [$rb, strtolower($b['category']), strtolower($b['name'])];
    });
    return $rows;
}

$catalog = gr_catalog();
$byId = [];
foreach ($catalog as $c) $byId[$c['id']] = $c;

// Lists: the newest one is "the" list (the Planner adds to it too), unless ?list=ID asks for another of this person's lists.
$s = db()->prepare('SELECT * FROM grocery_lists WHERE user_id=? ORDER BY created_at DESC, id DESC');
$s->execute([$uid]);
$lists = $s->fetchAll();
$newest = $lists[0] ?? null;
$active = $newest;
$want = (int)($_POST['list_id'] ?? $_GET['list'] ?? 0);
foreach ($lists as $l) if ((int)$l['id'] === $want) $active = $l;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $back = '/grocery.php' . ($active && $newest && (int)$active['id'] !== (int)$newest['id'] ? '?list=' . (int)$active['id'] : '');
    $mine = 'list_id IN (SELECT id FROM grocery_lists WHERE user_id = ?)';

    if ($action === 'create_list') {
        $name = mb_substr(trim($_POST['name'] ?? ''), 0, 60) ?: 'My list';
        $b = ($_POST['budget'] ?? '') === '' ? null : max(0, (float)$_POST['budget']);
        db()->prepare('INSERT INTO grocery_lists (user_id, name, budget) VALUES (?,?,?)')->execute([$uid, $name, $b]);
        redirect('/grocery.php');
    }

    if (in_array($action, ['add_catalog', 'add_item'], true) && !$active) {
        $s = db()->prepare("INSERT INTO grocery_lists (user_id, name) VALUES (?, 'My list') RETURNING id");
        $s->execute([$uid]);
        $active = ['id' => (int)$s->fetchColumn()];
        $back = '/grocery.php';
    }

    if ($action === 'add_catalog' && $active && isset($byId[(int)($_POST['ing'] ?? 0)])) {
        $ing = $byId[(int)$_POST['ing']];
        $find = db()->prepare('SELECT id FROM grocery_items WHERE list_id=? AND ingredient_id=? AND NOT checked ORDER BY id LIMIT 1');
        $find->execute([$active['id'], $ing['id']]);
        if ($id = $find->fetchColumn()) {
            db()->prepare('UPDATE grocery_items SET quantity = quantity + 1, srp_estimate = COALESCE(srp_estimate,0) + ? WHERE id=?')->execute([$ing['price'], $id]);
        } else {
            $label = $ing['name'] . ($ing['unit'] ? ' (' . $ing['unit'] . ')' : '');
            db()->prepare('INSERT INTO grocery_items (list_id, ingredient_id, custom_name, quantity, srp_estimate) VALUES (?,?,?,1,?)')
                ->execute([$active['id'], $ing['id'], $label, $ing['price']]);
        }
    } elseif ($action === 'add_item' && $active) {
        $name = mb_substr(trim($_POST['custom_name'] ?? ''), 0, 80);
        if ($name !== '') db()->prepare('INSERT INTO grocery_items (list_id, custom_name, quantity) VALUES (?,?,1)')->execute([$active['id'], $name]);
    } elseif ($action === 'toggle') {
        // Checking an item as bought pre-fills "actual paid" with the estimate, like the prototype does.
        db()->prepare("UPDATE grocery_items SET checked = NOT checked,
                       actual_price = CASE WHEN NOT checked AND actual_price IS NULL THEN srp_estimate ELSE actual_price END
                       WHERE id=? AND $mine")->execute([(int)($_POST['id'] ?? 0), $uid]);
    } elseif ($action === 'set_paid') {
        $raw = trim($_POST['paid'] ?? '');
        if ($raw === '') {
            db()->prepare("UPDATE grocery_items SET actual_price = NULL WHERE id=? AND $mine")->execute([(int)($_POST['id'] ?? 0), $uid]);
        } else {
            $v = max(0, min(1000000, (float)$raw));
            db()->prepare("UPDATE grocery_items SET actual_price=?, checked=true WHERE id=? AND $mine")->execute([$v, (int)($_POST['id'] ?? 0), $uid]);
        }
    } elseif ($action === 'remove') {
        db()->prepare("DELETE FROM grocery_items WHERE id=? AND $mine")->execute([(int)($_POST['id'] ?? 0), $uid]);
    }

    if ($ajax) { http_response_code(204); exit; }
    redirect($back);
}

$items = [];
if ($active) {
    $s = db()->prepare('SELECT * FROM grocery_items WHERE list_id=? ORDER BY id');
    $s->execute([$active['id']]);
    $items = $s->fetchAll();
}
$inList = [];
$est = $paid = $checkedEst = 0.0;
foreach ($items as $it) {
    if ($it['ingredient_id']) $inList[(int)$it['ingredient_id']] = ($inList[(int)$it['ingredient_id']] ?? 0) + (float)$it['quantity'];
    $line = (float)$it['srp_estimate'];
    $est += $line;
    if (gr_bool($it['checked'])) { $checkedEst += $line; $paid += $it['actual_price'] !== null ? (float)$it['actual_price'] : $line; }
}
$variance = round($paid) - round($checkedEst);
$budget = $active && $active['budget'] !== null ? (float)$active['budget'] : (float)($p['weekly_budget'] ?? 0);
$over = $budget > 0 && round($est) > $budget;
$pct = $budget > 0 ? min(100, (int)round($est / $budget * 100)) : 0;

$cats = [];
foreach ($catalog as $c) if ($c['category'] !== '') $cats[strtolower($c['category'])] = true;
$cats = array_keys($cats);

$csrf = '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
$hid = $active ? '<input type="hidden" name="list_id" value="' . (int)$active['id'] . '">' : '';

page_head('Grocery', 'app');
?>
<div data-grocery>
  <h1 class="sr-only">Grocery</h1>

  <aside class="gr-note" aria-label="About this page">
    <span class="gr-note-ic"><?= icon('info', 22) ?></span>
    <div>
      <h2>Planning &amp; Budget Tracker Only — This is NOT a delivery or checkout service</h2>
      <p>Browse the reference prices below and tap <b>“Add to List”</b> to estimate your palengke or grocery trip total before you shop. When you buy items in-store, check them off and log what you actually paid.</p>
    </div>
  </aside>

  <div class="gr-grid">
    <div class="gr-left">
      <section class="gr-card" aria-labelledby="gr-cat-title">
        <div class="gr-head">
          <div>
            <h2 class="gr-title" id="gr-cat-title">Philippine Grocery &amp; Palengke Price Catalog</h2>
            <p class="hint">Compare reference prices and add items to your budget shopping list.</p>
          </div>
          <label class="gr-search"><?= icon('search', 18) ?><input type="search" id="gq" placeholder="Search bigas, tokwa, itlog..." aria-label="Search the catalog" autocomplete="off"></label>
        </div>

        <div class="chips gr-chips" role="radiogroup" aria-label="Category">
          <label class="chip"><input type="radio" name="gcat" value="" checked>All</label>
          <?php foreach ($cats as $c): ?><label class="chip"><input type="radio" name="gcat" value="<?= h($c) ?>"><?= h(ucfirst($c)) ?></label><?php endforeach; ?>
        </div>

        <div class="gr-prods">
          <?php foreach ($catalog as $c):
            $q = $inList[$c['id']] ?? 0;
            $lbl = 'Add to List' . ($q > 0 ? ' (' . fmt_qty($q) . ')' : '');
          ?>
            <article class="gr-prod" data-cat="<?= h(strtolower($c['category'])) ?>" data-text="<?= h(strtolower($c['name'] . ' ' . $c['category'] . ' ' . gr_aliases($c['name']))) ?>">
              <div class="gr-prod-top">
                <span class="gr-emo" aria-hidden="true"><?= gr_emoji($c['name'], $c['category']) ?></span>
                <div>
                  <span class="gr-cat"><?= h($c['category']) ?></span>
                  <h3 class="gr-pname"><?= h($c['name']) ?></h3>
                  <p class="gr-range"><?= $c['lo'] === $c['hi'] ? 'Price: ' . gr_money($c['lo']) : 'Range: ' . gr_money($c['lo']) . ' - ' . gr_money($c['hi']) ?> • <?= h($c['source'] ?: 'Reference price') ?></p>
                </div>
              </div>
              <div class="gr-prod-foot">
                <div class="gr-price">
                  <b><?= gr_money($c['price']) ?></b><span> / <?= h($c['unit']) ?></span>
                  <span class="gr-upd">Updated <?= h(date('M j, Y', strtotime($c['updated_at']))) ?></span>
                </div>
                <form method="post" data-ajax data-toast="Added <?= h($c['name']) ?> (<?= h(gr_money($c['price'])) ?>) to your list">
                  <?= $csrf . $hid ?>
                  <input type="hidden" name="action" value="add_catalog"><input type="hidden" name="ing" value="<?= $c['id'] ?>">
                  <button class="gr-add" data-ing="<?= $c['id'] ?>"><?= icon('plus', 16) ?><span class="lbl"><?= h($lbl) ?></span></button>
                </form>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <p class="empty" id="gr-none" hidden><?= $catalog ? 'No products match. Try a shorter search or another category.' : 'No priced products yet.' ?></p>
      </section>
    </div>

    <div class="gr-side" id="gr-side">
      <section class="gr-sum<?= $over ? ' over' : '' ?>" aria-label="Budget summary">
        <div class="gr-sum-top"><span>Planned Shopping List</span><span><?= $budget > 0 ? 'Budget: ' . h(peso($budget)) : 'No budget set' ?></span></div>
        <div class="gr-big">
          <div><b><?= h(peso($est)) ?></b><small>est. total</small></div>
          <?php if ($budget > 0): ?>
            <?php if ($over): ?><span class="pill bad">+<?= h(peso($est - $budget)) ?> over</span>
            <?php else: ?><span class="pill ok"><?= h(peso($budget - $est)) ?> left</span><?php endif; ?>
          <?php endif; ?>
        </div>
        <?php if ($budget > 0): ?><div class="gr-bar" role="img" aria-label="<?= $pct ?>% of budget planned"><i style="width:<?= $pct ?>%"></i></div><?php endif; ?>
        <div class="gr-mini">
          <div><span>Checked / Bought</span><b><?= h(peso($paid)) ?> paid</b></div>
          <div><span>vs. Estimate</span>
            <?php if ($variance <= 0): ?><b class="good">Saved <?= h(peso(abs($variance))) ?></b><?php else: ?><b class="bad">+<?= h(peso($variance)) ?></b><?php endif; ?>
          </div>
        </div>
      </section>

      <section class="gr-list" aria-labelledby="gr-list-title">
        <div class="gr-list-head">
          <h2 id="gr-list-title">My List (<?= count($items) ?> item<?= count($items) === 1 ? '' : 's' ?>)</h2>
          <?php if (count($lists) > 1 && $active && !empty($active['name'])): ?><small><?= h($active['name']) ?></small><?php endif; ?>
        </div>

        <?php if (!$items): ?>
          <p class="gr-empty">Your list is empty. Tap <b>“Add to List”</b> on any product!</p>
        <?php else: ?>
          <ul class="gr-items">
          <?php foreach ($items as $it):
            $done = gr_bool($it['checked']);
            $name = (string)($it['custom_name'] ?: 'Item');
            $line = $it['srp_estimate'] !== null ? (float)$it['srp_estimate'] : null;
            $pv = $it['actual_price'] !== null ? rtrim(rtrim(number_format((float)$it['actual_price'], 2, '.', ''), '0'), '.') : '';
          ?>
            <li class="gr-item<?= $done ? ' done' : '' ?>">
              <div class="gr-item-top">
                <div class="gr-item-main">
                  <form method="post" data-ajax><?= $csrf . $hid ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                    <button class="check" id="chk-<?= (int)$it['id'] ?>" role="checkbox" aria-checked="<?= $done ? 'true' : 'false' ?>" aria-label="Mark <?= h($name) ?> as <?= $done ? 'not bought' : 'bought' ?>"></button>
                  </form>
                  <div>
                    <span class="gr-name"><?= h($name) ?></span>
                    <small>Qty: <?= h(fmt_qty((float)$it['quantity'])) ?><?= $line !== null ? ' • Est: ' . h(peso($line)) : '' ?></small>
                  </div>
                </div>
                <form method="post" data-ajax><?= $csrf . $hid ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                  <button class="gr-x" aria-label="Remove <?= h($name) ?>"><?= icon('x', 16) ?></button>
                </form>
              </div>
              <form method="post" data-ajax class="gr-paid"><?= $csrf . $hid ?><input type="hidden" name="action" value="set_paid"><input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                <label for="paid-<?= (int)$it['id'] ?>">Actual Paid (₱):</label>
                <input type="number" id="paid-<?= (int)$it['id'] ?>" name="paid" step="0.01" min="0" inputmode="decimal" value="<?= h($pv) ?>" placeholder="<?= $line !== null ? h((string)round($line)) : '0' ?>" data-autosubmit>
              </form>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <form method="post" data-ajax data-toast="Added to your list" class="gr-custom"><?= $csrf . $hid ?><input type="hidden" name="action" value="add_item">
          <input type="text" name="custom_name" maxlength="80" required placeholder="Add your own item…" aria-label="Add your own item">
          <button class="btn ghost">Add</button>
        </form>

        <details class="gr-lists">
          <summary>Lists</summary>
          <?php if (count($lists) > 1): ?>
            <ul>
              <?php foreach ($lists as $l): ?>
                <li><a href="/grocery.php<?= $newest && (int)$l['id'] === (int)$newest['id'] ? '' : '?list=' . (int)$l['id'] ?>" <?= $active && (int)$l['id'] === (int)$active['id'] ? 'aria-current="true"' : '' ?>><?= h($l['name']) ?></a></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <form method="post" class="gr-newlist"><?= $csrf ?><input type="hidden" name="action" value="create_list">
            <input type="text" name="name" placeholder="New list name" maxlength="60" aria-label="New list name">
            <input type="number" name="budget" step="1" min="0" placeholder="Budget ₱" aria-label="Budget in pesos">
            <button class="btn ghost">Create</button>
          </form>
        </details>
      </section>
    </div>
  </div>
</div>
<?php page_foot(); ?>
