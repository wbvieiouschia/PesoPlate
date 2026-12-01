<?php
const MIN_MEAL_BUDGET = 50;   // lowest budget PesoPlate supports, in pesos per meal
const RICE_PER_PERSON = 10;   // PesoPlate estimate for a serving of rice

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

function load_recipe(int $id): ?array {
    $s = db()->prepare('SELECT * FROM recipes WHERE id = ?'); $s->execute([$id]);
    $r = $s->fetch(); if (!$r) return null;
    $i = db()->prepare('SELECT ri.*, i.name AS name FROM recipe_ingredients ri JOIN ingredients i ON i.id = ri.ingredient_id WHERE ri.recipe_id = ? ORDER BY ri.id'); $i->execute([$id]);
    $r['ingredients'] = $i->fetchAll(); $r['steps'] = json_decode($r['steps'], true) ?: [];
    $r['total'] = array_sum(array_column($r['ingredients'], 'est_cost'));
    return $r;
}

function ing_line(array $i, float $factor): string {
    $q = (float)$i['quantity'] * $factor;
    return $i['quantity'] > 0 ? trim(fmt_qty($q) . ' ' . $i['unit'] . ' ' . $i['name']) : $i['name'] . ' (to taste)';
}

// ---------- Planner: pantry matching, costs, meal plans, grocery list ----------
const MEAL_SLOTS = ['Breakfast', 'Lunch', 'Dinner'];

// Every recipe with its ingredient rows, in two queries.
function load_all_recipes(): array {
    $by = [];
    foreach (db()->query('SELECT * FROM recipes ORDER BY id')->fetchAll() as $r) { $r['ingredients'] = []; $by[(int)$r['id']] = $r; }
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

// Cost of one recipe for N people: full price, what you still pay, what the pantry covers, what to buy.
function recipe_cost(array $r, int $people, ?array $pidx): array {
    $f = $people / max(1, (int)$r['base_servings']);
    $raw = 0.0; $saved = 0.0; $need = [];
    foreach ($r['ingredients'] as $i) {
        $c = (float)$i['est_cost'] * $f; $raw += $c;
        if (in_pantry($i, $pidx)) $saved += $c; else $need[] = $i;
    }
    $rice = RICE_PER_PERSON * $people; $raw += $rice;
    if ($pidx && $pidx['rice']) $saved += $rice;
    return ['raw' => $raw, 'cost' => $raw - $saved, 'saved' => $saved, 'need' => $need, 'factor' => $f];
}

// Picks recipes for every meal slot, avoiding repeats close together. Deterministic for a given seed.
function build_plan(array $cands, int $days, int $seed): array {
    if (!$cands) return [];
    mt_srand($seed);
    $quick = array_values(array_filter($cands, fn($r) => (int)$r['cook_time_min'] <= 25));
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
    foreach ($picks as [$r, $people]) {
        $c = recipe_cost($r, $people, $pidx);
        foreach ($c['need'] as $i) {
            $q = round((float)$i['quantity'] * $c['factor'], 3);
            if ($q <= 0 || strtolower(trim($i['name'])) === 'water') continue;   // "to taste" items and tap water aren't listed
            $k = (int)$i['ingredient_id'];
            $items[$k] ??= ['name' => $i['name'], 'unit' => $i['unit'], 'qty' => 0.0, 'cost' => 0.0];
            $items[$k]['qty'] += $q; $items[$k]['cost'] += (float)$i['est_cost'] * $c['factor'];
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

function recipe_pretty(string $s): string { return ucwords(str_replace('_', ' ', trim($s))); }
