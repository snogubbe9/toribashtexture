<section class="auth">
  <h1 class="display">Verify email</h1>
  <?php if ($sent): ?>
    <p class="notice notice-ok">If that address has an account waiting to be verified, a new link is on its way.</p>
    <a class="btn btn-line" href="/login">Sign in</a>
  <?php elseif ($user): ?>
    <p class="lead">Confirm <strong><?= e($user['email']) ?></strong> for the account <strong><?= e($user['username']) ?></strong>.</p>
    <form method="post" action="/verify-email" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="do" value="confirm">
      <button class="btn btn-red btn-lg" type="submit">Verify my email</button>
    </form>
  <?php else: ?>
    <?php if ($expired): ?><p class="alert" role="alert">This link is expired or already used. If you verified before, just <a href="/login">sign in</a>.</p><?php endif ?>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
    <p class="lead">Enter your email and we’ll send a new verification link.</p>
    <form method="post" action="/verify-email" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Email<input type="email" name="email" maxlength="255" autocomplete="email" required></label>
      <button class="btn btn-red btn-lg" type="submit">Send link</button>
    </form>
  <?php endif ?>
</section>
