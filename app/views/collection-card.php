<a class="col-card" href="/collection/<?= (int)$c['id'] ?>">
  <span class="col-thumbs"><?php for ($i = 0; $i < 3; $i++): ?><span><?php if (!empty($c['thumbs'][$i])): ?><img src="<?= e($c['thumbs'][$i]) ?>" alt="" loading="lazy"><?php endif ?></span><?php endfor ?></span>
  <span class="card-body"><span class="card-title"><?= e($c['title']) ?></span>
  <span class="card-meta"><span class="card-artist">by <?= e($c['username']) ?></span><span><?= num($c['n']) ?> <?= (int)$c['n'] === 1 ? 'texture' : 'textures' ?><?= (int)$c['is_public'] ? '' : ' · private' ?></span></span></span>
</a>
