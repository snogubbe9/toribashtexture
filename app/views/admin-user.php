<?php
$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
$ban = is_banned($t);
$btn = fn(string $do, string $label, string $confirm = '') => '<form method="post">' . $csrf . '<button class="btn btn-line btn-sm" name="do" value="' . $do . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . $label . '</button></form>';
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="/admin/users">Members</a> <span aria-hidden="true">/</span> <span aria-current="page"><?= e($t['username']) ?></span></nav>
<div class="page-head"><h1 class="display page-title"><?= e($t['username']) ?></h1><a class="btn btn-line btn-sm" href="<?= e(user_url($t['username'])) ?>">Public profile</a></div>
<div class="mod-edit">
  <aside class="mod-edit-side">
    <dl class="mod-facts">
      <div><dt>Email</dt><dd><?= $t['email'] !== null ? e($t['email']) : '—' ?></dd></div>
      <div><dt>Toribash</dt><dd><?= !empty($t['toribash_id']) ? '#' . (int)$t['toribash_id'] : 'not linked' ?></dd></div>
      <div><dt>Verified</dt><dd><?= $t['email_verified_at'] ? e(date('j M Y', strtotime($t['email_verified_at']))) : 'no' ?></dd></div>
      <div><dt>Joined</dt><dd><?= e(date('j M Y', strtotime((string)$t['created_at']))) ?></dd></div>
      <div><dt>Status</dt><dd><?= $ban ? 'banned until ' . e(date('j M Y', strtotime($t['banned_until']))) : 'active' ?></dd></div>
    </dl>
    <div class="mod-actions mod-actions-col">
      <?php if (!$t['email_verified_at']) echo $btn('verify', 'Mark email verified'); ?>
      <?php if ($t['email'] !== null) echo $btn('reset', 'Send password reset'); ?>
      <?php if ($t['avatar_url']) echo $btn('avatar', 'Remove picture'); ?>
      <?= $btn('bio', 'Clear bio and links', 'Clear this member’s bio and links?') ?>
    </div>
  </aside>
  <div class="mod-edit-main">
    <?php if (!$self): ?>
    <section class="panel"><h2 class="mod-h">Role</h2><form method="post" class="form-actions"><?= $csrf ?><select class="mod-select" name="role" aria-label="Role"><?php foreach (['user' => 'Member', 'artist' => 'Artist (uploads skip approval)', 'mod' => 'Moderator', 'admin' => 'Admin'] as $k => $l): ?><option value="<?= $k ?>" <?= $t['role'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?></select><button class="btn btn-red btn-sm" name="do" value="role">Save role</button></form></section>
    <section class="panel"><h2 class="mod-h">Ban</h2>
      <?php if ($ban): echo $btn('unban', 'Lift the ban'); else: ?>
      <form method="post" class="form-actions"><?= $csrf ?><select class="mod-select" name="days" aria-label="Length"><option value="1">1 day</option><option value="7" selected>7 days</option><option value="30">30 days</option><option value="365">1 year</option><option value="0">Permanent</option></select><input class="mod-confirm" name="reason" maxlength="200" placeholder="Reason (staff log only)" aria-label="Reason"><button class="btn btn-line btn-sm" name="do" value="ban">Ban</button></form>
      <?php endif ?></section>
    <?php endif ?>
    <section class="panel"><h2 class="mod-h">Uploads</h2><?php if (!$packs): ?><p class="muted">None.</p><?php endif ?><ul class="mod-history"><?php foreach ($packs as $p): ?><li><a href="/mod/pack/<?= e($p['id']) ?>"><?= e($p['title'] ?: $p['id']) ?></a> · <?= num($p['views']) ?> views<?= $p['hidden'] ? ' · <em>hidden</em>' : ($p['approved'] ? '' : ' · <em>waiting</em>') ?></li><?php endforeach ?></ul></section>
    <section class="panel"><h2 class="mod-h">History</h2><ul class="mod-history"><?php foreach ($history as $h): ?><li><?= e($h['created_at']) ?> · <strong><?= e($h['username'] ?? '—') ?></strong> <?= e($h['action']) ?> <?= e($h['target']) ?> <span class="muted"><?= e(mb_strimwidth((string)$h['details'], 0, 80, '…')) ?></span></li><?php endforeach ?></ul></section>
    <?php if (!$self): ?>
    <section class="panel danger"><h2 class="mod-h">Delete account</h2><form method="post" class="form" autocomplete="off"><?= $csrf ?>
      <label class="check"><input type="checkbox" name="uploads" value="1"> Also delete their uploads</label>
      <div class="form-actions"><input class="mod-confirm" name="confirm" placeholder="Type the username" required aria-label="Username"><button class="btn btn-line btn-sm" name="do" value="delete">Delete for good</button></div></form></section>
    <?php endif ?>
  </div>
</div>
