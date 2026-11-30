<?php
$u = current_user();
$nav ??= '';
$fullTitle = isset($title) && $title ? $title . ' · Toribash Texture' : 'Toribash Texture — textures for Toribash, previewed in 3D';
$desc = $og['description'] ?? 'Browse and preview community-made Toribash textures in 3D.';
$canon = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'toribashtexture.com') . strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$asset = fn($p) => $p . '?v=' . (@filemtime(TBT_ROOT . '/public' . $p) ?: 1);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($fullTitle) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($canon) ?>">
<meta property="og:site_name" content="Toribash Texture">
<meta property="og:title" content="<?= e($title ?? 'Toribash Texture') ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<?php if (!empty($og['image'])): ?><meta property="og:image" content="<?= e('https://' . ($_SERVER['HTTP_HOST'] ?? '') . $og['image']) ?>">
<meta name="twitter:card" content="summary"><?php endif ?>
<meta name="theme-color" content="#16110e">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/inter-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $asset('/assets/css/site.css') ?>">
<script type="module" src="<?= $asset('/assets/js/site.js') ?>"></script>
<?php if (!empty($viewer)): ?><script type="module" src="<?= $asset('/assets/js/viewer.js') ?>"></script><?php endif ?>
</head>
<body data-csrf="<?= e(csrf_token()) ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
  <div class="wrap topbar-in">
    <a class="logo" href="/" aria-label="Toribash Texture home">
      <?php $variant = 'logo'; require __DIR__ . '/tori.php'; ?>
      <span class="logo-text">Toribash Texture</span>
    </a>
    <nav class="mainnav" aria-label="Main">
      <a href="/" <?= $nav === 'browse' ? 'aria-current="page"' : '' ?>>Browse</a>
      <a href="/hall-of-fame">Hall of Fame</a>
      <a href="/artists">Artists</a>
      <a href="/collections">Collections</a>
    </nav>
    <form class="search" action="/" method="get" role="search">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
      <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search textures, artists, tags…" aria-label="Search textures and artists">
    </form>
    <div class="top-actions">
      <a class="btn btn-accent" href="/upload">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
        Share yours
      </a>
      <?php if ($u): ?>
      <details class="account">
        <summary class="btn btn-ghost" aria-label="Account menu">
          <?php if (!empty($u['avatar_url'])): ?><img class="avatar" src="<?= e($u['avatar_url']) ?>" alt=""><?php else: ?><span class="avatar avatar-letter"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1))) ?></span><?php endif ?>
          <span class="account-name"><?= e($u['username']) ?></span>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </summary>
        <div class="menu">
          <a href="/my-uploads">My uploads</a>
          <a href="/favorites">Favorites</a>
          <a href="/collections">Collections</a>
          <a href="/settings">Settings</a>
          <?php if (is_staff($u)): ?><hr><a href="/mod">Mod CP</a><?php endif ?>
          <?php if ($u['role'] === 'admin'): ?><a href="/admin">Admin CP</a><?php endif ?>
          <hr>
          <form action="/logout" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button type="submit">Sign out</button></form>
        </div>
      </details>
      <?php else: ?>
      <a class="btn btn-ghost" href="/login<?= ($_SERVER['REQUEST_URI'] ?? '/') !== '/' ? '?next=' . e(rawurlencode($_SERVER['REQUEST_URI'])) : '' ?>">Sign in</a>
      <?php endif ?>
    </div>
  </div>
</header>

<main id="main" class="wrap main">
<?= $content ?>
</main>

<footer class="footer">
  <div class="wrap footer-in">
    <span class="footer-tori"><?php $variant = 'logo'; require __DIR__ . '/tori.php'; ?> Made with love by Toribash players, for Toribash players.</span>
    <span class="footer-links"><a href="/rules">Rules</a><a href="https://forum.toribash.com" rel="noopener">Forum</a></span>
  </div>
</footer>
</body>
</html>
