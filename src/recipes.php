<?php
const MIN_MEAL_BUDGET = 50;   // lowest budget PesoPlate supports, in pesos per meal
const RICE_PER_PERSON = 10;   // PesoPlate estimate for a serving of rice

// Budget auto-adjust: when a recipe costs more than the budget, ingredients are shrunk in this order,
// each down to at most this share of the original amount (so "half the meat", never none).
const TRIM_ORDER = ['protein', 'veg', 'rice', 'season'];
const TRIM_FLOOR = ['protein' => 0.5, 'veg' => 0.5, 'rice' => 0.6, 'season' => 0.75];
const TRIM_LABEL = ['protein' => 'protein', 'veg' => 'veggies', 'rice' => 'rice', 'season' => 'seasoning'];

function pg_list(?string $s): array { $s = trim($s ?? '', '{}'); return $s === '' ? [] : explode(',', str_replace('"', '', $s)); }
function peso(float $n): string { return '₱' . number_format(round($n)); }

function fmt_qty(float $q): string {
    $whole = (int)floor($q); $f = $q - $whole;
    $best = ['', 0.0]; $bd = $f;                       // nearest of 0, ¼, ⅓, ½, ⅔, ¾, 1
    foreach ([[0.25,'¼'],[1/3,'⅓'],[0.5,'½'],[2/3,'⅔'],[0.75,'¾']] as [$v, $s]) if (abs($f - $v) < $bd) { $bd = abs($f - $v); $best = [$s, $v]; }
    if (abs(1 - $f) < $bd) { $whole++; $best = ['', 0]; }
    return ($whole ?: '') . $best[0] ?: '¼';
}

// Pesos per meal for a budget given per meal, per day (3 meals) or per week (21 meals).
function per_meal(float $amount, string $period): float { return $amount / ['meal' => 1, 'day' => 3, 'week' => 21][$period]; }

function load_recipe(int $id, ?string $viewer = null): ?array {
    $s = db()->prepare('SELECT * FROM recipes WHERE id = ?'); $s->execute([$id]);
    $r = $s->fetch(); if (!$r) return null;
    // Recipes people created themselves are private unless they chose to share them.
    if (!empty($r['owner_id']) && empty($r['is_shared']) && $r['owner_id'] !== $viewer) return null;
    $i = db()->prepare('SELECT ri.*, i.name AS name FROM recipe_ingredients ri JOIN ingredients i ON i.id = ri.ingredient_id WHERE ri.recipe_id = ? ORDER BY ri.id'); $i->execute([$id]);
    $r['ingredients'] = $i->fetchAll(); $r['steps'] = json_decode($r['steps'], true) ?: [];
    $r['total'] = array_sum(array_column($r['ingredients'], 'est_cost'));
    return $r;
}

function ing_line(array $i, float $factor, float $scale = 1.0): string {
    $q = (float)$i['quantity'] * $factor * $scale;
    return $i['quantity'] > 0 ? trim(fmt_qty($q) . ' ' . $i['unit'] . ' ' . $i['name']) : $i['name'] . ' (to taste)';
}

// ---------- Planner: pantry matching, costs, meal plans, grocery list ----------
const MEAL_SLOTS = ['Breakfast', 'Lunch', 'Dinner'];

// Every recipe with its ingredient rows, in two queries.
// Premade recipes, shared community recipes, and the viewer's own.
function load_all_recipes(?string $viewer = null): array {
    $by = [];
    try {
        $q = db()->prepare('SELECT * FROM recipes WHERE owner_id IS NULL OR is_shared OR owner_id = ? ORDER BY id');
        $q->execute([$viewer]);
        $rows = $q->fetchAll();
    } catch (Throwable $e) {   // 009_user_recipes.sql not run yet: only premade recipes exist
        $rows = db()->query('SELECT * FROM recipes ORDER BY id')->fetchAll();
    }
    foreach ($rows as $r) { $r['ingredients'] = []; $by[(int)$r['id']] = $r; }
    foreach (db()->query('SELECT ri.*, i.name FROM recipe_ingredients ri JOIN ingredients i ON i.id = ri.ingredient_id ORDER BY ri.id')->fetchAll() as $row) {
        if (isset($by[(int)$row['recipe_id']])) $by[(int)$row['recipe_id']]['ingredients'][] = $row;
    }
    return $by;
}

