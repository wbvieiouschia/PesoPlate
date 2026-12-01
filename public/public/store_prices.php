<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_login();
$rows = db()->query('SELECT * FROM store_prices ORDER BY category, name, brand, price')->fetchAll();
$cats = array_values(array_unique(array_column($rows, 'category')));
$stores = array_values(array_unique(array_column($rows, 'store'))); sort($stores);
page_head('Store prices');
?>
<h1>Store listings</h1>
<p class="hint"><a href="/prices.php">Official DTI prices</a> · Store listings</p>
<p class="credit">These are online listings from price-comparison sites (Budolista and SeeQee), checked between <?= $rows ? h(date('M j', strtotime(min(array_column($rows, 'listed_on'))))) . ' and ' . h(date('M j, Y', strtotime(max(array_column($rows, 'listed_on'))))) : '' ?>.
  They are <b>not official SRPs</b>, they are national listings that are not confirmed for Cebu branches, and prices change by branch, delivery app and promo.</p>

<div class="filters" data-prices>
  <input type="search" id="q" placeholder="Search a product or brand, e.g. cooking oil" aria-label="Search listings">
  <select id="region" aria-label="Store"><option value="">All stores</option><?php foreach ($stores as $s): ?><option value="<?= h($s) ?>"><?= h($s) ?></option><?php endforeach; ?></select>
  <div class="chips">
    <label class="chip"><input type="radio" name="cat" value="" checked>All</label>
    <?php foreach ($cats as $c): ?><label class="chip"><input type="radio" name="cat" value="<?= h($c) ?>"><?= h($c) ?></label><?php endforeach; ?>
  </div>
  <p class="hint" id="shown" aria-live="polite"></p>
  <div class="plist">
  <?php foreach ($rows as $p): ?>
    <div class="prow" data-cat="<?= h($p['category']) ?>" data-region="<?= h($p['store']) ?>" data-text="<?= h(strtolower($p['brand'] . ' ' . $p['name'] . ' ' . $p['category'])) ?>">
      <div><b><?= h($p['brand']) ?></b> <?= h($p['name']) ?><br><small><?= h($p['size']) ?> · <?= h($p['store']) ?> · <?= h(date('M j', strtotime($p['listed_on']))) ?></small></div>
      <div class="pp"><span>₱<?= number_format($p['price'], 2) ?></span></div>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php page_foot(); ?>
