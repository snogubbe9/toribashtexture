<a class="card" href="/texture/<?= e($p['id']) ?>">
  <span class="card-img">
    <img src="<?= e(thumb_url($p)) ?>" alt="" loading="lazy" decoding="async" width="512" height="512">
    <?php if (!empty($rank)): ?><span class="rank">#<?= (int)$rank ?></span><?php endif ?>
  </span>
  <span class="card-body">
    <span class="card-title"><?= e($p['title'] ?: 'Untitled') ?></span>
    <span class="card-meta"><span class="card-artist"><?= e($p['artist']) ?></span><span><?= num($p['views']) ?> views</span></span>
  </span>
</a>
