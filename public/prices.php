<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$products = db()->query('SELECT * FROM products ORDER BY category, brand, name, srp')->fetchAll();
$cats = array_values(array_unique(array_column($products, 'category')));
$regionLabel = ['ALL' => '', 'LUZON' => 'Luzon', 'VISMIN' => 'Visayas and Mindanao'];
$eff = $products ? date('F j, Y', strtotime($products[0]['effective_date'])) : '';
page_head('Prices');
?>
<h1>Product prices</h1>
<p class="hint">Official suggested retail prices from the DTI bulletin effective <?= h($eff) ?>. DTI says these prices will not go up until December 31, 2026.
  <a href="https://www.dti.gov.ph/dti-consumer-space/dti-latest-srps-basic-necessities-prime-commodities" target="_blank" rel="noopener">See the DTI source</a>.</p>
<p class="hint">Official DTI prices · <a href="/store_prices.php">Store listings</a></p>
<p class="credit">This list covers canned goods, noodles, salt, condiments, bread and coffee. Fresh produce, eggs, rice and meat are not in the DTI bulletin, so we do not show SRPs for them yet.</p>
<?php if (isset($_GET['reported'])): ?><p class="alert ok" role="status">Thanks. We saved your price report.</p><?php endif; ?>

<div class="filters" data-prices>
  <input type="search" id="q" placeholder="Search a brand or product, e.g. Datu Puti" aria-label="Search products">
  <select id="region" aria-label="Region"><option value="">All regions</option><option value="LUZON">Luzon</option><option value="VISMIN">Visayas and Mindanao</option></select>
  <div class="chips">
    <label class="chip"><input type="radio" name="cat" value="" checked>All</label>
    <?php foreach ($cats as $c): ?><label class="chip"><input type="radio" name="cat" value="<?= h($c) ?>"><?= h($c) ?></label><?php endforeach; ?>
  </div>
  <p class="hint" id="shown" aria-live="polite"></p>
  <div class="plist">
  <?php foreach ($products as $p): ?>
    <div class="prow" data-cat="<?= h($p['category']) ?>" data-region="<?= h($p['region']) ?>" data-text="<?= h(strtolower($p['brand'] . ' ' . $p['name'] . ' ' . $p['category'])) ?>">
      <div><b><?= h($p['brand']) ?></b> <?= h($p['name']) ?><br><small><?= h($p['size']) ?><?= $p['region'] !== 'ALL' ? ' · ' . h($regionLabel[$p['region']]) : '' ?></small></div>
      <div class="pp"><span>₱<?= number_format($p['srp'], 2) ?></span>
        <button type="button" class="link" data-report="<?= $p['id'] ?>" data-label="<?= h($p['brand'] . ' ' . $p['name'] . ' ' . $p['size']) ?>">Report a price</button></div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<dialog id="report"><form method="post" action="/report_price.php">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="product_id" id="rpid">
  <h2>Report a price</h2><p id="rlabel" class="hint"></p>
  <label>Price you paid (₱) <input type="number" name="price" step="0.25" min="0.25" required></label>
  <label>Store (optional) <input type="text" name="store" maxlength="80"></label>
  <div class="nav"><button type="button" class="btn ghost" id="rcancel">Cancel</button><button class="btn">Send report</button></div>
</form></dialog>
<?php page_foot(); ?>
