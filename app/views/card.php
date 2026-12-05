<?php
// Packs with a Head texture get a spinning 3D head (gallery.js); the thumbnail stays as fallback.
$head3d = null;
$tex = json_decode((string)($p['textures_json'] ?? ''), true) ?: [];
if (!empty($tex['Head'])) {
    $ext = strtolower(pathinfo((string)$tex['Head'], PATHINFO_EXTENSION));
    $head3d = ['base' => base_url('/tex/' . $p['id'] . '/'), 'ext' => $ext] + tex_grant($p['id']);
}
?>
<a class="card" href="/texture/<?= e($p['id']) ?>">
  <span class="card-img"<?php if ($head3d): ?> data-head3d="<?= e(json_encode($head3d, JSON_UNESCAPED_SLASHES)) ?>"<?php endif ?>>
    <img src="<?= e(thumb_url($p)) ?>" alt="" loading="lazy" decoding="async" width="512" height="512">
    <?php if (!empty($rank)): ?><span class="rank">#<?= (int)$rank ?></span><?php endif ?>
  </span>
  <span class="card-body">
    <span class="card-title"><?= e($p['title'] ?: 'Untitled') ?></span>
    <span class="card-meta"><span class="card-artist"><?= e($p['artist']) ?></span><span><?= num($p['views']) ?> views</span></span>
  </span>
</a>