// Words that say nothing about WHICH ingredient it is.
function word_set(string $s): array {
    static $stop = ['and','or','to','taste','small','medium','large','optional','leaves','leaf','leafy','greens','other','cup','cups','block','cubed','firm','fresh','crushed','paste','sauce','beans','bean','powder','cloves','clove','bunch'];
    $out = [];
    foreach (preg_split('/[^a-z]+/', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if (strlen($w) > 3 && str_ends_with($w, 'oes')) $w = substr($w, 0, -2);
        elseif (strlen($w) > 3 && str_ends_with($w, 's') && !str_ends_with($w, 'ss')) $w = substr($w, 0, -1);
        if (strlen($w) >= 3 && !in_array($w, $stop, true)) $out[$w] = true;
    }
    return $out;
}

// What the person already has at home (expired items don't count).
function load_pantry_index(string $userId): array {
    $idx = ['ids' => [], 'words' => [], 'rice' => false, 'count' => 0];
    try {
        $s = db()->prepare("SELECT ingredient_id, name FROM pantry_items WHERE user_id = ? AND COALESCE(status,'') <> 'Expired'");
        $s->execute([$userId]);
        foreach ($s->fetchAll() as $row) {
            $idx['count']++;
            if ($row['ingredient_id']) $idx['ids'][(int)$row['ingredient_id']] = true;
            foreach (word_set($row['name']) as $w => $_) { $idx['words'][$w] = true; if ($w === 'rice' || $w === 'bigas') $idx['rice'] = true; }
        }
    } catch (Throwable $e) { /* pantry table missing: planner still works without it */ }
    return $idx;
}

function in_pantry(array $ing, ?array $pidx): bool {
    if (!$pidx || !$pidx['count']) return false;
    if (isset($pidx['ids'][(int)$ing['ingredient_id']])) return true;
    foreach (word_set($ing['name']) as $w => $_) if (isset($pidx['words'][$w])) return true;
    return false;
}

// What kind of ingredient this is, which decides how much it can be trimmed to fit a budget.
// protein: meat, fish, egg, tofu, legumes. season: aromatics, oil, sauces. veg: everything else. water is free.
function ing_role(string $name): string {
    $n = mb_strtolower(trim($name));
    if ($n === 'water') return 'water';
    if (preg_match('/salt|pepper|oil|sauce|vinegar|miso|sugar|onion|garlic|ginger|tomato|calamansi|bay leaf|patis|bagoong|paste|spice|seasoning|broth cube/', $n)) return 'season';
    if (preg_match('/sprout|togue/', $n)) return 'veg';
    if (preg_match('/\b(eggs?|chicken|manok|pork|baboy|liempo|beef|baka|fish|isda|tilapia|bangus|galunggong|tuyo|dilis|sardines?|tinapa|shrimp|hipon|squid|pusit|crab|tofu|tokwa|chicharon|hotdog|longganisa|tocino|ham|spam|corned|meat|mung|monggo|munggo|lentils?|chickpeas?|garbanzo|beans?)\b/', $n)) return 'protein';
    return 'veg';
}

// Cost of one recipe for N people: full price, what you still pay, what the pantry covers, what to buy.
// With $budget (pesos you may spend out of pocket), a recipe that costs more is trimmed automatically:
// protein first (down to half), then veggies, then rice, then seasoning. Pantry items are never trimmed.
function recipe_cost(array $r, int $people, ?array $pidx, ?float $budget = null): array {
    $f = $people / max(1, (int)$r['base_servings']);
    $lines = [];
    foreach (array_values($r['ingredients']) as $k => $i) {
        $lines[$k] = ['i' => $i, 'cost' => (float)$i['est_cost'] * $f, 'have' => in_pantry($i, $pidx), 'role' => ing_role($i['name']), 'scale' => 1.0];
    }
    $rice = RICE_PER_PERSON * $people; $riceHave = (bool)($pidx && $pidx['rice']); $riceScale = 1.0;

    $buy = function () use (&$lines, &$riceScale, $rice, $riceHave): float {
        $t = $riceHave ? 0.0 : $rice * $riceScale;
        foreach ($lines as $l) if (!$l['have']) $t += $l['cost'] * $l['scale'];
        return $t;
    };
    $orig = $buy(); $cuts = [];

    if ($budget !== null && $orig > $budget + 0.005) {
        foreach (TRIM_ORDER as $role) {
            $need = $buy() - $budget;
            if ($need <= 0.005) break;
            $layer = ($role === 'rice' && !$riceHave) ? $rice : 0.0;
            foreach ($lines as $l) if (!$l['have'] && $l['role'] === $role) $layer += $l['cost'];
            if ($layer <= 0) continue;
            $s = 1 - min($need, $layer * (1 - TRIM_FLOOR[$role])) / $layer;
            if ($s >= 0.999) continue;
            foreach ($lines as &$l) if (!$l['have'] && $l['role'] === $role) $l['scale'] = $s;
            unset($l);
            if ($role === 'rice' && !$riceHave) $riceScale = $s;
            $cuts[$role] = (int)round((1 - $s) * 100);
        }
    }

    $raw = $rice * $riceScale; $saved = $riceHave ? $rice * $riceScale : 0.0; $need = []; $scales = [];
    foreach ($lines as $k => $l) {
        $c = $l['cost'] * $l['scale']; $raw += $c; $scales[$k] = $l['scale'];
        if ($l['have']) $saved += $c; else $need[] = $l['i'] + ['scale' => $l['scale']];
    }
    $cost = $raw - $saved;
    return ['raw' => $raw, 'cost' => $cost, 'saved' => $saved, 'need' => $need, 'factor' => $f,
            'orig' => $orig, 'trimmed' => (bool)$cuts, 'cuts' => $cuts, 'scales' => $scales, 'rice_scale' => $riceScale,
            'fits' => $budget === null || $cost <= $budget + 0.01];
}

// "protein -50%, veggies -20%" for a recipe that was trimmed.
function cuts_text(array $cuts): string {
    $out = [];
    foreach ($cuts as $role => $pct) $out[] = TRIM_LABEL[$role] . ' −' . $pct . '%';
    return implode(', ', $out);
}

// Picks recipes for every meal slot, avoiding repeats close together. Deterministic for a given seed.
function build_plan(array $cands, int $days, int $seed): array {
    if (!$cands) return [];
    mt_srand($seed);
    $quick = array_values(array_filter($cands, fn($r) => $r['cook_time_min'] !== null && (int)$r['cook_time_min'] <= 25));
    $out = [];
    for ($i = 0; $i < $days * 3; $i++) {
        $pool = ($i % 3 === 0 && $quick) ? $quick : $cands;
        $opts = $pool;
        foreach ([3, 2, 0] as $back) {
            $recent = $back ? array_slice($out, -$back) : [];
            $try = array_values(array_filter($pool, fn($r) => !in_array((int)$r['id'], $recent, true)));
            if ($try) { $opts = $try; break; }
        }
        $out[] = (int)$opts[mt_rand(0, count($opts) - 1)]['id'];
    }
    return $out;
}

// Sums the ingredients still to buy across [recipe, people] pairs. Keyed by ingredient id.
function collect_needs(array $picks, ?array $pidx): array {
    $items = [];
    foreach ($picks as $p) {
        [$r, $people] = $p; $budget = $p[2] ?? null;     // optional third value: meal budget to trim to
        $c = recipe_cost($r, $people, $pidx, $budget);
        foreach ($c['need'] as $i) {
            $m = $c['factor'] * ($i['scale'] ?? 1.0);
            $q = round((float)$i['quantity'] * $m, 3);
            if ($q <= 0 || strtolower(trim($i['name'])) === 'water') continue;   // "to taste" items and tap water aren't listed
            $k = (int)$i['ingredient_id'];
            $items[$k] ??= ['name' => $i['name'], 'unit' => $i['unit'], 'qty' => 0.0, 'cost' => 0.0];
            $items[$k]['qty'] += $q; $items[$k]['cost'] += (float)$i['est_cost'] * $m;
        }
    }
    return $items;
}

// Adds to the person's newest grocery list (creating one if needed). Returns how many lines were touched.
function add_to_grocery(string $userId, array $items): int {
    if (!$items) return 0;
    $s = db()->prepare('SELECT id FROM grocery_lists WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
    $s->execute([$userId]);
    $listId = $s->fetchColumn();
    if (!$listId) {
        $s = db()->prepare("INSERT INTO grocery_lists (user_id, name) VALUES (?, 'My list') RETURNING id");
        $s->execute([$userId]); $listId = $s->fetchColumn();
    }
    $find = db()->prepare('SELECT id FROM grocery_items WHERE list_id = ? AND ingredient_id = ? AND NOT checked LIMIT 1');
    $upd = db()->prepare('UPDATE grocery_items SET quantity = quantity + ?, srp_estimate = COALESCE(srp_estimate,0) + ? WHERE id = ?');
    $ins = db()->prepare('INSERT INTO grocery_items (list_id, ingredient_id, custom_name, quantity, srp_estimate) VALUES (?,?,?,?,?)');
    foreach ($items as $ingId => $it) {
        $find->execute([$listId, $ingId]);
        if ($id = $find->fetchColumn()) { $upd->execute([$it['qty'], round($it['cost'], 2), $id]); continue; }
        $label = $it['name'] . ($it['unit'] ? ' (' . $it['unit'] . ')' : '');
        $ins->execute([$listId, $ingId, $label, $it['qty'], round($it['cost'], 2)]);
    }
    return count($items);
}


// A friendly emoji for a recipe card, picked from words in its title.
function recipe_emoji(string $title): string {
    $t = mb_strtolower($title);
    foreach ([
        ['/talong|eggplant/', '🍆'], ['/misua|noodle|pancit|sotanghon|bihon|canton/', '🍜'], ['/tinola|chicken|manok/', '🍗'],
        ['/kangkong|gulay|veggie|vegetable|ampalaya|malunggay greens|pako/', '🥬'], ['/itlog|egg|omelet|tortang/', '🍳'],
        ['/sardin|bangus|tilapia|isda|fish|tuyo|dilis|galunggong/', '🐟'], ['/sinangag|fried rice|arroz|lugaw|arrozcaldo/', '🍚'],
        ['/liempo|pork|baboy|lechon|adobo/', '🥩'], ['/monggo|munggo|mung|sinigang|sopas|soup|nilaga/', '🍲'], ['/tokwa|tofu/', '🥢'],
    ] as [$re, $e]) if (preg_match($re, $t)) return $e;
    return '🍲';
}

// The recipe's photo URL if it has a safe one (our own upload or an https link), else null.
function recipe_img(array $r): ?string {
    $u = trim((string)($r['image_url'] ?? ''));
    return preg_match('#^(https://|/uploads/)#', $u) ? $u : null;
}

function recipe_pretty(string $s): string { return ucwords(str_replace('_', ' ', trim($s))); }


// Ingredients a person can pick from when writing a recipe: every ingredient that has a price, with the middle of its SRP range.
function recipe_picker_catalog(): array {
    $rows = db()->query('SELECT DISTINCT ON (i.id) i.id, i.name, i.unit, p.srp_min, p.srp_max
                         FROM ingredients i JOIN ingredient_prices p ON p.ingredient_id = i.id
                         ORDER BY i.id, p.updated_at DESC, p.id DESC')->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'unit' => (string)$r['unit'], 'price' => round(((float)$r['srp_min'] + (float)$r['srp_max']) / 2, 2)];
    usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $out;
}
