<div class="page-head">
  <div><h1 class="display page-title">My uploads</h1><p class="page-sub"><?= num($total) ?> <?= $total === 1 ? 'texture' : 'textures' ?></p></div>
  <a class="btn btn-red" href="/upload">Upload a texture</a>
</div>
<?php if (!$packs): ?>
<div class="empty"><p>You haven’t uploaded anything yet.</p><a class="btn btn-line" href="/upload">Upload your first texture</a></div>
<?php else: ?>
<ul class="mod-list">
  <?php foreach ($packs as $p): $status = $p['hidden'] ? 'hidden' : ($p['approved'] ? ($p['unlisted'] ? 'unlisted' : 'live') : 'pending'); ?>
  <li class="mod-item">
    <a class="mod-thumb" href="/texture/<?= e($p['id']) ?>"><img src="<?= e(thumb_url($p)) ?>" alt="" loading="lazy"></a>
    <div class="mod-info">
      <a class="mod-title" href="/texture/<?= e($p['id']) ?>"><?= e($p['title'] ?: 'Untitled') ?></a>
      <span class="mod-meta"><span class="pill pill-<?= $status ?>"><?= $status ?></span> <?= e(kind_label($p['kind'])) ?> · <?= num($p['views']) ?> views · <?= num($p['favs']) ?> favorites · <?= e(date('j M Y', strtotime((string)$p['created_at']))) ?></span>
    </div>
    <div class="mod-actions">
      <button type="button" class="btn btn-line btn-sm" data-copy="<?= e(bbcode($p['id'])) ?>">Copy BBCode</button>
      <a class="btn btn-line btn-sm" href="/my-uploads/<?= e($p['id']) ?>">Edit</a>
    </div>
  </li>
  <?php endforeach ?>
</ul>
<?= pager($pageNo, $total, PER_PAGE) ?>
<?php endif ?>
