<div class="page-head">
  <div><h1 class="display page-title">Artists</h1><p class="page-sub"><?= num($total) ?> <?= $total === 1 ? 'artist' : 'artists' ?><?= $q !== '' ? ' for “' . e($q) . '” · <a href="/artists">Clear</a>' : '' ?></p></div>
  <form class="search" action="/artists" method="get" role="search">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.500-3.500"/></svg>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search artists..." aria-label="Search artists">
  </form>
</div>
<div class="tabs-row"><nav class="tabs" aria-label="Sort artists">
  <?php foreach (['uploads' => 'Most textures', 'views' => 'Most viewed', 'name' => 'A–Z'] as $k => $l): ?><a class="tab" href="<?= e(url('/artists', ['sort' => $k === 'uploads' ? null : $k, 'q' => $q])) ?>" <?= $sort === $k ? 'aria-current="true"' : '' ?>><?= $l ?></a><?php endforeach ?>
</nav></div>
<?php if (!$rows): ?><div class="empty"><p>No artists found.</p></div><?php else: ?>
<ul class="artist-grid">
  <?php foreach ($rows as $r): ?>
  <li><a class="artist-card" href="<?= e($r['username'] !== null ? user_url($r['username']) : url('/', ['artist' => $r['artist']])) ?>">
    <?php if ($r['avatar_url']): ?><img class="artist-pic" src="<?= e($r['avatar_url']) ?>" alt="" loading="lazy"><?php elseif ($r['thumb']): ?><img class="artist-pic artist-thumb" src="<?= e($r['thumb']) ?>" alt="" loading="lazy"><?php else: ?><span class="artist-pic avatar-letter"><?= e(mb_strtoupper(mb_substr($r['artist'], 0, 1))) ?></span><?php endif ?>
    <span class="artist-info"><strong><?= e($r['artist']) ?></strong><span class="muted small"><?= num($r['n']) ?> <?= (int)$r['n'] === 1 ? 'texture' : 'textures' ?> · <?= num($r['v']) ?> views</span></span>
  </a></li>
  <?php endforeach ?>
</ul>
<?= pager($pageNo, $total, $per) ?>
<?php endif ?>
