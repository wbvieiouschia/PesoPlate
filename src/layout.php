<?php
function page_head(string $title, string $body = ''): void { $u = current_user(); ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> · PesoPlate</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="icon" type="image/png" href="/assets/logo1.png">
<link rel="stylesheet" href="/assets/style.css">
  <script>document.documentElement.classList.add('js')</script>
  <script src="/assets/app.js" defer></script>
</head>
<body class="<?= h($body) ?>">
<header class="top">
  <a class="logo" href="/"><img src="/assets/logo1.png" alt="PesoPlate" class="logo-img"><span class="logo-text"><span class="logo-peso">PESO</span><span class="logo-plate">PLATE</span></span></a>
  <?php if ($u): ?>
    <nav><a href="/feed.php">Feed</a><a href="/planner.php">Plan</a><a href="/prices.php">Prices</a><a href="/grocery.php">Grocery</a><a href="/cooked.php">Recipes</a><a href="/pantry.php">Pantry</a><form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><button class="link">Log out</button></form></nav>
  <?php endif; ?>
</header>
<main>
<?php }
function page_foot(): void { echo "</main>\n</body>\n</html>"; }
