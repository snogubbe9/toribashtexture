<?php /* $size: 'leaderboard' | 'card' | 'box'. Placeholder until an ad network is plugged in. */
if (!ads_enabled()) return;
$labels = ['leaderboard' => '728 × 90', 'card' => 'In-grid ad', 'box' => '300 × 250']; ?>
<aside class="ad ad-<?= e($size) ?>" aria-label="Advertisement">
  <span class="ad-label"><?= $size === 'card' ? 'Sponsored' : 'Advertisement' ?></span>
  <span class="ad-slot"><?= e($labels[$size] ?? '') ?></span>
</aside>
