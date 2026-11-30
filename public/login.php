<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
if ($u = current_user()) redirect(home_for($u));

$error = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $error = sign_in($email, $_POST['password'] ?? '') ?? '';
    if (!$error) redirect(home_for(current_user()));
}
page_head('Log in', 'auth');
?>
<div class="auth-split">
  <aside class="auth-hero">
    <div class="hero">
      <h1>Dahil hindi lahat ng masarap, dapat mahal.</h1>
      <p>Tell us your budget. We'll show real recipes that fit it, with the cost of every ingredient and every serving.</p>
      <div class="ticker" aria-hidden="true">
        <span data-peso="150">₱0</span><small>a day for a student in a dorm</small>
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
  // Show a friendly message when arriving from an email-confirmation link.
  if (location.hash && (location.hash.includes('type=signup') || location.hash.includes('access_token'))) {
    const banner = document.createElement('div');
    banner.className = 'alert ok';
    banner.setAttribute('role', 'status');
    banner.textContent = 'Email confirmed. You can close this tab.';
    document.querySelector('.auth-panel, main')?.prepend(banner);
    history.replaceState(null, '', location.pathname + location.search);
  }
</script>
<?php page_foot(); ?>