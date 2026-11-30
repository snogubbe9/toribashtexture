<?php
$q = fn(array $over) => url('/', array_merge(['q' => $f['q'], 'type' => $f['kind'], 'sort' => $f['sort'] === 'new' ? null : $f['sort'], 'artist' => $f['artist']], $over));
?>
<?php if (!$filtered): ?>
<section class="intro">
  <div>
    <h1>Textures for Toribash,<br>made by the community.</h1>
    <p class="lead">Preview every pack in 3D, then download it or post it straight to the forums.</p>
  </div>
  <dl class="stats">
    <div><dt>textures</dt><dd><?= num($stats['packs']) ?></dd></div>
    <div><dt>members</dt><dd><?= num($stats['users']) ?></dd></div>
  </dl>
</section>

<?php if ($fame): ?>
<section class="block" aria-labelledby="hof">
  <div class="block-head">
    <h2 id="hof">Hall of Fame <span class="muted">· most viewed, last 14 days</span></h2>
    <a href="/hall-of-fame">See all</a>
  </div>
  <div class="grid">
    <?php foreach ($fame as $i => $p) echo render('card', ['p' => $p, 'rank' => $i + 1]); ?>
  </div>
</section>
<?php endif ?>

<?php $size = 'leaderboard'; require __DIR__ . '/ad.php'; ?>
<?php else: ?>
<section class="intro intro-small">
  <h1><?php if ($f['artist'] !== ''): ?>Textures by <?= e($f['artist']) ?><?php elseif ($f['q'] !== ''): ?>Results for “<?= e($f['q']) ?>”<?php else: ?>Browse textures<?php endif ?></h1>
  <p class="lead"><?= num($total) ?> <?= $total === 1 ? 'texture' : 'textures' ?><?php if ($f['artist'] !== '' || $f['q'] !== ''): ?> · <a href="/">Clear</a><?php endif ?></p>
</section>
<?php endif ?>

<section class="block" aria-label="All textures">
  <div class="toolbar">
    <nav class="chips" aria-label="Texture type">
      <a class="chip" href="<?= e($q(['type' => null, 'page' => null])) ?>" <?= $f['kind'] === '' ? 'aria-current="true"' : '' ?>>All</a>
      <?php foreach (KINDS as $k => $label): if (empty($counts[$k])) continue; ?>
      <a class="chip" href="<?= e($q(['type' => $k, 'page' => null])) ?>" <?= $f['kind'] === $k ? 'aria-current="true"' : '' ?>><?= e($label) ?> <span class="chip-n"><?= num($counts[$k]) ?></span></a>
      <?php endforeach ?>
    </nav>
    <form class="sort" action="/" method="get">
      <?php foreach (['q' => $f['q'], 'type' => $f['kind'], 'artist' => $f['artist']] as $k => $v): if ($v === '') continue; ?>
      <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
      <?php endforeach ?>
      <label for="sort">Sort</label>
      <select id="sort" name="sort" data-autosubmit>
        <?php foreach (SORTS as $k => $label): ?><option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
      </select>
      <noscript><button class="btn btn-ghost" type="submit">Go</button></noscript>
    </form>
  </div>

  <?php if (!$packs): ?>
  <div class="empty">
    <p>No textures match that.</p>
    <a class="btn btn-ghost" href="/">Show everything</a>
  </div>
  <?php else: ?>
  <div class="grid" id="grid">
    <?php foreach ($packs as $i => $p):
      if ($i === 5) { $size = 'card'; require __DIR__ . '/ad.php'; }
      echo render('card', ['p' => $p]);
    endforeach ?>
  </div>
  <?php if ($hasMore): ?>
  <div class="more">
    <a class="btn btn-ghost btn-lg" id="load-more" href="<?= e($q(['page' => $pageNo + 1])) ?>" data-next="<?= $pageNo + 1 ?>">Load more textures</a>
  </div>
  <?php endif ?>
  <?php endif ?>
</section>
