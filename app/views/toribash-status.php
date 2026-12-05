<section class="auth">
  <h1 class="display">Sign in</h1>
  <?php if ($who['banned']): ?>
  <p class="alert" role="alert">Your Toribash account <strong><?= e($who['name']) ?></strong> is banned, so it can’t be used here.</p>
  <?php else: ?>
  <p class="notice notice-ok">The forum says you are <strong><?= e($who['name']) ?></strong> (user #<?= (int)$who['uid'] ?>).</p>
  <p class="lead">This test version has no database yet, so you aren’t signed in here and nothing is saved.</p>
  <?php endif ?>
  <a class="btn btn-line" href="/">Back to the gallery</a>
</section>
