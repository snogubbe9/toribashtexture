<?php
$viewerData = [
    'model'    => '/models/tori.glb',
    'textures' => $p['textures'],
    'body'     => $p['body_color'] ?: '#ffffff',
    'joint'    => $p['joint_color'] ?: '#ffffff',
];
$parts = array_keys($p['textures']);
$shown = array_slice($parts, 0, 14);
$u = current_user();
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <a href="/">Browse</a> <span aria-hidden="true">/</span>
  <a href="/?type=<?= e($p['kind']) ?>"><?= e(kind_label($p['kind'])) ?></a> <span aria-hidden="true">/</span>
  <span aria-current="page"><?= e($p['title']) ?></span>
</nav>

<?php if ((int)$p['approved'] !== 1 || (int)$p['hidden'] === 1): ?>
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
      <div class="viewer-bar">
        <span class="viewer-hint">Drag to orbit · scroll to zoom</span>
        <span class="viewer-tools">
          <button type="button" class="icon-btn" data-act="spin" aria-label="Toggle auto-rotate" aria-pressed="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg></button>
          <button type="button" class="icon-btn" data-act="reset" aria-label="Reset camera"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg></button>
          <button type="button" class="icon-btn" data-act="full" aria-label="Fullscreen"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
        </span>
      </div>
    </div>

    <div class="files">
      <h2>In this pack <span class="muted">· <?= count($parts) ?> <?= count($parts) === 1 ? 'file' : 'files' ?></span></h2>
      <ul class="parts">
        <?php foreach ($shown as $part): ?><li><?= e($part) ?></li><?php endforeach ?>
        <?php if (count($parts) > count($shown)): ?><li class="parts-more">+ <?= count($parts) - count($shown) ?> more</li><?php endif ?>
      </ul>
    </div>
  </section>

  <aside class="tex-side">
    <div>
      <a class="pill" href="/?type=<?= e($p['kind']) ?>"><?= e(kind_label($p['kind'])) ?></a>
      <h1 class="tex-title"><?= e($p['title']) ?></h1>
      <a class="artist" href="/?artist=<?= e(rawurlencode((string)$p['artist'])) ?>">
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
      <a class="btn btn-accent btn-lg grow" href="/download/<?= e($p['id']) ?>" rel="nofollow">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 4v12M6 11l6 6 6-6M4 20h16"/></svg>
        Download pack
      </a>
      <?php if ($u): ?>
      <button type="button" class="icon-btn icon-btn-lg fav" data-fav="<?= e($p['id']) ?>" aria-pressed="<?= $fav ? 'true' : 'false' ?>" aria-label="Favorite">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
      </button>
      <?php else: ?>
      <a class="icon-btn icon-btn-lg fav" href="/login?next=<?= e(rawurlencode('/texture/' . $p['id'])) ?>" aria-label="Sign in to favorite">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
      </a>
      <?php endif ?>
    </div>

    <div class="codebox">
      <div class="codebox-head">
        <span>Forum BBCode</span>
        <button type="button" class="btn btn-ghost btn-sm" data-copy="<?= e(bbcode($p['id'])) ?>">Copy</button>
      </div>
      <code><?= e(bbcode($p['id'])) ?></code>
    </div>

    <div class="side-links">
      <button type="button" class="linkish" data-copy="<?= e('https://' . ($_SERVER['HTTP_HOST'] ?? 'toribashtexture.com') . '/texture/' . $p['id']) ?>">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg>
        <span>Copy link</span>
      </button>
      <a class="muted" href="/rules">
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
<section class="block block-top" aria-labelledby="more">
  <div class="block-head">
    <h2 id="more">More like this</h2>
    <a href="/?type=<?= e($p['kind']) ?>">Browse all</a>
  </div>
  <div class="grid">
    <?php foreach ($related as $r) echo render('card', ['p' => $r]); ?>
  </div>
</section>
<?php endif ?>
