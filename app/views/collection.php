<?php $csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; ?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="/collections">Collections</a> <span aria-hidden="true">/</span> <span aria-current="page"><?= e($c['title']) ?></span></nav>
<div class="page-head"><div>
  <h1 class="display page-title"><?= e($c['title']) ?></h1>
  <p class="page-sub">by <a href="<?= e(user_url($c['username'])) ?>"><?= e($c['username']) ?></a> · <?= num($total) ?> <?= $total === 1 ? 'texture' : 'textures' ?><?= (int)$c['is_public'] ? '' : ' · private' ?></p>
  <?php if ($c['description']): ?><p class="prof-bio"><?= nl2br(e($c['description'])) ?></p><?php endif ?>
</div></div>
<?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($c['mine'] || $staff): ?>
<details class="panel col-new" <?= $error ? 'open' : '' ?>><summary class="mod-h"><?= $c['mine'] ? 'Edit collection' : 'Staff' ?></summary>
  <?php if ($c['mine']): ?>
  <form method="post" class="form"><?= $csrf ?>
    <label>Title<input name="title" maxlength="120" required value="<?= e($c['title']) ?>"></label>
    <label>Description<textarea name="description" rows="3" maxlength="1000"><?= e($c['description']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="is_public" value="1" <?= (int)$c['is_public'] ? 'checked' : '' ?>> Public — everyone can see it</label>
    <button class="btn btn-red btn-sm">Save</button>
  </form>
  <?php endif ?>
  <form method="post"><?= $csrf ?><button class="btn btn-line btn-sm" name="do" value="delete" data-confirm="Delete this collection for good? The textures stay.">Delete collection</button></form>
</details>
<?php endif ?>
<?php if (!$packs): ?><div class="empty"><p>No textures in this collection yet.</p><a class="btn btn-line" href="/">Browse the gallery</a></div><?php else: ?>
<div class="grid"><?php foreach ($packs as $p): ?><div class="col-item"><?= render('card', ['p' => $p]) ?><?php if ($c['mine']): ?><form method="post" action="/collection-item"><?= $csrf ?><input type="hidden" name="collection" value="<?= (int)$c['id'] ?>"><input type="hidden" name="pack" value="<?= e($p['id']) ?>"><input type="hidden" name="back" value="collection"><button class="btn btn-line btn-sm" name="do" value="remove">Remove</button></form><?php endif ?></div><?php endforeach ?></div>
<?= pager($pageNo, $total, PER_PAGE) ?>
<?php endif ?>
