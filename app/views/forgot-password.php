<section class="auth">
  <h1 class="display">Reset password</h1>
  <?php if ($sent): ?>
    <p class="notice notice-ok">If that address has an account, a reset link is on its way. It works for 1 hour.</p>
    <a class="btn btn-line" href="/login">Back to sign in</a>
  <?php else: ?>
    <p class="lead">Enter your account’s email and we’ll send you a link.</p>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="/forgot-password" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Email<input type="email" name="email" value="<?= e($email) ?>" maxlength="255" autocomplete="email" required autofocus></label>
      <button class="btn btn-red btn-lg" type="submit">Send reset link</button>
    </form>
    <p class="muted small"><a href="/login">Back to sign in</a></p>
  <?php endif ?>
</section>
