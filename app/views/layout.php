<?php
$u = current_user();
$nav ??= '';
$theme = ($_COOKIE['theme'] ?? '') === 'light' ? 'light' : 'dark';
$fullTitle = isset($title) && $title ? $title . ' · Toribash Texture' : 'Toribash Texture — community texture gallery';
$desc = $og['description'] ?? 'Browse and preview community-made Toribash textures in 3D.';
$canon = site_link((string)strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
$asset = fn($p) => $p . '?v=' . (@filemtime(TBT_ROOT . '/public' . $p) ?: 1);
$full ??= false;
$navItems = ['browse' => ['/', 'Browse'], 'hof' => ['/hall-of-fame', 'Hall of Fame'], 'artists' => ['/artists', 'Artists'], 'collections' => ['/collections', 'Collections'], 'paint' => ['/paint', 'Paint']];
?><!doctype html>
<html lang="en" data-theme="<?= $theme ?>" data-base="<?= e(TBT_BASE) ?>" data-pages="<?= e(TBT_BASE === '' ? '' : TBT_BASE . page_prefix('/')) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($fullTitle) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($canon) ?>">
<meta property="og:site_name" content="Toribash Texture">
<meta property="og:title" content="<?= e($title ?? 'Toribash Texture') ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:image" content="<?= e(site_link($og['image'] ?? '/assets/img/og-default.jpg')) ?>">
<meta name="twitter:card" content="<?= empty($og['image']) ? 'summary_large_image' : 'summary' ?>">
<meta name="theme-color" content="#0d0e10">
<link rel="icon" href="/assets/img/favicon-64.png" type="image/png">
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
<link rel="preload" href="/assets/fonts/badaboom.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/bc-600.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $asset('/assets/css/site.css') ?>">
<?php if ($full): ?><link rel="stylesheet" href="<?= $asset('/assets/css/paint.css') ?>"><?php endif ?>
<script type="module" src="<?= $asset('/assets/js/site.js') ?>"></script>
<script type="module" src="<?= $asset('/assets/js/gallery.js') ?>"></script>
<?php if (!empty($viewer)): ?><script type="module" src="<?= $asset('/assets/js/viewer.js') ?>"></script><?php endif ?>
<?php if (!empty($painter)): ?><script type="module" src="<?= $asset('/assets/js/paint.js') ?>"></script><?php endif ?>
<?php if (!empty($uploader)): ?><script type="module" src="<?= $asset('/assets/js/upload.js') ?>"></script><?php endif ?>
</head>
<body<?= $full ? ' class="full"' : '' ?> data-csrf="<?= e(csrf_token()) ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
  <div class="wrap topbar-in">
    <a class="logo" href="/"><img src="/assets/img/logo-160.webp" srcset="/assets/img/logo-160.webp 1x, /assets/img/logo-320.webp 2x" width="178" height="160" alt="Toribash Texture"></a>
    <span class="tagline">Community Gallery</span>
    <div class="top-actions">
      <a class="btn btn-red" href="/upload">Upload</a>
      <?php if ($u): ?>
      <details class="account">
        <summary class="top-link" aria-label="Account menu">
          <?php if (!empty($u['avatar_url'])): ?><img class="avatar" src="<?= e($u['avatar_url']) ?>" alt=""><?php else: ?><span class="avatar avatar-letter"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1))) ?></span><?php endif ?>
          <span class="label"><?= e($u['username']) ?></span>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </summary>
        <div class="menu">
          <a href="<?= e(user_url($u['username'])) ?>">My profile</a>
          <a href="/my-uploads">My uploads</a>
          <a href="/favorites">Favorites</a>
          <a href="/collections">Collections</a>
          <a href="/settings">Settings</a>
          <?php if (is_staff($u)): $pc = pending_count() + open_report_count(); ?><hr><a href="/mod">Mod CP<?php if ($pc): ?> <span class="count-badge"><?= $pc ?></span><?php endif ?></a><?php endif ?>
          <?php if ($u['role'] === 'admin'): ?><a href="/admin">Admin CP</a><?php endif ?>
          <hr>
          <form action="/logout" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button type="submit">Sign out</button></form>
        </div>
      </details>
      <?php else: ?>
      <a class="top-link" href="/login<?= ($_SERVER['REQUEST_URI'] ?? '/') !== '/' ? '?next=' . e(rawurlencode($_SERVER['REQUEST_URI'])) : '' ?>">Sign in</a>
      <?php endif ?>
      <button type="button" class="top-link theme-toggle" data-theme-toggle aria-label="Switch light / dark mode">
        <svg class="moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>
        <svg class="sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
      </button>
    </div>
  </div>
</header>
<nav class="subnav" aria-label="Main">
  <div class="wrap subnav-in">
    <?php foreach ($navItems as $k => [$href, $label]): ?>
    <a href="<?= $href ?>" <?= $nav === $k ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
    <a href="https://forum.toribash.com" rel="noopener">Toribash Forums
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M7 17L17 7M8 7h9v9"/></svg>
    </a>
  </div>
</nav>

<?php if (setting('announcement') !== ''): ?><p class="announce"><span class="wrap"><?= e(setting('announcement')) ?></span></p><?php endif ?>
<main id="main" class="wrap main">
<?php if ($fl = flash()): ?><p class="notice <?= $fl['kind'] === 'err' ? '' : 'notice-ok' ?>" role="status"><?= e($fl['msg']) ?></p><?php endif ?>
<?= $content ?>
</main>

<footer class="footer">
  <div class="wrap footer-in">
    <span><span class="footer-brand">Toribash Texture</span> Community texture gallery</span>
    <span class="footer-links"><a href="/rules">Rules</a><a href="/privacy">Privacy</a><a href="https://forum.toribash.com" rel="noopener">Forums</a></span>
  </div>
</footer>
</body>
</html>
