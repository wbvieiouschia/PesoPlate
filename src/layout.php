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
  <link rel="stylesheet" href="/assets/style.css">
  <script>document.documentElement.classList.add('js')</script>
  <script src="/assets/app.js" defer></script>
</head>
<body class="<?= h($body) ?>">
<header class="top">
  <a class="logo" href="/"><svg class="logo-mark" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="18" r="10" fill="#4cc786" opacity=".18"/><ellipse cx="16" cy="18" rx="9" ry="3.5" fill="none" stroke="#1d7a4a" stroke-width="2"/><path d="M16 9c-2-3-6-3-6 0 0 2 2 3 4 2 1-.5 2-1 2-2z" fill="#4cc786"/><circle cx="13" cy="17" r="1.2" fill="#14241a"/><circle cx="19" cy="17" r="1.2" fill="#14241a"/><path d="M13 20.5c1.5 2 4.5 2 6 0" stroke="#14241a" stroke-width="1.5" fill="none" stroke-linecap="round"/></svg>Peso<span>Plate</span></a>
  <?php if ($u): ?>
    <nav><a href="/planner.php">Plan</a><a href="/prices.php">Prices</a><form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><button class="link">Log out</button></form></nav>
  <?php else: ?>
    <nav><a href="/login.php">Log in</a><a class="btn small" href="/signup.php">Sign up</a></nav>
  <?php endif; ?>
</header>
<main>
<?php }
function page_foot(): void { echo "</main>\n</body>\n</html>"; }
