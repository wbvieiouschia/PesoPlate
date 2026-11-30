<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
if ($u = current_user()) redirect(home_for($u));
page_head('Eat well on your budget', 'landing');
?>
<section class="hero">
  <h1>Dahil hindi lahat ng masarap, dapat mahal.</h1>
  <p>Tell us your budget. We'll show real recipes that fit it, with the cost of every ingredient and every serving.</p>
  <a class="btn" href="/signup.php">Start planning meals</a>
  <div class="ticker" aria-hidden="true">
    <span data-peso="150">₱0</span><small>a day for a student in a dorm</small>
  </div>
</section>
<?php page_foot(); ?>
