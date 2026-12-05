<section class="auth">
  <h1 class="display">Sign in</h1>
  <p class="lead">Use the same account as on the old site.</p>
  <?php if ($f = flash()): ?><p class="notice notice-<?= e($f['kind']) ?>"><?= e($f['msg']) ?></p><?php endif ?>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?><?php if ($unverified): ?> <a href="/verify-email">Send it again</a><?php endif ?></p><?php endif ?>
  <form method="post" action="/login" class="form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Username or email<input name="login" value="<?= e($login) ?>" autocomplete="username" required autofocus></label>
    <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
    <label class="check"><input type="checkbox" name="remember" value="1" checked> Keep me signed in</label>
    <button class="btn btn-red btn-lg" type="submit">Sign in</button>
  </form>
  <p class="muted small"><a href="/forgot-password">Forgot password?</a> · <a href="/register">Create an account</a></p>
</section>
