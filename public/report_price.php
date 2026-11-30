<?php
require_once __DIR__ . '/../src/auth.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $price = (float)($_POST['price'] ?? 0);
    if ($price > 0 && $price < 100000) {
        db()->prepare('INSERT INTO price_reports (product_id, user_id, reported_price, store) VALUES (?, ?, ?, ?)')
          ->execute([(int)$_POST['product_id'], current_user()['id'], $price, substr(trim($_POST['store'] ?? ''), 0, 80)]);
    }
}
redirect('/prices.php?reported=1');
