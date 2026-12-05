<div class="page-head"><div><h1 class="display page-title">Collections</h1><p class="page-sub">Sets of textures put together by members.</p></div></div>
<?php if ($me): ?>
<section aria-labelledby="mine">
  <div class="section-bar section-bar-top"><h2 id="mine" class="slant">My collections</h2></div>
  <?php if ($mine): ?><div class="col-grid"><?php foreach ($mine as $c) echo render('collection-card', ['c' => $c]); ?></div><?php endif ?>
  <details class="panel col-new" <?= $error || !$mine ? 'open' : '' ?>><summary class="mod-h">New collection</summary>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="/collections" class="form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Title<input name="title" maxlength="120" required value="<?= e($form['title']) ?>"></label>
      <label><span>Description <span class="muted small">optional</span></span><textarea name="description" rows="3" maxlength="1000"><?= e($form['description']) ?></textarea></label>
      <label class="check"><input type="checkbox" name="is_public" value="1" <?= $form['is_public'] ? 'checked' : '' ?>> Public — everyone can see it</label>
      <button class="btn btn-red">Create collection</button>
    </form>
  </details>
</section>
<?php else: ?><p class="notice"><a href="/login?next=%2Fcollections">Sign in</a> to make your own collections.</p><?php endif ?>
<section aria-labelledby="pub">
  <div class="section-bar"><h2 id="pub" class="slant">Public collections</h2></div>
  <?php if (!$public): ?><div class="empty"><p>No public collections yet.</p></div><?php else: ?><div class="col-grid"><?php foreach ($public as $c) echo render('collection-card', ['c' => $c]); ?></div><?php endif ?>
</section>
