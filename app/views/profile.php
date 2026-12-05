<?php $roles = ['artist' => 'Artist', 'mod' => 'Moderator', 'admin' => 'Admin']; ?>
<header class="prof">
  <?php if ($user['avatar_url']): ?><img class="prof-pic" src="<?= e($user['avatar_url']) ?>" alt=""><?php else: ?><span class="prof-pic avatar-letter"><?= e(mb_strtoupper(mb_substr($user['username'], 0, 1))) ?></span><?php endif ?>
  <div class="prof-info">
    <h1 class="display page-title"><?= e($user['username']) ?></h1>
    <p class="page-sub"><?php if (isset($roles[$user['role']])): ?><span class="pill"><?= $roles[$user['role']] ?></span> <?php endif ?><?= num($total) ?> <?= $total === 1 ? 'texture' : 'textures' ?> · <?= num($views) ?> views · joined <?= e(date('F Y', strtotime((string)$user['created_at']))) ?></p>
    <?php if ($user['bio']): ?><p class="prof-bio"><?= nl2br(e($user['bio'])) ?></p><?php endif ?>
    <?php if ($links): ?><p class="prof-links"><?php foreach ($links as $l): ?><a href="<?= e($l['url']) ?>" rel="noopener nofollow ugc" target="_blank"><?= e($l['label']) ?></a><?php endforeach ?></p><?php endif ?>
    <?php if ($mine): ?><a class="btn btn-line btn-sm" href="/settings">Edit profile</a><?php endif ?>
  </div>
</header>
<?php if ($collections): ?>
<section aria-labelledby="cols"><div class="section-bar"><h2 id="cols" class="slant">Collections</h2></div>
<div class="col-grid"><?php foreach ($collections as $c) echo render('collection-card', ['c' => $c]); ?></div></section>
<?php endif ?>
<section aria-labelledby="tex"><div class="section-bar"><h2 id="tex" class="slant">Textures</h2></div>
<?php if (!$packs): ?><div class="empty"><p>No textures yet.</p></div><?php else: ?>
<div class="grid"><?php foreach ($packs as $p) echo render('card', ['p' => $p]); ?></div>
<?= pager($pageNo, $total, PER_PAGE) ?>
<?php endif ?></section>
