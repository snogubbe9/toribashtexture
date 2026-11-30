<?php
$q = fn(array $over) => url('/', array_merge(['q' => $f['q'], 'type' => $f['kind'], 'sort' => $f['sort'] === 'new' ? null : $f['sort'], 'artist' => $f['artist']], $over));
$tabLabels = ['head' => 'Heads', 'full' => 'Full sets', 'body' => 'Body parts', 'joints' => 'Joints', 'mixed' => 'Mixed'];
?>
<div class="page-head">
  <div>
    <h1 class="display page-title"><?php if ($f['artist'] !== ''): ?><?= e($f['artist']) ?><?php elseif ($f['q'] !== ''): ?>Search results<?php else: ?>Texture gallery<?php endif ?></h1>
    <?php if ($f['artist'] !== '' || $f['q'] !== ''): ?>
    <p class="page-sub"><?= num($total) ?> <?= $total === 1 ? 'texture' : 'textures' ?><?= $f['q'] !== '' ? ' for “' . e($f['q']) . '”' : '' ?> · <a href="/">Clear</a></p>
    <?php endif ?>
  </div>
  <form class="search" action="/" method="get" role="search">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search textures or artists..." aria-label="Search textures or artists">
    <?php if ($f['kind'] !== ''): ?><input type="hidden" name="type" value="<?= e($f['kind']) ?>"><?php endif ?>
  </form>
</div>

<?php if ($fame): ?>
<section aria-labelledby="hof">
  <div class="section-bar section-bar-top">
    <h2 id="hof" class="slant">Hall of Fame</h2>
    <span class="desc">Most viewed textures in the last 14 days</span>
    <a class="see-all" href="/hall-of-fame">See all <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
  </div>
  <div class="grid grid-hof">
    <?php foreach ($fame as $i => $p) echo render('card', ['p' => $p, 'rank' => $i + 1]); ?>
  </div>
</section>
<?php $size = 'leaderboard'; require __DIR__ . '/ad.php'; ?>
<?php endif ?>

<div class="tabs-row">
  <nav class="tabs" aria-label="Texture type">
    <a class="tab" href="<?= e($q(['type' => null, 'page' => null])) ?>" <?= $f['kind'] === '' ? 'aria-current="true"' : '' ?>>All</a>
    <?php foreach ($tabLabels as $k => $label): if (empty($counts[$k])) continue; ?>
    <a class="tab" href="<?= e($q(['type' => $k, 'page' => null])) ?>" <?= $f['kind'] === $k ? 'aria-current="true"' : '' ?>><?= e($label) ?> <span class="tab-n"><?= num($counts[$k]) ?></span></a>
    <?php endforeach ?>
  </nav>
  <form class="sort" action="/" method="get">
    <?php foreach (['q' => $f['q'], 'type' => $f['kind'], 'artist' => $f['artist']] as $k => $v): if ($v === '') continue; ?>
    <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
    <?php endforeach ?>
    <select name="sort" data-autosubmit aria-label="Sort by">
      <?php foreach (SORTS as $k => $label): ?><option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select>
    <noscript><button class="btn btn-line btn-sm" type="submit">Go</button></noscript>
  </form>
</div>

<?php if (!$packs): ?>
<div class="empty">
  <p>No textures match that.</p>
  <a class="btn btn-line" href="/">Show everything</a>
</div>
<?php else: ?>
<div class="grid" id="grid">
  <?php foreach ($packs as $i => $p):
    if ($i === 7) { $size = 'card'; require __DIR__ . '/ad.php'; }
    echo render('card', ['p' => $p]);
  endforeach ?>
</div>
<?php if ($hasMore): ?>
<div class="more">
  <a class="btn btn-line btn-lg" id="load-more" href="<?= e($q(['page' => $pageNo + 1])) ?>" data-next="<?= $pageNo + 1 ?>">Load more</a>
</div>
<?php endif ?>
<?php endif ?>
