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
<section class="card narrow">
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
</section>
<?php page_foot(); ?>
