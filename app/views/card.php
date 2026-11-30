<a class="card" href="/texture/<?= e($p['id']) ?>">
  <span class="card-img">
    <img src="<?= e(thumb_url($p)) ?>" alt="" loading="lazy" decoding="async" width="512" height="512">
    <?php if (!empty($rank)): ?><span class="rank rank-<?= (int)$rank ?>">#<?= (int)$rank ?></span><?php endif ?>
    <?php if (empty($rank)): ?><span class="badge"><?= e(kind_label($p['kind'] ?? null)) ?></span><?php endif ?>
  </span>
  <span class="card-body">
    <span class="card-title"><?= e($p['title'] ?: 'Untitled') ?></span>
    <span class="card-meta"><span class="card-artist"><?= e($p['artist']) ?></span><span><?= num($p['views']) ?><?= !empty($rank) ? ' views' : '' ?></span></span>
  </span>
</a>
