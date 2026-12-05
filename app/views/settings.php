<?php
$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
$err = fn(string $k) => empty($errors[$k]) ? '' : '<p class="alert" role="alert">' . e($errors[$k]) . '</p>';
?>
<div class="page-head">
  <div><h1 class="display page-title">Settings</h1><p class="page-sub">Signed in as <a href="<?= e(user_url($u['username'])) ?>"><?= e($u['username']) ?></a></p></div>
</div>
<div class="set-grid">
  <section class="panel" id="picture">
    <h2 class="mod-h">Picture</h2><?= $err('avatar') ?>
    <div class="set-avatar">
      <?php if ($profile['avatar_url']): ?><img src="<?= e($profile['avatar_url']) ?>" alt="Your picture" width="96" height="96"><?php else: ?><span class="avatar avatar-letter set-letter"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1))) ?></span><?php endif ?>
      <form method="post" enctype="multipart/form-data" class="form"><?= $csrf ?><input type="hidden" name="do" value="avatar">
        <label><span class="muted small">PNG, JPG or WEBP, up to 5 MB</span><input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" required></label>
        <button class="btn btn-red btn-sm">Upload picture</button>
      </form>
    </div>
    <?php if ($profile['avatar_url']): ?><form method="post"><?= $csrf ?><button class="btn btn-line btn-sm" name="do" value="avatar_remove">Remove picture</button></form><?php endif ?>
  </section>

  <section class="panel">
    <h2 class="mod-h">Profile</h2>
    <form method="post" class="form"><?= $csrf ?><input type="hidden" name="do" value="profile">
      <label>About you<textarea name="bio" rows="5" maxlength="2000"><?= e($form['bio']) ?></textarea></label>
      <label><span>Links <span class="muted small">one per line: Label | https://…</span></span><textarea name="links" rows="4" maxlength="4000" placeholder="Forum profile | https://forum.toribash.com/…"><?= e($form['links']) ?></textarea></label>
      <button class="btn btn-red">Save profile</button>
    </form>
  </section>

  <?php if ($u['toribash_id']): ?>
  <section class="panel">
    <h2 class="mod-h">Toribash account</h2>
    <p class="muted">You sign in with your Toribash forum account. Change your name or password on the forum.</p>
  </section>
  <?php endif ?>

  <?php if ($u['has_pw']): ?>
  <section class="panel">
    <h2 class="mod-h">Email</h2><?= $err('email') ?>
    <p class="muted">Current: <strong><?= e($u['email']) ?></strong></p>
    <form method="post" class="form"><?= $csrf ?><input type="hidden" name="do" value="email">
      <label>New email<input type="email" name="email" maxlength="255" required autocomplete="email"></label>
      <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
      <button class="btn btn-line">Change email</button>
    </form>
  </section>

  <section class="panel">
    <h2 class="mod-h">Password</h2><?= $err('password') ?>
    <form method="post" class="form"><?= $csrf ?><input type="hidden" name="do" value="password">
      <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
      <label><span>New password <span class="muted small">at least 8 characters</span></span><input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"></label>
      <label>New password again<input type="password" name="password2" minlength="8" maxlength="72" required autocomplete="new-password"></label>
      <button class="btn btn-line">Change password</button>
    </form>
  </section>
  <?php endif ?>

  <section class="panel danger">
    <h2 class="mod-h">Delete account</h2><?= $err('delete') ?>
    <p class="muted small">Removes your profile, favorites and collections for good. This can’t be undone.</p>
    <form method="post" class="form" autocomplete="off"><?= $csrf ?><input type="hidden" name="do" value="delete">
      <?php if ($uploads): ?><label class="check"><input type="checkbox" name="uploads" value="1"> Also delete my <?= num($uploads) ?> <?= $uploads === 1 ? 'upload' : 'uploads' ?> (otherwise they stay, without an owner)</label><?php endif ?>
      <label>Type your username<input name="confirm" required autocomplete="off"></label>
      <?php if ($u['has_pw']): ?><label>Current password<input type="password" name="current" required autocomplete="off"></label><?php endif ?>
      <button class="btn btn-line">Delete my account</button>
    </form>
  </section>
</div>
