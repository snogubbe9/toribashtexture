<nav class="crumbs" aria-label="Breadcrumb"><a href="/my-uploads">My uploads</a> <span aria-hidden="true">/</span> <span aria-current="page"><?= e($p['title'] ?: $p['id']) ?></span></nav>
<section class="auth auth-wide">
  <h1 class="display">Edit texture</h1>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label>Title<input name="title" maxlength="100" required value="<?= e($p['title']) ?>"></label>
    <label>Artist<input name="artist" maxlength="100" required value="<?= e($p['artist']) ?>"></label>
    <label><span>Tags <span class="muted small">comma separated</span></span><input name="tags" maxlength="300" value="<?= e(implode(', ', $p['tags'])) ?>"></label>
    <div class="form-row">
      <label>Body color<input type="color" name="body_color" value="<?= e($p['body_color'] ?: '#ffffff') ?>"></label>
      <label>Joint color<input type="color" name="joint_color" value="<?= e($p['joint_color'] ?: '#ffffff') ?>"></label>
      <label>Background<select class="mod-select" name="bg"><?php foreach (PACK_BACKGROUNDS as $b): ?><option value="<?= $b ?>" <?= ($p['bg'] ?? 'studio') === $b ? 'selected' : '' ?>><?= ucfirst($b === 'void' ? 'black' : $b) ?></option><?php endforeach ?></select></label>
    </div>
    <label class="check"><input type="checkbox" name="unlisted" value="1" <?= $p['unlisted'] ? 'checked' : '' ?>> Unlisted — only people with the link can see it</label>
    <div class="form-actions"><button class="btn btn-red btn-lg">Save</button><a class="btn btn-line btn-lg" href="/texture/<?= e($p['id']) ?>">View texture</a></div>
  </form>
  <form method="post" class="danger" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="do" value="delete">
    <h2 class="mod-h">Delete this texture</h2>
    <p class="muted small">Removes the files, favorites and links for good. Type <code><?= e($p['id']) ?></code> to confirm.</p>
    <div class="form-actions"><input class="mod-confirm" name="confirm" required aria-label="Texture ID"><button class="btn btn-line btn-sm">Delete for good</button></div>
  </form>
</section>
