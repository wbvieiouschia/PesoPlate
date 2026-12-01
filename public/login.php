<?php
require_once __DIR__ . '/../src/auth.php';
if ($u = current_user()) redirect(home_for($u));

$error = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $error = sign_in($email, $_POST['password'] ?? '') ?? '';
    if (!$error) redirect(home_for(current_user()));
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Log in · PesoPlate</title>
  <link rel="icon" type="image/png" href="/assets/logo1.png">
  <link rel="stylesheet" href="/assets/style.css">
  <script>document.documentElement.classList.add('js')</script>
  <script src="/assets/app.js" defer></script>
</head>
<body class="auth">
<main>
<div class="auth-split">
  <aside class="auth-hero">
    <div class="auth-brand">
      <img src="/assets/logo1.png" alt="PesoPlate" class="auth-logo">
      <span class="auth-logo-text"><span class="logo-peso">PESO</span><span class="logo-plate">PLATE</span></span>
    </div>
    <div class="hero">
      <h1>Dahil hindi lahat ng masarap, dapat mahal.</h1>
      <p>Tell us your budget. We'll show real recipes that fit it, with the cost of every ingredient and every serving.</p>
      <div class="ticker" aria-hidden="true">
        <span data-peso="150">₱150</span><small>a day for a student in a dorm</small>
      </div>
    </div>
  </aside>
  <section class="auth-panel">
    <div class="auth-card">
      <h1>Welcome back</h1>
      <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
      <form method="post" data-validate>
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <label>Email <input type="email" name="email" value="<?= h($email) ?>" required autocomplete="email"></label>
        <label>Password
          <span class="pw"><input type="password" name="password" required autocomplete="current-password">
          <button type="button" class="link" data-toggle-pw>Show</button></span>
        </label>
        <button class="btn full">Log in</button>
      </form>
      <p class="alt">New here? <a href="/signup.php">Create an account</a></p>
    </div>
  </section>
</div>
<script>
  if (location.hash && (location.hash.includes('type=signup') || location.hash.includes('access_token'))) {
    const banner = document.createElement('div');
    banner.className = 'alert ok';
    banner.setAttribute('role', 'status');
    banner.textContent = 'Email confirmed. You can close this tab.';
    document.querySelector('.auth-panel, main')?.prepend(banner);
    history.replaceState(null, '', location.pathname + location.search);
  }
</script>
</main>
</body>
</html>