<section class="auth">
  <h1 class="display">New password</h1>
  <?php if (!$user): ?>
    <p class="alert" role="alert">This reset link is expired or already used.</p>
    <a class="btn btn-red btn-lg" href="/forgot-password">Get a new link</a>
  <?php else: ?>
    <p class="lead">Choose a new password for <strong><?= e($user['username']) ?></strong>.</p>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="/reset-password" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="text" name="username" value="<?= e($user['username']) ?>" autocomplete="username" hidden>
      <label><span>New password <span class="muted small">at least 8 characters</span></span><input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required autofocus></label>
      <label>New password again<input type="password" name="password2" minlength="8" maxlength="72" autocomplete="new-password" required></label>
      <button class="btn btn-red btn-lg" type="submit">Save password</button>
    </form>
  <?php endif ?>
</section>
