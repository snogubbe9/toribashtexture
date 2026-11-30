<section class="auth report">
  <nav class="crumbs" aria-label="Breadcrumb"><a href="/texture/<?= e($p['id']) ?>">← Back to <?= e($p['title'] ?: 'texture') ?></a></nav>
  <h1 class="display">Report texture</h1>
  <?php if ($sent): ?>
    <p class="notice notice-ok">Thanks — the moderators have been notified and will take a look.</p>
    <a class="btn btn-line" href="/texture/<?= e($p['id']) ?>">Back to the texture</a>
  <?php else: ?>
    <p class="lead">“<?= e($p['title']) ?>” by <?= e($p['artist']) ?></p>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <fieldset class="report-reasons">
        <legend>What's wrong?</legend>
        <?php foreach (REPORT_REASONS as $k => $label): ?>
        <label class="check"><input type="radio" name="reason" value="<?= $k ?>" <?= $form['reason'] === $k ? 'checked' : '' ?> required> <?= e($label) ?></label>
        <?php endforeach ?>
      </fieldset>
      <label>Details <span class="muted small">optional, required for “something else”</span><textarea name="details" rows="4" maxlength="2000"><?= e($form['details']) ?></textarea></label>
      <label>Link to the original <span class="muted small">optional — if it was stolen</span><input type="url" name="original_url" value="<?= e($form['original_url']) ?>" maxlength="255" placeholder="https://"></label>
      <label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
      <button class="btn btn-red btn-lg" type="submit">Send report</button>
    </form>
  <?php endif ?>
</section>
