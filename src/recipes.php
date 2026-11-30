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
