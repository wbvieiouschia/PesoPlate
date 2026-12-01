<?php
require_once __DIR__ . '/../src/auth.php';
if ($u = current_user()) redirect(home_for($u));

$error = ''; $notice = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pw = $_POST['password'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
    elseif (strlen($pw) < 8) $error = 'Use a password with at least 8 characters.';
    else {
        $res = sign_up($email, $pw);
        if ($res === null) redirect('/onboarding.php');
        if ($res === 'confirm') $notice = 'Check your email and click the confirmation link, then log in.';
        else $error = $res;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign up · PesoPlate</title>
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
      <h1>Create your account</h1>
      <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
      <?php if ($notice): ?><p class="alert ok" role="status"><?= h($notice) ?></p><?php endif; ?>
      <form method="post" data-validate>
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <label>Email <input type="email" name="email" value="<?= h($email) ?>" required autocomplete="email"></label>
        <label>Password
          <span class="pw"><input type="password" name="password" minlength="8" required autocomplete="new-password" data-strength>
          <button type="button" class="link" data-toggle-pw>Show</button></span>
          <span class="meter" data-meter><i></i></span><small data-meter-text>At least 8 characters</small>
        </label>
        <button class="btn full">Create account</button>
      </form>
      <p class="alt">Already have an account? <a href="/login.php">Log in</a></p>
    </div>
  </section>
</div>
</main>
</body>
</html>
