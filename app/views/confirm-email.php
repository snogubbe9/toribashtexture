<section class="auth">
  <h1 class="display">Confirm email</h1>
  <?php if (!$user): ?>
    <p class="alert" role="alert">This link is expired or already used.</p>
    <a class="btn btn-line" href="/settings">Back to settings</a>
  <?php else: ?>
    <p class="lead">Use this address for the account <strong><?= e($user['username']) ?></strong>?</p>
    <form method="post" action="/confirm-email" class="form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-red btn-lg">Confirm email</button></form>
  <?php endif ?>
</section>
