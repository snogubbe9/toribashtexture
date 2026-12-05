<section class="auth">
  <h1 class="display">Create account</h1>
  <?php if ($sent): ?>
    <p class="notice notice-ok">Almost done — check your inbox. We sent an email to <strong><?= e($form['email']) ?></strong> with the next step.</p>
    <p class="muted small">Nothing there? Look in the spam folder, or <a href="/verify-email">send the link again</a>.</p>
  <?php elseif ($closed): ?>
    <p class="notice">New registrations are closed right now. Please try again later.</p>
  <?php else: ?>
    <p class="lead">Upload textures, keep favorites and build collections.</p>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="/register" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Username<input name="username" value="<?= e($form['username']) ?>" minlength="3" maxlength="30" pattern="[A-Za-z0-9_.\-]+" title="Letters, numbers, dot, dash and underscore" autocomplete="username" required autofocus></label>
      <label>Email<input type="email" name="email" value="<?= e($form['email']) ?>" maxlength="255" autocomplete="email" required></label>
      <label><span>Password <span class="muted small">at least 8 characters</span></span><input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
      <label>Password again<input type="password" name="password2" minlength="8" maxlength="72" autocomplete="new-password" required></label>
      <label class="check"><input type="checkbox" name="rules" value="1" required> <span>I accept the <a href="/rules" target="_blank">rules</a></span></label>
      <label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
      <button class="btn btn-red btn-lg" type="submit">Create account</button>
    </form>
    <p class="muted small">Have an account on the old site? <a href="/login">Sign in</a> with it — no need to register again.</p>
  <?php endif ?>
</section>
