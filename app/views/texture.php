<?php
$viewerData = viewer_config($p);
$parts = array_keys($p['textures']);
$shown = array_slice($parts, 0, 14);
$u = current_user();
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <a href="/">Browse</a> <span aria-hidden="true">/</span>
  <a href="/?type=<?= e($p['kind']) ?>"><?= e(kind_label($p['kind'])) ?></a> <span aria-hidden="true">/</span>
  <span aria-current="page"><?= e($p['title']) ?></span>
</nav>

<?php if (isset($_GET['uploaded'])): ?>
<p class="notice notice-ok"><?= (int)$p['approved'] === 1 ? 'Your texture is live! Share it with the BBCode on the right.' : 'Uploaded! A moderator will review it shortly — until then only you and staff can see this page.' ?></p>
<?php elseif ((int)$p['approved'] !== 1 || (int)$p['hidden'] === 1): ?>
<p class="notice"><?= (int)$p['approved'] !== 1 ? 'Waiting for moderator approval — only you and staff can see this.' : 'Hidden by staff — only you and staff can see this.' ?></p>
<?php endif ?>

<div class="tex">
  <section class="tex-main" aria-label="3D preview">
    <div class="viewer" data-viewer>
      <script type="application/json" data-viewer-config><?= json_encode($viewerData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      <img class="viewer-poster" src="<?= e(thumb_url($p)) ?>" alt="<?= e($p['title']) ?> preview">
      <div class="viewer-status" data-status>Loading 3D preview…</div>
      <div class="viewer-modes" role="group" aria-label="Display mode">
        <button type="button" data-mode="textured" aria-pressed="true">Textured</button>
        <button type="button" data-mode="colors" aria-pressed="false">Colors only</button>
        <button type="button" data-mode="wireframe" aria-pressed="false">Wireframe</button>
      </div>
      <div class="viewer-panel" id="colour-panel" data-colour-panel hidden>
        <h3>Preview <button type="button" data-reset>Reset</button></h3>
        <label class="slider" data-ch="s"><span>Saturation</span><input type="range" name="s" min="0" max="150" step="1"><output>82%</output></label>
        <label class="slider" data-ch="r"><span>Red</span><input type="range" name="r" min="0" max="150" step="1"><output>100%</output></label>
        <label class="slider" data-ch="g"><span>Green</span><input type="range" name="g" min="0" max="150" step="1"><output>100%</output></label>
        <label class="slider" data-ch="b"><span>Blue</span><input type="range" name="b" min="0" max="150" step="1"><output>100%</output></label>
        <label class="slider slider-select"><span>Background</span><select data-bg-select aria-label="Preview background"></select></label>
        <p class="panel-note">Only changes how previews look for you — saved in this browser.</p>
      </div>
      <div class="viewer-bar">
        <span class="viewer-hint">Drag to orbit · scroll to zoom</span>
        <span class="viewer-tools">
          <button type="button" class="icon-btn" data-act="adjust" aria-label="Preview settings" aria-expanded="false" aria-controls="colour-panel"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg></button>
          <button type="button" class="icon-btn" data-act="spin" aria-label="Toggle auto-rotate" aria-pressed="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg></button>
          <button type="button" class="icon-btn" data-act="reset" aria-label="Reset camera"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg></button>
          <button type="button" class="icon-btn" data-act="shot" aria-label="Save screenshot" title="Save a transparent picture of the model"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8h4l2-3h4l2 3h4v11H4z"/><circle cx="12" cy="13" r="3.500"/></svg></button>
          <button type="button" class="icon-btn" data-act="shot-copy" aria-label="Copy screenshot" title="Copy a transparent picture of the model"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="8" y="8" width="12" height="12"/><path d="M16 8V4H4v12h4"/></svg></button>
          <button type="button" class="icon-btn" data-act="full" aria-label="Fullscreen"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
        </span>
      </div>
    </div>

    <div class="pose-bar" data-pose-bar role="group" aria-label="Pose"></div>
    <div class="files">
      <h2>In this pack <span class="muted small">· <?= count($parts) ?> <?= count($parts) === 1 ? 'file' : 'files' ?></span></h2>
      <ul class="parts">
        <?php foreach ($shown as $part): ?><li><?= e($part) ?></li><?php endforeach ?>
        <?php if (count($parts) > count($shown)): ?><li class="parts-more">+ <?= count($parts) - count($shown) ?> more</li><?php endif ?>
      </ul>
    </div>
  </section>

  <aside class="tex-side">
    <div>
      <a class="pill" href="/?type=<?= e($p['kind']) ?>"><?= e(kind_label($p['kind'])) ?></a>
      <h1 class="display tex-title"><?= e($p['title']) ?></h1>
      <a class="artist" href="<?= e(artist_url((string)$p['artist'])) ?>">
        <?php if (!empty($p['avatar_url'])): ?><img class="avatar" src="<?= e($p['avatar_url']) ?>" alt=""><?php else: ?><span class="avatar avatar-letter"><?= e(mb_strtoupper(mb_substr((string)$p['artist'], 0, 1))) ?></span><?php endif ?>
        <span><strong><?= e($p['artist']) ?></strong> <span class="muted">· <?= num($artistN) ?> <?= $artistN === 1 ? 'texture' : 'textures' ?></span></span>
      </a>
    </div>

    <dl class="facts">
      <div><dd><?= num($p['views']) ?></dd><dt>views</dt></div>
      <div><dd data-fav-count><?= num($p['favs']) ?></dd><dt>favorites</dt></div>
      <div><dd><?= e(date('M j, Y', strtotime($p['created_at']))) ?></dd><dt>uploaded</dt></div>
    </dl>

    <div class="actions">
      <?php if ($u): ?>
      <button type="button" class="btn btn-line btn-lg grow fav-btn" data-fav="<?= e($p['id']) ?>" aria-pressed="<?= $fav ? 'true' : 'false' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
        <span data-fav-label><?= $fav ? 'In your favorites' : 'Add to favorites' ?></span>
      </button>
      <?php else: ?>
      <a class="btn btn-line btn-lg grow" href="/login?next=<?= e(rawurlencode('/texture/' . $p['id'])) ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
        Sign in to favorite
      </a>
      <?php endif ?>
    </div>

    <?php if ($u): ?>
    <details class="panel col-add"><summary>Add to a collection</summary>
      <?php foreach ($myCollections as $c): ?>
      <form method="post" action="/collection-item"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="pack" value="<?= e($p['id']) ?>"><input type="hidden" name="collection" value="<?= (int)$c['id'] ?>">
        <span><?= e($c['title']) ?></span><button class="btn btn-line btn-sm" name="do" value="<?= $c['has'] ? 'remove' : 'add' ?>"><?= $c['has'] ? 'Remove' : 'Add' ?></button></form>
      <?php endforeach ?>
      <form method="post" action="/collections"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="pack" value="<?= e($p['id']) ?>"><input type="hidden" name="is_public" value="1"><input name="title" maxlength="120" placeholder="New collection" aria-label="New collection title" required><button class="btn btn-line btn-sm">Create</button></form>
    </details>
    <?php if ((int)$u['id'] === (int)$p['author_id']): ?><a class="btn btn-line btn-sm" href="/my-uploads/<?= e($p['id']) ?>">Edit this texture</a><?php endif ?>
    <?php endif ?>

    <p class="safe-note">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
      <span><strong>Preview only.</strong> The original files stay with the artist — they can’t be downloaded from this site.</span>
    </p>

    <div class="codebox">
      <div class="codebox-head">
        <span>Forum BBCode</span>
        <button type="button" class="btn btn-line btn-sm" data-copy="<?= e(bbcode($p['id'])) ?>">Copy</button>
      </div>
      <code><?= e(bbcode($p['id'])) ?></code>
    </div>

    <div class="side-links">
      <button type="button" class="linkish" data-copy="<?= e(site_link('/texture/' . $p['id'])) ?>">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg>
        <span>Copy link</span>
      </button>
      <a class="muted" href="/report/<?= e($p['id']) ?>" rel="nofollow">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 21V4h11l-1.5 4L16 12H5"/></svg>
        Report
      </a>
    </div>

    <?php if ($p['tags']): ?>
    <ul class="tags"><?php foreach ($p['tags'] as $t): ?><li><a href="/?q=<?= e(rawurlencode((string)$t)) ?>">#<?= e($t) ?></a></li><?php endforeach ?></ul>
    <?php endif ?>

    <?php $size = 'box'; require __DIR__ . '/ad.php'; ?>
  </aside>
</div>

<?php if ($related): ?>
<section aria-labelledby="more">
  <div class="section-bar">
    <h2 id="more" class="slant">More like this</h2>
    <a class="see-all" href="/?type=<?= e($p['kind']) ?>">Browse all <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
  </div>
  <div class="grid">
    <?php foreach ($related as $r) echo render('card', ['p' => $r]); ?>
  </div>
</section>
<?php endif ?>
