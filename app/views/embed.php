<?php
$asset = fn($x) => $x . '?v=' . (@filemtime(TBT_ROOT . '/public' . $x) ?: 1);
$data = ['model' => '/models/tori.glb', 'textures' => $p['textures'], 'body' => $p['body_color'] ?: '#ffffff', 'joint' => $p['joint_color'] ?: '#ffffff'];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($p['title']) ?> · Toribash Texture</title>
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= $asset('/assets/css/site.css') ?>">
<script type="module" src="<?= $asset('/assets/js/viewer.js') ?>"></script>
</head>
<body class="embed">
<div class="viewer viewer-embed" data-viewer>
  <script type="application/json" data-viewer-config><?= json_encode($data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <img class="viewer-poster" src="<?= e(thumb_url($p)) ?>" alt="<?= e($p['title']) ?> preview">
  <div class="viewer-status" data-status>Loading…</div>
  <a class="embed-credit" href="/texture/<?= e($p['id']) ?>" target="_blank" rel="noopener">
    <strong><?= e($p['title']) ?></strong> by <?= e($p['artist']) ?> · Toribash Texture
  </a>
</div>
</body>
</html>
