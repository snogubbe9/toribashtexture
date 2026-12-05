<?php
$tabs = ['overview' => ['/admin', 'Overview'], 'users' => ['/admin/users', 'Members'], 'logs' => ['/admin/logs', 'Log'], 'site' => ['/admin/site', 'Site'], 'server' => ['/admin/server', 'Server']];
$day = fn($ts) => e($ts ? date('j M Y', strtotime((string)$ts)) : '—');
?>
<div class="page-head"><h1 class="display page-title">Admin CP</h1><a class="btn btn-line btn-sm" href="/mod">Mod CP</a></div>
<div class="tabs-row"><nav class="tabs" aria-label="Admin sections"><?php foreach ($tabs as $k => [$href, $l]): ?><a class="tab" href="<?= $href ?>" <?= $tab === $k ? 'aria-current="true"' : '' ?>><?= $l ?></a><?php endforeach ?></nav></div>

<?php if ($tab === 'overview'): ?>
<dl class="stat-row"><?php foreach ($stats as $l => $v): ?><div><dt><?= $l ?></dt><dd><?= num($v) ?></dd></div><?php endforeach ?><div><dt>Disk free</dt><dd><?= round($disk['free'] / 1073741824) ?> GB</dd></div></dl>
<div class="set-grid">
  <section class="panel"><h2 class="mod-h">Newest members</h2><ul class="mod-history"><?php foreach ($newUsers as $r): ?><li><a href="/admin/users/<?= (int)$r['id'] ?>"><?= e($r['username']) ?></a> · <?= $day($r['created_at']) ?><?= $r['email_verified_at'] ? '' : ' · <em>unverified</em>' ?></li><?php endforeach ?></ul></section>
  <section class="panel"><h2 class="mod-h">Newest uploads</h2><ul class="mod-history"><?php foreach ($newPacks as $r): ?><li><a href="/mod/pack/<?= e($r['id']) ?>"><?= e($r['title'] ?: $r['id']) ?></a> by <?= e($r['username'] ?? $r['artist']) ?> · <?= $day($r['created_at']) ?><?= $r['hidden'] ? ' · <em>hidden</em>' : ($r['approved'] ? '' : ' · <em>waiting</em>') ?></li><?php endforeach ?></ul></section>
</div>

<?php elseif ($tab === 'users'): ?>
<form class="mod-search" action="/admin/users" method="get">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by username or email" aria-label="Search members">
  <select name="f" aria-label="Filter" data-autosubmit><?php foreach (['all' => 'All', 'artist' => 'Artists', 'mod' => 'Moderators', 'admin' => 'Admins', 'banned' => 'Banned', 'unverified' => 'Unverified'] as $k => $l): ?><option value="<?= $k ?>" <?= $f === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?></select>
  <button class="btn btn-line btn-sm">Search</button>
</form>
<div class="table-wrap"><table class="mod-table"><thead><tr><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Uploads</th><th>Joined</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $ban = is_banned($r); ?><tr><td><a href="<?= e(user_url($r['username'])) ?>"><?= e($r['username']) ?></a></td><td><?= e($r['email']) ?></td><td><?= e($r['role']) ?></td><td><span class="pill pill-<?= $ban ? 'hidden' : ($r['email_verified_at'] ? 'live' : 'pending') ?>"><?= $ban ? 'banned' : ($r['email_verified_at'] ? 'active' : 'unverified') ?></span></td><td><?= num($r['n']) ?></td><td><?= $day($r['created_at']) ?></td><td><a class="btn btn-line btn-sm" href="/admin/users/<?= (int)$r['id'] ?>">Manage</a></td></tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$rows): ?><div class="empty"><p>No members match.</p></div><?php endif ?><?= pager($pageNo, $total, $per) ?>

<?php elseif ($tab === 'logs'): ?>
<form class="mod-search" action="/admin/logs" method="get"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by action, target or member" aria-label="Search the log"><button class="btn btn-line btn-sm">Search</button></form>
<div class="table-wrap"><table class="mod-table"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Target</th><th>Details</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['username'] ?? '—') ?></td><td><?= e($r['action']) ?></td><td><?= e($r['target']) ?></td><td class="log-d" title="<?= e($r['details']) ?>"><?= e(mb_strimwidth((string)$r['details'], 0, 90, '…')) ?></td></tr><?php endforeach ?>
</tbody></table></div><?= pager($pageNo, $total, $per) ?>

<?php elseif ($tab === 'server'): ?>
<div class="table-wrap"><table class="mod-table"><tbody><?php foreach ($checks as [$level, $name, $text]): ?><tr><td><span class="pill pill-<?= ['ok' => 'live', 'warn' => 'pending', 'bad' => 'bad'][$level] ?>"><?= ['ok' => 'ok', 'warn' => 'note', 'bad' => 'problem'][$level] ?></span></td><td><strong><?= e($name) ?></strong></td><td class="log-d"><?= e($text) ?></td></tr><?php endforeach ?></tbody></table></div>

<?php else: ?>
<div class="set-grid">
  <section class="panel"><h2 class="mod-h">Site settings</h2>
    <form method="post" class="form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label><span>Announcement <span class="muted small">shown on every page, empty = off</span></span><input name="announcement" maxlength="300" value="<?= e(setting('announcement')) ?>"></label>
      <label class="check"><input type="checkbox" name="registration_open" value="1" <?= setting('registration_open') === '1' ? 'checked' : '' ?>> New members can register</label>
      <label class="check"><input type="checkbox" name="uploads_open" value="1" <?= setting('uploads_open') === '1' ? 'checked' : '' ?>> Members can upload</label>
      <button class="btn btn-red">Save</button>
    </form>
  </section>
  <section class="panel"><h2 class="mod-h">Server setup</h2>
    <dl class="mod-facts"><div><dt>Address</dt><dd><?= e($siteUrl) ?></dd></div><div><dt>Email (SMTP)</dt><dd><?= $mail ? 'set up' : '<strong>not set up</strong>' ?></dd></div><?php foreach (['mod_queue' => 'Discord: new uploads', 'mod_reports' => 'Discord: reports', 'submissions' => 'Discord: approved'] as $k => $l): ?><div><dt><?= $l ?></dt><dd><?= !empty($discord[$k]) ? 'set up' : 'off' ?></dd></div><?php endforeach ?></dl>
    <p class="muted small">These live in config.php on the server.</p>
  </section>
</div>
<?php endif ?>
